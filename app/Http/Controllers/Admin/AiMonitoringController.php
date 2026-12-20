<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiChatbotSetting;
use App\Models\AiUsageLog;
use App\Models\StudentAiKnowledge;
use App\Models\StudentAiModel;
use App\Models\User;
use App\Services\AiLlmClient;
use App\Services\AiMonitoringService;
use App\Services\AuditService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AiMonitoringController extends Controller
{
    public function __construct(
        private AiMonitoringService $monitoring,
        private AiLlmClient $llm,
        private AuditService $audit,
    ) {}

    public function index(Request $request): View
    {
        $logs = $this->filteredQuery($request)
            ->with('user.role')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $summary = [
            'total_events' => $this->filteredQuery($request)->count(),
            'feature_executions' => $this->filteredQuery($request)
                ->where('source', AiUsageLog::SOURCE_LOCAL_FEATURE)->count(),
            'api_requests' => $this->filteredQuery($request)
                ->where('source', AiUsageLog::SOURCE_EXTERNAL_API)->count(),
            'failed' => $this->filteredQuery($request)
                ->where('status', AiUsageLog::STATUS_FAILED)->count(),
            'total_tokens' => (int) $this->filteredQuery($request)->sum('total_tokens'),
            'estimated_cost' => (float) $this->filteredQuery($request)->sum('estimated_cost'),
            'active_users' => $this->filteredQuery($request)
                ->whereNotNull('user_id')->distinct('user_id')->count('user_id'),
            'calibrated_profiles' => StudentAiModel::whereNotNull('last_trained_at')->count(),
            'custom_notes' => StudentAiKnowledge::count(),
            'avg_rule_agreement' => round((float) (StudentAiModel::whereNotNull('accuracy')->avg('accuracy') ?? 0), 1),
        ];

        $byFeature = $this->filteredQuery($request)
            ->selectRaw('feature, COUNT(*) as total')
            ->groupBy('feature')
            ->orderByDesc('total')
            ->pluck('total', 'feature')
            ->toArray();

        $statusCounts = $this->filteredQuery($request)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->toArray();

        $sourceCounts = $this->filteredQuery($request)
            ->selectRaw('source, COUNT(*) as total')
            ->groupBy('source')
            ->pluck('total', 'source')
            ->toArray();

        $usageByUser = $this->filteredQuery($request)
            ->whereNotNull('user_id')
            ->selectRaw('user_id, COUNT(*) as total, COALESCE(SUM(total_tokens), 0) as tokens')
            ->groupBy('user_id')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        $userNames = User::whereIn('id', $usageByUser->pluck('user_id'))
            ->get(['id', 'first_name', 'last_name', 'email'])
            ->keyBy('id');

        // Daily trend for the selected window (defaults to the last 14 days).
        $dailyQuery = $this->filteredQuery($request);

        if (! $request->filled('from')) {
            $dailyQuery->where('created_at', '>=', now()->subDays(13)->startOfDay());
        }

        $usageByDate = $dailyQuery
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total, SUM(CASE WHEN source = ? THEN 1 ELSE 0 END) as api_total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as failed_total', [
                AiUsageLog::SOURCE_EXTERNAL_API,
                AiUsageLog::STATUS_FAILED,
            ])
            ->groupBy('day')
            ->orderBy('day')
            ->get();

        $users = User::orderBy('first_name')->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'email']);

        $chatbotSetting = AiChatbotSetting::current();
        $llmConfig = $this->llm->resolveConfig($chatbotSetting);
        $providers = (array) config('ai_usage.providers', []);

        return view('admin.ai-monitoring.index', [
            'logs' => $logs,
            'summary' => $summary,
            'byFeature' => $byFeature,
            'statusCounts' => $statusCounts,
            'sourceCounts' => $sourceCounts,
            'usageByUser' => $usageByUser,
            'userNames' => $userNames,
            'usageByDate' => $usageByDate,
            'users' => $users,
            'featureLabels' => AiUsageLog::FEATURE_LABELS,
            'statusLabels' => AiUsageLog::STATUSES,
            'sourceLabels' => AiUsageLog::SOURCES,
            'apiConfigured' => $this->monitoring->integrationConfigured(),
            'chatbotSetting' => $chatbotSetting,
            'llmConfig' => $llmConfig,
            'providers' => $providers,
            'activeNav' => 'ai_monitoring',
        ]);
    }

    public function updateProvider(Request $request): RedirectResponse
    {
        $providerKeys = array_keys((array) config('ai_usage.providers', []));

        $validated = $request->validate([
            'provider' => ['nullable', 'string', Rule::in($providerKeys)],
            'model' => ['nullable', 'string', 'max:120'],
            'base_url' => ['nullable', 'url', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'clear_provider_override' => ['nullable', 'boolean'],
        ]);

        $setting = AiChatbotSetting::query()->orderBy('id')->first() ?? new AiChatbotSetting([
            'bot_name' => 'LMS Study Assistant',
            'welcome_message' => AiChatbotSetting::defaultWelcomeMessage(),
            'system_prompt' => AiChatbotSetting::defaultSystemPrompt(),
            'guardrails' => AiChatbotSetting::defaultGuardrails(),
            'suggested_prompts' => AiChatbotSetting::defaultSuggestedPrompts(),
            'temperature' => 0.40,
            'max_tokens' => 900,
            'history_turns' => 10,
            'use_lms_lessons' => true,
            'use_student_notes' => true,
            'is_enabled' => true,
        ]);

        $old = [
            'provider' => $setting->provider,
            'model' => $setting->model,
        ];

        if ($request->boolean('clear_provider_override')) {
            $setting->provider = null;
            $setting->model = null;
            $setting->base_url = null;
            $setting->api_key = null;
            $setting->updated_by = $request->user()->id;
            $setting->save();

            $this->audit->log(
                $request->user(),
                'ai_provider_cleared',
                AiChatbotSetting::class,
                $setting->id,
                $old,
                ['cleared' => true],
                $request
            );

            return redirect()
                ->route('admin.ai-monitoring.index', ['#free-ai-apis'])
                ->with('success', 'Saved AI API configuration cleared. Now falling back to .env or Local LMS Mode.');
        }

        $setting->provider = filled($validated['provider'] ?? null)
            ? strtolower(trim((string) $validated['provider']))
            : null;
        $setting->model = filled($validated['model'] ?? null)
            ? trim((string) $validated['model'])
            : null;
        $setting->base_url = filled($validated['base_url'] ?? null)
            ? trim((string) $validated['base_url'])
            : null;

        $keyUpdated = false;
        if (filled($validated['api_key'] ?? null)) {
            $setting->api_key = trim((string) $validated['api_key']);
            $keyUpdated = true;
        }

        $setting->updated_by = $request->user()->id;
        $setting->save();

        $this->audit->log(
            $request->user(),
            'ai_provider_updated',
            AiChatbotSetting::class,
            $setting->id,
            $old,
            [
                'provider' => $setting->provider,
                'model' => $setting->model,
                'api_key_updated' => $keyUpdated,
            ],
            $request
        );

        return redirect()
            ->route('admin.ai-monitoring.index', ['#free-ai-apis'])
            ->with('success', 'AI API provider saved (encrypted). Click "Test Connection" to verify.');
    }

    public function testProvider(Request $request): JsonResponse
    {
        $draftSetting = $this->draftSettingFromRequest($request);
        $result = $this->llm->testConnection($draftSetting);

        if ($result['ok']) {
            $this->monitoring->recordApiRequest(
                $request->user(),
                AiUsageLog::FEATURE_AI_TUTOR,
                'admin_connection_test',
                [
                    'provider' => $result['provider'],
                    'model' => $result['model'],
                    'http_status' => $result['http_status'],
                    'prompt_tokens' => $result['prompt_tokens'],
                    'completion_tokens' => $result['completion_tokens'],
                    'total_tokens' => $result['total_tokens'],
                    'duration_ms' => $result['duration_ms'],
                    'prompt_summary' => 'Connection test',
                    'response_summary' => $result['reply'],
                ]
            );
        } elseif ($this->llm->isConfigured($draftSetting)) {
            $this->monitoring->recordApiFailure(
                $request->user(),
                AiUsageLog::FEATURE_AI_TUTOR,
                'admin_connection_test',
                $result['http_status'],
                (string) ($result['error'] ?? 'Connection test failed'),
                ['provider' => $result['provider'], 'model' => $result['model'], 'duration_ms' => $result['duration_ms']]
            );
        }

        return response()->json([
            'ok' => (bool) $result['ok'],
            'provider' => $result['provider'],
            'model' => $result['model'],
            'duration_ms' => $result['duration_ms'],
            'reply' => $result['reply'],
            'error' => $result['error'],
        ], $result['ok'] ? 200 : 422);
    }

    /**
     * Build a non-persisted AiChatbotSetting when the admin clicks Test
     * Connection with unsaved draft values in the form.
     */
    private function draftSettingFromRequest(Request $request): ?AiChatbotSetting
    {
        $hasDraft = $request->filled('provider')
            || $request->filled('model')
            || $request->filled('base_url')
            || $request->filled('api_key');

        if (! $hasDraft) {
            return null;
        }

        $draft = AiChatbotSetting::current()->replicate();
        if ($request->filled('provider')) {
            $draft->provider = strtolower(trim((string) $request->input('provider')));
        }
        if ($request->filled('model')) {
            $draft->model = trim((string) $request->input('model'));
        }
        if ($request->filled('base_url')) {
            $draft->base_url = trim((string) $request->input('base_url'));
        }
        if ($request->filled('api_key')) {
            $draft->api_key = trim((string) $request->input('api_key'));
        }

        return $draft;
    }

    /**
     * Every filter is applied to a fresh query so each aggregate reflects the
     * same slice as the history table.
     */
    private function filteredQuery(Request $request): Builder
    {
        $query = AiUsageLog::query();

        if ($request->filled('feature')) {
            $query->where('feature', $request->string('feature')->toString());
        }

        if ($request->filled('source')) {
            $query->where('source', $request->string('source')->toString());
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }

        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', $request->date('from')->toDateString());
        }

        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', $request->date('to')->toDateString());
        }

        if ($request->filled('search')) {
            $search = trim($request->string('search')->toString());
            $query->where(function (Builder $q) use ($search) {
                $q->where('prompt_summary', 'like', "%{$search}%")
                    ->orWhere('response_summary', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%")
                    ->orWhere('error_message', 'like', "%{$search}%")
                    ->orWhere('provider', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"));
            });
        }

        return $query;
    }
}
