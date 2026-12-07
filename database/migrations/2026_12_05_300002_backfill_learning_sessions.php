<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Historical backfill.
     *
     * Before this feature the LMS had two disconnected session records:
     *   - virtual_classes (always online)
     *   - attendance_records (one row per student per class/day)
     *
     * This migration materialises one learning_sessions row per virtual class
     * and one per class/day that has attendance without a virtual class, then
     * points the attendance rows at it. It is idempotent: re-running only fills
     * rows that are still unlinked.
     */
    public function up(): void
    {
        $periodByClass = DB::table('classes')->pluck('academic_period_id', 'id');

        DB::table('virtual_classes')
            ->chunkById(200, function ($virtualClasses) use ($periodByClass) {
                foreach ($virtualClasses as $virtualClass) {
                    $status = $this->virtualClassStatus($virtualClass);
                    $key = 'virtual_class:'.$virtualClass->id;

                    $values = [
                        'virtual_class_id' => $virtualClass->id,
                        'class_id' => $virtualClass->class_id,
                        'academic_period_id' => $periodByClass[$virtualClass->class_id] ?? null,
                        'title' => $virtualClass->title,
                        'session_date' => $virtualClass->meeting_date,
                        'start_time' => $virtualClass->start_time,
                        'end_time' => $virtualClass->end_time,
                        'modality' => 'online',
                        'status' => $status,
                        'source' => 'virtual_class',
                        'dedupe_key' => $key,
                        'created_by' => $virtualClass->created_by ?? $virtualClass->instructor_id,
                        'created_at' => $virtualClass->created_at ?? now(),
                        'updated_at' => now(),
                        'deleted_at' => $virtualClass->deleted_at,
                    ];

                    $existingId = DB::table('learning_sessions')->where('dedupe_key', $key)->value('id');

                    if ($existingId) {
                        DB::table('learning_sessions')->where('id', $existingId)->update($values);
                        $sessionId = $existingId;
                    } else {
                        $sessionId = DB::table('learning_sessions')->insertGetId($values);
                    }

                    DB::table('attendance_records')
                        ->where('virtual_class_id', $virtualClass->id)
                        ->update([
                            'learning_session_id' => $sessionId,
                            'modality' => 'online',
                            'updated_at' => now(),
                        ]);
                }
            });

        // Attendance sessions: one per class/day. This mirrors the existing
        // unique index (class_id, attendance_date, student_id) so a class
        // cannot end up counted twice for the same day.
        $groups = DB::table('attendance_records')
            ->whereNull('learning_session_id')
            ->select('class_id', 'attendance_date')
            ->distinct()
            ->orderBy('class_id')
            ->orderBy('attendance_date')
            ->get();

        foreach ($groups as $group) {
            $sessionDate = Carbon::parse($group->attendance_date)->toDateString();

            // Unlinked attendance rows are face-to-face history. Do not fold
            // them into a same-day virtual class: both meetings genuinely
            // happened, and each modality must keep its own session.
            $key = 'attendance:'.$group->class_id.':'.$sessionDate;

            $session = DB::table('learning_sessions')
                ->where('dedupe_key', $key)
                ->whereNull('deleted_at')
                ->first();

            if (! $session) {
                $firstRecord = DB::table('attendance_records')
                    ->where('class_id', $group->class_id)
                    ->whereDate('attendance_date', $sessionDate)
                    ->whereNull('learning_session_id')
                    ->orderBy('id')
                    ->first();

                $sessionId = DB::table('learning_sessions')->insertGetId([
                    'class_id' => $group->class_id,
                    'academic_period_id' => $periodByClass[$group->class_id] ?? null,
                    'title' => $firstRecord?->session_title,
                    'session_date' => $sessionDate,
                    'modality' => $firstRecord?->modality === 'online' ? 'online' : 'f2f',
                    'status' => 'completed',
                    'source' => 'attendance',
                    'dedupe_key' => $key,
                    'created_by' => $firstRecord?->recorded_by,
                    'created_at' => $firstRecord?->created_at ?? now(),
                    'updated_at' => now(),
                ]);

                $modality = $firstRecord?->modality === 'online' ? 'online' : 'f2f';
            } else {
                $sessionId = $session->id;
                $modality = $session->modality;
            }

            DB::table('attendance_records')
                ->where('class_id', $group->class_id)
                ->whereDate('attendance_date', $sessionDate)
                ->whereNull('learning_session_id')
                ->update([
                    'learning_session_id' => $sessionId,
                    'modality' => $modality,
                    'updated_at' => now(),
                ]);
        }
    }

    private function virtualClassStatus(object $virtualClass): string
    {
        if ($virtualClass->status === 'cancelled') {
            return 'cancelled';
        }

        if ($virtualClass->status === 'completed') {
            return 'completed';
        }

        if (! $virtualClass->meeting_date || ! $virtualClass->start_time || ! $virtualClass->end_time) {
            return 'scheduled';
        }

        $start = Carbon::parse($virtualClass->meeting_date.' '.$virtualClass->start_time);
        $end = Carbon::parse($virtualClass->meeting_date.' '.$virtualClass->end_time);

        if ($end->lessThan($start)) {
            $end->addDay();
        }

        return $end->isPast() ? 'completed' : 'scheduled';
    }

    /**
     * The ledger is derived data; dropping it is safe because the source
     * virtual_classes and attendance_records are never modified or deleted.
     */
    public function down(): void
    {
        // Derived data only. The create migration's down() drops the ledger
        // and the attendance foreign key; source attendance and virtual
        // classes are never deleted here.
    }
};
