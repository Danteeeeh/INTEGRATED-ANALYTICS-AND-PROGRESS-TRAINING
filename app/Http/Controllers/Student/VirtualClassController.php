<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\ClassModel;
use App\Models\Enrollment;
use App\Models\VirtualClass;
use App\Models\VirtualClassAttendee;
use App\Services\LiveKitTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VirtualClassController extends Controller
{
    /**
     * Every virtual class across this student's active enrollments.
     */
    public function all(LiveKitTokenService $tokens): View
    {
        $studentId = auth()->id();

        $classIds = Enrollment::where('student_id', $studentId)
            ->where('status', 'active')
            ->pluck('class_id');

        $virtualClasses = VirtualClass::whereIn('class_id', $classIds)
            ->with(['class.course', 'instructor', 'attendees' => function ($q) use ($studentId) {
                $q->where('user_id', $studentId);
            }])
            ->orderBy('meeting_date', 'asc')
            ->orderBy('start_time', 'asc')
            ->paginate(10);

        $virtualClasses->getCollection()->each->syncStatus();

        $livekitProblem = $tokens->diagnoseForClasses(
            VirtualClass::whereIn('class_id', $classIds)->orderBy('meeting_date')->get()
        );

        return view('student.virtual_classes.all', compact('virtualClasses', 'livekitProblem'));
    }

    public function index(ClassModel $class, LiveKitTokenService $tokens): View
    {
        $studentId = auth()->id();

        $enrollment = Enrollment::where('student_id', $studentId)
            ->where('class_id', $class->id)
            ->where('status', 'active')
            ->first();

        if (! $enrollment) {
            abort(403);
        }

        if ($class->course_id) {
            app(\App\Services\NotificationService::class)->markCourseCategoryNotificationsRead($studentId, $class->course_id, 'virtual_classes');
        }

        $allClassMeetings = VirtualClass::where('class_id', $class->id)
            ->orderBy('meeting_date')
            ->orderBy('start_time')
            ->get();
        $allClassMeetings->each->syncStatus();

        $virtualClasses = VirtualClass::where('class_id', $class->id)
            ->with(['instructor', 'attendees' => function ($q) use ($studentId) {
                $q->where('user_id', $studentId);
            }])
            ->orderByRaw("CASE WHEN status = 'ongoing' THEN 0 WHEN status = 'scheduled' THEN 1 WHEN status = 'completed' THEN 2 ELSE 3 END")
            ->orderBy('meeting_date', 'asc')
            ->orderBy('start_time', 'asc')
            ->paginate(10);

        $liveSession = $allClassMeetings->first(fn (VirtualClass $vc) => $vc->studentCanJoin() && $vc->isLiveNow());
        $attendedCount = VirtualClassAttendee::whereIn('virtual_class_id', $allClassMeetings->pluck('id'))
            ->where('user_id', $studentId)
            ->whereIn('attendance_status', [VirtualClassAttendee::STATUS_PRESENT, VirtualClassAttendee::STATUS_LATE])
            ->count();

        $summary = [
            'total' => $allClassMeetings->count(),
            'live' => $allClassMeetings->filter(fn (VirtualClass $vc) => $vc->isLiveNow())->count(),
            'upcoming' => $allClassMeetings->filter(fn (VirtualClass $vc) => $vc->status === VirtualClass::STATUS_SCHEDULED && ! $vc->hasEnded())->count(),
            'completed' => $allClassMeetings->where('status', VirtualClass::STATUS_COMPLETED)->count(),
            'attended' => $attendedCount,
        ];

        // A broken video setup is worth knowing about while scanning the list,
        // not only after opening a class. One warning for the page, drawn from
        // every meeting of this class rather than just the visible page.
        // The "could still be joined" rule lives in diagnoseForClass.
        $livekitProblem = $tokens->diagnoseForClasses($allClassMeetings);

        return view('student.virtual_classes.index', compact(
            'class',
            'enrollment',
            'virtualClasses',
            'livekitProblem',
            'liveSession',
            'summary'
        ));
    }

    /**
     * Permanent reusable class classroom link: sends an enrolled student
     * straight into whichever virtual class is currently live for this class,
     * or to the next upcoming session's waiting room (which auto-polls).
     */
    public function live(ClassModel $class): RedirectResponse
    {
        $studentId = auth()->id();

        $enrolled = Enrollment::where('student_id', $studentId)
            ->where('class_id', $class->id)
            ->where('status', 'active')
            ->exists();

        abort_unless($enrolled, 403);

        $meetings = VirtualClass::where('class_id', $class->id)
            ->whereIn('status', [VirtualClass::STATUS_ONGOING, VirtualClass::STATUS_SCHEDULED])
            ->orderBy('meeting_date', 'asc')
            ->orderBy('start_time', 'asc')
            ->get();

        $meetings->each->syncStatus();

        $liveSession = $meetings->first(fn (VirtualClass $vc) => $vc->isLiveNow());
        if ($liveSession) {
            if ($liveSession->isLiveKit()) {
                return redirect()->route('student.classes.virtual_classes.room', [$class, $liveSession]);
            }

            return redirect()->route('student.classes.virtual_classes.show', [$class, $liveSession]);
        }

        $nextScheduled = $meetings->first(
            fn (VirtualClass $vc) => $vc->status === VirtualClass::STATUS_SCHEDULED && ! $vc->hasEnded()
        );
        if ($nextScheduled) {
            return redirect()->route('student.classes.virtual_classes.show', [$class, $nextScheduled])
                ->with('status', 'Waiting for the instructor to start this session — this page updates automatically when the classroom opens.');
        }

        return redirect()->route('student.classes.virtual_classes.index', $class)
            ->with('status', 'No live virtual class right now. Check back here once your instructor starts the next session.');
    }

    public function show(ClassModel $class, VirtualClass $virtualClass, LiveKitTokenService $tokens): View
    {
        $studentId = auth()->id();

        $enrollment = Enrollment::where('student_id', $studentId)
            ->where('class_id', $class->id)
            ->where('status', 'active')
            ->first();

        if (! $enrollment) {
            abort(403);
        }

        if ($virtualClass->class_id !== $class->id) {
            abort(403);
        }

        $virtualClass->load('instructor');

        $myAttendance = VirtualClassAttendee::where('virtual_class_id', $virtualClass->id)
            ->where('user_id', $studentId)
            ->first();

        // A broken video setup is shown here, before the Join button, so a
        // student is not left clicking a button that cannot work. The same
        // diagnosis comes back from the classroom itself.
        $livekitProblem = $tokens->diagnoseForClass($virtualClass);

        return view('student.virtual_classes.show', compact('class', 'enrollment', 'virtualClass', 'myAttendance', 'livekitProblem'));
    }

    /**
     * Whether this class can be joined yet, for the details page to poll.
     *
     * A student who opens the page before the instructor starts the class
     * used to sit on a disabled button until a manual reload. The page asks
     * this endpoint instead and swaps the button the moment the room opens.
     */
    public function status(ClassModel $class, VirtualClass $virtualClass): JsonResponse
    {
        $enrollment = Enrollment::where('student_id', auth()->id())
            ->where('class_id', $class->id)
            ->where('status', 'active')
            ->first();

        if (! $enrollment) {
            abort(403);
        }

        if ($virtualClass->class_id !== $class->id) {
            abort(403);
        }

        return response()->json([
            'status' => $virtualClass->status,
            'can_join' => $virtualClass->studentCanJoin(),
            'ended' => $virtualClass->hasEnded(),
            'join_url' => route('student.classes.virtual_classes.join', [$class, $virtualClass]),
        ]);
    }

    public function join(Request $request, ClassModel $class, VirtualClass $virtualClass): RedirectResponse
    {
        $studentId = auth()->id();

        $enrollment = Enrollment::where('student_id', $studentId)
            ->where('class_id', $class->id)
            ->where('status', 'active')
            ->first();

        if (! $enrollment) {
            abort(403);
        }

        if ($virtualClass->class_id !== $class->id) {
            abort(403);
        }

        // Built-in Virtual Classroom (LiveKit): the student joins inside the
        // LMS. The room controller re-validates enrollment + class status
        // before issuing a token, and records attendance on token issue.
        if ($virtualClass->meeting_provider === VirtualClass::PROVIDER_LIVEKIT) {
            if ($virtualClass->status !== VirtualClass::STATUS_ONGOING || $virtualClass->hasEnded()) {
                return back()->with(
                    'error',
                    $virtualClass->joinUnavailableReason() ?? 'The instructor must start the virtual class before you can join.'
                );
            }

            return redirect()->route('student.classes.virtual_classes.room', [$class, $virtualClass]);
        }

        // Legacy external-provider records (Zoom/Meet/Teams) keep their link.
        $attendee = VirtualClassAttendee::firstOrCreate(
            ['virtual_class_id' => $virtualClass->id, 'user_id' => $studentId],
            [
                'joined_at' => now(),
                'attendance_status' => VirtualClassAttendee::STATUS_PRESENT,
            ]
        );

        if (! $attendee->wasRecentlyCreated && ! $attendee->joined_at) {
            $attendee->update(['joined_at' => now()]);
        }

        $meetingUrl = $virtualClass->meeting_url;

        if ($meetingUrl) {
            return redirect()->away($meetingUrl);
        }

        return back()->with('status', 'Your attendance has been recorded.');
    }
}
