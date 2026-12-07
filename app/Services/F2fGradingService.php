<?php

namespace App\Services;

use App\Models\ClassModel;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeItem;
use App\Models\GradeSheet;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Manages manual Face-to-Face (F2F) grade items and bulk spreadsheet score
 * encoding for a class. All F2F items are standard GradeItem records with
 * delivery_mode = 'in_person' and feed seamlessly into the Gradebook and the
 * WW/PT/QA Grade Sheet computation.
 */
class F2fGradingService
{
    public function __construct(
        private GradeService $gradeService,
        private GradeWorkflowService $workflow,
        private GradingSchemeService $schemes,
        private AuditService $audit,
    ) {}

    public function activeSheet(ClassModel $class): ?GradeSheet
    {
        $periodId = $class->academic_period_id ?? $class->course?->academic_period_id;

        return GradeSheet::query()
            ->where('class_id', $class->id)
            ->when($periodId, fn ($q) => $q->where('academic_period_id', $periodId))
            ->latest('id')
            ->first();
    }

    public function canEdit(ClassModel $class): bool
    {
        $sheet = $this->activeSheet($class);

        return $sheet === null || $sheet->teacherCanEdit();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createItem(ClassModel $class, array $data, User $actor): GradeItem
    {
        $this->assertEditable($class);

        $nextPos = ((int) GradeItem::where('class_id', $class->id)->max('position')) + 1;

        $item = GradeItem::create([
            'class_id' => $class->id,
            'title' => trim((string) $data['title']),
            'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
            'component' => strtolower((string) $data['component']),
            'item_type' => strtolower((string) $data['item_type']),
            'delivery_mode' => GradeItem::DELIVERY_IN_PERSON,
            'is_home_based' => false,
            'max_points' => (float) $data['max_points'],
            'factor' => 1,
            'due_date' => $data['due_date'] ?? null,
            'position' => $nextPos,
            'is_released' => true,
            'released_at' => now(),
        ]);

        $this->gradeService->invalidateInstructorDashboardCache($class->id);

        $this->audit->log(
            $actor,
            'f2f_grade_item_created',
            GradeItem::class,
            $item->id,
            null,
            [
                'class_id' => $class->id,
                'title' => $item->title,
                'component' => $item->component,
                'item_type' => $item->item_type,
                'max_points' => (float) $item->max_points,
            ]
        );

        return $item;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateItem(ClassModel $class, GradeItem $item, array $data, User $actor): GradeItem
    {
        $this->assertEditable($class);
        abort_unless($item->class_id === $class->id && $item->isFaceToFace(), 404);

        $old = [
            'title' => $item->title,
            'component' => $item->component,
            'item_type' => $item->item_type,
            'max_points' => (float) $item->max_points,
        ];

        $newMax = (float) $data['max_points'];
        $maxChanged = abs($newMax - (float) $item->max_points) > 0.0001;

        DB::transaction(function () use ($item, $data, $newMax, $maxChanged) {
            $item->update([
                'title' => trim((string) $data['title']),
                'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
                'component' => strtolower((string) $data['component']),
                'item_type' => strtolower((string) $data['item_type']),
                'max_points' => $newMax,
                'due_date' => $data['due_date'] ?? null,
            ]);

            if ($maxChanged && $newMax > 0) {
                $existingGrades = Grade::where('grade_item_id', $item->id)->whereNotNull('points')->get();
                foreach ($existingGrades as $grade) {
                    $clampedPoints = min((float) $grade->points, $newMax);
                    $percent = round(($clampedPoints / $newMax) * 100, 2);
                    $grade->update([
                        'points' => $clampedPoints,
                        'score_percent' => $percent,
                        'letter_grade' => $this->gradeService->percentageToLetter($percent),
                    ]);
                }
            }
        });

        $this->gradeService->invalidateInstructorDashboardCache($class->id);

        $this->audit->log(
            $actor,
            'f2f_grade_item_updated',
            GradeItem::class,
            $item->id,
            $old,
            [
                'title' => $item->title,
                'component' => $item->component,
                'item_type' => $item->item_type,
                'max_points' => (float) $item->max_points,
            ]
        );

        return $item->fresh();
    }

    public function deleteItem(ClassModel $class, GradeItem $item, User $actor): void
    {
        $this->assertEditable($class);
        abort_unless($item->class_id === $class->id && $item->isFaceToFace(), 404);

        $snapshot = ['title' => $item->title, 'class_id' => $class->id];
        $itemId = $item->id;

        $item->delete();
        $this->gradeService->invalidateInstructorDashboardCache($class->id);

        $this->audit->log(
            $actor,
            'f2f_grade_item_deleted',
            GradeItem::class,
            $itemId,
            $snapshot,
            null
        );
    }

    /**
     * Save the spreadsheet grid of F2F scores and statuses for active students.
     *
     * @param  array<int|string, array<int|string, mixed>>  $scores
     * @param  array<int|string, array<int|string, string>>  $statuses
     * @param  array<int|string, array<int|string, ?string>>  $feedbacks
     * @return array{saved: int, cleared: int, recomputed: bool, recompute_note: ?string}
     */
    public function saveMatrix(
        ClassModel $class,
        array $scores,
        array $statuses,
        array $feedbacks,
        User $actor,
        bool $recomputeSheet = false
    ): array {
        $this->assertEditable($class);

        $f2fItems = GradeItem::where('class_id', $class->id)
            ->faceToFace()
            ->get()
            ->keyBy('id');

        $enrolledIds = Enrollment::where('class_id', $class->id)
            ->where('status', Enrollment::STATUS_ACTIVE)
            ->pluck('student_id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        $errors = [];
        $operations = [];

        $studentKeys = array_unique(array_merge(array_keys($scores), array_keys($statuses)));

        foreach ($studentKeys as $rawStudentId) {
            $studentId = (int) $rawStudentId;
            if (! $enrolledIds->has($studentId)) {
                continue;
            }

            $studentScores = is_array($scores[$rawStudentId] ?? null) ? $scores[$rawStudentId] : [];
            $studentStatuses = is_array($statuses[$rawStudentId] ?? null) ? $statuses[$rawStudentId] : [];
            $studentFeedbacks = is_array($feedbacks[$rawStudentId] ?? null) ? $feedbacks[$rawStudentId] : [];

            $itemKeys = array_unique(array_merge(array_keys($studentScores), array_keys($studentStatuses)));

            foreach ($itemKeys as $rawItemId) {
                $itemId = (int) $rawItemId;
                /** @var GradeItem|null $item */
                $item = $f2fItems->get($itemId);
                if (! $item) {
                    continue;
                }

                $rawPoint = $studentScores[$rawItemId] ?? null;
                $status = strtolower(trim((string) ($studentStatuses[$rawItemId] ?? 'graded')));
                if (! in_array($status, ['graded', 'excused', 'missing', 'incomplete'], true)) {
                    $status = 'graded';
                }

                $feedback = isset($studentFeedbacks[$rawItemId]) && trim((string) $studentFeedbacks[$rawItemId]) !== ''
                    ? trim((string) $studentFeedbacks[$rawItemId])
                    : null;

                $hasNumericPoint = $rawPoint !== null && $rawPoint !== '';

                if ($status === 'graded' && $hasNumericPoint) {
                    if (! is_numeric($rawPoint)) {
                        $errors["scores.{$studentId}.{$itemId}"] = "Score for \"{$item->title}\" must be a number.";

                        continue;
                    }

                    $points = (float) $rawPoint;
                    if ($points < 0 || $points > (float) $item->max_points) {
                        $errors["scores.{$studentId}.{$itemId}"] = "Score for \"{$item->title}\" must be between 0 and {$item->max_points}.";

                        continue;
                    }

                    $percent = (float) $item->max_points > 0
                        ? round(($points / (float) $item->max_points) * 100, 2)
                        : 0.0;

                    $operations[] = [
                        'mode' => 'upsert',
                        'student_id' => $studentId,
                        'grade_item_id' => $itemId,
                        'points' => $points,
                        'score_percent' => $percent,
                        'letter_grade' => $this->gradeService->percentageToLetter($percent),
                        'status' => 'graded',
                        'feedback' => $feedback,
                    ];
                } elseif (in_array($status, ['excused', 'missing', 'incomplete'], true)) {
                    $operations[] = [
                        'mode' => 'upsert',
                        'student_id' => $studentId,
                        'grade_item_id' => $itemId,
                        'points' => null,
                        'score_percent' => null,
                        'letter_grade' => null,
                        'status' => $status,
                        'feedback' => $feedback,
                    ];
                } else {
                    // Blank score with 'graded' status clears any previously encoded score.
                    $operations[] = [
                        'mode' => 'clear',
                        'student_id' => $studentId,
                        'grade_item_id' => $itemId,
                    ];
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $saved = 0;
        $cleared = 0;

        DB::transaction(function () use ($operations, $actor, &$saved, &$cleared) {
            foreach ($operations as $op) {
                if ($op['mode'] === 'clear') {
                    $deleted = Grade::where('grade_item_id', $op['grade_item_id'])
                        ->where('student_id', $op['student_id'])
                        ->delete();
                    if ($deleted > 0) {
                        $cleared++;
                    }

                    continue;
                }

                Grade::updateOrCreate(
                    [
                        'grade_item_id' => $op['grade_item_id'],
                        'student_id' => $op['student_id'],
                    ],
                    [
                        'points' => $op['points'],
                        'score_percent' => $op['score_percent'],
                        'letter_grade' => $op['letter_grade'],
                        'status' => $op['status'],
                        'feedback' => $op['feedback'],
                        'graded_by' => $actor->id,
                        'graded_at' => now(),
                    ]
                );
                $saved++;
            }
        });

        $this->gradeService->invalidateInstructorDashboardCache($class->id);

        $recomputed = false;
        $recomputeNote = null;

        if ($recomputeSheet) {
            $periodId = $class->academic_period_id ?? $class->course?->academic_period_id;
            $scheme = $periodId ? $this->schemes->activeFor($class, $periodId) : null;

            if ($periodId && $scheme) {
                $sheet = $this->workflow->ensureSheet($class, $actor);
                $this->workflow->compute($sheet, $actor);
                $recomputed = true;
            } else {
                $recomputeNote = 'F2F scores saved. Configure a WW/PT/QA Grading Scheme to compute the Grade Sheet.';
            }
        }

        $this->audit->log(
            $actor,
            'f2f_scores_encoded',
            ClassModel::class,
            $class->id,
            null,
            [
                'saved' => $saved,
                'cleared' => $cleared,
                'recomputed_sheet' => $recomputed,
            ]
        );

        return [
            'saved' => $saved,
            'cleared' => $cleared,
            'recomputed' => $recomputed,
            'recompute_note' => $recomputeNote,
        ];
    }

    private function assertEditable(ClassModel $class): void
    {
        if (! $this->canEdit($class)) {
            throw ValidationException::withMessages([
                'status' => 'This class grade sheet is already submitted, approved, or published. F2F scores cannot be edited while frozen.',
            ]);
        }
    }
}
