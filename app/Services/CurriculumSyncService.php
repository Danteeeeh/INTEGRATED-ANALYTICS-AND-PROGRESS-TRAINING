<?php

namespace App\Services;

use App\Models\ClassModel;
use App\Models\Course;
use App\Models\CurriculumGradingTemplate;
use App\Models\Module;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Syncs Curriculum-owned data into the LMS safely and idempotently:
 *   1. Subject type (major / minor) and grading weight templates (WW / PT / QA)
 *   2. Weekly syllabus topics -> LMS course modules (preserving instructor lessons)
 */
class CurriculumSyncService
{
    public function __construct(
        private GradingSchemeService $gradingSchemes,
    ) {}

    /**
     * Upsert a Curriculum grading percentage template (global major/minor or
     * course-specific override). Weights must sum to exactly 100.00%.
     *
     * @param  array<string, mixed>  $data
     */
    public function syncGradingTemplate(array $data, ?User $actor = null): CurriculumGradingTemplate
    {
        $subjectType = strtolower(trim((string) ($data['subject_type'] ?? '')));
        if (! in_array($subjectType, CurriculumGradingTemplate::SUBJECT_TYPES, true)) {
            throw ValidationException::withMessages([
                'subject_type' => 'Subject type must be "major" or "minor".',
            ]);
        }

        $ww = round((float) ($data['ww_weight'] ?? 0), 2);
        $pt = round((float) ($data['pt_weight'] ?? 0), 2);
        $qa = round((float) ($data['qa_weight'] ?? 0), 2);

        if ($ww < 0 || $pt < 0 || $qa < 0 || abs(($ww + $pt + $qa) - 100.0) > 0.001) {
            throw ValidationException::withMessages([
                'ww_weight' => 'Curriculum WW, PT, and QA weights must be non-negative and total 100%.',
            ]);
        }

        $courseId = isset($data['course_id']) ? (int) $data['course_id'] : null;
        $periodId = isset($data['academic_period_id']) ? (int) $data['academic_period_id'] : null;
        $externalId = isset($data['external_id']) && trim((string) $data['external_id']) !== ''
            ? trim((string) $data['external_id'])
            : null;

        return DB::transaction(function () use ($subjectType, $courseId, $periodId, $ww, $pt, $qa, $externalId, $data, $actor) {
            $match = $externalId !== null
                ? ['external_id' => $externalId]
                : [
                    'subject_type' => $subjectType,
                    'course_id' => $courseId,
                    'academic_period_id' => $periodId,
                    'source_system' => 'curriculum',
                ];

            return CurriculumGradingTemplate::updateOrCreate($match, [
                'subject_type' => $subjectType,
                'course_id' => $courseId,
                'academic_period_id' => $periodId,
                'ww_weight' => $ww,
                'pt_weight' => $pt,
                'qa_weight' => $qa,
                'source_system' => 'curriculum',
                'external_id' => $externalId,
                'version' => (string) ($data['version'] ?? 'v1'),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'is_locked' => (bool) ($data['is_locked'] ?? true),
                'notes' => $data['notes'] ?? null,
                'synced_at' => now(),
                'created_by' => $actor?->id,
            ]);
        });
    }

    /**
     * Upsert weekly syllabus topics from Curriculum into a course's modules.
     * Existing instructor lessons, files, quizzes, and assignments attached to
     * those modules are NEVER deleted or overwritten.
     *
     * @param  array<int, array<string, mixed>>  $weeks
     * @return array{created: int, updated: int, skipped: int}
     */
    public function syncWeeklySyllabus(Course $course, array $weeks, ?User $actor = null): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        DB::transaction(function () use ($course, $weeks, $actor, &$counts) {
            foreach ($weeks as $index => $row) {
                $title = trim((string) ($row['title'] ?? ''));
                if ($title === '') {
                    $counts['skipped']++;
                    continue;
                }

                $weekNumber = isset($row['week_number']) && is_numeric($row['week_number'])
                    ? max(1, (int) $row['week_number'])
                    : ($index + 1);
                $externalId = isset($row['external_id']) && trim((string) $row['external_id']) !== ''
                    ? trim((string) $row['external_id'])
                    : null;

                $query = Module::withTrashed()->where('course_id', $course->id);
                if ($externalId !== null) {
                    $module = (clone $query)->where('syllabus_external_id', $externalId)->first();
                } else {
                    $module = (clone $query)->where('week_number', $weekNumber)->first();
                }

                $attributes = [
                    'title' => $title,
                    'description' => array_key_exists('description', $row) ? $row['description'] : $module?->description,
                    'objectives' => array_key_exists('objectives', $row) ? $row['objectives'] : $module?->objectives,
                    'week_number' => $weekNumber,
                    'position' => isset($row['position']) ? (int) $row['position'] : $weekNumber,
                    'syllabus_external_id' => $externalId ?? $module?->syllabus_external_id,
                    'is_from_curriculum' => true,
                ];

                if ($module) {
                    if ($module->trashed()) {
                        $module->restore();
                    }
                    $module->update($attributes);
                    $counts['updated']++;
                } else {
                    Module::create($attributes + [
                        'course_id' => $course->id,
                        'status' => Module::STATUS_PUBLISHED,
                        'is_required' => true,
                        'created_by' => $actor?->id,
                    ]);
                    $counts['created']++;
                }
            }

            $course->forceFill(['curriculum_synced_at' => now()])->save();
        });

        return $counts;
    }

    /**
     * Propagate the resolved Curriculum grading weights to every active class
     * of the given course by creating a new versioned GradingScheme.
     */
    public function applyTemplateToCourseClasses(Course $course, User $actor, ?int $academicPeriodId = null): int
    {
        $template = CurriculumGradingTemplate::resolveForCourse($course, $academicPeriodId);
        if (! $template) {
            return 0;
        }

        $classes = ClassModel::where('course_id', $course->id)->get();
        $applied = 0;

        foreach ($classes as $class) {
            $this->gradingSchemes->save($class, [
                'academic_period_id' => $academicPeriodId ?? $class->academic_period_id,
                'ww_weight' => $template->ww_weight,
                'pt_weight' => $template->pt_weight,
                'qa_weight' => $template->qa_weight,
                'missing_score_policy' => 'incomplete',
                'decimal_places' => 2,
                'source' => 'curriculum',
                'subject_type_snapshot' => $course->subject_type ?: $template->subject_type,
                'curriculum_template_id' => $template->id,
                'is_locked' => $template->is_locked,
                'notes' => "Synced from Curriculum ({$template->subject_type} · {$template->version}).",
                'force_override_lock' => true,
            ], $actor);
            $applied++;
        }

        return $applied;
    }
}
