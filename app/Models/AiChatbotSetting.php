<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AiChatbotSetting extends Model
{
    protected $fillable = [
        'bot_name',
        'welcome_message',
        'system_prompt',
        'guardrails',
        'suggested_prompts',
        'provider',
        'model',
        'base_url',
        'api_key',
        'temperature',
        'max_tokens',
        'history_turns',
        'use_lms_lessons',
        'use_student_notes',
        'is_enabled',
        'updated_by',
    ];

    protected $hidden = [
        'api_key',
    ];

    protected function casts(): array
    {
        return [
            'suggested_prompts' => 'array',
            'api_key' => 'encrypted',
            'temperature' => 'float',
            'max_tokens' => 'integer',
            'history_turns' => 'integer',
            'use_lms_lessons' => 'boolean',
            'use_student_notes' => 'boolean',
            'is_enabled' => 'boolean',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function defaultSystemPrompt(): string
    {
        return implode("\n", [
            'You are a friendly, clear, ChatGPT-style AI Study Assistant built into this Learning Management System (LMS).',
            'Match the student\'s language naturally (English, Filipino/Tagalog, or Taglish) while keeping explanations accurate, structured, and easy to follow.',
            'Use clean Markdown formatting (short headings, bullet points, numbered steps, and fenced code blocks when helpful).',
            'Ground your answers in the student\'s live LMS data (enrolled courses, published lessons, deadlines, progress, personal study notes) and the school\'s training knowledge base whenever provided.',
            'If a question is general academic help (explaining concepts, formulas, programming, writing tips, review questions), teach clearly with concrete examples and offer to quiz the student afterward.',
        ]);
    }

    public static function defaultGuardrails(): string
    {
        return implode("\n", [
            '- Never claim to change official grades, enrollments, or Academic Affairs (AA) records; remind students that official grades and enrollments are managed by Academic Affairs.',
            '- When asked about quizzes or exams, guide the student through concepts, worked examples, and practice questions instead of encouraging cheating.',
            '- Never invent deadlines, scores, or lesson content that are not in the provided LMS context — be transparent when data is unavailable.',
        ]);
    }

    public static function defaultWelcomeMessage(): string
    {
        return "Hi! I'm your AI Study Assistant. Ask me anything about your lessons, deadlines, study plans, or concepts you want explained step-by-step — in English or Taglish.";
    }

    /**
     * @return array<int, string>
     */
    public static function defaultSuggestedPrompts(): array
    {
        return [
            'What are my upcoming deadlines and what should I prioritize first?',
            'Explain my current lesson in simple terms with an example',
            'Give me 3 practice review questions based on my enrolled course',
            'How am I doing overall and how can I improve my readiness?',
        ];
    }

    public static function current(): self
    {
        try {
            if (Schema::hasTable('ai_chatbot_settings')) {
                $existing = static::query()->orderBy('id')->first();
                if ($existing) {
                    return $existing;
                }
            }
        } catch (Throwable) {
            // Fall back to in-memory defaults during early boot or migrations.
        }

        return new static([
            'bot_name' => 'LMS Study Assistant',
            'welcome_message' => static::defaultWelcomeMessage(),
            'system_prompt' => static::defaultSystemPrompt(),
            'guardrails' => static::defaultGuardrails(),
            'suggested_prompts' => static::defaultSuggestedPrompts(),
            'temperature' => (float) config('ai_usage.integration.temperature', 0.4),
            'max_tokens' => (int) config('ai_usage.integration.max_tokens', 900),
            'history_turns' => 10,
            'use_lms_lessons' => true,
            'use_student_notes' => true,
            'is_enabled' => true,
        ]);
    }

    public function hasStoredApiKey(): bool
    {
        $raw = $this->attributes['api_key'] ?? $this->getRawOriginal('api_key');

        return is_string($raw) && trim($raw) !== '';
    }

    public function safeApiKey(): ?string
    {
        if (! $this->hasStoredApiKey()) {
            return null;
        }

        try {
            $value = $this->api_key;

            return is_string($value) && trim($value) !== '' ? trim($value) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
