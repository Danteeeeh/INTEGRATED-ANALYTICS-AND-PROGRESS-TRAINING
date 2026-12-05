<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ClassModel;
use App\Models\Enrollment;
use App\Models\GradeSheet;
use App\Models\GradeSheetEvent;
use App\Models\StudentGradeRecord;
use App\Models\StudentGradeRevision;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Teacher → AA grade workflow.
 *
 * Teachers compute and submit. Only AA can start academic review, approve,
 * return, publish, lock, or authorize a post-publication adjustment.
 */
class GradeWorkflowService
{
    public function __construct(
        private GradingSchemeService $schemes,
        private GradeComputationService $computation,
    ) {
    }

    public function ensureSheet(ClassModel $class, User $actor): GradeSheet
    {
        $periodId = $class->academic_period_id ?? $class->course?->academic_period_id;

        if (! $periodId) {
            throw ValidationException::withMessages([
                'academic_period_id' => 'Assign the class to an academic period before grading.',
            ]);
        }

        $scheme = $this->schemes->activeFor($class, $periodId);

        if (! $scheme) {
            throw ValidationException::withMessages([
                'grading_scheme' => 'Configure the WW/PT/QA weights before computing grades.',
            ]);
        }

        $sheet = GradeSheet::firstOrCreate(
            [
                'class_id' => $class->id,
                'academic_period_id' => $periodId,
            ],
            [
                'grading_scheme_id' => $scheme->id,
                'instructor_id' => $class->instructor_id,
                'status' => GradeSheet::STATUS_DRAFT,
            ]
        );

        if ($sheet->teacherCanEdit() && $sheet->grading_scheme_id !== $scheme->id) {
            $sheet->update(['grading_scheme_id' => $scheme->id]);
        }

        return $sheet->fresh(['scheme.scale', 'class.course', 'academicPeriod']);
    }

    /**
     * Compute the current snapshot. This never publishes anything.
     */
    public function compute(GradeSheet $sheet, User $actor): GradeSheet
    {
        $sheet = $sheet->fresh(['scheme.scale', 'class']);

        if (! $sheet->teacherCanEdit()) {
            throw ValidationException::withMessages([
                'status' => 'This grade sheet is already under review or published and can no longer be recomputed.',
            ]);
        }

        $scheme = $sheet->scheme ?: $this->schemes->activeFor($sheet->class);

        if (! $scheme) {
            throw ValidationException::withMessages([
                'grading_scheme' => 'No active grading scheme for this class.',
            ]);
        }

        $results = $this->computation->forClass($sheet->class, $scheme);

        return DB::transaction(function () use ($sheet, $scheme, $results, $actor) {
            $keptIds = [];

            foreach ($results as $studentId => $result) {
                $record = StudentGradeRecord::firstOrNew([
                    'grade_sheet_id' => $sheet->id,
                    'student_id' => $studentId,
                ]);

                $previous = $record->exists ? $this->snapshot($record) : null;
                $newSnapshot = $this->snapshotResult($result);
                $changed = $previous !== null && $this->withoutRevision($previous) !== $this->withoutRevision($newSnapshot);
                $revision = $record->exists ? $record->revision + ($changed ? 1 : 0) : 1;

                $record->fill([
                    'class_id' => $sheet->class_id,
                    'academic_period_id' => $sheet->academic_period_id,
                    'ww_percent' => $result['ww_percent'],
                    'pt_percent' => $result['pt_percent'],
                    'qa_percent' => $result['qa_percent'],
                    'initial_grade' => $result['initial_grade'],
                    'final_grade' => $result['final_grade'],
                    'letter_grade' => $result['letter_grade'],
                    'remarks' => $result['remarks'],
                    'status' => StudentGradeRecord::STATUS_COMPUTED,
                    'is_official' => false,
                    'computed_at' => now(),
                    'revision' => $revision,
                    'calculation_payload' => $result,
                ]);
                $record->save();

                if ($previous === null) {
                    StudentGradeRevision::create([
                        'student_grade_record_id' => $record->id,
                        'revision' => 1,
                        'previous_values' => null,
                        'new_values' => $this->snapshot($record),
                        'changed_by' => $actor->id,
                        'reason' => 'Initial computation',
                        'created_at' => now(),
                    ]);
                } elseif ($changed) {
                    StudentGradeRevision::create([
                        'student_grade_record_id' => $record->id,
                        'revision' => $revision,
                        'previous_values' => $previous,
                        'new_values' => $this->snapshot($record),
                        'changed_by' => $actor->id,
                        'reason' => 'Grade recomputed',
                        'created_at' => now(),
                    ]);
                }

                $keptIds[] = $record->id;
            }

            StudentGradeRecord::query()
                ->where('grade_sheet_id', $sheet->id)
                ->whereNotIn('id', $keptIds)
                ->where('is_official', false)
                ->delete();

            $records = StudentGradeRecord::where('grade_sheet_id', $sheet->id)->get();
            $graded = $records->whereNotIn('remarks', ['incomplete'])->count();
            $average = $records->whereNotNull('final_grade')->avg('final_grade');

            $from = $sheet->status;
            $sheet->update([
                'grading_scheme_id' => $scheme->id,
                'status' => in_array($from, [GradeSheet::STATUS_DRAFT, GradeSheet::STATUS_ASSESSMENT_IN_PROGRESS, GradeSheet::STATUS_RETURNED_FOR_CORRECTION], true)
                    ? GradeSheet::STATUS_COMPUTED
                    : $from,
                'computed_at' => now(),
                'total_students' => $records->count(),
                'graded_students' => $graded,
                'incomplete_students' => $records->count() - $graded,
                'average_grade' => $average !== null ? round((float) $average, 2) : null,
                'revision' => $sheet->revision + 1,
            ]);

            if ($from !== $sheet->status) {
                $this->event($sheet, $from, $sheet->status, $actor, 'Grade sheet computed');
            }

            $this->audit('grade_sheet_computed', $sheet, $actor, [
                'students' => $records->count(),
                'graded' => $graded,
            ]);

            return $sheet->fresh(['scheme.scale', 'class', 'records.student']);
        });
    }

    public function startAssessment(GradeSheet $sheet, User $actor): GradeSheet
    {
        $this->assertTransition($sheet, GradeSheet::STATUS_ASSESSMENT_IN_PROGRESS);

        return $this->transition($sheet, GradeSheet::STATUS_ASSESSMENT_IN_PROGRESS, $actor, 'Assessment period started');
    }

    public function submit(GradeSheet $sheet, User $actor, ?string $notes = null): GradeSheet
    {
        $this->assertTransition($sheet, GradeSheet::STATUS_SUBMITTED_FOR_REVIEW);

        if ($sheet->records()->count() === 0) {
            throw ValidationException::withMessages([
                'records' => 'Compute the grade sheet before submitting it.',
            ]);
        }

        return $this->transition($sheet, GradeSheet::STATUS_SUBMITTED_FOR_REVIEW, $actor, $notes, [
            'submitted_at' => now(),
            'submitted_by' => $actor->id,
        ]);
    }

    public function startReview(GradeSheet $sheet, User $actor, ?string $notes = null): GradeSheet
    {
        $this->assertTransition($sheet, GradeSheet::STATUS_UNDER_ACADEMIC_REVIEW);

        return $this->transition($sheet, GradeSheet::STATUS_UNDER_ACADEMIC_REVIEW, $actor, $notes, [
            'review_started_at' => now(),
            'review_started_by' => $actor->id,
        ]);
    }

    public function approve(GradeSheet $sheet, User $actor, ?string $notes = null): GradeSheet
    {
        $this->assertTransition($sheet, GradeSheet::STATUS_APPROVED);

        return DB::transaction(function () use ($sheet, $actor, $notes) {
            $sheet->records()->update(['status' => StudentGradeRecord::STATUS_APPROVED]);

            return $this->transition($sheet, GradeSheet::STATUS_APPROVED, $actor, $notes, [
                'approved_at' => now(),
                'approved_by' => $actor->id,
                'review_notes' => $notes,
            ]);
        });
    }

    public function returnForCorrection(GradeSheet $sheet, User $actor, string $reason): GradeSheet
    {
        $this->assertTransition($sheet, GradeSheet::STATUS_RETURNED_FOR_CORRECTION);

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'review_notes' => 'Explain what the teacher must correct.',
            ]);
        }

        return DB::transaction(function () use ($sheet, $actor, $reason) {
            $sheet->records()->update(['status' => StudentGradeRecord::STATUS_COMPUTED]);

            return $this->transition($sheet, GradeSheet::STATUS_RETURNED_FOR_CORRECTION, $actor, $reason, [
                'returned_at' => now(),
                'returned_by' => $actor->id,
                'review_notes' => $reason,
            ]);
        });
    }

    public function publish(GradeSheet $sheet, User $actor): GradeSheet
    {
        $this->assertTransition($sheet, GradeSheet::STATUS_PUBLISHED);

        if (! $sheet->records()->whereNotNull('final_grade')->where('remarks', '!=', 'incomplete')->exists()) {
            throw ValidationException::withMessages([
                'status' => 'No complete grade can be published. Return the sheet to the teacher or apply the approved missing-score policy first.',
            ]);
        }

        return DB::transaction(function () use ($sheet, $actor) {
            // Incomplete students are not published with an invented grade.
            // Their record stays preliminary until the missing work is resolved.
            $sheet->records()
                ->whereNotNull('final_grade')
                ->where('remarks', '!=', 'incomplete')
                ->update([
                    'status' => StudentGradeRecord::STATUS_PUBLISHED,
                    'is_official' => true,
                    'published_at' => now(),
                ]);

            $sheet->records()
                ->where(function ($query) {
                    $query->whereNull('final_grade')->orWhere('remarks', 'incomplete');
                })
                ->update([
                    'status' => StudentGradeRecord::STATUS_COMPUTED,
                    'is_official' => false,
                    'published_at' => null,
                ]);

            foreach ($sheet->records()->where('is_official', true)->get() as $record) {
                Enrollment::where('class_id', $record->class_id)
                    ->where('student_id', $record->student_id)
                    ->update(['final_grade' => $record->final_grade]);
            }

            return $this->transition($sheet, GradeSheet::STATUS_PUBLISHED, $actor, null, [
                'published_at' => now(),
                'published_by' => $actor->id,
            ]);
        });
    }

    public function lock(GradeSheet $sheet, User $actor): GradeSheet
    {
        $this->assertTransition($sheet, GradeSheet::STATUS_LOCKED);

        return DB::transaction(function () use ($sheet, $actor) {
            $sheet->records()->update(['status' => StudentGradeRecord::STATUS_LOCKED]);

            return $this->transition($sheet, GradeSheet::STATUS_LOCKED, $actor, 'Grading period locked', [
                'locked_at' => now(),
                'locked_by' => $actor->id,
            ]);
        });
    }

    /**
     * AA-authorized correction after approval/publication. The record remains
     * official, and the old and new values are both preserved.
     */
    public function adjust(StudentGradeRecord $record, float $newGrade, User $actor, string $reason): StudentGradeRecord
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'An adjustment reason is required.',
            ]);
        }

        if (! $record->is_official) {
            throw ValidationException::withMessages([
                'grade' => 'Only an approved or published official grade can be adjusted.',
            ]);
        }

        return DB::transaction(function () use ($record, $newGrade, $actor, $reason) {
            $previous = $this->snapshot($record);
            $revision = $record->revision + 1;

            $record->update([
                'final_grade' => round($newGrade, 2),
                'initial_grade' => $record->initial_grade,
                'letter_grade' => $this->computation->letter($newGrade),
                'remarks' => $newGrade >= (float) ($record->sheet?->scheme?->scale?->passing_grade ?? 75) ? 'passed' : 'failed',
                'revision' => $revision,
            ]);

            StudentGradeRevision::create([
                'student_grade_record_id' => $record->id,
                'revision' => $revision,
                'previous_values' => $previous,
                'new_values' => $this->snapshot($record->fresh()),
                'changed_by' => $actor->id,
                'reason' => $reason,
                'created_at' => now(),
            ]);

            Enrollment::where('class_id', $record->class_id)
                ->where('student_id', $record->student_id)
                ->update(['final_grade' => $record->final_grade]);

            $this->audit('grade_record_adjusted', $record, $actor, [
                'previous' => $previous,
                'new' => $this->snapshot($record->fresh()),
                'reason' => $reason,
            ]);

            return $record->fresh();
        });
    }

    private function transition(GradeSheet $sheet, string $to, User $actor, ?string $reason, array $extra = []): GradeSheet
    {
        $from = $sheet->status;

        $sheet->update($extra + ['status' => $to]);

        $this->event($sheet, $from, $to, $actor, $reason);
        $this->audit('grade_sheet_'.$to, $sheet, $actor, [
            'from' => $from,
            'to' => $to,
            'reason' => $reason,
        ]);

        return $sheet->fresh(['scheme.scale', 'class', 'records.student', 'events.actor']);
    }

    private function assertTransition(GradeSheet $sheet, string $to): void
    {
        if (! $sheet->canTransitionTo($to)) {
            throw ValidationException::withMessages([
                'status' => 'This grade sheet cannot move from '.$sheet->statusLabel().' to '.$to.'.',
            ]);
        }
    }

    private function event(GradeSheet $sheet, ?string $from, string $to, User $actor, ?string $reason): void
    {
        GradeSheetEvent::create([
            'grade_sheet_id' => $sheet->id,
            'from_status' => $from,
            'to_status' => $to,
            'actor_id' => $actor->id,
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }

    private function audit(string $action, $resource, User $actor, array $newValues): void
    {
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'resource_type' => $resource::class,
            'resource_id' => $resource->id,
            'new_values' => $newValues,
        ]);
    }

    /** @return array<string, mixed> */
    private function snapshot(StudentGradeRecord $record): array
    {
        return [
            'ww_percent' => $record->ww_percent,
            'pt_percent' => $record->pt_percent,
            'qa_percent' => $record->qa_percent,
            'initial_grade' => $record->initial_grade,
            'final_grade' => $record->final_grade,
            'letter_grade' => $record->letter_grade,
            'remarks' => $record->remarks,
            'revision' => $record->revision,
        ];
    }

    /** @return array<string, mixed> */
    private function snapshotResult(array $result): array
    {
        return [
            'ww_percent' => $result['ww_percent'],
            'pt_percent' => $result['pt_percent'],
            'qa_percent' => $result['qa_percent'],
            'initial_grade' => $result['initial_grade'],
            'final_grade' => $result['final_grade'],
            'letter_grade' => $result['letter_grade'],
            'remarks' => $result['remarks'],
        ];
    }

    /** @param array<string, mixed> $snapshot */
    private function withoutRevision(array $snapshot): array
    {
        unset($snapshot['revision']);

        return $snapshot;
    }
}
