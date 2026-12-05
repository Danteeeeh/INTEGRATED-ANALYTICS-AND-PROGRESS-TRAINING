<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiUsageLog extends Model
{
    use HasFactory;

    public const FEATURE_AI_TUTOR = 'ai_tutor';

    public const FEATURE_AI_TRAINER_RULES = 'ai_trainer_rules';

    /** @deprecated Logs from the retired ML experiment only. */
    public const FEATURE_AI_TRAINER_ML = 'ai_trainer_ml';

    public const FEATURE_AI_TRAINER_KNOWLEDGE = 'ai_trainer_knowledge';

    public const FEATURE_AI_FEEDBACK = 'ai_feedback_suggestion';

    public const FEATURE_AI_LEARNING_PLAN = 'ai_learning_plan';

    public const SOURCE_LOCAL_FEATURE = 'local_feature';

    public const SOURCE_EXTERNAL_API = 'external_api';

    public const SOURCES = [
        self::SOURCE_LOCAL_FEATURE => 'Local AI feature',
        self::SOURCE_EXTERNAL_API => 'External AI API',
    ];

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUSES = [
        self::STATUS_SUCCESS => 'Success',
        self::STATUS_FAILED => 'Failed',
        self::STATUS_SKIPPED => 'Skipped',
    ];

    public const FEATURE_LABELS = [
        self::FEATURE_AI_TUTOR => 'AI Tutor',
        self::FEATURE_AI_TRAINER_RULES => 'Train Your AI (rules)',
        self::FEATURE_AI_TRAINER_ML => 'Train Your AI (legacy ML)',
        self::FEATURE_AI_TRAINER_KNOWLEDGE => 'AI Trainer notes',
        self::FEATURE_AI_FEEDBACK => 'Feedback suggestions',
        self::FEATURE_AI_LEARNING_PLAN => 'AI learning plans',
    ];

    public static function featureLabel(?string $feature): string
    {
        if ($feature === null || $feature === '') {
            return 'Unknown';
        }

        return self::FEATURE_LABELS[$feature] ?? $feature;
    }

    protected $fillable = [
        'user_id',
        'role_slug',
        'feature',
        'source',
        'provider',
        'model',
        'action',
        'status',
        'http_status',
        'prompt_tokens',
        'completion_tokens',
        'total_tokens',
        'estimated_cost',
        'duration_ms',
        'error_message',
        'prompt_summary',
        'response_summary',
        'metadata',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'http_status' => 'integer',
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
            'total_tokens' => 'integer',
            'estimated_cost' => 'decimal:6',
            'duration_ms' => 'integer',
        ];
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source] ?? ucfirst((string) $this->source);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function isApiRequest(): bool
    {
        return $this->source === self::SOURCE_EXTERNAL_API;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
