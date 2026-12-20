<?php

namespace App\Services;

use App\Models\AiUsageLog;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Records AI feature interactions (Study Assistant, Student AI Trainer,
 * Personalized Learning Plans, Feedback Suggestions) so institution admins can
 * audit and monitor AI usage across the LMS.
 *
 * Two kinds of rows exist and are never mixed:
 *
 *  - local_feature: a deterministic feature actually ran (rule book, keyword
 *    match, plan generation). Every existing feature already writes these
 *    through log().
 *  - external_api: code that really performed an HTTP call to a provider
 *    records it with recordApiRequest()/recordApiFailure(). Nothing in this
 *    deployment calls them until an integration is configured, so the
 *    dashboard correctly reports no API usage rather than inventing any.
 */
class AiMonitoringService
{
    public function log(
        ?User $user,
        string $feature,
        string $action,
        ?string $promptSummary = null,
        ?string $responseSummary = null,
        array $metadata = []
    ): AiUsageLog {
        return $this->recordFeatureExecution(
            $user,
            $feature,
            $action,
            $promptSummary,
            $responseSummary,
            $metadata
        );
    }

    /**
     * A deterministic AI feature executed. This is an actual execution, never
     * a synthetic counter.
     */
    public function recordFeatureExecution(
        ?User $user,
        string $feature,
        string $action,
        ?string $promptSummary = null,
        ?string $responseSummary = null,
        array $metadata = [],
        ?int $durationMs = null
    ): AiUsageLog {
        return $this->store($user, [
            'feature' => $feature,
            'source' => AiUsageLog::SOURCE_LOCAL_FEATURE,
            'provider' => null,
            'model' => null,
            'action' => $action,
            'status' => AiUsageLog::STATUS_SUCCESS,
            'http_status' => null,
            'prompt_tokens' => null,
            'completion_tokens' => null,
            'total_tokens' => null,
            'estimated_cost' => null,
            'duration_ms' => $durationMs,
            'error_message' => null,
            'prompt_summary' => $promptSummary,
            'response_summary' => $responseSummary,
            'metadata' => $metadata,
        ]);
    }

    /**
     * A deterministic feature could not deliver its result. Failed executions
     * are recorded so an admin can see them; they never fabricate usage.
     */
    public function recordFeatureFailure(
        ?User $user,
        string $feature,
        string $action,
        string $error,
        array $metadata = []
    ): AiUsageLog {
        return $this->store($user, [
            'feature' => $feature,
            'source' => AiUsageLog::SOURCE_LOCAL_FEATURE,
            'action' => $action,
            'status' => AiUsageLog::STATUS_FAILED,
            'duration_ms' => null,
            'error_message' => $error,
            'metadata' => $metadata,
        ]);
    }

    /**
     * Record the outcome of an external AI API call.
     *
     * Call this only from code that has actually issued the request. Pass the
     * provider's reported token counts; when they are absent the token columns
     * stay null instead of being estimated, and the cost is only computed from
     * tokens that really came back.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function recordApiRequest(
        ?User $user,
        string $feature,
        string $action,
        array $attributes = []
    ): AiUsageLog {
        $provider = $attributes['provider'] ?? config('ai_usage.integration.provider');
        $model = $attributes['model'] ?? config('ai_usage.integration.model');
        $promptTokens = $this->nullableInt($attributes['prompt_tokens'] ?? null);
        $completionTokens = $this->nullableInt($attributes['completion_tokens'] ?? null);
        $totalTokens = $this->nullableInt($attributes['total_tokens'] ?? null)
            ?? (($promptTokens ?? 0) + ($completionTokens ?? 0) ?: null);

        return $this->store($user, [
            'feature' => $feature,
            'source' => AiUsageLog::SOURCE_EXTERNAL_API,
            'provider' => $provider,
            'model' => $model,
            'action' => $action,
            'status' => $attributes['status'] ?? AiUsageLog::STATUS_SUCCESS,
            'http_status' => $this->nullableInt($attributes['http_status'] ?? null),
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
            'estimated_cost' => $attributes['estimated_cost']
                ?? $this->estimateCost($provider, $model, $promptTokens, $completionTokens),
            'duration_ms' => $this->nullableInt($attributes['duration_ms'] ?? null),
            'error_message' => $attributes['error_message'] ?? null,
            'prompt_summary' => $attributes['prompt_summary'] ?? null,
            'response_summary' => $attributes['response_summary'] ?? null,
            'metadata' => $attributes['metadata'] ?? [],
        ]);
    }

    /**
     * Record a real API call that failed (timeout, 4xx/5xx, provider error).
     */
    public function recordApiFailure(
        ?User $user,
        string $feature,
        string $action,
        ?int $httpStatus,
        string $error,
        array $metadata = []
    ): AiUsageLog {
        return $this->recordApiRequest($user, $feature, $action, [
            'provider' => $metadata['provider'] ?? null,
            'model' => $metadata['model'] ?? null,
            'duration_ms' => $metadata['duration_ms'] ?? null,
            'status' => AiUsageLog::STATUS_FAILED,
            'http_status' => $httpStatus,
            'error_message' => $error,
            'metadata' => $metadata,
        ]);
    }

    /**
     * True when a real external provider + key is configured in .env/config
     * or saved in Admin Chatbot Training settings.
     */
    public function integrationConfigured(): bool
    {
        if (filled(config('ai_usage.integration.provider'))
            && filled(config('ai_usage.integration.api_key'))) {
            return true;
        }

        return app(AiLlmClient::class)->isConfigured();
    }

    /**
     * Cost from the configured rate card. Returns null when no rate is known,
     * so the UI can say "not configured" rather than showing a made-up number.
     */
    public function estimateCost(
        ?string $provider,
        ?string $model,
        ?int $promptTokens,
        ?int $completionTokens
    ): ?float {
        if (($promptTokens ?? 0) <= 0 && ($completionTokens ?? 0) <= 0) {
            return null;
        }

        $models = (array) config('ai_usage.pricing.models', []);
        $rates = ($provider && $model && isset($models[$provider][$model]))
            ? $models[$provider][$model]
            : ($model && isset($models[$model]) ? $models[$model] : (array) config('ai_usage.pricing.default', []));

        $promptRate = (float) ($rates['prompt_per_1k'] ?? 0);
        $completionRate = (float) ($rates['completion_per_1k'] ?? 0);

        if ($promptRate <= 0 && $completionRate <= 0) {
            return null;
        }

        return round(
            (($promptTokens ?? 0) / 1000 * $promptRate)
            + (($completionTokens ?? 0) / 1000 * $completionRate),
            6
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function store(?User $user, array $attributes): AiUsageLog
    {
        $metadata = $attributes['metadata'] ?? null;

        return AiUsageLog::create([
            'user_id' => $user?->id,
            'role_slug' => $user?->role?->slug,
            'feature' => Str::limit($attributes['feature'], 64, ''),
            'source' => $attributes['source'] ?? AiUsageLog::SOURCE_LOCAL_FEATURE,
            'provider' => isset($attributes['provider']) ? Str::limit((string) $attributes['provider'], 40, '') : null,
            'model' => isset($attributes['model']) ? Str::limit((string) $attributes['model'], 80, '') : null,
            'action' => Str::limit($attributes['action'], 64, ''),
            'status' => $attributes['status'] ?? AiUsageLog::STATUS_SUCCESS,
            'http_status' => $attributes['http_status'] ?? null,
            'prompt_tokens' => $attributes['prompt_tokens'] ?? null,
            'completion_tokens' => $attributes['completion_tokens'] ?? null,
            'total_tokens' => $attributes['total_tokens'] ?? null,
            'estimated_cost' => $attributes['estimated_cost'] ?? null,
            'duration_ms' => $attributes['duration_ms'] ?? null,
            'error_message' => isset($attributes['error_message'])
                ? Str::limit(trim((string) $attributes['error_message']), 900)
                : null,
            'prompt_summary' => isset($attributes['prompt_summary'])
                ? Str::limit(trim((string) $attributes['prompt_summary']), 495)
                : null,
            'response_summary' => isset($attributes['response_summary'])
                ? Str::limit(trim((string) $attributes['response_summary']), 495)
                : null,
            'metadata' => ! empty($metadata) ? $metadata : null,
            'ip_address' => app()->runningInConsole() ? null : request()?->ip(),
        ]);
    }

    private function nullableInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
