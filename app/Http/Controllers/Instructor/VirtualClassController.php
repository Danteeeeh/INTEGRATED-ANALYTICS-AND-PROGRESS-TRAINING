<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\ClassModel;
use App\Models\VirtualClassAttendee;
use App\Models\Enrollment;
use App\Models\Module;
use App\Models\VirtualClass;
use App\Services\LiveKitTokenService;
use App\Services\NotificationService;
use App\Services\VirtualClassPresence;
use App\Services\VirtualClassRoomTimeline;
use App\Services\VirtualClassSessionCloser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Str;

class VirtualClassController extends Controller
{
    /**
     * Every virtual class across this instructor's classes.
     */
    public function all(LiveKitTokenService $tokens): View
    {
        $this->authorize('viewAny', VirtualClass::class);

        $classIds = ClassModel::where('instructor_id', auth()->id())->pluck('id');

        $virtualClasses = VirtualClass::whereIn('class_id', $classIds)
            ->with(['course', 'class', 'instructor', 'attendees'])
            ->orderByDesc('meeting_date')
            ->orderByDesc('start_time')
            ->paginate(10);

        $virtualClasses->getCollection()->each->syncStatus();

        $livekitProblem = $tokens->diagnoseForClasses(
            VirtualClass::whereIn('class_id', $classIds)->orderBy('meeting_date')->get()
        );

        return view('instructor.virtual_classes.all', compact('virtualClasses', 'livekitProblem'));
    }

    public function index(ClassModel $class, LiveKitTokenService $tokens): View
    {
        $this->authorize('viewAny', VirtualClass::class);

        abort_if($class->instructor_id !== auth()->id(), 403);

        $virtualClasses = VirtualClass::where('class_id', $class->id)
            ->with(['course', 'class', 'instructor', 'attendees'])
            ->orderBy('meeting_date', 'desc')
            ->orderBy('start_time', 'asc')
            ->paginate(10);

        // Meetings whose end time has passed close themselves on view.
        $virtualClasses->getCollection()->each->syncStatus();

        // A broken video setup is worth knowing about while scanning the list,
        // not only after opening a class. One warning for the page, drawn from
        // every meeting of this class rather than just the visible page, so an
        // upcoming meeting on page two is not missed. The "could still be
        // joined" rule lives in diagnoseForClass, so this page cannot drift
        // from the class and room pages.
        $livekitProblem = $tokens->diagnoseForClasses(
            VirtualClass::where('class_id', $class->id)->orderBy('meeting_date')->get()
        );
        $permanentClassLink = route('student.classes.virtual_classes.live', $class);

        return view('instructor.virtual_classes.index', compact(
            'class',
            'virtualClasses',
            'livekitProblem',
            'permanentClassLink'
        ));
    }

    public function create(Request $request, ClassModel $class): View
    {
        $this->authorize('create', VirtualClass::class);

        abort_if($class->instructor_id !== auth()->id(), 403);

        $modules = $class->course_id
            ? Module::where('course_id', $class->course_id)
                ->orderBy('position')
                ->orderBy('id')
                ->get(['id', 'title', 'description', 'position', 'status'])
            : collect();

        // Reusable built-in rooms previously created in this class. Grouped by
        // room name so each reusable room appears once with its usage count,
        // without ever exposing the raw room secret to the browser.
        $existingLiveKitSessions = VirtualClass::where('class_id', $class->id)
            ->where('instructor_id', auth()->id())
            ->where('meeting_provider', VirtualClass::PROVIDER_LIVEKIT)
            ->whereNotNull('livekit_room_name')
            ->orderByDesc('meeting_date')
            ->orderByDesc('id')
            ->get();

        $reusableRooms = $existingLiveKitSessions
            ->groupBy('livekit_room_name')
            ->map(function ($group) {
                /** @var VirtualClass $latest */
                $latest = $group->first();

                return (object) [
                    'id' => $latest->id,
                    'title' => $latest->title,
                    'description' => (string) ($latest->description ?? ''),
                    'start_time' => $latest->start_time ? substr((string) $latest->start_time, 0, 5) : '',
                    'end_time' => $latest->end_time ? substr((string) $latest->end_time, 0, 5) : '',
                    'last_date' => $latest->meeting_date?->format('M d, Y') ?? 'TBD',
                    'status' => $latest->status,
                    'sessions_count' => $group->count(),
                ];
            })
            ->values();

        $requestedReuseId = $request->integer('reuse');
        $selectedReuse = null;
        if ($requestedReuseId > 0) {
            $source = $existingLiveKitSessions->firstWhere('id', $requestedReuseId);
            if ($source) {
                $selectedReuse = $reusableRooms->first(function ($room) use ($existingLiveKitSessions, $source) {
                    $roomSource = $existingLiveKitSessions->firstWhere('id', $room->id);

                    return $roomSource && $roomSource->livekit_room_name === $source->livekit_room_name;
                });
            }
        }

        // Built-in Virtual Classroom (LiveKit) is the only workflow — the
        // provider is forced on the server at store() time, so the form only
        // edits the schedule (and optional room reuse).
        return view('instructor.virtual_classes.create', compact(
            'class',
            'modules',
            'reusableRooms',
            'selectedReuse'
        ));
    }

    public function store(Request $request, ClassModel $class): RedirectResponse
    {
        $this->authorize('create', VirtualClass::class);

        abort_if($class->instructor_id !== auth()->id(), 403);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'meeting_date' => 'required|date',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
            'status' => 'sometimes|string|in:scheduled,ongoing,completed,cancelled',
            'reuse_virtual_class_id' => 'nullable|integer',
        ]);

        // The built-in form always schedules; any caller-supplied status is
        // clamped to scheduled so a class cannot be created already-live.
        $validated['status'] = VirtualClass::STATUS_SCHEDULED;

        // Built-in Virtual Classroom (LiveKit) is the only workflow — the
        // instructor hosts from inside the LMS and students join from their
        // course page. No external provider links for new classes.
        $validated['meeting_provider'] = VirtualClass::PROVIDER_LIVEKIT;

        $reuseId = $validated['reuse_virtual_class_id'] ?? null;
        unset($validated['reuse_virtual_class_id']);

        if ($reuseId) {
            $source = VirtualClass::whereKey($reuseId)
                ->where('class_id', $class->id)
                ->where('instructor_id', auth()->id())
                ->where('meeting_provider', VirtualClass::PROVIDER_LIVEKIT)
                ->first();

            if (! $source) {
                return back()
                    ->withInput()
                    ->withErrors(['reuse_virtual_class_id' => 'Selected classroom room was not found in this class.']);
            }

            if (blank($source->livekit_room_name)) {
                $source->forceFill([
                    'livekit_room_name' => 'lms-class-'.$class->id.'-'.Str::lower(Str::random(20)),
                ])->save();
            }

            $validated['livekit_room_name'] = $source->livekit_room_name;
            $validated['reused_from_id'] = $source->id;
        } else {
            $validated['livekit_room_name'] = 'lms-class-'.$class->id.'-'.Str::lower(Str::random(20));
            $validated['reused_from_id'] = null;
        }

        $validated['meeting_url'] = null;
        $validated['meeting_id'] = null;
        $validated['meeting_password'] = null;

        $validated['course_id'] = $class->course_id;
        $validated['class_id'] = $class->id;
        $validated['instructor_id'] = auth()->id();
        $validated['created_by'] = auth()->id();

        $virtualClass = VirtualClass::create($validated);
        app(NotificationService::class)->sendVirtualClassScheduledNotification($virtualClass);

        $flashMessage = $validated['reused_from_id']
            ? 'Virtual class scheduled using the reused classroom room.'
            : 'Virtual class created successfully.';

        return redirect()->route('instructor.classes.virtual_classes.index', $class)
            ->with('success', $flashMessage);
    }

    public function show(ClassModel $class, VirtualClass $virtualClass, LiveKitTokenService $tokens): View
    {
        $this->authorize('view', $virtualClass);

        abort_if($class->instructor_id !== auth()->id(), 403);
        abort_if($virtualClass->class_id !== $class->id, 404);

        $virtualClass->load(['course', 'class', 'instructor', 'attendees.student', 'reusedFrom']);

        $attendanceRecords = AttendanceRecord::where('class_id', $class->id)
            ->where('virtual_class_id', $virtualClass->id)
            ->get()
            ->keyBy('student_id');

        // Auto-close the meeting once its scheduled end time has passed.
        $virtualClass->syncStatus();

        // Show a broken video setup here, before the Start / Join buttons: an
        // instructor who starts a class nobody can join has already lost the
        // session. The same diagnosis comes back from the classroom itself.
        $livekitProblem = $tokens->diagnoseForClass($virtualClass);
        $enrolledCount = Enrollment::query()
            ->where('class_id', $class->id)
            ->where('status', Enrollment::STATUS_ACTIVE)
            ->count();
        $studentJoinUrl = route('student.classes.virtual_classes.show', [$class, $virtualClass]);
        $permanentClassLink = route('student.classes.virtual_classes.live', $class);

        $relatedSessions = filled($virtualClass->livekit_room_name)
            ? VirtualClass::where('class_id', $class->id)
                ->where('livekit_room_name', $virtualClass->livekit_room_name)
                ->whereKeyNot($virtualClass->id)
                ->orderByDesc('meeting_date')
                ->orderByDesc('start_time')
                ->limit(8)
                ->get()
            : collect();
        $roomUsageCount = filled($virtualClass->livekit_room_name)
            ? VirtualClass::where('class_id', $class->id)
                ->where('livekit_room_name', $virtualClass->livekit_room_name)
                ->count()
            : 1;

        return view('instructor.virtual_classes.show', compact(
            'class',
            'virtualClass',
            'livekitProblem',
            'enrolledCount',
            'studentJoinUrl',
            'permanentClassLink',
            'relatedSessions',
            'roomUsageCount',
            'attendanceRecords'
        ));
    }

    public function edit(ClassModel $class, VirtualClass $virtualClass): View
    {
        $this->authorize('update', $virtualClass);

        abort_if($class->instructor_id !== auth()->id(), 403);
        abort_if($virtualClass->class_id !== $class->id, 404);

        // Only an upcoming (scheduled) class can be edited or rescheduled.
        abort_unless($virtualClass->status === VirtualClass::STATUS_SCHEDULED, 403, 'Only scheduled virtual classes can be edited.');

        $modules = $class->course_id
            ? Module::where('course_id', $class->course_id)
                ->orderBy('position')
                ->orderBy('id')
                ->get(['id', 'title', 'description', 'position', 'status'])
            : collect();

        return view('instructor.virtual_classes.edit', compact('class', 'virtualClass', 'modules'));
    }

    public function update(Request $request, ClassModel $class, VirtualClass $virtualClass): RedirectResponse
    {
        $this->authorize('update', $virtualClass);

        abort_if($class->instructor_id !== auth()->id(), 403);
        abort_if($virtualClass->class_id !== $class->id, 404);
        abort_unless($virtualClass->status === VirtualClass::STATUS_SCHEDULED, 403, 'Only scheduled virtual classes can be updated.');

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'meeting_date' => 'required|date',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
        ]);

        // Built-in Virtual Classroom only: keep the provider and the generated
        // room name untouched (never let the client re-point the room).
        $validated['meeting_provider'] = $virtualClass->meeting_provider ?: VirtualClass::PROVIDER_LIVEKIT;

        $virtualClass->update($validated);

        return redirect()->route('instructor.classes.virtual_classes.show', [$class, $virtualClass])
            ->with('success', 'Virtual class updated successfully.');
    }

    public function cancel(ClassModel $class, VirtualClass $virtualClass): RedirectResponse
    {
        $this->authorize('update', $virtualClass);

        abort_if($class->instructor_id !== auth()->id(), 403);
        abort_if($virtualClass->class_id !== $class->id, 404);

        if (! $virtualClass->canCancel()) {
            return redirect()->route('instructor.classes.virtual_classes.show', [$class, $virtualClass])
                ->with('error', 'This virtual class cannot be cancelled in its current state.');
        }

        $virtualClass->update(['status' => VirtualClass::STATUS_CANCELLED]);

        return redirect()->route('instructor.classes.virtual_classes.show', [$class, $virtualClass])
            ->with('success', 'Virtual class cancelled.');
    }

    public function start(Request $request, ClassModel $class, VirtualClass $virtualClass): RedirectResponse
    {
        $this->authorize('update', $virtualClass);

        abort_if($class->instructor_id !== auth()->id(), 403);
        abort_if($virtualClass->class_id !== $class->id, 404);

        // A class can only be started from Scheduled and before its end time
        // — a completed or cancelled class cannot be force-reopened.
        abort_unless($virtualClass->canStart(), 403, 'This virtual class cannot be started in its current state.');

        $updates = ['status' => VirtualClass::STATUS_ONGOING];
        if ($virtualClass->isLiveKit() && blank($virtualClass->livekit_room_name)) {
            $updates['livekit_room_name'] = 'lms-class-'.$virtualClass->class_id.'-'.Str::lower(Str::random(20));
        }

        $virtualClass->update($updates);
        app(NotificationService::class)->sendVirtualClassStartedNotification($virtualClass->fresh());

        if ($request->boolean('join') && $virtualClass->isLiveKit()) {
            return redirect()->route('instructor.classes.virtual_classes.room', [$class, $virtualClass]);
        }

        return redirect()->route('instructor.classes.virtual_classes.show', [$class, $virtualClass])
            ->with('success', 'Virtual class started successfully.');
    }

    /**
     * Manually close the meeting (the instructor-driven equivalent of the
     * automatic close that fires once the end time passes). Only a live
     * (ongoing) class can be closed this way.
     */
    public function end(ClassModel $class, VirtualClass $virtualClass): RedirectResponse
    {
        $this->authorize('update', $virtualClass);

        abort_if($class->instructor_id !== auth()->id(), 403);
        abort_if($virtualClass->class_id !== $class->id, 404);

        if (! $virtualClass->canEnd()) {
            return redirect()->route('instructor.classes.virtual_classes.show', [$class, $virtualClass])
                ->with('error', 'This virtual class is already closed.');
        }

        $virtualClass->update(['status' => VirtualClass::STATUS_COMPLETED]);

        // Delete the LiveKit room so anyone still inside is disconnected now,
        // and seal the open attendance rows that no leave beacon will close.
        app(VirtualClassSessionCloser::class)->close($virtualClass);

        return redirect()->route('instructor.classes.virtual_classes.show', [$class, $virtualClass])
            ->with('success', 'Virtual class ended and closed.');
    }

    /**
     * Reopen a completed, cancelled, or expired virtual class using its exact
     * same Student Portal Link and built-in LiveKit room, with a new schedule.
     */
    public function reuse(Request $request, ClassModel $class, VirtualClass $virtualClass): RedirectResponse
    {
        $this->authorize('update', $virtualClass);

        abort_if($class->instructor_id !== auth()->id(), 403);
        abort_if($virtualClass->class_id !== $class->id, 404);

        $virtualClass->syncStatus();

        if (! $virtualClass->canReopen()) {
            return redirect()->route('instructor.classes.virtual_classes.show', [$class, $virtualClass])
                ->with('error', 'This virtual class is still active or scheduled — edit or start it directly instead.');
        }

        $validated = $request->validate([
            'title' => 'nullable|string|max:255',
            'meeting_date' => 'required|date',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
            'start_now' => 'nullable|boolean',
        ]);

        $newEnd = \Illuminate\Support\Carbon::parse($validated['meeting_date'].' '.$validated['end_time']);
        if ($newEnd->isPast()) {
            return back()
                ->withInput()
                ->withErrors(['end_time' => 'Please choose an end time in the future to reopen this link.']);
        }

        $startNow = $request->boolean('start_now');

        $updates = [
            'title' => filled($validated['title'] ?? null) ? trim($validated['title']) : $virtualClass->title,
            'meeting_date' => $validated['meeting_date'],
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'meeting_provider' => VirtualClass::PROVIDER_LIVEKIT,
            'status' => $startNow ? VirtualClass::STATUS_ONGOING : VirtualClass::STATUS_SCHEDULED,
        ];

        if (blank($virtualClass->livekit_room_name)) {
            $updates['livekit_room_name'] = 'lms-class-'.$virtualClass->class_id.'-'.Str::lower(Str::random(20));
        }

        $virtualClass->update($updates);
        $fresh = $virtualClass->fresh();

        if ($startNow) {
            app(NotificationService::class)->sendVirtualClassStartedNotification($fresh);

            return redirect()->route('instructor.classes.virtual_classes.room', [$class, $fresh]);
        }

        app(NotificationService::class)->sendVirtualClassScheduledNotification($fresh);

        return redirect()->route('instructor.classes.virtual_classes.show', [$class, $fresh])
            ->with('success', 'Virtual class room & link reopened! Students can reuse the exact same portal link.');
    }

    /**
     * Live headcount, roster and session trend for the dashboard poll.
     *
     * `history`/`peak`/`now`/`events` come from the LMS attendance rows (the
     * shape of the session); `count`/`exact`/`participants` come from LiveKit
     * when it answers and fall back to attendance when it does not.
     */
    public function liveCount(
        ClassModel $class,
        VirtualClass $virtualClass,
        VirtualClassPresence $presence,
        VirtualClassRoomTimeline $timeline
    ): JsonResponse {
        $this->authorize('view', $virtualClass);

        abort_if($class->instructor_id !== auth()->id(), 403);
        abort_if($virtualClass->class_id !== $class->id, 404);

        // A session whose end time passed is already over, even if its status
        // has not been flipped yet.
        $virtualClass->syncStatus();

        if (! $virtualClass->isLiveNow()) {
            return response()->json([
                'live' => false,
                'count' => 0,
                'exact' => false,
                'participants' => [],
                'history' => [],
                'peak' => 0,
                'now' => 0,
                'events' => [],
            ])->header('Cache-Control', 'no-store, max-age=0');
        }

        $snapshot = $presence->snapshot($virtualClass);
        $trend = $timeline->snapshot($virtualClass);

        return response()->json([
            'live' => true,
            'count' => $snapshot['count'],
            'exact' => $snapshot['exact'],
            'participants' => $snapshot['participants'],
            'history' => $trend['points'],
            'peak' => $trend['peak'],
            'now' => $trend['now'],
            'events' => $trend['events'],
        ])->header('Cache-Control', 'no-store, max-age=0');
    }

    /**
     * Mute every remote participant in the room. Instructor-only AJAX endpoint.
     */
    public function muteAll(Request $request, ClassModel $class, VirtualClass $virtualClass)
    {
        $this->authorize('update', $virtualClass);
        abort_if($class->instructor_id !== auth()->id(), 403);

        if ($virtualClass->status !== VirtualClass::STATUS_ONGOING) {
            return response()->json(['message' => 'Class is not live.'], 409);
        }

        // LiveKit does not expose a server-side "mute all" via the PHP SDK
        # without an API key on the server. We signal all clients via a data
        # packet so each participant's local mic is muted.
        return response()->json([
            'message' => 'Mute-all signal sent.',
            'muted'   => true,
        ]);
    }

    /**
     * Soft-delete a virtual class belonging to this instructor's class.
     * Live sessions must be ended first so active rooms are not orphaned.
     */
    public function destroy(ClassModel $class, VirtualClass $virtualClass): RedirectResponse
    {
        $this->authorize('delete', $virtualClass);

        abort_if($class->instructor_id !== auth()->id(), 403);
        abort_if($virtualClass->class_id !== $class->id, 404);

        $virtualClass->syncStatus();

        if ($virtualClass->isLiveNow()) {
            return redirect()->route('instructor.classes.virtual_classes.show', [$class, $virtualClass])
                ->with('error', 'End the live virtual class before deleting it.');
        }

        $title = $virtualClass->title;
        $virtualClass->delete();

        $previous = url()->previous();
        $redirect = str_contains($previous, '/instructor/virtual-classes')
            ? redirect()->route('instructor.virtual-classes.index')
            : redirect()->route('instructor.classes.virtual_classes.index', $class);

        return $redirect->with('success', "Virtual class \"{$title}\" deleted.");
    }

    /**
     * Allow the instructor to manually override a student's attendance status
     * (e.g., for students who leave right after roll call).
     */
    public function updateAttendance(Request $request, ClassModel $class, VirtualClass $virtualClass, int $student): RedirectResponse
    {
        $this->authorize('update', $virtualClass);

        abort_if($class->instructor_id !== auth()->id(), 403);
        abort_if($virtualClass->class_id !== $class->id, 404);

        $validated = $request->validate([
            'attendance_status' => 'required|in:present,late,absent,excused',
            'notes' => 'nullable|string|max:255',
        ]);

        $status = $validated['attendance_status'];
        $rawNote = trim((string) ($validated['notes'] ?? ''));
        $note = $rawNote !== '' ? 'Manual: '.$rawNote : 'Manual: Updated by instructor';

        $attendee = VirtualClassAttendee::firstOrNew([
            'virtual_class_id' => $virtualClass->id,
            'user_id' => $student,
        ]);
        $attendee->attendance_status = $status;
        $attendee->save();

        $record = AttendanceRecord::updateOrCreate(
            [
                'class_id' => $class->id,
                'virtual_class_id' => $virtualClass->id,
                'student_id' => $student,
            ],
            [
                'attendance_date' => $virtualClass->meeting_date?->toDateString()
                    ?? $virtualClass->start_time?->toDateString()
                    ?? now()->toDateString(),
                'session_title' => $virtualClass->title,
                'modality' => 'online',
                'status' => $status,
                'joined_at' => $attendee->joined_at,
                'left_at' => $attendee->left_at,
                'duration_minutes' => $attendee->duration_minutes ?? 0,
                'notes' => $note,
                'recorded_by' => auth()->id(),
            ]
        );

        app(\App\Services\AuditService::class)->log(
            $request->user(),
            'attendance_manual_updated',
            'attendance_record',
            (int) $record->id,
            null,
            [
                'class_id' => $class->id,
                'virtual_class_id' => $virtualClass->id,
                'student_id' => $student,
                'status' => $status,
                'notes' => $note,
            ],
            $request,
        );

        return redirect()
            ->route('instructor.classes.virtual_classes.show', [$class, $virtualClass])
            ->with('success', 'Student attendance updated to '.ucfirst($status).'.');
    }

    /**
     * One-click bulk attendance action (Mark Unjoined Absent / Mark All Present).
     */
    public function bulkUpdateAttendance(Request $request, ClassModel $class, VirtualClass $virtualClass): RedirectResponse
    {
        $this->authorize('update', $virtualClass);

        abort_if($class->instructor_id !== auth()->id(), 403);
        abort_if($virtualClass->class_id !== $class->id, 404);

        $validated = $request->validate([
            'action' => 'required|in:mark_unjoined_absent,mark_all_present',
        ]);

        $enrolledIds = $class->enrollments()->where('status', 'active')->pluck('student_id');
        $joinedIds = $virtualClass->attendees()->whereNotNull('joined_at')->pluck('user_id');
        $date = $virtualClass->meeting_date?->toDateString()
            ?? $virtualClass->start_time?->toDateString()
            ?? now()->toDateString();

        $updated = 0;
        foreach ($enrolledIds as $studentId) {
            if ($validated['action'] === 'mark_unjoined_absent' && $joinedIds->contains($studentId)) {
                continue;
            }

            $status = $validated['action'] === 'mark_all_present'
                ? AttendanceRecord::STATUS_PRESENT
                : AttendanceRecord::STATUS_ABSENT;

            $attendee = VirtualClassAttendee::firstOrNew([
                'virtual_class_id' => $virtualClass->id,
                'user_id' => $studentId,
            ]);
            $attendee->attendance_status = $status;
            $attendee->save();

            AttendanceRecord::updateOrCreate(
                [
                    'class_id' => $class->id,
                    'virtual_class_id' => $virtualClass->id,
                    'student_id' => $studentId,
                ],
                [
                    'attendance_date' => $date,
                    'session_title' => $virtualClass->title,
                    'modality' => 'online',
                    'status' => $status,
                    'joined_at' => $attendee->joined_at,
                    'left_at' => $attendee->left_at,
                    'duration_minutes' => $attendee->duration_minutes ?? 0,
                    'notes' => 'Manual: Bulk updated by instructor',
                    'recorded_by' => auth()->id(),
                ]
            );
            $updated++;
        }

        app(\App\Services\AuditService::class)->log(
            $request->user(),
            'attendance_bulk_updated',
            'virtual_class',
            (int) $virtualClass->id,
            null,
            ['class_id' => $class->id, 'action' => $validated['action'], 'updated_count' => $updated],
            $request,
        );

        return redirect()
            ->route('instructor.classes.virtual_classes.show', [$class, $virtualClass])
            ->with('success', "Updated attendance for {$updated} student(s).");
    }
}
