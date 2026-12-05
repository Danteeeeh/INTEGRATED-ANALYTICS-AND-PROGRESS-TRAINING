<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AiRuleRequest;
use App\Models\AiRule;
use App\Models\AiRuleCondition;
use App\Models\AiRuleConfigurationHistory;
use App\Models\AiRuleEvaluationResult;
use App\Models\AiRuleExecution;
use App\Services\AuditService;
use App\Services\RuleEngineService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AiRuleController extends Controller
{
    public function __construct(
        private RuleEngineService $engine,
        private AuditService $audit,
    ) {}

    public function index(Request $request): View
    {
        $query = AiRule::query()
            ->withCount('conditions')
            ->withCount([
                'evaluationResults as matched_results_count' => fn ($q) => $q->where('matched', true),
                'evaluationResults as applied_results_count' => fn ($q) => $q->where('applied', true),
            ])
            ->with('updater');

        if ($request->filled('search')) {
            $search = trim($request->string('search')->toString());
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('outcome_label', 'like', "%{$search}%");
            });
        }

        if ($request->filled('category')) {
            $query->where('category', $request->string('category')->toString());
        }

        if ($request->filled('status')) {
            $request->string('status')->toString() === 'enabled'
                ? $query->where('enabled', true)
                : $query->where('enabled', false);
        }

        $rules = $query->orderByDesc('priority')->orderBy('id')->paginate(15)->withQueryString();

        $stats = [
            'total_rules' => AiRule::count(),
            'enabled_rules' => AiRule::where('enabled', true)->count(),
            'conditions' => AiRuleCondition::count(),
            'executions' => AiRuleExecution::count(),
            'decisions' => AiRuleEvaluationResult::count(),
            'applied_decisions' => AiRuleEvaluationResult::where('applied', true)->count(),
        ];

        $lastExecution = AiRuleExecution::with('triggeredBy')->latest('id')->first();

        $recentExecutions = AiRuleExecution::with(['triggeredBy', 'student'])
            ->withCount(['results as matched_results_count' => fn ($q) => $q->where('matched', true)])
            ->latest('id')
            ->limit(5)
            ->get();

        $recentHistory = AiRuleConfigurationHistory::with(['rule', 'user'])
            ->latest('id')
            ->limit(8)
            ->get();

        return view('admin.ai-rules.index', [
            'rules' => $rules,
            'stats' => $stats,
            'lastExecution' => $lastExecution,
            'recentExecutions' => $recentExecutions,
            'recentHistory' => $recentHistory,
            'categories' => AiRule::CATEGORY_LABELS,
            'activeNav' => 'ai_rules',
        ]);
    }

    public function create(): View
    {
        return view('admin.ai-rules.form', $this->formData(null));
    }

    public function store(AiRuleRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $rule = DB::transaction(function () use ($validated, $request): AiRule {
            $rule = AiRule::create([
                'name' => $validated['name'],
                'code' => $validated['code'],
                'description' => $validated['description'] ?? null,
                'category' => $validated['category'],
                'logic_operator' => $validated['logic_operator'],
                'priority' => (int) $validated['priority'],
                'enabled' => $request->boolean('enabled'),
                'action_type' => $validated['action_type'],
                'outcome_label' => $validated['outcome_label'],
                'outcome_message' => $validated['outcome_message'] ?? null,
                'recommendation' => $validated['recommendation'] ?? null,
                'conflict_group' => $validated['conflict_group'] ?? null,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            $this->syncConditions($rule, $validated['conditions']);
            $this->recordHistory($rule, 'created', null, $this->snapshot($rule->fresh('conditions')));

            return $rule;
        });

        $this->audit->log(
            $request->user(),
            'ai_rule_created',
            AiRule::class,
            $rule->id,
            null,
            $this->snapshot($rule->fresh('conditions')),
            $request
        );

        return redirect()
            ->route('admin.ai-rules.index')
            ->with('success', 'Rule "'.$rule->name.'" created. It is '.($rule->enabled ? 'active' : 'disabled').'.');
    }

    public function edit(AiRule $aiRule): View
    {
        return view('admin.ai-rules.form', $this->formData($aiRule->load('conditions')));
    }

    public function update(AiRuleRequest $request, AiRule $aiRule): RedirectResponse
    {
        $validated = $request->validated();
        $before = $this->snapshot($aiRule->load('conditions'));

        DB::transaction(function () use ($validated, $request, $aiRule, $before): void {
            $aiRule->update([
                'name' => $validated['name'],
                'code' => $validated['code'],
                'description' => $validated['description'] ?? null,
                'category' => $validated['category'],
                'logic_operator' => $validated['logic_operator'],
                'priority' => (int) $validated['priority'],
                'enabled' => $request->boolean('enabled'),
                'action_type' => $validated['action_type'],
                'outcome_label' => $validated['outcome_label'],
                'outcome_message' => $validated['outcome_message'] ?? null,
                'recommendation' => $validated['recommendation'] ?? null,
                'conflict_group' => $validated['conflict_group'] ?? null,
                'updated_by' => $request->user()->id,
            ]);

            $this->syncConditions($aiRule, $validated['conditions']);
            $this->recordHistory($aiRule, 'updated', $before, $this->snapshot($aiRule->fresh('conditions')));
        });

        $after = $this->snapshot($aiRule->fresh('conditions'));

        $this->audit->log($request->user(), 'ai_rule_updated', AiRule::class, $aiRule->id, $before, $after, $request);

        return redirect()
            ->route('admin.ai-rules.index')
            ->with('success', 'Rule "'.$aiRule->name.'" updated. The next run uses the new thresholds.');
    }

    public function destroy(Request $request, AiRule $aiRule): RedirectResponse
    {
        $before = $this->snapshot($aiRule->load('conditions'));

        DB::transaction(function () use ($aiRule, $before): void {
            $aiRule->delete();
            $this->recordHistory($aiRule, 'deleted', $before, null);
        });

        $this->audit->log($request->user(), 'ai_rule_deleted', AiRule::class, $aiRule->id, $before, null, $request);

        return redirect()
            ->route('admin.ai-rules.index')
            ->with('success', 'Rule "'.$aiRule->name.'" archived. Its execution history is preserved.');
    }

    public function toggle(Request $request, AiRule $aiRule): RedirectResponse
    {
        $before = ['enabled' => $aiRule->enabled];
        $aiRule->update([
            'enabled' => ! $aiRule->enabled,
            'updated_by' => $request->user()->id,
        ]);
        $after = ['enabled' => $aiRule->fresh()->enabled];

        $this->recordHistory($aiRule, $after['enabled'] ? 'enabled' : 'disabled', $before, $after);
        $this->audit->log(
            $request->user(),
            $after['enabled'] ? 'ai_rule_enabled' : 'ai_rule_disabled',
            AiRule::class,
            $aiRule->id,
            $before,
            $after,
            $request
        );

        return redirect()
            ->back()
            ->with('success', 'Rule "'.$aiRule->name.'" is now '.($after['enabled'] ? 'active' : 'disabled').'.');
    }

    public function testForm(Request $request): View
    {
        $rules = AiRule::with('conditions')->orderByDesc('priority')->orderBy('id')->get();
        $defaults = [];
        foreach (RuleEngineService::FIELDS as $field => $meta) {
            $defaults[$field] = $this->sampleValue($field, $meta);
        }

        return view('admin.ai-rules.test', [
            'rules' => $rules,
            'fields' => RuleEngineService::FIELDS,
            'defaults' => $defaults,
            'results' => null,
            'selectedRuleIds' => array_map('intval', (array) $request->input('rule_ids', [])),
            'activeNav' => 'ai_rules',
        ]);
    }

    public function runTest(Request $request): View
    {
        $rules = ['values' => ['required', 'array']];
        foreach (RuleEngineService::FIELDS as $field => $meta) {
            $rules['values.'.$field] = ['nullable', 'numeric', 'min:'.$meta['min'], 'max:'.$meta['max']];
        }
        $rules['rule_ids'] = ['nullable', 'array'];
        $rules['rule_ids.*'] = ['integer', 'exists:ai_rules,id'];

        $validated = $request->validate($rules, [
            'values.required' => 'Enter at least one value to test.',
        ]);

        $values = $validated['values'] ?? [];
        $selectedIds = array_map('intval', $validated['rule_ids'] ?? []);

        $ruleQuery = AiRule::query()->with('conditions')->orderByDesc('priority')->orderBy('id');
        if ($selectedIds !== []) {
            $ruleQuery->whereIn('id', $selectedIds);
        }
        $rulesToTest = $ruleQuery->get();

        $evaluation = $this->engine->evaluateContext(
            $this->engine->manualContext($values),
            $rulesToTest
        );

        $allRules = AiRule::with('conditions')->orderByDesc('priority')->orderBy('id')->get();

        return view('admin.ai-rules.test', [
            'rules' => $allRules,
            'fields' => RuleEngineService::FIELDS,
            'defaults' => array_merge(
                array_fill_keys(array_keys(RuleEngineService::FIELDS), 0),
                array_map(fn ($value) => is_numeric($value) ? (float) $value : 0, $values)
            ),
            'results' => $evaluation,
            'selectedRuleIds' => $selectedIds,
            'testedCount' => $rulesToTest->count(),
            'activeNav' => 'ai_rules',
        ]);
    }

    public function history(Request $request): View
    {
        $query = AiRuleExecution::with(['triggeredBy', 'student'])
            ->withCount([
                'results as result_count',
                'results as matched_results_count' => fn ($q) => $q->where('matched', true),
                'results as applied_results_count' => fn ($q) => $q->where('applied', true),
            ]);

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('scope')) {
            $query->where('scope', $request->string('scope')->toString());
        }

        if ($request->filled('search')) {
            $search = trim($request->string('search')->toString());
            $query->where(function ($q) use ($search): void {
                $q->whereHas('triggeredBy', fn ($uq) => $uq->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%"))
                    ->orWhereHas('student', fn ($uq) => $uq->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $executions = $query->latest('id')->paginate(20)->withQueryString();

        return view('admin.ai-rules.history', [
            'executions' => $executions,
            'activeNav' => 'ai_rules',
        ]);
    }

    public function configurationHistory(Request $request): View
    {
        $query = AiRuleConfigurationHistory::with(['rule', 'user']);

        if ($request->filled('action')) {
            $query->where('action', $request->string('action')->toString());
        }

        if ($request->filled('search')) {
            $search = trim($request->string('search')->toString());
            $query->where(function ($q) use ($search): void {
                $q->whereHas('rule', fn ($rq) => $rq->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%"))
                    ->orWhereHas('user', fn ($uq) => $uq->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $history = $query->latest('id')->paginate(25)->withQueryString();

        $stats = [
            'total' => AiRuleConfigurationHistory::count(),
            'created' => AiRuleConfigurationHistory::where('action', 'created')->count(),
            'updated' => AiRuleConfigurationHistory::where('action', 'updated')->count(),
            'archived' => AiRuleConfigurationHistory::where('action', 'deleted')->count(),
        ];

        return view('admin.ai-rules.configuration-history', [
            'history' => $history,
            'stats' => $stats,
            'actions' => ['created', 'updated', 'enabled', 'disabled', 'deleted'],
            'activeNav' => 'ai_rules',
        ]);
    }

    public function showHistory(AiRuleExecution $execution): View
    {
        $execution->load([
            'triggeredBy',
            'student',
            'results.rule',
            'results.student',
        ]);

        return view('admin.ai-rules.history-show', [
            'execution' => $execution,
            'activeNav' => 'ai_rules',
        ]);
    }

    public function analytics(): View
    {
        $rules = AiRule::query()
            ->withCount([
                'evaluationResults as evaluations_count',
                'evaluationResults as matched_count' => fn ($q) => $q->where('matched', true),
                'evaluationResults as applied_count' => fn ($q) => $q->where('applied', true),
            ])
            ->orderByDesc('priority')
            ->orderBy('id')
            ->get();

        $totalEvaluations = (int) $rules->sum('evaluations_count');
        $totalMatched = (int) $rules->sum('matched_count');
        $totalApplied = (int) $rules->sum('applied_count');

        $byCategory = AiRule::query()
            ->select('category', DB::raw('COUNT(*) as rules'))
            ->groupBy('category')
            ->orderByDesc('rules')
            ->get();

        $outcomes = AiRuleEvaluationResult::query()
            ->select('outcome_label', DB::raw('COUNT(*) as total'))
            ->where('applied', true)
            ->whereNotNull('outcome_label')
            ->groupBy('outcome_label')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        $recentExecutions = AiRuleExecution::with('triggeredBy')
            ->latest('id')
            ->limit(5)
            ->get();

        $lastExecution = $recentExecutions->first();

        return view('admin.ai-rules.analytics', [
            'rules' => $rules,
            'byCategory' => $byCategory,
            'outcomes' => $outcomes,
            'recentExecutions' => $recentExecutions,
            'lastExecution' => $lastExecution,
            'totalEvaluations' => $totalEvaluations,
            'totalMatched' => $totalMatched,
            'totalApplied' => $totalApplied,
            'matchRate' => $totalEvaluations > 0 ? round(($totalMatched / $totalEvaluations) * 100, 1) : 0.0,
            'applyRate' => $totalMatched > 0 ? round(($totalApplied / $totalMatched) * 100, 1) : 0.0,
            'activeNav' => 'ai_rules',
        ]);
    }

    public function run(Request $request): RedirectResponse
    {
        $execution = $this->engine->run($request->user());

        if ($execution->status === 'failed') {
            return redirect()
                ->route('admin.ai-rules.history.show', $execution)
                ->with('error', 'Rule execution failed: '.$execution->error_message);
        }

        return redirect()
            ->route('admin.ai-rules.history.show', $execution)
            ->with('success', sprintf(
                'Rules executed for %d student%s. %d rule decision%s recorded in %d ms.',
                $execution->students_evaluated,
                $execution->students_evaluated === 1 ? '' : 's',
                $execution->rules_matched,
                $execution->rules_matched === 1 ? '' : 's',
                $execution->duration_ms
            ));
    }

    private function formData(?AiRule $rule): array
    {
        return [
            'rule' => $rule,
            'categories' => AiRule::CATEGORY_LABELS,
            'actions' => AiRule::ACTION_LABELS,
            'logicOptions' => $this->engine->logicOptions(),
            'fields' => RuleEngineService::FIELDS,
            'operators' => RuleEngineService::OPERATORS,
            'activeNav' => 'ai_rules',
        ];
    }

    /**
     * Replace the condition set in one transaction. Sort order is the row order
     * shown in the builder, so the explanation reads the same way every run.
     */
    private function syncConditions(AiRule $rule, array $conditions): void
    {
        $rule->conditions()->delete();

        foreach (array_values($conditions) as $index => $condition) {
            $rule->conditions()->create([
                'field' => $condition['field'],
                'operator' => $condition['operator'],
                'value' => (float) $condition['value'],
                'value2' => $condition['operator'] === 'between' ? (float) $condition['value2'] : null,
                'sort_order' => $index,
            ]);
        }
    }

    private function snapshot(AiRule $rule): array
    {
        $conditions = $rule->relationLoaded('conditions')
            ? $rule->conditions
            : $rule->conditions()->get();

        return [
            'name' => $rule->name,
            'code' => $rule->code,
            'description' => $rule->description,
            'category' => $rule->category,
            'logic_operator' => $rule->logic_operator,
            'priority' => $rule->priority,
            'enabled' => $rule->enabled,
            'action_type' => $rule->action_type,
            'outcome_label' => $rule->outcome_label,
            'outcome_message' => $rule->outcome_message,
            'recommendation' => $rule->recommendation,
            'conflict_group' => $rule->conflict_group,
            'conditions' => $conditions->map(fn (AiRuleCondition $condition): array => [
                'field' => $condition->field,
                'operator' => $condition->operator,
                'value' => (float) $condition->value,
                'value2' => $condition->value2 !== null ? (float) $condition->value2 : null,
            ])->values()->all(),
        ];
    }

    private function recordHistory(AiRule $rule, string $action, ?array $before, ?array $after): void
    {
        AiRuleConfigurationHistory::create([
            'rule_id' => $rule->id,
            'user_id' => auth()->id(),
            'action' => $action,
            'changes' => array_filter([
                'before' => $before,
                'after' => $after,
            ], fn ($value) => $value !== null),
        ]);
    }

    private function sampleValue(string $field, array $meta): float
    {
        return match ($field) {
            'quiz_score' => 78.0,
            'assignment_rate' => 82.0,
            'lesson_progress' => 68.0,
            'attendance_rate' => 88.0,
            'study_streak' => 5.0,
            'study_hours' => 4.5,
            'missing_assignments', 'absent_count', 'late_count' => 1.0,
            'overdue_assignments' => 0.0,
            'active_classes' => 4.0,
            default => (float) $meta['min'],
        };
    }
}
