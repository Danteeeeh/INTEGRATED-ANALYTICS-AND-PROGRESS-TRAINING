<?php

namespace App\Services;

use App\Models\ClassModel;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeItem;
use App\Models\GradingScheme;
use Illuminate\Support\Collection;

/**
 * Deterministic WW/PT/QA grade computation.
 *
 * Final grade = Σ(component percentage × component weight) / 100.
 * A component percentage is its earned points over possible points across all
 * non-deleted items in the class. No missing score becomes a zero unless the
 * scheme's missing-score policy explicitly says so.
 */
class GradeComputationService
{
    /**
     * @return array<int, array<string, mixed>> student_id => result
     */
    public function forClass(ClassModel $class, GradingScheme $scheme, ?array $studentIds = null): array
    {
        // Match the existing gradebook rule: unreleased items are not yet
        // part of the student's assessable record and must not force an
        // "incomplete" final grade.
        $items = GradeItem::query()
            ->where('class_id', $class->id)
            ->where('is_released', true)
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $studentIds ??= Enrollment::query()
            ->where('class_id', $class->id)
            ->where('status', Enrollment::STATUS_ACTIVE)
            ->pluck('student_id')
            ->unique()
            ->values()
            ->all();

        $grades = Grade::query()
            ->whereIn('student_id', $studentIds)
            ->whereHas('item', fn ($query) => $query->where('class_id', $class->id))
            ->get()
            ->groupBy('student_id');

        $results = [];

        foreach ($studentIds as $studentId) {
            $results[$studentId] = $this->computeStudent(
                $scheme,
                $items,
                $grades->get($studentId, collect())
            );
        }

        return $results;
    }

    /**
     * @param  Collection<int, GradeItem>  $items
     * @param  Collection<int, Grade>  $grades
     * @return array<string, mixed>
     */
    public function computeStudent(GradingScheme $scheme, Collection $items, Collection $grades): array
    {
        $weights = $scheme->weights();
        $policy = $scheme->missing_score_policy;
        $byItem = $grades->keyBy('grade_item_id');
        $components = [];
        $weightedSum = 0.0;
        $effectiveWeight = 0.0;
        $hasMissing = false;
        $hasAnyScore = false;
        $sourceItems = [];

        foreach (GradingScheme::COMPONENTS as $component => $meta) {
            $weight = (float) ($weights[$component] ?? 0);

            if ($weight <= 0) {
                continue;
            }

            $earned = 0.0;
            $possible = 0.0;
            $graded = 0;
            $missingItems = [];
            $excused = 0;

            foreach ($items as $item) {
                if (GradingScheme::componentForItem($item) !== $component) {
                    continue;
                }

                /** @var Grade|null $grade */
                $grade = $byItem->get($item->id);

                if (! $grade || $grade->status === 'excused') {
                    if ($grade?->status === 'excused') {
                        $excused++;
                    } else {
                        $missingItems[] = $item->title;

                        // Only the explicit "zero" policy adds the missing
                        // item's points to the denominator.
                        if ($policy === GradingScheme::POLICY_ZERO) {
                            $possible += (float) $item->max_points;
                        }
                    }

                    continue;
                }

                if (in_array($grade->status, ['missing', 'incomplete'], true) || $grade->points === null) {
                    $missingItems[] = $item->title;

                    if ($policy === GradingScheme::POLICY_ZERO) {
                        $possible += (float) $item->max_points;
                    }

                    continue;
                }

                $earned += (float) $grade->points;
                $possible += (float) $item->max_points;
                $graded++;
            }

            foreach ($items as $item) {
                if (GradingScheme::componentForItem($item) !== $component) {
                    continue;
                }

                $grade = $byItem->get($item->id);

                $sourceItems[] = [
                    'grade_item_id' => $item->id,
                    'title' => $item->title,
                    'item_type' => $item->item_type,
                    'component' => $component,
                    'delivery_mode' => $item->delivery_mode,
                    'modality' => $item->modalityBucket(),
                    'home_based' => (bool) $item->is_home_based,
                    'max_points' => (float) $item->max_points,
                    'points' => $grade?->points !== null ? (float) $grade->points : null,
                    'status' => $grade?->status ?? 'missing',
                ];
            }

            $percent = $possible > 0 ? ($earned / $possible) * 100 : null;

            // A component with any unscored item is incomplete under the
            // default policy, even when its other items already have marks.
            $isMissing = $percent === null
                || ($missingItems !== [] && $policy === GradingScheme::POLICY_INCOMPLETE);

            if ($isMissing) {
                $hasMissing = true;
            }

            if ($percent !== null) {
                $hasAnyScore = true;
                $weightedSum += $percent * ($weight / 100);
                $effectiveWeight += $weight;
            }

            $components[$component] = [
                'label' => $meta['label'],
                'short' => $meta['short'],
                'weight' => $weight,
                'percent' => $percent === null ? null : $this->round($percent, $scheme->decimal_places + 2),
                'earned' => $this->round($earned, 2),
                'possible' => $this->round($possible, 2),
                'graded_items' => $graded,
                'missing_items' => $missingItems,
                'excused_items' => $excused,
                'is_missing' => $isMissing,
            ];
        }

        $baseGrade = null;
        $officialGrade = null;
        $remarks = StudentGradeRecordRemarks::INCOMPLETE;

        if ($effectiveWeight > 0) {
            $baseGrade = $weightedSum / ($effectiveWeight / 100);
        } elseif ($policy === GradingScheme::POLICY_ZERO) {
            $baseGrade = 0.0;
        }

        // "incomplete" keeps a provisional number but refuses to publish it.
        // "zero" explicitly counts missing work as zero. "exclude" renormalises
        // over the components that have scores.
        if ($hasMissing && $policy === GradingScheme::POLICY_ZERO) {
            $baseGrade = ($weightedSum) / (array_sum($weights) / 100);
            $remarks = $baseGrade >= $this->passingGrade($scheme) ? 'passed' : 'failed';
        } elseif ($hasMissing && $policy === GradingScheme::POLICY_INCOMPLETE) {
            $remarks = 'incomplete';
        } elseif ($baseGrade !== null) {
            $baseGrade = $this->round($baseGrade, $scheme->decimal_places);
            $officialGrade = $this->transmute($baseGrade, $scheme);
            $remarks = $officialGrade >= $this->passingGrade($scheme) ? 'passed' : 'failed';
        }

        $isComplete = ! ($hasMissing && $policy === GradingScheme::POLICY_INCOMPLETE) && $hasAnyScore;

        if ($officialGrade === null && $isComplete && $baseGrade !== null) {
            $officialGrade = $this->transmute($baseGrade, $scheme);
        }

        $modalityBreakdown = $this->computeModalityBreakdown($items, $byItem, $scheme->decimal_places);

        return [
            'ww_percent' => $components[GradingScheme::WW]['percent'] ?? null,
            'pt_percent' => $components[GradingScheme::PT]['percent'] ?? null,
            'qa_percent' => $components[GradingScheme::QA]['percent'] ?? null,
            'initial_grade' => $baseGrade === null ? null : $this->round($baseGrade, $scheme->decimal_places),
            'final_grade' => $isComplete ? $officialGrade : null,
            'provisional_grade' => $baseGrade === null ? null : $this->round($baseGrade, $scheme->decimal_places),
            'letter_grade' => $isComplete && $baseGrade !== null ? $this->letter($baseGrade) : null,
            'remarks' => $isComplete ? $remarks : 'incomplete',
            'is_complete' => $isComplete,
            'missing_components' => array_keys(array_filter($components, fn ($row) => $row['is_missing'])),
            'components' => $components,
            'modality_breakdown' => $modalityBreakdown,
            // Snapshot of the exact LMS records used. Source rows are never
            // copied or mutated; this keeps the synchronization auditable.
            'source_items' => $sourceItems,
        ];
    }

    /**
     * Separate F2F vs Online vs Home-Based score totals for transparent reporting.
     *
     * @param  Collection<int, GradeItem>  $items
     * @param  Collection<int, Grade>  $byItem
     * @return array<string, array{earned: float, possible: float, percent: ?float, graded_items: int, total_items: int}>
     */
    private function computeModalityBreakdown(Collection $items, Collection $byItem, int $decimalPlaces): array
    {
        $buckets = [
            'f2f' => ['earned' => 0.0, 'possible' => 0.0, 'percent' => null, 'graded_items' => 0, 'total_items' => 0],
            'online' => ['earned' => 0.0, 'possible' => 0.0, 'percent' => null, 'graded_items' => 0, 'total_items' => 0],
            'home_based' => ['earned' => 0.0, 'possible' => 0.0, 'percent' => null, 'graded_items' => 0, 'total_items' => 0],
        ];

        foreach ($items as $item) {
            $bucket = $item->modalityBucket();
            $buckets[$bucket]['total_items']++;

            /** @var Grade|null $grade */
            $grade = $byItem->get($item->id);
            if (! $grade || in_array($grade->status, ['excused', 'missing', 'incomplete'], true) || $grade->points === null) {
                continue;
            }

            $buckets[$bucket]['earned'] += (float) $grade->points;
            $buckets[$bucket]['possible'] += (float) $item->max_points;
            $buckets[$bucket]['graded_items']++;
        }

        foreach ($buckets as $key => $row) {
            $buckets[$key]['earned'] = $this->round($row['earned'], 2);
            $buckets[$key]['possible'] = $this->round($row['possible'], 2);
            $buckets[$key]['percent'] = $row['possible'] > 0
                ? $this->round(($row['earned'] / $row['possible']) * 100, $decimalPlaces)
                : null;
        }

        return $buckets;
    }

    public function transmute(float $baseGrade, GradingScheme $scheme): float
    {
        $scale = $scheme->scale;

        if (! $scale) {
            return $this->round($baseGrade, $scheme->decimal_places);
        }

        foreach ($scale->transmutationRows() as $row) {
            if ($baseGrade >= $row['min'] && $baseGrade <= $row['max']) {
                return $this->round($row['grade'], $scheme->decimal_places);
            }
        }

        return $this->round($baseGrade, $scheme->decimal_places);
    }

    public function passingGrade(GradingScheme $scheme): float
    {
        return (float) ($scheme->scale?->passing_grade ?? 75);
    }

    public function letter(float $grade): string
    {
        return match (true) {
            $grade >= 90 => 'A',
            $grade >= 80 => 'B',
            $grade >= 70 => 'C',
            $grade >= 60 => 'D',
            default => 'F',
        };
    }

    private function round(float $value, int $places): float
    {
        return round($value, max(0, min(4, $places)));
    }
}

/**
 * Local constants avoid coupling the computation service to an Eloquent model
 * just to name a remark.
 */
final class StudentGradeRecordRemarks
{
    public const INCOMPLETE = 'incomplete';
}
