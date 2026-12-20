<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiChatbotKnowledge;
use App\Models\AiChatbotSetting;
use App\Models\AiChatConversation;
use App\Models\AiChatMessage;
use App\Models\Course;
use App\Services\AIAssistantService;
use App\Services\AiLlmClient;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ChatbotTrainingController extends Controller
{
    public function __construct(
        private AiLlmClient $llm,
        private AIAssistantService $assistant,
        private AuditService $audit,
    ) {}

    public function index(Request $request): View
    {
        $setting = AiChatbotSetting::current();
        $llmConfig = $this->llm->resolveConfig($setting);
        $providers = (array) config('ai_usage.providers', []);

        $knowledgeQuery = AiChatbotKnowledge::query()
            ->with('course:id,code,title')
            ->orderByDesc('is_active')
            ->orderByDesc('priority')
            ->orderByDesc('id');

        if ($request->filled('search')) {
            $term = trim($request->string('search')->toString());
            $knowledgeQuery->where(function ($q) use ($term) {
                $q->where('title', 'like', "%{$term}%")
                    ->orWhere('keywords', 'like', "%{$term}%")
                    ->orWhere('content', 'like', "%{$term}%");
            });
        }

        if ($request->filled('category')) {
            $knowledgeQuery->where('category', $request->string('category')->toString());
        }

        if ($request->filled('course_id')) {
            $cid = $request->string('course_id')->toString();
            if ($cid === 'global') {
                $knowledgeQuery->whereNull('course_id');
            } elseif (is_numeric($cid)) {
                $knowledgeQuery->where('course_id', (int) $cid);
            }
        }

        $knowledgeEntries = $knowledgeQuery->paginate(10)->withQueryString();
        $courses = Course::orderBy('code')->get(['id', 'code', 'title']);

        $stats = [
            'active_knowledge' => AiChatbotKnowledge::active()->count(),
            'total_knowledge' => AiChatbotKnowledge::count(),
            'total_conversations' => AiChatConversation::count(),
            'total_messages' => AiChatMessage::count(),
        ];

        $suggestedPromptsText = implode("\n", is_array($setting->suggested_prompts) && count($setting->suggested_prompts) > 0
            ? $setting->suggested_prompts
            : AiChatbotSetting::defaultSuggestedPrompts());

        return view('admin.chatbot-training.index', [
            'activeNav' => 'chatbot_training',
            'setting' => $setting,
            'llmConfig' => $llmConfig,
            'providers' => $providers,
            'knowledgeEntries' => $knowledgeEntries,
            'categories' => AiChatbotKnowledge::CATEGORIES,
            'courses' => $courses,
            'stats' => $stats,
            'suggestedPromptsText' => $suggestedPromptsText,
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $providerKeys = array_keys((array) config('ai_usage.providers', []));

        $validated = $request->validate([
            'bot_name' => ['required', 'string', 'max:80'],
            'welcome_message' => ['required', 'string', 'max:1000'],
            'system_prompt' => ['required', 'string', 'max:4000'],
            'guardrails' => ['nullable', 'string', 'max:2500'],
            'suggested_prompts_text' => ['nullable', 'string', 'max:1500'],
            'provider' => ['nullable', 'string', Rule::in($providerKeys)],
            'model' => ['nullable', 'string', 'max:80'],
            'base_url' => ['nullable', 'url', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'clear_api_key' => ['nullable', 'boolean'],
            'temperature' => ['required', 'numeric', 'min:0', 'max:1.5'],
            'max_tokens' => ['required', 'integer', 'min:100', 'max:4000'],
            'history_turns' => ['required', 'integer', 'min:2', 'max:20'],
            'use_lms_lessons' => ['nullable', 'boolean'],
            'use_student_notes' => ['nullable', 'boolean'],
            'is_enabled' => ['nullable', 'boolean'],
        ]);

        $prompts = collect(preg_split('/\r\n|\r|\n/', (string) ($validated['suggested_prompts_text'] ?? '')) ?: [])
            ->map(fn ($line) => trim($line))
            ->filter()
            ->take(8)
            ->values()
            ->all();

        $setting = AiChatbotSetting::query()->orderBy('id')->first() ?? new AiChatbotSetting;
        $oldSnapshot = $setting->exists ? [
            'bot_name' => $setting->bot_name,
            'provider' => $setting->provider,
            'model' => $setting->model,
            'is_enabled' => $setting->is_enabled,
        ] : null;

        $setting->bot_name = trim($validated['bot_name']);
        $setting->welcome_message = trim($validated['welcome_message']);
        $setting->system_prompt = trim($validated['system_prompt']);
        $setting->guardrails = filled($validated['guardrails'] ?? null) ? trim((string) $validated['guardrails']) : null;
        $setting->suggested_prompts = $prompts !== [] ? $prompts : AiChatbotSetting::defaultSuggestedPrompts();
        $setting->provider = filled($validated['provider'] ?? null) ? strtolower(trim((string) $validated['provider'])) : null;
        $setting->model = filled($validated['model'] ?? null) ? trim((string) $validated['model']) : null;
        $setting->base_url = filled($validated['base_url'] ?? null) ? trim((string) $validated['base_url']) : null;
        $setting->temperature = (float) $validated['temperature'];
        $setting->max_tokens = (int) $validated['max_tokens'];
        $setting->history_turns = (int) $validated['history_turns'];
        $setting->use_lms_lessons = $request->boolean('use_lms_lessons');
        $setting->use_student_notes = $request->boolean('use_student_notes');
        $setting->is_enabled = $request->boolean('is_enabled');
        $setting->updated_by = $request->user()->id;

        $apiKeyUpdated = false;
        if ($request->boolean('clear_api_key')) {
            $setting->api_key = null;
            $apiKeyUpdated = true;
        } elseif (filled($validated['api_key'] ?? null)) {
            $setting->api_key = trim((string) $validated['api_key']);
            $apiKeyUpdated = true;
        }

        $setting->save();

        $this->audit->log(
            $request->user(),
            'chatbot_settings_updated',
            AiChatbotSetting::class,
            $setting->id,
            $oldSnapshot,
            [
                'bot_name' => $setting->bot_name,
                'provider' => $setting->provider,
                'model' => $setting->model,
                'is_enabled' => $setting->is_enabled,
                'api_key_updated' => $apiKeyUpdated,
            ],
            $request
        );

        return redirect()
            ->route('admin.chatbot-training.index')
            ->with('success', 'Chatbot persona, provider, and training settings updated.');
    }

    public function testConnection(Request $request): JsonResponse
    {
        $draft = null;
        if ($request->filled('provider') || $request->filled('model') || $request->filled('base_url') || $request->filled('api_key')) {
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
        }

        $result = $this->llm->testConnection($draft);

        return response()->json([
            'ok' => (bool) $result['ok'],
            'provider' => $result['provider'],
            'model' => $result['model'],
            'duration_ms' => $result['duration_ms'],
            'reply' => $result['reply'],
            'error' => $result['error'],
        ], $result['ok'] ? 200 : 422);
    }

    public function sandbox(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
        ]);

        $preview = $this->assistant->sandboxPreview(
            $request->user(),
            $validated['message'],
            isset($validated['course_id']) ? (int) $validated['course_id'] : null
        );

        return response()->json($preview);
    }

    public function storeKnowledge(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'category' => ['required', 'string', Rule::in(array_keys(AiChatbotKnowledge::CATEGORIES))],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'keywords' => ['nullable', 'string', 'max:255'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:100'],
            'content' => ['required', 'string', 'max:6000'],
        ]);

        $entry = AiChatbotKnowledge::create([
            'title' => trim($validated['title']),
            'category' => $validated['category'],
            'course_id' => $validated['course_id'] ?? null,
            'keywords' => filled($validated['keywords'] ?? null) ? trim((string) $validated['keywords']) : null,
            'priority' => (int) ($validated['priority'] ?? 50),
            'content' => trim($validated['content']),
            'is_active' => true,
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        $this->audit->log(
            $request->user(),
            'chatbot_knowledge_created',
            AiChatbotKnowledge::class,
            $entry->id,
            null,
            ['title' => $entry->title, 'category' => $entry->category, 'course_id' => $entry->course_id],
            $request
        );

        return redirect()
            ->route('admin.chatbot-training.index', ['#knowledge-section'])
            ->with('success', "Training knowledge \"{$entry->title}\" added.");
    }

    public function updateKnowledge(Request $request, AiChatbotKnowledge $knowledge): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'category' => ['required', 'string', Rule::in(array_keys(AiChatbotKnowledge::CATEGORIES))],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'keywords' => ['nullable', 'string', 'max:255'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:100'],
            'content' => ['required', 'string', 'max:6000'],
        ]);

        $old = ['title' => $knowledge->title, 'category' => $knowledge->category, 'priority' => $knowledge->priority];

        $knowledge->update([
            'title' => trim($validated['title']),
            'category' => $validated['category'],
            'course_id' => $validated['course_id'] ?? null,
            'keywords' => filled($validated['keywords'] ?? null) ? trim((string) $validated['keywords']) : null,
            'priority' => (int) ($validated['priority'] ?? $knowledge->priority),
            'content' => trim($validated['content']),
            'updated_by' => $request->user()->id,
        ]);

        $this->audit->log(
            $request->user(),
            'chatbot_knowledge_updated',
            AiChatbotKnowledge::class,
            $knowledge->id,
            $old,
            ['title' => $knowledge->title, 'category' => $knowledge->category, 'priority' => $knowledge->priority],
            $request
        );

        return redirect()
            ->route('admin.chatbot-training.index', ['#knowledge-section'])
            ->with('success', "Training knowledge \"{$knowledge->title}\" updated.");
    }

    public function toggleKnowledge(Request $request, AiChatbotKnowledge $knowledge): RedirectResponse
    {
        $knowledge->update([
            'is_active' => ! $knowledge->is_active,
            'updated_by' => $request->user()->id,
        ]);

        $this->audit->log(
            $request->user(),
            $knowledge->is_active ? 'chatbot_knowledge_enabled' : 'chatbot_knowledge_disabled',
            AiChatbotKnowledge::class,
            $knowledge->id,
            null,
            ['is_active' => $knowledge->is_active],
            $request
        );

        return redirect()
            ->route('admin.chatbot-training.index', ['#knowledge-section'])
            ->with('success', $knowledge->is_active ? 'Knowledge entry enabled.' : 'Knowledge entry disabled.');
    }

    public function destroyKnowledge(Request $request, AiChatbotKnowledge $knowledge): RedirectResponse
    {
        $title = $knowledge->title;
        $id = $knowledge->id;
        $knowledge->delete();

        $this->audit->log(
            $request->user(),
            'chatbot_knowledge_deleted',
            AiChatbotKnowledge::class,
            $id,
            ['title' => $title],
            null,
            $request
        );

        return redirect()
            ->route('admin.chatbot-training.index', ['#knowledge-section'])
            ->with('success', "Training knowledge \"{$title}\" archived.");
    }
}
