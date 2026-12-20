<?php

namespace App\Services;

use App\Models\AcademicPeriod;
use App\Models\AuditLog;
use App\Models\ClassModel;
use App\Models\CurriculumGradingTemplate;
use App\Models\GradeConfiguration;
use App\Models\GradeItem;
use App\Models\GradeSheet;
use App\Models\GradingScale;
use App\Models\GradingScheme;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Owns versioned WW/PT/QA grading schemes.
 *
 * A scheme is never edited in place. Saving creates a new version and marks the
 * previous active version superseded, so a published grade can always be
 * explained by the exact weights that produced it.
 */
class GradingSchemeService
{
    public function resolvePeriodId(ClassModel $class, ?int $academicPeriodId = null): ?int
    {
        return $academicPeriodId
            ?? $class->academic_period_id
            ?? $class->course?->academic_period_id
            ?? AcademicPeriod::where('is_current', true)->value('id')
            ?? AcademicPeriod::orderByDesc('id')->value('id');
    }

    public function activeFor(ClassModel $class, ?int $academicPeriodId = null): ?GradingScheme
    {
        $periodId = $this->resolvePeriodId($class, $academicPeriodId);

        return GradingScheme::query()
            ->where('class_id', $class->id)
            ->when(
                $periodId !== null,
                fn ($query) => $query->where('academic_period_id', $periodId),
                fn ($query) => $query->whereNull('academic_period_id')
            )
            ->where('status', GradingScheme::STATUS_ACTIVE)
            ->latest('version')
            ->first();
    }

    /**
     * Return the active WW/PT/QA grading scheme for a class, or initialize v1
     * automatically from the class's valid GradeConfiguration (if present) or
     * the standard 30/50/20 institutional weights so instructors can open and
     * compute Grade Sheets immediately without hitting a setup dead-end.
     */
    public function ensureActiveFor(ClassModel $class, User $actor, ?int $academicPeriodId = null): GradingScheme
    {
        $periodId = $this->resolvePeriodId($class, $academicPeriodId);
        $existing = $this->activeFor($class, $periodId);

        if ($existing) {
            return $existing;
        }

        $ww = 30.0;
        $pt = 50.0;
        $qa = 20.0;
        $source = GradingScheme::SOURCE_DEFAULT;
        $subjectTypeSnapshot = $class->course?->subject_type;
        $curriculumTemplateId = null;
        $isLocked = false;
        $notes = 'Default WW/PT/QA grading scheme initialized automatically (editable anytime).';

        // Priority 1 & 2: Curriculum grading template (course override -> major/minor default)
        $curriculumTemplate = CurriculumGradingTemplate::resolveForCourse($class->course, $periodId);
        if ($curriculumTemplate) {
            $ww = (float) $curriculumTemplate->ww_weight;
            $pt = (float) $curriculumTemplate->pt_weight;
            $qa = (float) $curriculumTemplate->qa_weight;
            $source = GradingScheme::SOURCE_CURRICULUM;
            $subjectTypeSnapshot = $class->course?->subject_type ?: $curriculumTemplate->subject_type;
            $curriculumTemplateId = $curriculumTemplate->id;
            $isLocked = (bool) $curriculumTemplate->is_locked;
            $label = ucfirst((string) $subjectTypeSnapshot);
            $notes = "Initialized automatically from Curriculum grading policy ({$label} · {$curriculumTemplate->version}).";
        } else {
            // Priority 3: Existing class GradeConfiguration
            $config = GradeConfiguration::where('class_id', $class->id)->first();
            if ($config && $config->isValid()) {
                $weights = $config->weights();
                $mappedWw = round(($weights[GradeItem::TYPE_QUIZ] ?? 0) + ($weights[GradeItem::TYPE_OTHER] ?? 0), 2);
                $mappedQa = round($weights[GradeItem::TYPE_EXAM] ?? 0, 2);
                $mappedPt = round(100.0 - $mappedWw - $mappedQa, 2);

                if ($mappedWw >= 0 && $mappedPt >= 0 && $mappedQa >= 0 && abs(($mappedWw + $mappedPt + $mappedQa) - 100.0) < 0.001) {
                    $ww = $mappedWw;
                    $pt = $mappedPt;
                    $qa = $mappedQa;
                    $notes = 'Initialized automatically from the class Grading Configuration (editable anytime).';
                }
            }
        }

        return $this->save($class, [
            'academic_period_id' => $periodId,
            'ww_weight' => $ww,
            'pt_weight' => $pt,
            'qa_weight' => $qa,
            'missing_score_policy' => GradingScheme::POLICY_INCOMPLETE,
            'decimal_places' => 2,
            'source' => $source,
            'subject_type_snapshot' => $subjectTypeSnapshot,
            'curriculum_template_id' => $curriculumTemplateId,
            'is_locked' => $isLocked,
            'notes' => $notes,
            'force_override_lock' => true,
        ], $actor);
    }

    public function save(ClassModel $class, array $data, User $actor): GradingScheme
    {
        $weights = [
            GradingScheme::WW => round((float) ($data['ww_weight'] ?? 0), 2),
            GradingScheme::PT => round((float) ($data['pt_weight'] ?? 0), 2),
            GradingScheme::QA => round((float) ($data['qa_weight'] ?? 0), 2),
        ];

        if (abs(array_sum($weights) - 100.0) > 0.001) {
            throw ValidationException::withMessages([
                'ww_weight' => 'WW, PT and QA weights must add up to exactly 100%.',
            ]);
        }

        $periodId = $this->resolvePeriodId($class, isset($data['academic_period_id']) ? (int) $data['academic_period_id'] : null);
        $policy = $data['missing_score_policy'] ?? GradingScheme::POLICY_INCOMPLETE;
        $scaleId = $data['grading_scale_id'] ?? null;

        if (! in_array($policy, GradingScheme::MISSING_POLICIES, true)) {
            throw ValidationException::withMessages([
                'missing_score_policy' => 'Unknown missing-score policy.',
            ]);
        }

        if ($scaleId && ! GradingScale::whereKey($scaleId)->exists()) {
            throw ValidationException::withMessages([
                'grading_scale_id' => 'The selected grading scale does not exist.',
            ]);
        }

        return DB::transaction(function () use ($class, $periodId, $weights, $policy, $scaleId, $data, $actor) {
            $previous = GradingScheme::query()
                ->where('class_id', $class->id)
                ->where('academic_period_id', $periodId)
                ->orderByDesc('version')
                ->first();

            // Protect locked Curriculum-governed weights from casual manual edits
            // by instructors. Curriculum sync and admins pass force_override_lock.
            $forceOverride = ! empty($data['force_override_lock']) || $actor->isAdmin();
            if ($previous && $previous->is_locked && ! $forceOverride) {
                throw ValidationException::withMessages([
                    'ww_weight' => 'These grading weights are locked by Curriculum policy and cannot be changed manually.',
                ]);
            }

            $version = ($previous?->version ?? 0) + 1;

            GradingScheme::query()
                ->where('class_id', $class->id)
                ->where('academic_period_id', $periodId)
                ->where('status', GradingScheme::STATUS_ACTIVE)
                ->update(['status' => GradingScheme::STATUS_SUPERSEDED]);

            $scheme = GradingScheme::create([
                'class_id' => $class->id,
                'academic_period_id' => $periodId,
                'version' => $version,
                'ww_weight' => $weights[GradingScheme::WW],
                'pt_weight' => $weights[GradingScheme::PT],
                'qa_weight' => $weights[GradingScheme::QA],
                'grading_scale_id' => $scaleId,
                'missing_score_policy' => $policy,
                'decimal_places' => max(0, min(2, (int) ($data['decimal_places'] ?? 2))),
                'source' => $data['source'] ?? GradingScheme::SOURCE_MANUAL_OVERRIDE,
                'subject_type_snapshot' => $data['subject_type_snapshot'] ?? $class->course?->subject_type,
                'curriculum_template_id' => $data['curriculum_template_id'] ?? null,
                'is_locked' => (bool) ($data['is_locked'] ?? false),
                'status' => GradingScheme::STATUS_ACTIVE,
                'effective_at' => now(),
                'created_by' => $actor->id,
                'notes' => $data['notes'] ?? null,
            ]);

            // Existing draft/computed sheets follow the newly active version,
            // but a submitted/published sheet keeps its original scheme.
            GradeSheet::query()
                ->where('class_id', $class->id)
                ->where('academic_period_id', $periodId)
                ->whereIn('status', [
                    GradeSheet::STATUS_DRAFT,
                    GradeSheet::STATUS_ASSESSMENT_IN_PROGRESS,
                    GradeSheet::STATUS_COMPUTED,
                    GradeSheet::STATUS_RETURNED_FOR_CORRECTION,
                ])
                ->update(['grading_scheme_id' => $scheme->id]);

            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'grading_scheme_created',
                'resource_type' => GradingScheme::class,
                'resource_id' => $scheme->id,
                'new_values' => [
                    'class_id' => $class->id,
                    'version' => $version,
                    'weights' => $weights,
                    'missing_score_policy' => $policy,
                ],
            ]);

            return $scheme;
        });
    }
}
