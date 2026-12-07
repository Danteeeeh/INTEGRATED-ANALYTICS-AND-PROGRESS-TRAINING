<?php

namespace Tests\Feature;

use App\Models\AiUsageLog;
use App\Models\Role;
use App\Models\User;
use App\Services\AiMonitoringService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * AI usage monitoring records only real executions and real API outcomes.
 * Nothing here trains a model or invents usage rows.
 */
class AiUsageMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private AiMonitoringService $monitoring;

    private User $admin;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, PermissionSeeder::class]);

        $this->monitoring = app(AiMonitoringService::class);
        $this->admin = User::factory()->admin()->create(['status' => 'active']);
        $this->student = User::factory()->student()->create(['status' => 'active']);
    }

    public function test_a_feature_execution_is_logged_as_local_success(): void
    {
        $log = $this->monitoring->log(
            $this->student,
            AiUsageLog::FEATURE_AI_TUTOR,
            'chat_progress',
            'How am I doing?',
            'You are on track.',
            ['source' => 'assistant']
        );

        $this->assertSame(AiUsageLog::SOURCE_LOCAL_FEATURE, $log->source);
        $this->assertSame(AiUsageLog::STATUS_SUCCESS, $log->status);
        $this->assertNull($log->total_tokens);
        $this->assertDatabaseHas('ai_usage_logs', [
            'id' => $log->id,
            'user_id' => $this->student->id,
            'role_slug' => Role::STUDENT,
            'feature' => AiUsageLog::FEATURE_AI_TUTOR,
            'source' => AiUsageLog::SOURCE_LOCAL_FEATURE,
            'status' => AiUsageLog::STATUS_SUCCESS,
        ]);
    }

    public function test_an_api_failure_is_logged_with_its_status_and_error(): void
    {
        $log = $this->monitoring->recordApiFailure(
            $this->student,
            AiUsageLog::FEATURE_AI_TUTOR,
            'provider_request',
            429,
            'Rate limit exceeded',
            ['retry_after' => 30]
        );

        $this->assertSame(AiUsageLog::SOURCE_EXTERNAL_API, $log->source);
        $this->assertSame(AiUsageLog::STATUS_FAILED, $log->status);
        $this->assertSame(429, $log->http_status);
        $this->assertSame('Rate limit exceeded', $log->error_message);
        $this->assertDatabaseHas('ai_usage_logs', [
            'id' => $log->id,
            'source' => AiUsageLog::SOURCE_EXTERNAL_API,
            'status' => AiUsageLog::STATUS_FAILED,
            'http_status' => 429,
        ]);
    }

    public function test_token_usage_and_cost_follow_the_configured_rate_card(): void
    {
        config([
            'ai_usage.pricing.default' => [
                'prompt_per_1k' => 0.001,
                'completion_per_1k' => 0.002,
            ],
        ]);

        $log = $this->monitoring->recordApiRequest(
            $this->student,
            AiUsageLog::FEATURE_AI_TUTOR,
            'provider_request',
            [
                'provider' => 'example-provider',
                'model' => 'example-model',
                'prompt_tokens' => 1000,
                'completion_tokens' => 500,
                'duration_ms' => 1234,
            ]
        );

        $this->assertSame(1500, $log->total_tokens);
        $this->assertSame(1234, $log->duration_ms);
        $this->assertSame('0.002000', (string) $log->estimated_cost);
    }

    public function test_cost_is_null_when_no_rate_is_configured(): void
    {
        config(['ai_usage.pricing.default' => ['prompt_per_1k' => 0, 'completion_per_1k' => 0]]);

        $log = $this->monitoring->recordApiRequest(
            $this->student,
            AiUsageLog::FEATURE_AI_TUTOR,
            'provider_request',
            ['prompt_tokens' => 100, 'completion_tokens' => 100]
        );

        $this->assertNull($log->estimated_cost);
    }

    public function test_dashboard_reports_no_api_integration_when_none_is_configured(): void
    {
        config([
            'ai_usage.integration.provider' => null,
            'ai_usage.integration.api_key' => null,
        ]);

        $this->monitoring->log($this->student, AiUsageLog::FEATURE_AI_TUTOR, 'chat', 'hello', 'hi');

        $this->actingAs($this->admin)
            ->get(route('admin.ai-monitoring.index'))
            ->assertOk()
            ->assertSee('AI Usage Monitoring')
            ->assertSee('No AI API integration detected.')
            ->assertSee('No model is trained here')
            ->assertSee('AI-assisted requests')
            ->assertSee('AI API requests')
            ->assertSee('Tokens consumed')
            ->assertSee('Estimated API cost')
            ->assertSee('Failed requests');
    }

    public function test_dashboard_reports_api_usage_when_an_integration_exists(): void
    {
        config([
            'ai_usage.integration.provider' => 'example-provider',
            'ai_usage.integration.api_key' => 'test-key',
        ]);

        $this->monitoring->recordApiRequest(
            $this->student,
            AiUsageLog::FEATURE_AI_TUTOR,
            'provider_request',
            [
                'provider' => 'example-provider',
                'model' => 'example-model',
                'prompt_tokens' => 200,
                'completion_tokens' => 100,
            ]
        );
        $this->monitoring->recordFeatureFailure(
            $this->student,
            AiUsageLog::FEATURE_AI_LEARNING_PLAN,
            'generate_plan',
            'Plan generation failed validation'
        );

        $this->actingAs($this->admin)
            ->get(route('admin.ai-monitoring.index'))
            ->assertOk()
            ->assertSee('External AI integration is configured.')
            ->assertDontSee('No AI API integration detected.')
            ->assertSee('example-provider')
            ->assertSee('Plan generation failed validation');
    }

    public function test_dashboard_filters_by_status_and_date(): void
    {
        $ok = $this->monitoring->log($this->student, AiUsageLog::FEATURE_AI_TUTOR, 'ok_action', 'a', 'b');
        $failed = $this->monitoring->recordFeatureFailure(
            $this->student,
            AiUsageLog::FEATURE_AI_TUTOR,
            'bad_action',
            'something broke'
        );

        DB::table('ai_usage_logs')->where('id', $failed->id)->update(['created_at' => now()->subDays(60)]);

        $this->actingAs($this->admin)
            ->get(route('admin.ai-monitoring.index', ['status' => AiUsageLog::STATUS_FAILED]))
            ->assertOk()
            ->assertSee('bad_action')
            ->assertDontSee('ok_action');

        $this->actingAs($this->admin)
            ->get(route('admin.ai-monitoring.index', ['from' => now()->subDays(7)->toDateString()]))
            ->assertOk()
            ->assertSee('ok_action')
            ->assertDontSee('bad_action');
    }

    public function test_usage_can_be_grouped_by_module_user_and_date(): void
    {
        $this->monitoring->log($this->student, AiUsageLog::FEATURE_AI_TUTOR, 'chat', 'hello', 'hi');
        $this->monitoring->log($this->student, AiUsageLog::FEATURE_AI_LEARNING_PLAN, 'plan', null, 'plan');

        $response = $this->actingAs($this->admin)
            ->get(route('admin.ai-monitoring.index'))
            ->assertOk();

        $response->assertSee('Usage per module');
        $response->assertSee('Usage per date');
        $response->assertSee('Usage per user');
        $response->assertSee(AiUsageLog::FEATURE_LABELS[AiUsageLog::FEATURE_AI_TUTOR]);
    }

    public function test_students_and_instructors_cannot_open_ai_monitoring(): void
    {
        $instructor = User::factory()->instructor()->create(['status' => 'active']);

        $this->actingAs($this->student)->get(route('admin.ai-monitoring.index'))->assertForbidden();
        $this->actingAs($instructor)->get(route('admin.ai-monitoring.index'))->assertForbidden();
        $this->actingAs($this->student)->put(route('admin.ai-monitoring.provider.update'), ['provider' => 'groq'])->assertForbidden();
    }

    public function test_admin_can_connect_and_test_a_free_ai_api_from_ai_monitoring(): void
    {
        config([
            'ai_usage.integration.provider' => null,
            'ai_usage.integration.api_key' => null,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.ai-monitoring.index'))
            ->assertOk()
            ->assertSee('Free AI API Providers')
            ->assertSee('Google Gemini (Free Tier)')
            ->assertSee('Groq (Free Tier')
            ->assertSee('OpenRouter (Free :free Models)');

        $this->actingAs($this->admin)
            ->put(route('admin.ai-monitoring.provider.update'), [
                'provider' => 'groq',
                'model' => 'llama-3.3-70b-versatile',
                'api_key' => 'gsk_free_test_secret_key',
            ])
            ->assertRedirect();

        // Now monitoring detects the saved encrypted free API key without exposing it
        $this->actingAs($this->admin)
            ->get(route('admin.ai-monitoring.index'))
            ->assertOk()
            ->assertSee('External AI integration is configured.')
            ->assertSee('llama-3.3-70b-versatile')
            ->assertDontSee('gsk_free_test_secret_key');

        \Illuminate\Support\Facades\Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => \Illuminate\Support\Facades\Http::response([
                'model' => 'llama-3.3-70b-versatile',
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'Connection successful.']]],
                'usage' => ['prompt_tokens' => 18, 'completion_tokens' => 4, 'total_tokens' => 22],
            ], 200),
        ]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.ai-monitoring.provider.test'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('provider', 'groq');

        $this->assertDatabaseHas('ai_usage_logs', [
            'user_id' => $this->admin->id,
            'source' => AiUsageLog::SOURCE_EXTERNAL_API,
            'provider' => 'groq',
            'action' => 'admin_connection_test',
            'total_tokens' => 22,
        ]);
    }
}
