<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\ClassModel;
use App\Models\LearningSession;
use App\Models\VirtualClass;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Single writer for the learning_sessions ledger.
 *
 * Sessions are never inferred at report time. Both attendance entry and
 * virtual-class lifecycle changes materialise one row here, keyed by
 * dedupe_key so a class/day or a virtual class can only ever be counted once.
 */
class LearningSessionService
{
    public function syncVirtualClass(VirtualClass $virtualClass): LearningSession
    {
        $status = $this->statusFor($virtualClass);
        $classId = $virtualClass->class_id;
        $periodId = $virtualClass->class()->value('academic_period_id');
        $dedupeKey = 'virtual_class:'.$virtualClass->id;

        // Match by either virtual_class_id OR dedupe_key so rows backfilled
        // without virtual_class_id are updated in place instead of colliding
        // with the unique dedupe_key constraint.
        $session = LearningSession::withTrashed()
            ->where('virtual_class_id', $virtualClass->id)
            ->orWhere('dedupe_key', $dedupeKey)
            ->first() ?? new LearningSession();

        $session->fill([
            'virtual_class_id' => $virtualClass->id,
            'class_id' => $classId,
            'academic_period_id' => $periodId,
            'title' => $virtualClass->title,
            'session_date' => $virtualClass->meeting_date?->toDateString() ?? now()->toDateString(),
            'start_time' => $virtualClass->start_time,
            'end_time' => $virtualClass->end_time,
            'modality' => LearningSession::MODALITY_ONLINE,
            'status' => $status,
            'source' => LearningSession::SOURCE_VIRTUAL_CLASS,
            'dedupe_key' => $dedupeKey,
            'created_by' => $virtualClass->created_by ?? $virtualClass->instructor_id,
        ]);

        if ($session->trashed()) {
            $session->restore();
        }

        $session->save();

        // Attendance taken inside this virtual class belongs to the same
        // session; this also backfills rows created before the ledger existed.
        AttendanceRecord::where('virtual_class_id', $virtualClass->id)
            ->update([
                'learning_session_id' => $session->id,
                'modality' => LearningSession::MODALITY_ONLINE,
            ]);

        return $session;
    }

    public function cancelForVirtualClass(VirtualClass $virtualClass): void
    {
        LearningSession::where('virtual_class_id', $virtualClass->id)
            ->update(['status' => LearningSession::STATUS_CANCELLED]);
    }

    /**
     * Record (or update) a class-day attendance set.
     *
     * @param  array<int, array{student_id:int, status:string, notes?:?string}>  $records
     */
    public function recordAttendance(
        ClassModel $class,
        string $date,
        ?int $weekNumber,
        ?string $sessionTitle,
        string $modality,
        array $records,
        ?int $userId = null,
        ?int $virtualClassId = null,
    ): LearningSession {
        $modality = $this->normaliseModality($modality);

        return DB::transaction(function () use ($class, $date, $weekNumber, $sessionTitle, $modality, $records, $userId, $virtualClassId) {
            $session = $this->resolveSession($class, $date, $weekNumber, $sessionTitle, $modality, $virtualClassId, $userId);

            foreach ($records as $record) {
                // `attendance_date` is a date cast, so a raw equality against the
                // string "Y-m-d" does not match the stored datetime value.
                // Find by day, then update, preserving the existing unique key.
                $attendance = AttendanceRecord::query()
                    ->where('class_id', $class->id)
                    ->whereDate('attendance_date', $date)
                    ->where('student_id', $record['student_id'])
                    ->first();

                $attributes = [
                    'virtual_class_id' => $session->virtual_class_id,
                    'learning_session_id' => $session->id,
                    'modality' => $session->modality,
                    'week_number' => $weekNumber,
                    'session_title' => $sessionTitle,
                    'status' => $record['status'],
                    'notes' => $record['notes'] ?? null,
                    'recorded_by' => $userId,
                ];

                if ($attendance) {
                    $attendance->update($attributes);
                } else {
                    AttendanceRecord::create(array_merge($attributes, [
                        'class_id' => $class->id,
                        'attendance_date' => $date,
                        'student_id' => $record['student_id'],
                    ]));
                }
            }

            return $session;
        });
    }

    public function attachRecord(AttendanceRecord $record, ?string $modality = null, ?int $virtualClassId = null): void
    {
        $session = $this->resolveSession(
            $record->class,
            $record->attendance_date->toDateString(),
            $record->week_number,
            $record->session_title,
            $this->normaliseModality($modality ?? $record->modality ?? LearningSession::MODALITY_F2F),
            $virtualClassId ?? $record->virtual_class_id,
            $record->recorded_by,
        );

        $record->forceFill([
            'learning_session_id' => $session->id,
            'virtual_class_id' => $session->virtual_class_id,
            'modality' => $session->modality,
        ])->save();
    }

    public function pruneIfEmpty(LearningSession $session): void
    {
        if ($session->source !== LearningSession::SOURCE_ATTENDANCE) {
            return;
        }

        if ($session->attendanceRecords()->exists()) {
            return;
        }

        $session->delete();
    }

    private function resolveSession(
        ClassModel $class,
        string $date,
        ?int $weekNumber,
        ?string $sessionTitle,
        string $modality,
        ?int $virtualClassId,
        ?int $userId,
    ): LearningSession {
        if ($virtualClassId) {
            $virtualClass = VirtualClass::query()
                ->whereKey($virtualClassId)
                ->where('class_id', $class->id)
                ->first();

            if (! $virtualClass) {
                throw ValidationException::withMessages([
                    'virtual_class_id' => 'The selected virtual class does not belong to this class.',
                ]);
            }

            return $this->syncVirtualClass($virtualClass);
        }

        // An online attendance session should join the class's online meeting
        // for that day instead of creating a second online session.
        if ($modality === LearningSession::MODALITY_ONLINE) {
            $virtualClass = VirtualClass::query()
                ->where('class_id', $class->id)
                ->whereDate('meeting_date', $date)
                ->where('status', '!=', VirtualClass::STATUS_CANCELLED)
                ->orderByDesc('id')
                ->first();

            if ($virtualClass) {
                return $this->syncVirtualClass($virtualClass);
            }
        }

        $session = LearningSession::withTrashed()->firstOrNew([
            'dedupe_key' => 'attendance:'.$class->id.':'.$date,
        ]);

        $session->fill([
            'class_id' => $class->id,
            'academic_period_id' => $class->academic_period_id,
            'title' => $sessionTitle,
            'session_date' => $date,
            'start_time' => null,
            'end_time' => null,
            'modality' => $modality,
            'status' => LearningSession::STATUS_COMPLETED,
            'source' => LearningSession::SOURCE_ATTENDANCE,
            'created_by' => $session->created_by ?? $userId,
        ]);

        if ($session->trashed()) {
            $session->restore();
        }

        $session->save();

        return $session;
    }

    private function statusFor(VirtualClass $virtualClass): string
    {
        if ($virtualClass->status === VirtualClass::STATUS_CANCELLED) {
            return LearningSession::STATUS_CANCELLED;
        }

        if ($virtualClass->status === VirtualClass::STATUS_COMPLETED || $virtualClass->hasEnded()) {
            return LearningSession::STATUS_COMPLETED;
        }

        return LearningSession::STATUS_SCHEDULED;
    }

    private function normaliseModality(string $modality): string
    {
        return in_array($modality, LearningSession::MODALITIES, true)
            ? $modality
            : LearningSession::MODALITY_F2F;
    }
}
