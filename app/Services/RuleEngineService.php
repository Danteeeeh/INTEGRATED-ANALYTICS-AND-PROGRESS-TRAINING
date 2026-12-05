<?php

namespace App\Services;

use App\Models\AiRule;
use App\Models\AiRuleEvaluationResult;
use App\Models\AiRuleExecution;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Deterministic rule engine for school analytics.
 *
 * Rules are data, not code: each one is a list of numeric conditions joined by
 * AND/OR. Evaluation always walks the enabled rules in priority order and
 * returns the same answer for the same records and thresholds. There is no
 * learning, no random sampling, and no external service.
 */
class RuleEngineService
{
    public const LOGIC_AND = 'AND';

    public const LOGIC_OR = 'OR';

    public const OPERATORS = [
        'gt' => ['label' => 'Greater than', 'symbol' => '>', 'needs_second' => false],
        'gte' => ['label' => 'Greater than or equal', 'symbol' => '>=', 'needs_second' => false],
        'lt' => ['label' => 'Less than', 'symbol' => '<', 'needs_second' => false],
        'lte' => ['label' => 'Less than or equal', 'symbol' => '<=', 'needs_second' => false],
        'eq' => ['label' => 'Equal to', 'symbol' => '=', 'needs_second' => false],
        'neq' => ['label' => 'Not equal to', 'symbol' => '!=', 'needs_second' => false],
        'between' => ['label' => 'Between (inclusive)', 'symbol' => 'between', 'needs_second' => true],
    ];

    /**
     * Only these fields can be used in a rule. Each one resolves to a recorded
     * LMS value, so an administrator cannot invent a signal that is not stored.
     */
    public const FIELDS = [
        'quiz_score' => [
            'label' => 'Quiz & exam average',
            'group' => 'Academic',
            'unit' => '%',
            'min' => 0,
            'max' => 100,
            'step' => 0.01,
            'source' => 'Graded quiz/exam attempts and released LMS grade items',
        ],
        'assignment_rate' => [
            'label' => 'Assignment completion',
            'group' => 'Assignments',
            'unit' => '%',
            'min' => 0,
            'max' => 100,
            'step' => 0.01,
            'source' => 'Submitted published assignments in active classes',
        ],
        'lesson_progress' => [
            'label' => 'Lesson progress',
            'group' => 'Academic',
            'unit' => '%',
            'min' => 0,
            'max' => 100,
            'step' => 0.01,
            'source' => 'Saved course progress across active classes',
        ],
        'attendance_rate' => [
            'label' => 'Attendance rate',
            'group' => 'Attendance',
            'unit' => '%',
            'min' => 0,
            'max' => 100,
            'step' => 0.01,
            'source' => 'Present and late attendance records',
        ],
        'study_streak' => [
            'label' => 'Learning streak',
            'group' => 'Engagement',
            'unit' => ' days',
            'min' => 0,
            'max' => 30,
            'step' => 1,
            'source' => 'Consecutive days with completed lesson activity',
        ],
        'study_hours' => [
            'label' => 'Recorded study hours',
            'group' => 'Engagement',
            'unit' => ' hrs',
            'min' => 0,
            'max' => 20,
            'step' => 0.01,
            'source' => 'Time recorded on lessons, or the latest check-in',
        ],
        'missing_assignments' => [
            'label' => 'Missing assignments',
            'group' => 'Assignments',
            'unit' => '',
            'min' => 0,
            'max' => 500,
            'step' => 1,
            'source' => 'Published assignments without a completed submission',
        ],
        'overdue_assignments' => [
            'label' => 'Overdue assignments',
            'group' => 'Assignments',
            'unit' => '',
            'min' => 0,
            'max' => 500,
            'step' => 1,
            'source' => 'Past-due assignments without a completed submission',
        ],
        'absent_count' => [
            'label' => 'Absences',
            'group' => 'Attendance',
            'unit' => '',
            'min' => 0,
            'max' => 500,
            'step' => 1,
            'source' => 'Attendance records marked absent',
        ],
        'late_count' => [
            'label' => 'Late arrivals',
            'group' => 'Attendance',
            'unit' => '',
            'min' => 0,
            'max' => 500,
            'step' => 1,
            'source' => 'Attendance records marked late',
        ],
        'active_classes' => [
            'label' => 'Active classes',
            'group' => 'Enrollment',
            'unit' => '',
            'min' => 0,
            'max' => 100,
            'step' => 1,
            'source' => 'Section-scoped active classes for this student',
        ],
    ];

    public function __construct(private StudentAiTrainerService $trainer) {}

    public function fieldOptions(): array
    {
        return self::FIELDS;
    }

    public function operatorOptions(): array
    {
        return self::OPERATORS;
    }

    public function logicOptions(): array
    {
        return [
            self::LOGIC_AND => 'All conditions (AND)',
            self::LOGIC_OR => 'Any condition (OR)',
        ];
    }

    /**
     * Live values and availability for one student. The heavy lifting is reused
     * from the existing trainer so the rule engine and the readiness score can
     * never disagree about the same record.
     */
    public function buildContext(User $student, array $overrides = []): array
    {
        $state = $this->trainer->extractFeatureState($student);
        $evidence = $state['evidence'];

        $values = [
            'quiz_score' => (float) ($state['features']['quiz_score'] ?? 0),
            'assignment_rate' => (float) ($state['features']['assignment_rate'] ?? 0),
            'lesson_progress' => (float) ($state['features']['lesson_progress'] ?? 0),
            'attendance_rate' => (float) ($state['features']['attendance_rate'] ?? 0),
            'study_streak' => (float) ($state['features']['study_streak'] ?? 0),
            'study_hours' => (float) ($state['features']['study_hours'] ?? 0),
            'missing_assignments' => (float) ($evidence['missing_assignments'] ?? 0),
            'overdue_assignments' => (float) ($evidence['overdue_assignments'] ?? 0),
            'absent_count' => (float) ($evidence['absent_count'] ?? 0),
            'late_count' => (float) ($evidence['late_count'] ?? 0),
            'active_classes' => (float) ($evidence['active_classes'] ?? 0),
        ];

        $availability = [
            'quiz_score' => (bool) ($state['availability']['quiz_score'] ?? false),
            'assignment_rate' => (bool) ($state['availability']['assignment_rate'] ?? false),
            'lesson_progress' => (bool) ($state['availability']['lesson_progress'] ?? false),
            'attendance_rate' => (bool) ($state['availability']['attendance_rate'] ?? false),
            'study_streak' => (bool) ($state['availability']['study_streak'] ?? false),
            'study_hours' => (bool) ($state['availability']['study_hours'] ?? false),
            'missing_assignments' => (int) ($evidence['published_assignments'] ?? 0) > 0,
            'overdue_assignments' => (int) ($evidence['published_assignments'] ?? 0) > 0,
            'absent_count' => (int) ($evidence['attendance_records'] ?? 0) > 0,
            'late_count' => (int) ($evidence['attendance_records'] ?? 0) > 0,
            'active_classes' => true,
        ];

        foreach ($overrides as $field => $value) {
            if (array_key_exists($field, self::FIELDS) && is_numeric($value)) {
                $values[$field] = (float) $value;
                $availability[$field] = true;
            }
        }

        return [
            'values' => $values,
            'availability' => $availability,
            'evidence' => $evidence,
        ];
    }

    /**
     * Values supplied by the test console are already explicit, so every field
     * is treated as available. No database record is touched.
     */
    public function manualContext(array $overrides): array
    {
        $values = [];
        foreach (self::FIELDS as $field => $meta) {
            $values[$field] = array_key_exists($field, $overrides) && is_numeric($overrides[$field])
                ? (float) $overrides[$field]
                : 0.0;
        }

        return [
            'values' => $values,
            'availability' => array_fill_keys(array_keys(self::FIELDS), true),
            'evidence' => ['manual_test' => 1],
        ];
    }

    /**
     * Evaluate every supplied rule against one context.
     *
     * @param  array{values: array<string, float>, availability: array<string, bool>, evidence: array<string, mixed>}  $context
     * @param  Collection<int, AiRule>|null  $rules
     * @return array{rules: array<int, array<string, mixed>>, matched: array<int, array<string, mixed>>, applied: array<int, array<string, mixed>>, summary: array<string, mixed>, context: array<string, mixed>}
     */
    public function evaluateContext(array $context, ?Collection $rules = null): array
    {
        $rules ??= $this->enabledRules();
        $rules = $rules
            ->sort(fn (AiRule $a, AiRule $b): int => ($b->priority <=> $a->priority) ?: ($a->id <=> $b->id))
            ->values();
        $seenConflictGroups = [];
        $results = [];

        foreach ($rules as $rule) {
            $started = microtime(true);
            $evaluation = $this->evaluateRule($rule, $context);
            $evaluation['duration_ms'] = (int) round((microtime(true) - $started) * 1000);

            $applied = $evaluation['matched'];
            $suppressedBy = null;

            if ($applied && $rule->conflict_group) {
                if (isset($seenConflictGroups[$rule->conflict_group])) {
                    $applied = false;
                    $suppressedBy = $seenConflictGroups[$rule->conflict_group];
                } else {
                    $seenConflictGroups[$rule->conflict_group] = $rule->id;
                }
            }

            $evaluation['applied'] = $applied;
            $evaluation['suppressed_by'] = $suppressedBy;

            if ($suppressedBy !== null) {
                $winner = $rules->firstWhere('id', $suppressedBy);
                $evaluation['explanation'] .= sprintf(
                    ' Matched, but not applied: %s already claimed conflict group "%s" at a higher priority.',
                    $winner?->name ?? ('rule #'.$suppressedBy),
                    $rule->conflict_group
                );
            }

            $results[] = $evaluation;
        }

        $matched = array_values(array_filter($results, fn (array $result): bool => $result['matched']));
        $applied = array_values(array_filter($results, fn (array $result): bool => $result['applied']));

        return [
            'rules' => $results,
            'matched' => $matched,
            'applied' => $applied,
            'summary' => [
                'rules_evaluated' => count($results),
                'rules_matched' => count($matched),
                'rules_applied' => count($applied),
                'outcomes' => array_values(array_filter(array_map(
                    fn (array $result): ?string => $result['applied'] ? $result['outcome_label'] : null,
                    $results
                ))),
            ],
            'context' => $context,
        ];
    }

    /**
     * @param  array{values: array<string, float>, availability: array<string, bool>}  $context
     * @return array<string, mixed>
     */
    public function evaluateRule(AiRule $rule, array $context): array
    {
        $values = $context['values'] ?? [];
        $availability = $context['availability'] ?? [];
        $conditionResults = [];
        $passedCount = 0;
        $availableCount = 0;
        $blockedByMissingData = false;

        foreach ($rule->conditions as $condition) {
            $meta = self::FIELDS[$condition->field] ?? null;
            $fieldLabel = $meta['label'] ?? ucfirst(str_replace('_', ' ', (string) $condition->field));
            $available = (bool) ($availability[$condition->field] ?? false);
            $actual = (float) ($values[$condition->field] ?? 0);
            $passed = $available && $this->compare($actual, $condition->operator, (float) $condition->value, $condition->value2);

            if ($available) {
                $availableCount++;
            } else {
                $blockedByMissingData = true;
            }

            if ($passed) {
                $passedCount++;
            }

            $conditionResults[] = [
                'field' => $condition->field,
                'label' => $fieldLabel,
                'operator' => $condition->operator,
                'operator_label' => self::OPERATORS[$condition->operator]['label'] ?? $condition->operator,
                'operator_symbol' => self::OPERATORS[$condition->operator]['symbol'] ?? $condition->operator,
                'value' => (float) $condition->value,
                'value2' => $condition->value2 !== null ? (float) $condition->value2 : null,
                'actual' => $actual,
                'available' => $available,
                'passed' => $passed,
                'text' => $this->conditionSentence($meta, $fieldLabel, $actual, $condition, $passed, $available),
            ];
        }

        $conditionCount = count($conditionResults);
        $logic = $rule->logic_operator === self::LOGIC_OR ? self::LOGIC_OR : self::LOGIC_AND;

        $matched = $conditionCount > 0 && ($logic === self::LOGIC_OR
            ? $passedCount > 0
            : ! $blockedByMissingData && $passedCount === $conditionCount);

        $summary = match (true) {
            $conditionCount === 0 => 'No conditions configured, so the rule cannot match.',
            $logic === self::LOGIC_OR => sprintf(
                '%d of %d conditions passed. OR rules match when any condition passes.%s',
                $passedCount,
                $conditionCount,
                $blockedByMissingData ? ' Conditions without recorded data were ignored.' : ''
            ),
            $blockedByMissingData => sprintf(
                '%d of %d conditions passed, but at least one field has no recorded data yet. The rule was skipped to avoid a false decision.',
                $passedCount,
                $conditionCount
            ),
            default => sprintf(
                '%d of %d conditions passed. AND rules match only when every condition passes.',
                $passedCount,
                $conditionCount
            ),
        };

        return [
            'rule_id' => $rule->id,
            'rule' => $rule,
            'name' => $rule->name,
            'code' => $rule->code,
            'category' => $rule->category,
            'category_label' => $rule->categoryLabel(),
            'priority' => $rule->priority,
            'logic_operator' => $logic,
            'matched' => $matched,
            'applied' => false,
            'suppressed_by' => null,
            'outcome_label' => $rule->outcome_label,
            'outcome_message' => $rule->outcome_message,
            'recommendation' => $rule->recommendation,
            'explanation' => $summary,
            'passed_conditions' => $passedCount,
            'condition_count' => $conditionCount,
            'available_conditions' => $availableCount,
            'condition_results' => $conditionResults,
            'context' => $this->usedValues($rule, $values),
            'duration_ms' => 0,
        ];
    }

    /**
     * Run the enabled rules for one student and (optionally) persist every
     * decision as an execution result.
     */
    public function evaluateForStudent(User $student, ?AiRuleExecution $execution = null, ?array $overrides = null): array
    {
        $context = $overrides === null
            ? $this->buildContext($student)
            : $this->manualContext($overrides);

        $evaluation = $this->evaluateContext($context, $this->enabledRules());

        if ($execution !== null) {
            foreach ($evaluation['rules'] as $result) {
                AiRuleEvaluationResult::create([
                    'execution_id' => $execution->id,
                    'rule_id' => $result['rule_id'],
                    'student_id' => $student->id,
                    'matched' => $result['matched'],
                    'applied' => $result['applied'],
                    'outcome_label' => $result['outcome_label'],
                    'explanation' => $result['explanation'],
                    'condition_results' => $result['condition_results'],
                    'context' => $result['context'],
                    'duration_ms' => $result['duration_ms'],
                ]);
            }
        }

        return $evaluation;
    }

    /**
     * Execute the rule book for every active student, or one student, and keep
     * the run header plus per-rule decisions. A failed run is recorded rather
     * than silently swallowed.
     */
    public function run(?User $triggeredBy = null, ?User $student = null): AiRuleExecution
    {
        $startedAt = now();
        $execution = AiRuleExecution::create([
            'triggered_by' => $triggeredBy?->id,
            'student_id' => $student?->id,
            'scope' => $student !== null ? 'single_student' : 'all_students',
            'status' => 'running',
            'started_at' => $startedAt,
        ]);

        $timer = microtime(true);
        $studentsEvaluated = 0;
        $rulesMatched = 0;
        $rulesEvaluated = 0;
        $perRule = [];
        $outcomes = [];

        try {
            $students = $student !== null
                ? collect([$student])
                : User::query()
                    ->where('status', 'active')
                    ->whereHas('role', fn ($query) => $query->where('slug', Role::STUDENT))
                    ->orderBy('id')
                    ->get();

            foreach ($students as $learner) {
                $evaluation = $this->evaluateForStudent($learner, $execution);
                $studentsEvaluated++;
                $rulesEvaluated += $evaluation['summary']['rules_evaluated'];
                $rulesMatched += count($evaluation['matched']);

                foreach ($evaluation['rules'] as $result) {
                    $key = (string) $result['rule_id'];
                    $perRule[$key] ??= [
                        'rule_id' => $result['rule_id'],
                        'name' => $result['name'],
                        'code' => $result['code'],
                        'matched' => 0,
                        'applied' => 0,
                    ];
                    if ($result['matched']) {
                        $perRule[$key]['matched']++;
                    }
                    if ($result['applied']) {
                        $perRule[$key]['applied']++;
                        if ($result['outcome_label']) {
                            $outcomes[$result['outcome_label']] = ($outcomes[$result['outcome_label']] ?? 0) + 1;
                        }
                    }
                }
            }

            $duration = (int) round((microtime(true) - $timer) * 1000);

            $execution->update([
                'status' => 'completed',
                'rules_evaluated' => $rulesEvaluated,
                'rules_matched' => $rulesMatched,
                'students_evaluated' => $studentsEvaluated,
                'duration_ms' => $duration,
                'summary' => [
                    'rules' => array_values($perRule),
                    'outcomes' => $outcomes,
                ],
                'finished_at' => now(),
            ]);

            AuditLog::create([
                'user_id' => $triggeredBy?->id,
                'action' => 'ai_rules_executed',
                'resource_type' => AiRuleExecution::class,
                'resource_id' => $execution->id,
                'new_values' => [
                    'scope' => $execution->scope,
                    'students' => $studentsEvaluated,
                    'rules_evaluated' => $rulesEvaluated,
                    'rules_matched' => $rulesMatched,
                    'duration_ms' => $duration,
                ],
            ]);
        } catch (\Throwable $exception) {
            $execution->update([
                'status' => 'failed',
                'duration_ms' => (int) round((microtime(true) - $timer) * 1000),
                'error_message' => $exception->getMessage(),
                'finished_at' => now(),
            ]);
        }

        return $execution->fresh();
    }

    /**
     * @return Collection<int, AiRule>
     */
    public function enabledRules(): Collection
    {
        return AiRule::query()
            ->enabled()
            ->with('conditions')
            ->orderByDesc('priority')
            ->orderBy('id')
            ->get();
    }

    public function compare(float $actual, string $operator, float $value, ?float $value2 = null): bool
    {
        return match ($operator) {
            'gt' => $actual > $value,
            'gte' => $actual >= $value,
            'lt' => $actual < $value,
            'lte' => $actual <= $value,
            'eq' => abs($actual - $value) < 0.005,
            'neq' => abs($actual - $value) >= 0.005,
            'between' => $value2 !== null && $actual >= min($value, $value2) && $actual <= max($value, $value2),
            default => false,
        };
    }

    public function formatValue(?array $meta, float $value): string
    {
        $decimals = ($meta['step'] ?? 1) >= 1 ? 0 : 2;
        $formatted = number_format($value, $decimals, '.', ',');
        $unit = (string) ($meta['unit'] ?? '');

        return $formatted.$unit;
    }

    private function conditionSentence(?array $meta, string $label, float $actual, $condition, bool $passed, bool $available): string
    {
        if (! $available) {
            return sprintf('%s has no recorded data yet; the condition was skipped.', $label);
        }

        $operator = self::OPERATORS[$condition->operator]['symbol'] ?? $condition->operator;

        if ($condition->operator === 'between') {
            $threshold = $this->formatValue($meta, (float) $condition->value)
                .' and '.$this->formatValue($meta, (float) $condition->value2);
        } else {
            $threshold = $this->formatValue($meta, (float) $condition->value);
        }

        return sprintf(
            '%s is %s; the rule needs %s %s — %s.',
            $label,
            $this->formatValue($meta, $actual),
            $operator,
            $threshold,
            $passed ? 'met' : 'not met'
        );
    }

    /**
     * @param  array<string, float>  $values
     * @return array<string, float>
     */
    private function usedValues(AiRule $rule, array $values): array
    {
        $used = [];
        foreach ($rule->conditions as $condition) {
            $used[$condition->field] = (float) ($values[$condition->field] ?? 0);
        }

        return $used;
    }
}
