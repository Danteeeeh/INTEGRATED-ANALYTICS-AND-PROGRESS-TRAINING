<?php

namespace Tests\Feature;

use App\Models\AiRule;
use App\Models\AiRuleCondition;
use App\Models\AiRuleConfigurationHistory;
use App\Models\AiRuleEvaluationResult;
use App\Models\AiRuleExecution;
use App\Models\User;
use App\Services\RuleEngineService;
use Database\Seeders\AiRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The rule console must stay deterministic: fixed thresholds, published
 * priority, explicit conflict groups, and a stored explanation for every run.
 */
class AiRuleEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_supported_operator_has_a_stable_result(): void
    {
        $engine = app(RuleEngineService::class);

        $cases = [
            ['gt', 80.0, 75.0, null, true],
            ['gt', 75.0, 75.0, null, false],
            ['gte', 75.0, 75.0, null, true],
            ['lt', 70.0, 75.0, null, true],
            ['lt', 75.0, 75.0, null, false],
            ['lte', 75.0, 75.0, null, true],
            ['eq', 75.0, 75.0, null, true],
            ['eq', 75.01, 75.0, null, false],
            ['neq', 75.01, 75.0, null, true],
            ['between', 75.0, 75.0, 85.0, true],
            ['between', 85.0, 75.0, 85.0, true],
            ['between', 86.0, 75.0, 85.0, false],
        ];

        foreach ($cases as [$operator, $actual, $value, $value2, $expected]) {
            $this->assertSame(
                $expected,
                $engine->compare($actual, $operator, $value, $value2),
                sprintf('%s %s %s should be %s', $actual, $operator, $value, $expected ? 'true' : 'false')
            );
        }
    }

    public function test_and_rules_require_every_condition(): void
    {
        $rule = $this->makeRule([
            ['field' => 'quiz_score', 'operator' => 'gte', 'value' => 80],
            ['field' => 'attendance_rate', 'operator' => 'gte', 'value' => 80],
        ], ['logic_operator' => AiRule::LOGIC_AND]);

        $engine = app(RuleEngineService::class);
        $context = $engine->manualContext(['quiz_score' => 90, 'attendance_rate' => 70]);
        $result = $engine->evaluateContext($context, collect([$rule]));

        $this->assertFalse($result['rules'][0]['matched']);
        $this->assertStringContainsString('1 of 2 conditions passed', $result['rules'][0]['explanation']);
        $this->assertStringContainsString('AND rules match only when every condition passes', $result['rules'][0]['explanation']);

        $context = $engine->manualContext(['quiz_score' => 90, 'attendance_rate' => 90]);
        $result = $engine->evaluateContext($context, collect([$rule]));

        $this->assertTrue($result['rules'][0]['matched']);
        $this->assertStringContainsString('2 of 2 conditions passed', $result['rules'][0]['explanation']);
    }

    public function test_or_rules_match_when_any_condition_passes(): void
    {
        $rule = $this->makeRule([
            ['field' => 'quiz_score', 'operator' => 'lt', 'value' => 60],
            ['field' => 'attendance_rate', 'operator' => 'lt', 'value' => 75],
        ], ['logic_operator' => AiRule::LOGIC_OR]);

        $engine = app(RuleEngineService::class);
        $context = $engine->manualContext(['quiz_score' => 55, 'attendance_rate' => 90]);
        $result = $engine->evaluateContext($context, collect([$rule]));

        $this->assertTrue($result['rules'][0]['matched']);
        $this->assertStringContainsString('OR rules match when any condition passes', $result['rules'][0]['explanation']);
    }

    public function test_priority_and_conflict_groups_apply_only_the_highest_rule(): void
    {
        $high = $this->makeRule(
            [['field' => 'quiz_score', 'operator' => 'lt', 'value' => 80]],
            ['name' => 'High priority risk', 'code' => 'high-priority-risk', 'priority' => 200, 'conflict_group' => 'risk']
        );
        $low = $this->makeRule(
            [['field' => 'quiz_score', 'operator' => 'lt', 'value' => 80]],
            ['name' => 'Low priority risk', 'code' => 'low-priority-risk', 'priority' => 10, 'conflict_group' => 'risk']
        );

        $engine = app(RuleEngineService::class);
        $context = $engine->manualContext(['quiz_score' => 50]);
        $result = $engine->evaluateContext($context);

        $this->assertCount(2, $result['rules']);
        $this->assertSame($high->id, $result['rules'][0]['rule_id']);
        $this->assertTrue($result['rules'][0]['applied']);
        $this->assertSame($low->id, $result['rules'][1]['rule_id']);
        $this->assertTrue($result['rules'][1]['matched']);
        $this->assertFalse($result['rules'][1]['applied']);
        $this->assertSame($high->id, $result['rules'][1]['suppressed_by']);
        $this->assertStringContainsString('already claimed conflict group', $result['rules'][1]['explanation']);
    }

    public function test_missing_lms_data_does_not_create_a_false_match(): void
    {
        $student = User::factory()->student()->create(['status' => 'active']);
        $rule = $this->makeRule([
            ['field' => 'attendance_rate', 'operator' => 'lt', 'value' => 75],
        ], ['code' => 'missing-data-attendance']);

        $engine = app(RuleEngineService::class);
        $result = $engine->evaluateForStudent($student);

        $this->assertCount(1, $result['rules']);
        $this->assertFalse($result['rules'][0]['matched']);
        $this->assertFalse($result['rules'][0]['condition_results'][0]['available']);
        $this->assertStringContainsString('no recorded data', $result['rules'][0]['explanation']);
        $this->assertStringContainsString('skipped', $result['rules'][0]['condition_results'][0]['text']);
        $this->assertSame($rule->id, $result['rules'][0]['rule_id']);
    }

    public function test_same_context_and_rules_always_produce_the_same_explanation(): void
    {
        $rule = $this->makeRule([
            ['field' => 'quiz_score', 'operator' => 'between', 'value' => 70, 'value2' => 80],
            ['field' => 'study_streak', 'operator' => 'gte', 'value' => 3],
        ], ['code' => 'stable-explanation']);

        $engine = app(RuleEngineService::class);
        $context = $engine->manualContext(['quiz_score' => 75, 'study_streak' => 4]);

        $first = $engine->evaluateContext($context, collect([$rule]));
        $second = $engine->evaluateContext($context, collect([$rule]));

        $this->assertSame($first['summary'], $second['summary']);
        $this->assertSame($first['rules'][0]['explanation'], $second['rules'][0]['explanation']);
        $this->assertSame(
            $first['rules'][0]['condition_results'],
            $second['rules'][0]['condition_results']
        );
        $this->assertTrue($first['rules'][0]['matched']);
    }

    public function test_invalid_rule_configuration_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.ai-rules.store'), $this->rulePayload([
                'conditions' => [],
            ]))
            ->assertSessionHasErrors('conditions');

        $this->actingAs($admin)
            ->post(route('admin.ai-rules.store'), $this->rulePayload([
                'code' => 'invalid-operator-rule',
                'conditions' => [
                    ['field' => 'attendance_rate', 'operator' => 'explode', 'value' => 75],
                ],
            ]))
            ->assertSessionHasErrors('conditions.0.operator');

        $this->actingAs($admin)
            ->post(route('admin.ai-rules.store'), $this->rulePayload([
                'code' => 'invalid-field-rule',
                'conditions' => [
                    ['field' => 'not_a_real_signal', 'operator' => 'lt', 'value' => 75],
                ],
            ]))
            ->assertSessionHasErrors('conditions.0.field');

        $this->actingAs($admin)
            ->post(route('admin.ai-rules.store'), $this->rulePayload([
                'code' => 'between-without-upper-rule',
                'conditions' => [
                    ['field' => 'attendance_rate', 'operator' => 'between', 'value' => 70],
                ],
            ]))
            ->assertSessionHasErrors('conditions.0.value2');

        $this->actingAs($admin)
            ->post(route('admin.ai-rules.store'), $this->rulePayload([
                'code' => 'out-of-bounds-rule',
                'conditions' => [
                    ['field' => 'attendance_rate', 'operator' => 'lt', 'value' => 120],
                ],
            ]))
            ->assertSessionHasErrors('conditions.0.value');

        $this->assertSame(0, AiRule::count());
    }

    public function test_admin_can_create_update_toggle_and_archive_a_rule_with_history_and_audit(): void
    {
        $admin = User::factory()->admin()->create(['first_name' => 'Rule', 'last_name' => 'Admin']);

        $this->actingAs($admin)
            ->post(route('admin.ai-rules.store'), $this->rulePayload())
            ->assertRedirect(route('admin.ai-rules.index'));

        $rule = AiRule::where('code', 'test-attendance-follow-up')->firstOrFail();
        $this->assertTrue($rule->enabled);
        $this->assertDatabaseHas('ai_rule_conditions', [
            'rule_id' => $rule->id,
            'field' => 'attendance_rate',
            'operator' => 'lt',
        ]);
        $this->assertDatabaseHas('ai_rule_configuration_history', [
            'rule_id' => $rule->id,
            'action' => 'created',
            'user_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'ai_rule_created',
            'resource_type' => AiRule::class,
            'resource_id' => $rule->id,
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->put(route('admin.ai-rules.update', $rule), $this->rulePayload([
                'name' => 'Attendance follow-up updated',
                'priority' => 150,
                'conditions' => [
                    ['field' => 'attendance_rate', 'operator' => 'between', 'value' => 50, 'value2' => 75],
                ],
            ]))
            ->assertRedirect(route('admin.ai-rules.index'));

        $rule->refresh();
        $this->assertSame('Attendance follow-up updated', $rule->name);
        $this->assertSame(150, $rule->priority);
        $this->assertSame('between', $rule->conditions()->first()->operator);
        $this->assertDatabaseHas('ai_rule_configuration_history', [
            'rule_id' => $rule->id,
            'action' => 'updated',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'ai_rule_updated',
            'resource_id' => $rule->id,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.ai-rules.toggle', $rule))
            ->assertRedirect();

        $this->assertFalse($rule->fresh()->enabled);
        $this->assertDatabaseHas('ai_rule_configuration_history', [
            'rule_id' => $rule->id,
            'action' => 'disabled',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'ai_rule_disabled',
            'resource_id' => $rule->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.ai-rules.destroy', $rule))
            ->assertRedirect(route('admin.ai-rules.index'));

        $this->assertSoftDeleted('ai_rules', ['id' => $rule->id]);
        $this->assertDatabaseHas('ai_rule_configuration_history', [
            'rule_id' => $rule->id,
            'action' => 'deleted',
        ]);
    }

    public function test_students_instructors_and_aa_staff_cannot_manage_rules(): void
    {
        $rule = $this->makeRule([['field' => 'quiz_score', 'operator' => 'lt', 'value' => 75]]);

        $blocked = [
            User::factory()->student()->create(['status' => 'active']),
            User::factory()->instructor()->create(),
            User::factory()->aaStaff()->create(),
        ];

        foreach ($blocked as $user) {
            $this->actingAs($user)->get(route('admin.ai-rules.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.ai-rules.create'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.ai-rules.configuration-history'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.ai-rules.store'), $this->rulePayload())->assertForbidden();
            $this->actingAs($user)->put(route('admin.ai-rules.update', $rule), $this->rulePayload())->assertForbidden();
            $this->actingAs($user)->post(route('admin.ai-rules.run'))->assertForbidden();
        }

        $this->assertSame(1, AiRule::count());
        $this->assertSame(0, AiRuleExecution::count());
    }

    public function test_a_run_persists_results_and_is_reproducible(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create(['status' => 'active']);
        $rule = $this->makeRule([
            ['field' => 'active_classes', 'operator' => 'gte', 'value' => 0],
        ], ['code' => 'active-classes-rule']);

        $engine = app(RuleEngineService::class);
        $first = $engine->run($admin);
        $second = $engine->run($admin);

        $this->assertSame('completed', $first->status);
        $this->assertSame(1, $first->students_evaluated);
        $this->assertSame('completed', $second->status);
        $this->assertDatabaseCount('ai_rule_executions', 2);
        $this->assertDatabaseCount('ai_rule_evaluation_results', 2);

        $firstResult = AiRuleEvaluationResult::where('execution_id', $first->id)->firstOrFail();
        $secondResult = AiRuleEvaluationResult::where('execution_id', $second->id)->firstOrFail();

        $this->assertSame($rule->id, $firstResult->rule_id);
        $this->assertSame($student->id, $firstResult->student_id);
        $this->assertTrue($firstResult->matched);
        $this->assertTrue($firstResult->applied);
        $this->assertSame($firstResult->explanation, $secondResult->explanation);
        $this->assertSame($firstResult->condition_results, $secondResult->condition_results);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ai_rules_executed']);
    }

    public function test_admin_pages_render_and_test_console_evaluates_without_saving(): void
    {
        $this->seed(AiRuleSeeder::class);
        $admin = User::factory()->admin()->create();
        $rule = AiRule::where('code', 'attendance-follow-up')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.ai-rules.index'))
            ->assertOk()
            ->assertSee('Train Your AI')
            ->assertSee('Rule Management')
            ->assertSee('Attendance follow-up');

        $this->actingAs($admin)
            ->get(route('admin.ai-rules.create'))
            ->assertOk()
            ->assertSee('Rule definition')
            ->assertSee('Conditions &amp; thresholds', false);

        $this->actingAs($admin)
            ->get(route('admin.ai-rules.edit', $rule))
            ->assertOk()
            ->assertSee('Edit Rule')
            ->assertSee('attendance_rate');

        $this->actingAs($admin)
            ->get(route('admin.ai-rules.test'))
            ->assertOk()
            ->assertSee('Test Rules')
            ->assertSee('Decision simulator');

        $this->actingAs($admin)
            ->post(route('admin.ai-rules.test.run'), [
                'values' => [
                    'quiz_score' => 80,
                    'assignment_rate' => 80,
                    'lesson_progress' => 70,
                    'attendance_rate' => 60,
                    'study_streak' => 4,
                    'study_hours' => 5,
                    'missing_assignments' => 0,
                    'overdue_assignments' => 0,
                    'absent_count' => 1,
                    'late_count' => 1,
                    'active_classes' => 4,
                ],
                'rule_ids' => [$rule->id],
            ])
            ->assertOk()
            ->assertSee('Decision explanation')
            ->assertSee('Matched');

        $this->assertSame(0, AiRuleExecution::count());
        $this->assertSame(0, AiRuleEvaluationResult::count());
    }

    public function test_history_and_analytics_pages_render_after_a_run(): void
    {
        $this->seed(AiRuleSeeder::class);
        $admin = User::factory()->admin()->create();
        User::factory()->student()->create(['status' => 'active']);

        $execution = app(RuleEngineService::class)->run($admin);

        $this->actingAs($admin)
            ->get(route('admin.ai-rules.history'))
            ->assertOk()
            ->assertSee('Rule Execution History')
            ->assertSee('#'.$execution->id);

        $this->actingAs($admin)
            ->get(route('admin.ai-rules.history.show', $execution))
            ->assertOk()
            ->assertSee('Execution #'.$execution->id)
            ->assertSee('Rule decisions');

        $this->actingAs($admin)
            ->get(route('admin.ai-rules.analytics'))
            ->assertOk()
            ->assertSee('Performance Analytics')
            ->assertSee('Rule performance');
    }

    public function test_configuration_history_shows_before_and_after_values(): void
    {
        $admin = User::factory()->admin()->create(['first_name' => 'Rule', 'last_name' => 'Admin']);

        $this->actingAs($admin)
            ->post(route('admin.ai-rules.store'), $this->rulePayload())
            ->assertRedirect(route('admin.ai-rules.index'));

        $rule = AiRule::where('code', 'test-attendance-follow-up')->firstOrFail();

        $this->actingAs($admin)
            ->put(route('admin.ai-rules.update', $rule), $this->rulePayload(['priority' => 250]))
            ->assertRedirect(route('admin.ai-rules.index'));

        $response = $this->actingAs($admin)->get(route('admin.ai-rules.configuration-history'));

        $response->assertOk()
            ->assertSee('Configuration History')
            ->assertSee('Recorded changes')
            ->assertSee('Attendance follow-up')
            ->assertSee('Updated')
            ->assertSee('Priority')
            ->assertSee('100')
            ->assertSee('250')
            ->assertSee('Rule Admin');

        $this->assertSame(2, $response->viewData('history')->total());
    }

    public function test_configuration_history_paginates_and_filters_changes(): void
    {
        $admin = User::factory()->admin()->create(['first_name' => 'Rule', 'last_name' => 'Admin']);
        $rule = $this->makeRule([['field' => 'quiz_score', 'operator' => 'lt', 'value' => 75]]);

        for ($i = 0; $i < 30; $i++) {
            AiRuleConfigurationHistory::create([
                'rule_id' => $rule->id,
                'user_id' => $admin->id,
                'action' => 'updated',
                'changes' => [
                    'before' => ['priority' => $i],
                    'after' => ['priority' => $i + 1],
                ],
            ]);
        }

        AiRuleConfigurationHistory::create([
            'rule_id' => $rule->id,
            'user_id' => $admin->id,
            'action' => 'created',
            'changes' => ['after' => ['name' => $rule->name]],
        ]);

        $response = $this->actingAs($admin)->get(route('admin.ai-rules.configuration-history'));

        $response->assertOk()
            ->assertSee('Configuration History')
            ->assertSee($rule->name);

        $history = $response->viewData('history');
        $this->assertSame(31, $history->total());
        $this->assertCount(25, $history->items());

        $filtered = $this->actingAs($admin)->get(route('admin.ai-rules.configuration-history', ['action' => 'created']));
        $filtered->assertOk();
        $this->assertSame(1, $filtered->viewData('history')->total());

        $searched = $this->actingAs($admin)->get(route('admin.ai-rules.configuration-history', ['search' => 'Admin']));
        $searched->assertOk();
        $this->assertSame(31, $searched->viewData('history')->total());

        $none = $this->actingAs($admin)->get(route('admin.ai-rules.configuration-history', ['search' => 'no-such-admin']));
        $none->assertOk();
        $this->assertSame(0, $none->viewData('history')->total());
    }

    public function test_default_rule_book_is_seeded_idempotently(): void
    {
        $this->seed(AiRuleSeeder::class);
        $this->seed(AiRuleSeeder::class);

        $this->assertSame(6, AiRule::count());
        $this->assertSame(9, AiRuleCondition::count());
        $this->assertSame(6, AiRule::where('enabled', true)->count());
        $this->assertDatabaseHas('ai_rules', ['code' => 'academic-risk-classification']);
        $this->assertDatabaseHas('ai_rules', ['code' => 'on-track-performance-recommendation']);
    }

    private function makeRule(array $conditions, array $overrides = []): AiRule
    {
        $rule = AiRule::create(array_merge([
            'name' => 'Test rule',
            'code' => 'test-rule-'.uniqid(),
            'category' => AiRule::CATEGORY_ACADEMIC,
            'logic_operator' => AiRule::LOGIC_AND,
            'priority' => 100,
            'enabled' => true,
            'action_type' => AiRule::ACTION_FLAG,
            'outcome_label' => 'Test outcome',
            'conflict_group' => null,
        ], $overrides));

        foreach ($conditions as $index => $condition) {
            $rule->conditions()->create([
                'field' => $condition['field'],
                'operator' => $condition['operator'],
                'value' => $condition['value'],
                'value2' => $condition['value2'] ?? null,
                'sort_order' => $index,
            ]);
        }

        return $rule->fresh('conditions');
    }

    private function rulePayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Test attendance rule',
            'code' => 'test-attendance-follow-up',
            'description' => 'Created by the deterministic rule engine test suite.',
            'category' => AiRule::CATEGORY_ATTENDANCE,
            'logic_operator' => AiRule::LOGIC_AND,
            'priority' => 100,
            'enabled' => '1',
            'action_type' => AiRule::ACTION_FLAG,
            'outcome_label' => 'Attendance follow-up',
            'outcome_message' => 'Attendance is below the published threshold.',
            'recommendation' => 'Review attendance records with the student.',
            'conflict_group' => 'attendance_monitoring',
            'conditions' => [
                ['field' => 'attendance_rate', 'operator' => 'lt', 'value' => 75],
            ],
        ], $overrides);
    }
}
