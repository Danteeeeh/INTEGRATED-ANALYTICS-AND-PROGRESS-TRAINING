<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\AiChatbotSetting;
use App\Models\AiChatConversation;
use App\Services\AIAssistantService;
use App\Services\AiLlmClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class AssistantController extends Controller
{
    public function __construct(
        private AIAssistantService $assistant,
        private AiLlmClient $llm,
    ) {}

    public function index(Request $request): View
    {
        $student = $request->user();
        $setting = AiChatbotSetting::current();
        $llmConfig = $this->llm->resolveConfig($setting);
        $courses = $this->assistant->enrolledCourses($student);

        $conversations = collect();
        $activeConversation = null;

        if (Schema::hasTable('ai_chat_conversations')) {
            $conversations = AiChatConversation::where('user_id', $student->id)
                ->with('course:id,code,title')
                ->orderByDesc('last_message_at')
                ->orderByDesc('id')
                ->limit(30)
                ->get();

            if ($request->filled('conversation')) {
                $activeConversation = $conversations->firstWhere('id', (int) $request->integer('conversation'));
                if ($activeConversation) {
                    $activeConversation->load('messages');
                }
            }
        }

        $suggestedPrompts = is_array($setting->suggested_prompts) && count($setting->suggested_prompts) > 0
            ? $setting->suggested_prompts
            : AiChatbotSetting::defaultSuggestedPrompts();

        return view('student.assistant.index', [
            'activeNav' => 'assistant',
            'setting' => $setting,
            'llmConfig' => $llmConfig,
            'courses' => $courses,
            'conversations' => $conversations,
            'activeConversation' => $activeConversation,
            'suggestedPrompts' => $suggestedPrompts,
            'studyModes' => AIAssistantService::STUDY_MODES,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'conversation_id' => ['nullable', 'integer'],
            'course_id' => ['nullable', 'integer'],
            'study_mode' => ['nullable', 'string', 'in:'.implode(',', array_keys(AIAssistantService::STUDY_MODES))],
        ]);

        $conversation = null;
        if (! empty($validated['conversation_id']) && Schema::hasTable('ai_chat_conversations')) {
            $conversation = AiChatConversation::find((int) $validated['conversation_id']);
            if ($conversation !== null && $conversation->user_id !== $request->user()->id) {
                abort(403, 'You do not have access to this conversation.');
            }
        }

        $result = $this->assistant->chat(
            $request->user(),
            $validated['message'],
            $conversation,
            isset($validated['course_id']) ? (int) $validated['course_id'] : null,
            (string) ($validated['study_mode'] ?? 'tutor')
        );

        return response()->json([
            'reply' => $result['reply'],
            'conversation_id' => $result['conversation']?->id,
            'conversation_title' => $result['conversation']?->title,
            'course_id' => $result['conversation']?->course_id,
            'message_id' => $result['assistant_message']?->id,
            'mode' => $result['mode'],
            'study_mode' => $result['study_mode'],
            'provider' => $result['provider'],
            'model' => $result['model'],
            'sources' => $result['sources'],
            'fallback' => $result['fallback'],
            'fallback_error' => $result['fallback_error'] ?? null,
            'csrf_token' => csrf_token(),
        ]);
    }

    public function show(Request $request, AiChatConversation $conversation): JsonResponse
    {
        if ($conversation->user_id !== $request->user()->id) {
            abort(403, 'You do not have access to this conversation.');
        }

        $conversation->load(['messages', 'course:id,code,title']);

        return response()->json([
            'conversation' => [
                'id' => $conversation->id,
                'title' => $conversation->title,
                'course_id' => $conversation->course_id,
                'course_label' => $conversation->course
                    ? $conversation->course->code.' — '.$conversation->course->title
                    : null,
            ],
            'messages' => $conversation->messages->map(fn ($m) => [
                'id' => $m->id,
                'role' => $m->role,
                'content' => $m->content,
                'source' => $m->source,
                'provider' => $m->provider,
                'model' => $m->model,
                'sources' => $m->metadata['sources'] ?? [],
                'created_at' => $m->created_at?->format('M d, g:i A'),
            ])->values(),
        ]);
    }

    public function rename(Request $request, AiChatConversation $conversation): JsonResponse
    {
        if ($conversation->user_id !== $request->user()->id) {
            abort(403, 'You do not have access to this conversation.');
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
        ]);

        $conversation->update([
            'title' => trim($validated['title']),
        ]);

        return response()->json([
            'id' => $conversation->id,
            'title' => $conversation->title,
            'csrf_token' => csrf_token(),
        ]);
    }

    public function destroy(Request $request, AiChatConversation $conversation): JsonResponse
    {
        if ($conversation->user_id !== $request->user()->id) {
            abort(403, 'You do not have access to this conversation.');
        }

        $conversation->delete();

        return response()->json([
            'deleted' => true,
            'csrf_token' => csrf_token(),
        ]);
    }
}
