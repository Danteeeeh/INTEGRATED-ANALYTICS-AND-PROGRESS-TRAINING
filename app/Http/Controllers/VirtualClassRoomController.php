<?php

namespace App\Http\Controllers;

use App\Exceptions\LiveKitTokenRejectedException;
use App\Models\AttendanceRecord;
use App\Models\ClassModel;
use App\Models\Enrollment;
use App\Models\User;
use App\Models\VirtualClass;
use App\Models\VirtualClassAttendee;
use App\Services\LiveKitTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

class VirtualClassRoomController extends Controller
{
    public function instructorRoom(ClassModel $class, VirtualClass $virtualClass, LiveKitTokenService $tokens): View
    {
        $user = request()->user();
        $this->assertInstructorAccess($user, $class, $virtualClass);
        $this->assertLiveKitRoomOpen($virtualClass);

        return $this->roomView(
            $class,
            $virtualClass,
            $tokens->diagnoseForClass($virtualClass),
            'layouts.instructor',
            'instructor.classes.virtual_classes.token',
            'instructor.classes.virtual_classes.leave',
            'instructor.classes.virtual_classes.show'
        );
    }

    public function studentRoom(ClassModel $class, VirtualClass $virtualClass, LiveKitTokenService $tokens): View
    {
        $user = request()->user();
        $this->assertStudentAccess($user, $class, $virtualClass);
        $this->assertLiveKitRoomOpen($virtualClass);

        return $this->roomView(
            $class,
            $virtualClass,
            $tokens->diagnoseForClass($virtualClass),
            'layouts.student',
            'student.classes.virtual_classes.token',
            'student.classes.virtual_classes.leave',
            'student.classes.virtual_classes.show'
        );
    }

    public function instructorToken(
        Request $request,
        ClassModel $class,
        VirtualClass $virtualClass,
        LiveKitTokenService $tokens
    ): JsonResponse {
        $this->assertInstructorAccess($request->user(), $class, $virtualClass);
        return $this->issueToken($request, $request->user(), $virtualClass, $tokens);
    }

    public function studentToken(
        Request $request,
        ClassModel $class,
        VirtualClass $virtualClass,
        LiveKitTokenService $tokens
    ): JsonResponse {
        $this->assertStudentAccess($request->user(), $class, $virtualClass);
        return $this->issueToken($request, $request->user(), $virtualClass, $tokens);
    }

    public function instructorLeave(Request $request, ClassModel $class, VirtualClass $virtualClass): RedirectResponse
    {
        $this->assertInstructorAccess($request->user(), $class, $virtualClass, false);
        $this->markAttendeeLeft($request->user(), $virtualClass);

        return redirect()->route('instructor.classes.virtual_classes.show', [$class, $virtualClass]);
    }

    public function studentLeave(Request $request, ClassModel $class, VirtualClass $virtualClass): RedirectResponse
    {
        $this->assertStudentAccess($request->user(), $class, $virtualClass, false);
        $this->markAttendeeLeft($request->user(), $virtualClass);

        return redirect()->route('student.classes.virtual_classes.show', [$class, $virtualClass]);
    }

    /**
     * @param  ?string  $livekitProblem  LiveKit setup problem, if any. The token
     *                                   endpoint already answers 503 with this
     *                                   text, but that only shows after someone
     *                                   clicks Join — the room page says it up
     *                                   front, before the button is pressed.
     */
    private function roomView(
        ClassModel $class,
        VirtualClass $virtualClass,
        ?string $livekitProblem,
        string $layout,
        string $tokenRoute,
        string $leaveRoute,
        string $backRoute
    ): View {
        $user = request()->user();

        return view('virtual_classes.room', [
            'class' => $class,
            'virtualClass' => $virtualClass,
            'layout' => $layout,
            'livekitProblem' => $livekitProblem,
            'tokenUrl' => route($tokenRoute, [$class, $virtualClass]),
            'leaveUrl' => route($leaveRoute, [$class, $virtualClass]),
            'endUrl'   => route('instructor.classes.virtual_classes.end', [$class, $virtualClass]),
            'muteAllUrl' => route('instructor.classes.virtual_classes.mute-all', [$class, $virtualClass]),
            'backUrl' => route($backRoute, [$class, $virtualClass]),
            'displayName' => $user->full_name ?: $user->name,
            'isInstructor' => $user->isInstructor(),
        ]);
    }

    /**
     * Issue a short-lived LiveKit JWT. Rate limiting lives on the two token
     * routes (`throttle:20,1` on instructor + student POST /token) — that
     * middleware is sufficient, so this method does not add a second in-app
     * quota check. (Only two token endpoints exist; there is no admin/AA
     * token route.)
     */
    private function issueToken(Request $request, User $user, VirtualClass $virtualClass, LiveKitTokenService $tokens): JsonResponse
    {
        $this->assertLiveKitRoomOpen($virtualClass);

        // Some PaaS reverse proxies (including HostForge) intercept upstream HTTP 503
        // responses and replace our JSON diagnostic body with a generic HTML
        // "Deployment in progress" page. When the browser room client identifies
        // itself via X-LiveKit-Client: web, return HTTP 422 for config/token errors
        // so the real JSON diagnostic always reaches the user intact.
        $errorStatus = $request->header('X-LiveKit-Client') === 'web' ? 422 : 503;

        $serverUrl = $tokens->serverUrl();
        $diagnostic = $tokens->diagnose();
        if ($diagnostic !== null) {
            return response()->json(['message' => $diagnostic], $errorStatus);
        }

        try {
            $token = $tokens->createVerifiedJoinToken($user, $virtualClass);
        } catch (LiveKitTokenRejectedException $exception) {
            report($exception);
            return response()->json(['message' => $exception->getMessage()], $errorStatus);
        } catch (RuntimeException $exception) {
            report($exception);
            return response()->json(['message' => 'The virtual classroom is not configured yet.'], $errorStatus);
        }

        if ($user->isStudent()) {
            $this->markAttendeeJoined($user, $virtualClass);
        }

        return response()->json([
            'url' => $serverUrl,
            'token' => $token,
            'identity' => 'user-'.$user->getKey(),
            'name' => $user->full_name ?: $user->name,
        ]);
    }

    private function assertInstructorAccess(
        User $user,
        ClassModel $class,
        VirtualClass $virtualClass,
        bool $requireLive = true
    ): void {
        abort_unless($user->isInstructor(), 403);
        abort_unless((int) $class->instructor_id === (int) $user->id, 403);
        abort_unless((int) $virtualClass->class_id === (int) $class->id, 404);
        abort_unless((int) $virtualClass->instructor_id === (int) $user->id, 403);
        abort_unless($virtualClass->meeting_provider === VirtualClass::PROVIDER_LIVEKIT, 404);

        if ($requireLive) {
            $this->assertLiveKitRoomOpen($virtualClass);
        }
    }

    private function assertStudentAccess(
        User $user,
        ClassModel $class,
        VirtualClass $virtualClass,
        bool $requireLive = true
    ): void {
        abort_unless($user->isStudent(), 403);
        abort_unless((int) $virtualClass->class_id === (int) $class->id, 404);
        abort_unless(
            Enrollment::query()
                ->where('student_id', $user->id)
                ->where('class_id', $class->id)
                ->where('status', Enrollment::STATUS_ACTIVE)
                ->exists(),
            403
        );
        abort_unless($virtualClass->meeting_provider === VirtualClass::PROVIDER_LIVEKIT, 404);

        if ($requireLive) {
            $this->assertLiveKitRoomOpen($virtualClass);
        }
    }

    private function assertLiveKitRoomOpen(VirtualClass $virtualClass): void
    {
        $virtualClass->syncStatus();

        // Auto-heal older LiveKit classes that were created without a persisted
        // room name so they never fail with a 503 on token request.
        if (
            $virtualClass->meeting_provider === VirtualClass::PROVIDER_LIVEKIT
            && blank($virtualClass->livekit_room_name)
        ) {
            $virtualClass->forceFill([
                'livekit_room_name' => 'lms-class-'.$virtualClass->class_id.'-'.Str::lower(Str::random(20)),
            ])->save();
        }

        abort_unless($virtualClass->livekit_room_name, 503, 'This class does not have a LiveKit room configured.');
        abort_unless($virtualClass->status === VirtualClass::STATUS_ONGOING, 403, 'The instructor has not started this class or the class has ended.');
        abort_if($virtualClass->hasEnded(), 403, 'This virtual class has ended.');
    }

    private function markAttendeeJoined(User $user, VirtualClass $virtualClass): void
    {
        $attendee = VirtualClassAttendee::firstOrNew([
            'virtual_class_id' => $virtualClass->id,
            'user_id' => $user->id,
        ]);

        if (! $attendee->exists || ! $attendee->joined_at || $attendee->left_at) {
            $attendee->joined_at = now();
            $attendee->left_at = null;
        }

        $attendee->attendance_status = VirtualClassAttendee::STATUS_PRESENT;
        $attendee->save();

        // Record immediately in attendance_records so the instructor & Hybrid Matrix
        // see the student as present the moment they join (without overwriting manual edits).
        if ($virtualClass->class_id) {
            $record = AttendanceRecord::firstOrNew([
                'class_id' => $virtualClass->class_id,
                'virtual_class_id' => $virtualClass->id,
                'student_id' => $user->id,
            ]);

            $isManualOverride = $record->exists && str_starts_with((string) $record->notes, 'Manual:');
            $record->attendance_date = $virtualClass->meeting_date?->toDateString()
                ?? $virtualClass->start_time?->toDateString()
                ?? now()->toDateString();
            $record->session_title = $virtualClass->title;
            $record->modality = 'online';
            $record->joined_at = $attendee->joined_at;
            $record->left_at = null;
            if (! $isManualOverride) {
                $record->status = AttendanceRecord::STATUS_PRESENT;
                $record->notes = 'Auto-recorded on LiveKit join';
            }
            $record->recorded_by = $virtualClass->instructor_id;
            $record->save();
        }
    }

    private function markAttendeeLeft(User $user, VirtualClass $virtualClass): void
    {
        if (! $user->isStudent()) {
            return;
        }

        $attendee = VirtualClassAttendee::query()
            ->where('virtual_class_id', $virtualClass->id)
            ->where('user_id', $user->id)
            ->first();

        if (! $attendee || ! $attendee->joined_at || $attendee->left_at) {
            return;
        }

        $elapsed = max(0, (int) $attendee->joined_at->diffInMinutes(now()));
        $attendee->duration_minutes = (int) $attendee->duration_minutes + $elapsed;
        $attendee->left_at = now();
        $attendee->save();

        if ($virtualClass->class_id) {
            AttendanceRecord::where('class_id', $virtualClass->class_id)
                ->where('virtual_class_id', $virtualClass->id)
                ->where('student_id', $user->id)
                ->update([
                    'left_at' => $attendee->left_at,
                    'duration_minutes' => $attendee->duration_minutes,
                ]);
        }
    }
}
