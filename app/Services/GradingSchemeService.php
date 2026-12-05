<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ClassModel;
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
    public function activeFor(ClassModel $class, ?int $academicPeriodId = null): ?GradingScheme
    {
        return GradingScheme::query()
            ->where('class_id', $class->id)
            ->where('academic_period_id', $academicPeriodId ?? $class->academic_period_id)
            ->where('status', GradingScheme::STATUS_ACTIVE)
            ->latest('version')
            ->first();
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

        $periodId = $data['academic_period_id']
            ?? $class->academic_period_id
            ?? $class->course?->academic_period_id;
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
