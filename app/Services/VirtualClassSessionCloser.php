<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\Enrollment;
use App\Models\VirtualClass;
use App\Models\VirtualClassAttendee;

/**
 * Closes out a finished virtual class.
 *
 * Ending a session has two side effects that must travel together:
 *
 *   1. Everyone still inside the room has to be disconnected. When the
 *      instructor ends the class from the dashboard nobody is in the room to
 *      broadcast the client-side "end meeting" packet, so the only reliable
 *      signal is RoomService.DeleteRoom on the server.
 *   2. Attendance rows that are still open (joined, never left) must be
 *      closed. A forced disconnect never fires the browser's leave beacon, so
 *      without this the durations stay wrong and the student keeps counting as
 *      "in room" forever.
 *
 * Both steps are best-effort: a LiveKit outage must never block closing the
 * class, because the class status alone already stops new tokens from being
 * issued.
 */
class VirtualClassSessionCloser
{
    public function __construct(private readonly LiveKitTokenService $tokens)
    {
    }

    public function close(VirtualClass $virtualClass): void
    {
        $this->disconnectRoom($virtualClass);
        $this->closeOpenAttendance($virtualClass);
        $this->syncToAttendanceRecords($virtualClass);
    }

    /**
     * Delete the LiveKit room so every participant is dropped immediately.
     *
     * @return bool True when LiveKit confirmed the room is gone.
     */
    public function disconnectRoom(VirtualClass $virtualClass): bool
    {
        $roomName = (string) $virtualClass->livekit_room_name;

        if (! $virtualClass->isLiveKit() || $roomName === '') {
            return false;
        }

        return $this->tokens->deleteRoom($roomName);
    }

    /**
     * Mark every attendance row that is still open as left right now.
     *
     * @return int Number of attendance rows closed.
     */
    public function closeOpenAttendance(VirtualClass $virtualClass): int
    {
        $closed = 0;

        $virtualClass->attendees()
            ->whereNotNull('joined_at')
            ->whereNull('left_at')
            ->get()
            ->each(function (VirtualClassAttendee $attendee) use (&$closed) {
                $attendee->duration_minutes = (int) $attendee->duration_minutes
                    + max(0, (int) $attendee->joined_at->diffInMinutes(now()));
                $attendee->left_at = now();
                $attendee->save();

                $closed++;
            });

        return $closed;
    }

    /**
     * Mirror LiveKit session attendance into `attendance_records` (per section
     * & per session date) so the Hybrid Gradebook Matrix automatically picks up
     * Online Class attendance even when the same permanent link is reused.
     *
     * @return int Number of student attendance records synced.
     */
    public function syncToAttendanceRecords(VirtualClass $virtualClass): int
    {
        if (! $virtualClass->class_id) {
            return 0;
        }

        $attendees = $virtualClass->attendees()
            ->get()
            ->keyBy('user_id');

        $enrolledStudentIds = Enrollment::where('class_id', $virtualClass->class_id)
            ->where('status', 'active')
            ->pluck('student_id')
            ->merge($attendees->keys())
            ->unique()
            ->filter()
            ->values();

        if ($enrolledStudentIds->isEmpty()) {
            return 0;
        }

        $attendanceDate = $virtualClass->meeting_date?->toDateString()
            ?? $virtualClass->start_time?->toDateString()
            ?? now()->toDateString();
        $synced = 0;

        foreach ($enrolledStudentIds as $studentId) {
            /** @var VirtualClassAttendee|null $attendee */
            $attendee = $attendees->get($studentId);
            $status = $attendee?->attendance_status ?: AttendanceRecord::STATUS_ABSENT;

            if (! in_array($status, [
                AttendanceRecord::STATUS_PRESENT,
                AttendanceRecord::STATUS_LATE,
                AttendanceRecord::STATUS_ABSENT,
                AttendanceRecord::STATUS_EXCUSED,
            ], true)) {
                $status = AttendanceRecord::STATUS_PRESENT;
            }

            $existing = AttendanceRecord::where('class_id', $virtualClass->class_id)
                ->where('virtual_class_id', $virtualClass->id)
                ->where('student_id', $studentId)
                ->first();

            $isManualOverride = $existing && str_starts_with((string) $existing->notes, 'Manual:');

            AttendanceRecord::updateOrCreate(
                [
                    'class_id' => $virtualClass->class_id,
                    'virtual_class_id' => $virtualClass->id,
                    'student_id' => $studentId,
                ],
                [
                    'attendance_date' => $attendanceDate,
                    'session_title' => $virtualClass->title,
                    'modality' => 'online',
                    'status' => $isManualOverride ? $existing->status : $status,
                    'joined_at' => $attendee?->joined_at ?? $existing?->joined_at,
                    'left_at' => $attendee?->left_at ?? $existing?->left_at,
                    'duration_minutes' => $attendee?->duration_minutes ?? $existing?->duration_minutes ?? 0,
                    'notes' => $isManualOverride ? $existing->notes : 'Auto-synced from Virtual Classroom (LiveKit)',
                    'recorded_by' => $isManualOverride ? $existing->recorded_by : $virtualClass->instructor_id,
                ]
            );

            $synced++;
        }

        return $synced;
    }
}
