<?php

namespace Tests\Feature;

use App\Models\AiChatbotKnowledge;
use App\Models\AiChatbotSetting;
use App\Models\AiChatConversation;
use App\Models\AiUsageLog;
use App\Models\ClassModel;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\Quiz;
use App\Models\User;
use Database\Seeders\AiChatbotSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiChatbotTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $student;

    private User $otherStudent;

    private User $instructor;

    private User $aaStaff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([RoleSeeder::class, PermissionSeeder::class, AiChatbotSeeder::class]);

        $this->admin = User::factory()->admin()->create(['status' => 'active']);
        $this->student = User::factory()->student()->create(['status' => 'active']);
        $this->otherStudent = User::factory()->student()->create(['status' => 'active']);
        $this->instructor = User::factory()->instructor()->create(['status' => 'active']);
        $this->aaStaff = User::factory()->aaStaff()->create(['status' => 'active']);
    }

    public function test_student_can_open_upgraded_study_assistant_page(): void
    {
        $response = $this->actingAs($this->student)
            ->get(route('student.assistant.index'));

        $response->assertOk()
            ->assertSee('LMS Study Assistant')
            ->assertSee('New Chat')
            ->assertSee('Local LMS Mode');
    }

    public function test_student_chat_persists_thread_and_grounds_in_school_knowledge_locally(): void
    {
        config([
            'ai_usage.integration.provider' => null,
            'ai_usage.integration.api_key' => null,
        ]);

        AiChatbotKnowledge::create([
            'title' => 'Library WiFi Policy',
            'category' => 'faq',
            'keywords' => 'wifi, library, internet, password',
            'content' => 'Connect to Campus-LMS-WiFi using your student portal credentials.',
            'priority' => 95,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->student)
            ->postJson(route('student.assistant.store'), [
                'message' => 'How do I connect to the library wifi?',
            ]);

        $response->assertOk()
            ->assertJsonPath('mode', 'local')
            ->assertJsonPath('fallback', false);

        $this->assertStringContainsString('Campus-LMS-WiFi', (string) $response->json('reply'));
        $conversationId = $response->json('conversation_id');
        $this->assertNotNull($conversationId);

        $this->assertDatabaseHas('ai_chat_conversations', [
            'id' => $conversationId,
            'user_id' => $this->student->id,
        ]);
        $this->assertDatabaseCount('ai_chat_messages', 2);
        $this->assertDatabaseHas('ai_usage_logs', [
            'user_id' => $this->student->id,
            'feature' => AiUsageLog::FEATURE_AI_TUTOR,
            'source' => AiUsageLog::SOURCE_LOCAL_FEATURE,
            'status' => AiUsageLog::STATUS_SUCCESS,
        ]);
    }

    public function test_student_chat_uses_openai_provider_with_multi_turn_history_and_lesson_grounding(): void
    {
        config([
            'ai_usage.integration.provider' => 'openai',
            'ai_usage.integration.model' => 'gpt-4o-mini',
            'ai_usage.integration.api_key' => 'sk-test-key',
        ]);

        $course = Course::factory()->create([
            'code' => 'CS-101',
            'title' => 'Database Systems',
            'status' => 'published',
        ]);
        $class = ClassModel::factory()->create([
            'course_id' => $course->id,
            'instructor_id' => $this->instructor->id,
        ]);
        Enrollment::factory()->create([
            'student_id' => $this->student->id,
            'class_id' => $class->id,
            'status' => 'active',
        ]);
        $module = Module::factory()->create([
            'course_id' => $course->id,
            'title' => 'SQL Fundamentals',
        ]);
        Lesson::factory()->create([
            'module_id' => $module->id,
            'title' => 'Understanding INNER JOIN',
            'description' => 'Combining rows across related SQL tables.',
            'content' => '<p>An INNER JOIN returns rows that have matching values in both tables.</p>',
            'status' => Lesson::STATUS_PUBLISHED,
        ]);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'model' => 'gpt-4o-mini',
                'choices' => [
                    [
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'An **INNER JOIN** matches rows across two tables based on a related column.',
                        ],
                    ],
                ],
                'usage' => [
                    'prompt_tokens' => 320,
                    'completion_tokens' => 45,
                    'total_tokens' => 365,
                ],
            ], 200),
        ]);

        // Turn 1
        $first = $this->actingAs($this->student)
            ->postJson(route('student.assistant.store'), [
                'message' => 'Explain INNER JOIN from my Database Systems lesson',
                'course_id' => $course->id,
            ]);

        $first->assertOk()
            ->assertJsonPath('mode', 'llm')
            ->assertJsonPath('provider', 'openai')
            ->assertJsonPath('model', 'gpt-4o-mini')
            ->assertJsonPath('fallback', false);

        $conversationId = $first->json('conversation_id');

        // Turn 2 (follow-up in the same conversation)
        $second = $this->actingAs($this->student)
            ->postJson(route('student.assistant.store'), [
                'message' => 'Give me a short SQL example of that',
                'conversation_id' => $conversationId,
            ]);

        $second->assertOk()->assertJsonPath('mode', 'llm');

        // Verify the second request included prior conversation history and grounded lesson content
        Http::assertSentCount(2);
        Http::assertSent(function ($request) {
            $messages = $request['messages'] ?? [];
            $system = $messages[0]['content'] ?? '';

            return $request->url() === 'https://api.openai.com/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer sk-test-key')
                && str_contains($system, 'CS-101: Database Systems')
                && count($messages) >= 4; // system + turn1 user + turn1 assistant + turn2 user
        });

        $this->assertDatabaseHas('ai_usage_logs', [
            'user_id' => $this->student->id,
            'feature' => AiUsageLog::FEATURE_AI_TUTOR,
            'source' => AiUsageLog::SOURCE_EXTERNAL_API,
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'total_tokens' => 365,
            'status' => AiUsageLog::STATUS_SUCCESS,
        ]);
    }

    public function test_student_chat_supports_google_gemini_provider(): void
    {
        config([
            'ai_usage.integration.provider' => 'gemini',
            'ai_usage.integration.model' => 'gemini-2.5-flash',
            'ai_usage.integration.api_key' => 'AIza-test-gemini',
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'role' => 'model',
                            'parts' => [
                                ['text' => 'Photosynthesis converts sunlight into chemical energy in plants.'],
                            ],
                        ],
                    ],
                ],
                'usageMetadata' => [
                    'promptTokenCount' => 150,
                    'candidatesTokenCount' => 25,
                    'totalTokenCount' => 175,
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->student)
            ->postJson(route('student.assistant.store'), [
                'message' => 'What is photosynthesis?',
            ]);

        $response->assertOk()
            ->assertJsonPath('mode', 'llm')
            ->assertJsonPath('provider', 'gemini')
            ->assertJsonPath('model', 'gemini-2.5-flash');

        $this->assertStringContainsString('Photosynthesis converts sunlight', (string) $response->json('reply'));

        Http::assertSent(fn ($request) => $request->hasHeader('x-goog-api-key', 'AIza-test-gemini'));

        $this->assertDatabaseHas('ai_usage_logs', [
            'user_id' => $this->student->id,
            'source' => AiUsageLog::SOURCE_EXTERNAL_API,
            'provider' => 'gemini',
            'total_tokens' => 175,
        ]);
    }

    public function test_student_chat_falls_back_cleanly_when_external_api_fails(): void
    {
        config([
            'ai_usage.integration.provider' => 'openai',
            'ai_usage.integration.model' => 'gpt-4o-mini',
            'ai_usage.integration.api_key' => 'sk-test-key',
        ]);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'error' => ['message' => 'Rate limit exceeded'],
            ], 429),
        ]);

        $response = $this->actingAs($this->student)
            ->postJson(route('student.assistant.store'), [
                'message' => 'Hi there!',
            ]);

        $response->assertOk()
            ->assertJsonPath('mode', 'local')
            ->assertJsonPath('fallback', true);

        $this->assertDatabaseHas('ai_usage_logs', [
            'user_id' => $this->student->id,
            'source' => AiUsageLog::SOURCE_EXTERNAL_API,
            'status' => AiUsageLog::STATUS_FAILED,
            'http_status' => 429,
        ]);
    }

    public function test_student_cannot_access_or_delete_another_students_conversation(): void
    {
        $conversation = AiChatConversation::create([
            'user_id' => $this->student->id,
            'title' => 'Private study thread',
            'last_message_at' => now(),
        ]);

        $this->actingAs($this->otherStudent)
            ->getJson(route('student.assistant.conversations.show', $conversation))
            ->assertForbidden();

        $this->actingAs($this->otherStudent)
            ->postJson(route('student.assistant.store'), [
                'message' => 'Hijack attempt',
                'conversation_id' => $conversation->id,
            ])
            ->assertForbidden();

        $this->actingAs($this->otherStudent)
            ->deleteJson(route('student.assistant.conversations.destroy', $conversation))
            ->assertForbidden();

        // Owner can view and delete
        $this->actingAs($this->student)
            ->getJson(route('student.assistant.conversations.show', $conversation))
            ->assertOk()
            ->assertJsonPath('conversation.title', 'Private study thread');

        $this->actingAs($this->student)
            ->deleteJson(route('student.assistant.conversations.destroy', $conversation))
            ->assertOk()
            ->assertJsonPath('deleted', true);

        $this->assertSoftDeleted('ai_chat_conversations', ['id' => $conversation->id]);
    }

    public function test_admin_can_configure_chatbot_training_and_non_admins_are_forbidden(): void
    {
        $this->actingAs($this->student)->get(route('admin.chatbot-training.index'))->assertForbidden();
        $this->actingAs($this->instructor)->get(route('admin.chatbot-training.index'))->assertForbidden();
        $this->actingAs($this->aaStaff)->get(route('admin.chatbot-training.index'))->assertForbidden();

        $this->actingAs($this->admin)
            ->get(route('admin.chatbot-training.index'))
            ->assertOk()
            ->assertSee('Chatbot Training');

        // Update settings including encrypted API key
        $this->actingAs($this->admin)
            ->put(route('admin.chatbot-training.settings.update'), [
                'bot_name' => 'Campus AI Mentor',
                'welcome_message' => 'Welcome to Campus AI Mentor!',
                'system_prompt' => 'You are a supportive Taglish tutor.',
                'guardrails' => 'Do not fabricate official AA grades.',
                'suggested_prompts_text' => "Explain my lesson\nCheck my deadlines",
                'provider' => 'openai',
                'model' => 'gpt-4o-mini',
                'api_key' => 'sk-super-secret-value',
                'temperature' => 0.35,
                'max_tokens' => 800,
                'history_turns' => 8,
                'use_lms_lessons' => 1,
                'use_student_notes' => 1,
                'is_enabled' => 1,
            ])
            ->assertRedirect(route('admin.chatbot-training.index'));

        $setting = AiChatbotSetting::current();
        $this->assertSame('Campus AI Mentor', $setting->bot_name);
        $this->assertSame('openai', $setting->provider);
        $this->assertTrue($setting->hasStoredApiKey());
        $this->assertSame('sk-super-secret-value', $setting->safeApiKey());

        // Plaintext API key must never appear in the rendered HTML
        $this->actingAs($this->admin)
            ->get(route('admin.chatbot-training.index'))
            ->assertOk()
            ->assertSee('Campus AI Mentor')
            ->assertDontSee('sk-super-secret-value');

        // Add & toggle & delete knowledge entry
        $this->actingAs($this->admin)
            ->post(route('admin.chatbot-training.knowledge.store'), [
                'title' => 'Midterm Schedule Guide',
                'category' => 'academic_policy',
                'keywords' => 'midterm, schedule, permit',
                'priority' => 85,
                'content' => 'Midterm exams run in Week 9. Bring your school ID.',
            ])
            ->assertRedirect();

        $entry = AiChatbotKnowledge::where('title', 'Midterm Schedule Guide')->firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('admin.chatbot-training.knowledge.toggle', $entry))
            ->assertRedirect();

        $this->assertFalse($entry->fresh()->is_active);

        $this->actingAs($this->admin)
            ->delete(route('admin.chatbot-training.knowledge.destroy', $entry))
            ->assertRedirect();

        $this->assertSoftDeleted('ai_chatbot_knowledge', ['id' => $entry->id]);
    }

    public function test_chatbot_seeder_is_idempotent(): void
    {
        $initialSettings = AiChatbotSetting::count();
        $initialKnowledge = AiChatbotKnowledge::count();

        $this->seed(AiChatbotSeeder::class);

        $this->assertSame($initialSettings, AiChatbotSetting::count());
        $this->assertSame($initialKnowledge, AiChatbotKnowledge::count());
    }

    public function test_admin_can_test_llm_connection_and_run_sandbox_preview(): void
    {
        config([
            'ai_usage.integration.provider' => 'openai',
            'ai_usage.integration.model' => 'gpt-4o-mini',
            'ai_usage.integration.api_key' => 'sk-test-key',
        ]);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'model' => 'gpt-4o-mini',
                'choices' => [
                    ['message' => ['role' => 'assistant', 'content' => 'Connection successful.']],
                ],
                'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 4, 'total_tokens' => 24],
            ], 200),
        ]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.chatbot-training.test-connection'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('provider', 'openai')
            ->assertJsonPath('reply', 'Connection successful.');

        $this->actingAs($this->admin)
            ->postJson(route('admin.chatbot-training.sandbox'), [
                'message' => 'How do official AA grades work?',
            ])
            ->assertOk()
            ->assertJsonPath('mode', 'llm')
            ->assertJsonPath('provider', 'openai');
    }

    public function test_student_lesson_grounding_is_scoped_strictly_to_enrolled_courses(): void
    {
        config([
            'ai_usage.integration.provider' => null,
            'ai_usage.integration.api_key' => null,
        ]);

        $secretCourse = Course::factory()->create([
            'code' => 'SEC-999',
            'title' => 'Unenrolled Secret Course',
            'status' => 'published',
        ]);
        $secretModule = Module::factory()->create(['course_id' => $secretCourse->id]);
        Lesson::factory()->create([
            'module_id' => $secretModule->id,
            'title' => 'Quantum Cryptography Blueprint',
            'content' => '<p>Top secret unenrolled content xyz123.</p>',
            'status' => Lesson::STATUS_PUBLISHED,
        ]);

        $response = $this->actingAs($this->student)
            ->postJson(route('student.assistant.store'), [
                'message' => 'Tell me about Quantum Cryptography Blueprint',
                'course_id' => $secretCourse->id,
            ]);

        $response->assertOk();
        $this->assertStringNotContainsString('xyz123', (string) $response->json('reply'));
    }

    public function test_student_can_use_study_modes_and_rename_own_conversation_only(): void
    {
        config([
            'ai_usage.integration.provider' => 'mistral',
            'ai_usage.integration.model' => 'mistral-small-latest',
            'ai_usage.integration.api_key' => 'mistral-free-test-key',
        ]);

        Http::fake([
            'https://api.mistral.ai/v1/chat/completions' => Http::response([
                'model' => 'mistral-small-latest',
                'choices' => [['message' => ['role' => 'assistant', 'content' => '1. What is normalization?']]],
                'usage' => ['prompt_tokens' => 90, 'completion_tokens' => 20, 'total_tokens' => 110],
            ], 200),
        ]);

        $chat = $this->actingAs($this->student)
            ->postJson(route('student.assistant.store'), [
                'message' => 'Quiz me on database normalization',
                'study_mode' => 'quiz',
            ])
            ->assertOk()
            ->assertJsonPath('mode', 'llm')
            ->assertJsonPath('provider', 'mistral')
            ->assertJsonPath('study_mode', 'quiz');

        Http::assertSent(function ($request) {
            $system = $request['messages'][0]['content'] ?? '';

            return str_contains($system, 'ACTIVE STUDY MODE: Quiz Me');
        });

        $convId = $chat->json('conversation_id');

        // Another student cannot rename
        $this->actingAs($this->otherStudent)
            ->patchJson(route('student.assistant.conversations.rename', $convId), ['title' => 'Hijacked'])
            ->assertForbidden();

        // Owner can rename
        $this->actingAs($this->student)
            ->patchJson(route('student.assistant.conversations.rename', $convId), ['title' => 'DBMS Quiz Reviewer'])
            ->assertOk()
            ->assertJsonPath('title', 'DBMS Quiz Reviewer');

        $this->assertDatabaseHas('ai_chat_conversations', [
            'id' => $convId,
            'title' => 'DBMS Quiz Reviewer',
        ]);

        // Verify all 10 free-tier providers are configured
        $freeProviders = collect(config('ai_usage.providers'))
            ->filter(fn ($meta) => ! empty($meta['free_tier']))
            ->keys()
            ->all();

        foreach (['gemini', 'groq', 'openrouter', 'cerebras', 'huggingface', 'mistral', 'github_models', 'nvidia', 'sambanova', 'ollama'] as $expected) {
            $this->assertContains($expected, $freeProviders);
        }
    }

    public function test_enrolled_student_grounding_uses_valid_mysql_columns_and_includes_published_quizzes(): void
    {
        config([
            'ai_usage.integration.provider' => 'groq',
            'ai_usage.integration.model' => 'llama-3.3-70b-versatile',
            'ai_usage.integration.api_key' => 'gsk-test-key',
        ]);

        $course = Course::factory()->create([
            'code' => 'IT-204',
            'title' => 'Web Engineering',
            'status' => 'published',
        ]);
        $class = ClassModel::factory()->create([
            'course_id' => $course->id,
            'instructor_id' => $this->instructor->id,
            'code' => 'IT204-A',
        ]);
        Enrollment::factory()->create([
            'student_id' => $this->student->id,
            'class_id' => $class->id,
            'status' => 'active',
        ]);
        Quiz::create([
            'class_id' => $class->id,
            'title' => 'HTTP & REST Quiz',
            'slug' => 'http-rest-quiz',
            'status' => Quiz::STATUS_PUBLISHED,
            'availability_until' => now()->addDays(3),
            'created_by' => $this->instructor->id,
        ]);

        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'model' => 'llama-3.3-70b-versatile',
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'Focus on HTTP & REST Quiz first.']]],
                'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 15, 'total_tokens' => 135],
            ], 200),
        ]);

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $response = $this->actingAs($this->student)
            ->postJson(route('student.assistant.store'), [
                'message' => 'What quizzes do I have coming up?',
                'course_id' => $course->id,
            ]);

        $response->assertOk()
            ->assertJsonPath('mode', 'llm')
            ->assertJsonPath('provider', 'groq');

        $allSql = implode("\n", $queries);
        $this->assertStringNotContainsString('class_code', $allSql);
        $this->assertStringNotContainsString('available_until', $allSql);
        $this->assertStringContainsString('availability_until', $allSql);

        Http::assertSent(function ($request) {
            $system = $request['messages'][0]['content'] ?? '';

            return str_contains($system, 'HTTP & REST Quiz')
                && str_contains($system, 'IT-204: Web Engineering');
        });

        // A stale/deleted conversation_id falls back cleanly to a fresh thread
        $stale = $this->actingAs($this->student)
            ->postJson(route('student.assistant.store'), [
                'message' => 'Start fresh if old thread is gone',
                'conversation_id' => 999999,
            ]);

        $stale->assertOk()->assertJsonPath('mode', 'llm');
        $this->assertNotNull($stale->json('conversation_id'));
    }

    public function test_gemini_client_merges_consecutive_user_turns_and_skips_thought_parts(): void
    {
        config([
            'ai_usage.integration.provider' => 'gemini',
            'ai_usage.integration.model' => 'gemini-2.5-flash',
            'ai_usage.integration.api_key' => 'AIza-test-gemini',
        ]);

        // Simulate an interrupted thread that already has an orphaned user message
        $conversation = AiChatConversation::create([
            'user_id' => $this->student->id,
            'title' => 'Interrupted thread',
            'last_message_at' => now(),
        ]);
        $conversation->messages()->create([
            'role' => 'user',
            'content' => 'Previous failed message',
            'source' => AiUsageLog::SOURCE_LOCAL_FEATURE,
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'role' => 'model',
                            'parts' => [
                                ['text' => 'Internal reasoning trace...', 'thought' => true],
                                ['text' => 'Here is your clean final study explanation.'],
                            ],
                        ],
                    ],
                ],
                'usageMetadata' => [
                    'promptTokenCount' => 110,
                    'candidatesTokenCount' => 18,
                    'totalTokenCount' => 128,
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->student)
            ->postJson(route('student.assistant.store'), [
                'message' => 'Can you try again?',
                'conversation_id' => $conversation->id,
            ]);

        $response->assertOk()
            ->assertJsonPath('mode', 'llm')
            ->assertJsonPath('provider', 'gemini')
            ->assertJsonPath('reply', 'Here is your clean final study explanation.');

        Http::assertSent(function ($request) {
            $contents = $request['contents'] ?? [];

            return count($contents) === 1
                && ($contents[0]['role'] ?? null) === 'user'
                && str_contains($contents[0]['parts'][0]['text'] ?? '', 'Previous failed message')
                && str_contains($contents[0]['parts'][0]['text'] ?? '', 'Can you try again?');
        });
    }

    public function test_assistant_hides_stop_button_when_idle_and_floating_shortcut_renders_on_student_pages(): void
    {
        // Full assistant page explicitly enforces [hidden] display:none on stop/scroll buttons
        // and does not render the duplicate floating shortcut.
        $this->actingAs($this->student)
            ->get(route('student.assistant.index'))
            ->assertOk()
            ->assertSee('.gpt-send-btn[hidden], .gpt-stop-btn[hidden] { display: none !important; }', false)
            ->assertSee('.gpt-scroll-btn[hidden] { display: none !important; }', false)
            ->assertDontSee('id="studentAiShortcutBtn"', false);

        // Regular student pages render the floating AI Tutor shortcut & quick-chat drawer.
        $this->actingAs($this->student)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('id="studentAiShortcutBtn"', false)
            ->assertSee('id="studentAiDrawer"', false);

        // Non-student panels do not render the student floating shortcut.
        $this->actingAs($this->instructor)
            ->get(route('instructor.dashboard'))
            ->assertOk()
            ->assertDontSee('id="studentAiShortcutBtn"', false);
    }

    public function test_gemini_25_flash_disables_thinking_budget_and_recovers_from_stale_cross_provider_settings(): void
    {
        // Simulate admin switching provider to Gemini while old Groq base_url & model
        // were left behind in DB, plus quotes around the API key.
        $setting = AiChatbotSetting::current();
        $setting->provider = 'gemini';
        $setting->model = 'llama-3.3-70b-versatile';
        $setting->base_url = 'https://api.groq.com/openai/v1';
        $setting->api_key = '"AIza-clean-test-key"';
        $setting->save();

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'role' => 'model',
                            'parts' => [['text' => 'Connection successful.']],
                        ],
                    ],
                ],
                'usageMetadata' => ['promptTokenCount' => 12, 'candidatesTokenCount' => 4, 'totalTokenCount' => 16],
            ], 200),
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson(route('admin.ai-monitoring.provider.test'));

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('provider', 'gemini')
            ->assertJsonPath('model', 'gemini-2.5-flash');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent'
                && $request->hasHeader('x-goog-api-key', 'AIza-clean-test-key')
                && ($request['generationConfig']['thinkingConfig']['thinkingBudget'] ?? null) === 0;
        });
    }

    public function test_admin_can_test_unsaved_draft_provider_credentials_and_normalized_openai_url(): void
    {
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'model' => 'llama-3.3-70b-versatile',
                'choices' => [
                    ['message' => ['role' => 'assistant', 'content' => 'Connection successful.']],
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson(route('admin.ai-monitoring.provider.test'), [
                'provider' => 'groq',
                'model' => 'llama-3.3-70b-versatile',
                // User accidentally pasted full /chat/completions endpoint
                'base_url' => 'https://api.groq.com/openai/v1/chat/completions',
                'api_key' => 'gsk_unsaved_draft_key',
            ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('provider', 'groq');

        Http::assertSent(fn ($request) => $request->url() === 'https://api.groq.com/openai/v1/chat/completions'
            && $request->hasHeader('Authorization', 'Bearer gsk_unsaved_draft_key'));
    }
}
