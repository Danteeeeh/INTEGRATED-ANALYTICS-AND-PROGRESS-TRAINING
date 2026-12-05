<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ClassModel;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeItem;
use App\Models\GradingScheme;
use App\Models\HomeBasedSubmission;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * CONSIDER HOME: home-based, online and alternative assessments.
 *
 * Delivery mode never changes the grade formula. It only changes where and how
 * the work is submitted, how it is timestamped, and what evidence the teacher
 * evaluates. The score still enters the same WW/PT/QA assessment input.
 */
class HomeBasedAssessmentService
{
    public const DELIVERY_MODES = ['home_based', 'online', 'alternative'];

    public function __construct(private GradeService $grades) {}

    public function createItem(ClassModel $class, array $data, User $actor): GradeItem
    {
        $mode = $data['delivery_mode'] ?? 'home_based';

        if (! in_array($mode, self::DELIVERY_MODES, true)) {
            throw ValidationException::withMessages([
                'delivery_mode' => 'Unknown home-based delivery mode.',
            ]);
        }

        $component = $data['component'] ?? GradingScheme::PT;

        if (! isset(GradingScheme::COMPONENTS[$component])) {
            throw ValidationException::withMessages([
                'component' => 'Unknown grading component.',
            ]);
        }

        $max = max(1, (float) ($data['max_points'] ?? 100));

        $item = GradeItem::create([
            'class_id' => $class->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'max_points' => $max,
            'factor' => 1,
            'item_type' => $data['item_type'] ?? GradeItem::TYPE_ASSIGNMENT,
            'component' => $component,
            'delivery_mode' => $mode,
            'is_home_based' => true,
            'home_instructions' => $data['home_instructions'] ?? null,
            'due_date' => $data['due_date'] ?? null,
            'position' => (int) GradeItem::where('class_id', $class->id)->max('position') + 1,
            'is_released' => true,
            'released_at' => now(),
        ]);

        AuditLog::create([
            'user_id' => $actor->id,
            'action' => 'home_assessment_created',
            'resource_type' => GradeItem::class,
            'resource_id' => $item->id,
            'new_values' => [
                'class_id' => $class->id,
                'title' => $item->title,
                'component' => $component,
                'delivery_mode' => $mode,
            ],
        ]);

        return $item;
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function submit(GradeItem $item, User $student, array $data, array $files = []): HomeBasedSubmission
    {
        if (! $item->is_home_based) {
            throw ValidationException::withMessages([
                'grade_item' => 'This assessment is not a home-based assessment.',
            ]);
        }

        $enrolled = Enrollment::where('class_id', $item->class_id)
            ->where('student_id', $student->id)
            ->where('status', Enrollment::STATUS_ACTIVE)
            ->exists();

        if (! $enrolled) {
            throw ValidationException::withMessages([
                'grade_item' => 'You are not actively enrolled in this class.',
            ]);
        }

        $existing = HomeBasedSubmission::where('grade_item_id', $item->id)
            ->where('student_id', $student->id)
            ->latest('attempt')
            ->first();

        if ($existing && $existing->status !== HomeBasedSubmission::STATUS_RETURNED) {
            throw ValidationException::withMessages([
                'submission' => 'This home-based assessment was already submitted.',
            ]);
        }

        $attachmentRows = [];

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $path = $file->store('home-assessments/'.$item->class_id.'/'.$item->id.'/'.$student->id, 'public');
            $attachmentRows[] = ['path' => $path, 'name' => $file->getClientOriginalName()];
        }

        return HomeBasedSubmission::create([
            'grade_item_id' => $item->id,
            'student_id' => $student->id,
            'attempt' => ($existing?->attempt ?? 0) + 1,
            'submitted_at' => now(),
            'content' => $data['content'] ?? null,
            'attachments' => $attachmentRows,
            'status' => HomeBasedSubmission::STATUS_SUBMITTED,
        ]);
    }

    public function evaluate(
        HomeBasedSubmission $submission,
        User $teacher,
        float $score,
        ?string $feedback = null,
        string $status = HomeBasedSubmission::STATUS_EVALUATED
    ): HomeBasedSubmission {
        $item = $submission->item;

        if (! $item || $item->class?->instructor_id !== $teacher->id) {
            throw ValidationException::withMessages([
                'submission' => 'You can only evaluate submissions for your own classes.',
            ]);
        }

        if (! in_array($status, [HomeBasedSubmission::STATUS_EVALUATED, HomeBasedSubmission::STATUS_RETURNED], true)) {
            throw ValidationException::withMessages(['status' => 'Unknown evaluation status.']);
        }

        $score = max(0, min($score, (float) $item->max_points));

        return DB::transaction(function () use ($submission, $item, $teacher, $score, $feedback, $status) {
            $submission->update([
                'score' => $score,
                'feedback' => $feedback,
                'status' => $status,
                'evaluated_by' => $teacher->id,
                'evaluated_at' => now(),
            ]);

            if ($status === HomeBasedSubmission::STATUS_EVALUATED) {
                $grade = Grade::where('grade_item_id', $item->id)
                    ->where('student_id', $submission->student_id)
                    ->first();

                $payload = [
                    'points' => $score,
                    'feedback' => $feedback,
                    'is_override' => false,
                    'changed_by' => $teacher->id,
                ];

                if ($grade) {
                    $this->grades->updateGrade($grade, $payload + ['reason' => 'Home-based assessment evaluated']);
                    $grade->update(['status' => 'graded']);
                } else {
                    $created = $this->grades->createGrade($payload + [
                        'grade_item_id' => $item->id,
                        'student_id' => $submission->student_id,
                    ]);
                    $created->update(['status' => 'graded']);
                }
            }

            AuditLog::create([
                'user_id' => $teacher->id,
                'action' => 'home_assessment_evaluated',
                'resource_type' => HomeBasedSubmission::class,
                'resource_id' => $submission->id,
                'new_values' => [
                    'score' => $score,
                    'status' => $status,
                    'feedback' => $feedback,
                ],
            ]);

            return $submission->fresh(['item', 'student', 'evaluator']);
        });
    }

    /** @return array<int, array{name: string, url: string}> */
    public function attachments(HomeBasedSubmission $submission): array
    {
        return collect($submission->attachments ?? [])
            ->filter(fn ($row) => is_array($row) && isset($row['path']))
            ->map(fn ($row) => [
                'name' => $row['name'] ?? basename($row['path']),
                'url' => Storage::disk('public')->url($row['path']),
            ])
            ->all();
    }
}
