<?php

namespace App\Services;

use App\Models\AiChatbotSetting;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Multi-provider LLM HTTP client for the LMS Study Assistant.
 *
 * Supports OpenAI (ChatGPT), Google Gemini, Groq, OpenRouter, Ollama, and any
 * custom OpenAI-compatible chat completions endpoint using Laravel's built-in
 * HTTP client.
 */
class AiLlmClient
{
    /**
     * Resolve effective provider credentials from Admin DB settings (if set)
     * with fallback to .env / config('ai_usage.integration').
     *
     * @return array{
     *     configured: bool,
     *     config_source: string,
     *     provider: ?string,
     *     provider_label: string,
     *     protocol: string,
     *     model: ?string,
     *     base_url: ?string,
     *     api_key: ?string,
     *     requires_key: bool,
     *     timeout: int,
     *     max_tokens: int,
     *     temperature: float
     * }
     */
    public function resolveConfig(?AiChatbotSetting $setting = null): array
    {
        $setting ??= AiChatbotSetting::current();
        $presets = (array) config('ai_usage.providers', []);

        $dbProvider = filled($setting->provider) ? strtolower(trim((string) $setting->provider)) : null;
        $envProviderRaw = $this->resolveEnvValue(
            config('ai_usage.integration.provider') ?: config('services.ai.provider'),
            ['AI_API_PROVIDER', 'AI_PROVIDER']
        );
        $envProvider = $envProviderRaw !== null ? strtolower($envProviderRaw) : null;

        $dbKey = $this->cleanCredential($setting->safeApiKey());
        $keyDecryptionFailed = $setting->hasStoredApiKey() && $dbKey === null;

        $envKey = $this->cleanCredential($this->resolveEnvValue(
            config('ai_usage.integration.api_key') ?: config('services.ai.api_key'),
            ['AI_API_KEY']
        ));

        // Support common provider-specific env var names (e.g. GEMINI_API_KEY,
        // GROQ_API_KEY, OPENAI_API_KEY, OPENROUTER_API_KEY) when AI_API_KEY is empty.
        $providerEnvKeyMap = [
            'gemini' => ['GEMINI_API_KEY', 'GOOGLE_AI_API_KEY', 'GOOGLE_API_KEY'],
            'groq' => ['GROQ_API_KEY'],
            'openrouter' => ['OPENROUTER_API_KEY'],
            'openai' => ['OPENAI_API_KEY'],
            'mistral' => ['MISTRAL_API_KEY'],
            'cerebras' => ['CEREBRAS_API_KEY'],
            'huggingface' => ['HF_TOKEN', 'HUGGINGFACE_API_KEY'],
            'github_models' => ['GITHUB_MODELS_TOKEN', 'GITHUB_TOKEN'],
            'nvidia' => ['NVIDIA_API_KEY'],
            'sambanova' => ['SAMBANOVA_API_KEY'],
        ];

        $provider = $dbProvider ?? $envProvider;

        // If a provider was chosen (DB or env) and no generic key exists, look up its specific env key.
        if ($dbKey === null && $envKey === null && $provider !== null && isset($providerEnvKeyMap[$provider])) {
            $envKey = $this->cleanCredential($this->resolveEnvValue(null, $providerEnvKeyMap[$provider]));
        }

        // If neither DB nor env set a provider, infer it from a provider-specific env key or key prefix.
        if ($provider === null) {
            if ($envKey !== null) {
                $provider = $this->inferProviderFromKey($envKey);
            } else {
                foreach ($providerEnvKeyMap as $candidateProvider => $envNames) {
                    $found = $this->cleanCredential($this->resolveEnvValue(null, $envNames));
                    if ($found !== null) {
                        $provider = $candidateProvider;
                        $envKey = $found;
                        break;
                    }
                }
            }
        }

        $preset = $provider && isset($presets[$provider])
            ? $presets[$provider]
            : [
                'label' => $provider ? ucfirst($provider) : 'Not configured',
                'protocol' => 'openai_compatible',
                'default_base_url' => '',
                'default_model' => 'gpt-4o-mini',
                'requires_key' => true,
            ];

        $envModel = $this->resolveEnvValue(
            config('ai_usage.integration.model') ?: config('services.ai.model'),
            ['AI_API_MODEL', 'AI_MODEL']
        );
        $rawModel = filled($setting->model)
            ? trim((string) $setting->model)
            : ($envModel ?? ($preset['default_model'] ?? null));

        $envBaseUrl = $this->resolveEnvValue(
            config('ai_usage.integration.base_url'),
            ['AI_API_BASE_URL', 'AI_BASE_URL']
        );
        $rawBaseUrl = filled($setting->base_url)
            ? trim((string) $setting->base_url)
            : ($envBaseUrl ?? ($preset['default_base_url'] ?? ''));

        // Guard against stale cross-provider model/base_url left in DB after switching providers.
        $model = $this->guardCrossProviderValue($provider, $rawModel, $presets, 'default_model');
        $baseUrl = (string) ($this->guardCrossProviderValue($provider, $rawBaseUrl, $presets, 'default_base_url') ?? '');

        $apiKey = $dbKey ?? $envKey;
        $requiresKey = (bool) ($preset['requires_key'] ?? true);

        $configured = false;
        if ($provider !== null && $baseUrl !== '' && $model !== null && $model !== '') {
            $configured = $requiresKey ? ($apiKey !== null && $apiKey !== '') : true;
        }

        $configSource = 'none';
        if ($configured) {
            $configSource = ($dbProvider !== null || $dbKey !== null) ? 'database' : 'env';
        }

        return [
            'configured' => $configured,
            'config_source' => $configSource,
            'key_decryption_failed' => $keyDecryptionFailed,
            'provider' => $provider,
            'provider_label' => (string) ($preset['label'] ?? ($provider ? ucfirst($provider) : 'Local Fallback')),
            'protocol' => (string) ($preset['protocol'] ?? 'openai_compatible'),
            'model' => $model,
            'base_url' => $baseUrl !== '' ? rtrim($baseUrl, '/') : null,
            'api_key' => $apiKey,
            'requires_key' => $requiresKey,
            'timeout' => max(5, (int) config('ai_usage.integration.timeout', 30)),
            'max_tokens' => max(100, min(4000, (int) ($setting->max_tokens ?: config('ai_usage.integration.max_tokens', 900)))),
            'temperature' => max(0.0, min(1.5, (float) ($setting->temperature ?? config('ai_usage.integration.temperature', 0.4)))),
        ];
    }

    public function isConfigured(?AiChatbotSetting $setting = null): bool
    {
        return $this->resolveConfig($setting)['configured'];
    }

    /**
     * Read from Laravel config first, falling back to live runtime env outside
     * unit tests so HostForge container env updates work even before recaching.
     *
     * @param  string|array<int, string>  $envKeys
     */
    private function resolveEnvValue(mixed $configValue, string|array $envKeys): ?string
    {
        $trimmed = trim((string) ($configValue ?? ''));
        if ($trimmed !== '') {
            return $trimmed;
        }

        if (app()->runningUnitTests()) {
            return null;
        }

        foreach ((array) $envKeys as $envKey) {
            $runtime = $_ENV[$envKey] ?? $_SERVER[$envKey] ?? getenv($envKey);
            if ($runtime === false || $runtime === null) {
                continue;
            }

            $runtimeTrimmed = trim((string) $runtime);
            if ($runtimeTrimmed !== '') {
                return $runtimeTrimmed;
            }
        }

        return null;
    }

    private function cleanCredential(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if (strlen($trimmed) >= 2) {
            $first = $trimmed[0];
            $last = $trimmed[strlen($trimmed) - 1];
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                $trimmed = trim(substr($trimmed, 1, -1));
            }
        }

        return $trimmed !== '' ? $trimmed : null;
    }

    private function inferProviderFromKey(string $key): ?string
    {
        if (str_starts_with($key, 'AIza')) {
            return 'gemini';
        }
        if (str_starts_with($key, 'gsk_')) {
            return 'groq';
        }
        if (str_starts_with($key, 'sk-or-')) {
            return 'openrouter';
        }
        if (str_starts_with($key, 'hf_')) {
            return 'huggingface';
        }
        if (str_starts_with($key, 'nvapi-')) {
            return 'nvidia';
        }
        if (str_starts_with($key, 'csk-')) {
            return 'cerebras';
        }
        if (str_starts_with($key, 'sk-')) {
            return 'openai';
        }

        return null;
    }

    /**
     * When the admin switches providers (e.g. Groq -> Gemini), prevent a stale
     * default_base_url or default_model belonging to a different preset from
     * breaking the newly selected provider.
     *
     * @param  array<string, array<string, mixed>>  $presets
     */
    private function guardCrossProviderValue(?string $provider, ?string $value, array $presets, string $field): ?string
    {
        if ($provider === null || $provider === 'custom' || ! isset($presets[$provider])) {
            return $value;
        }

        $ownDefault = isset($presets[$provider][$field]) ? trim((string) $presets[$provider][$field]) : '';
        $normalized = trim((string) ($value ?? ''));
        if ($normalized === '') {
            return $ownDefault !== '' ? $ownDefault : null;
        }

        foreach ($presets as $otherKey => $otherPreset) {
            if ($otherKey === $provider) {
                continue;
            }
            $otherDefault = isset($otherPreset[$field]) ? trim((string) $otherPreset[$field]) : '';
            if ($otherDefault !== '' && strcasecmp(rtrim($normalized, '/'), rtrim($otherDefault, '/')) === 0) {
                return $ownDefault !== '' ? $ownDefault : $normalized;
            }
        }

        return $normalized;
    }

    /**
     * Send a chat completion request to the configured provider.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @return array{
     *     ok: bool,
     *     reply: ?string,
     *     provider: ?string,
     *     model: ?string,
     *     http_status: ?int,
     *     prompt_tokens: ?int,
     *     completion_tokens: ?int,
     *     total_tokens: ?int,
     *     duration_ms: int,
     *     error: ?string
     * }
     */
    public function complete(
        array $messages,
        string $systemPrompt,
        ?AiChatbotSetting $setting = null,
        ?int $maxTokensOverride = null
    ): array {
        $cfg = $this->resolveConfig($setting);
        $startedAt = hrtime(true);

        if (! $cfg['configured']) {
            $reason = ! empty($cfg['key_decryption_failed'])
                ? 'Stored database API key could not be decrypted (APP_KEY may have changed). Please paste and save your API key again.'
                : 'No external AI provider is configured. Choose a provider and save a valid API key in Super Admin -> AI Monitoring.';

            return [
                'ok' => false,
                'reply' => null,
                'provider' => $cfg['provider'],
                'model' => $cfg['model'],
                'http_status' => null,
                'prompt_tokens' => null,
                'completion_tokens' => null,
                'total_tokens' => null,
                'duration_ms' => 0,
                'error' => $reason,
            ];
        }

        $maxTokens = $maxTokensOverride ?? $cfg['max_tokens'];

        try {
            if ($cfg['protocol'] === 'gemini') {
                return $this->completeGemini($cfg, $messages, $systemPrompt, $maxTokens, $startedAt);
            }

            return $this->completeOpenAiCompatible($cfg, $messages, $systemPrompt, $maxTokens, $startedAt);
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'reply' => null,
                'provider' => $cfg['provider'],
                'model' => $cfg['model'],
                'http_status' => null,
                'prompt_tokens' => null,
                'completion_tokens' => null,
                'total_tokens' => null,
                'duration_ms' => $this->elapsedMs($startedAt),
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Quick connection test for the Admin Chatbot Training page.
     *
     * @return array<string, mixed>
     */
    public function testConnection(?AiChatbotSetting $setting = null): array
    {
        return $this->complete(
            [
                ['role' => 'user', 'content' => 'Reply with "Connection successful." and nothing else.'],
            ],
            'You are a connectivity verification assistant. Reply briefly.',
            $setting,
            256
        );
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @param  array<int, array{role: string, content: string}>  $messages
     * @return array<string, mixed>
     */
    private function completeOpenAiCompatible(
        array $cfg,
        array $messages,
        string $systemPrompt,
        int $maxTokens,
        int $startedAt
    ): array {
        $payloadMessages = [
            ['role' => 'system', 'content' => $systemPrompt],
        ];

        foreach ($messages as $msg) {
            $role = ($msg['role'] ?? 'user') === 'assistant' ? 'assistant' : 'user';
            $content = trim((string) ($msg['content'] ?? ''));
            if ($content !== '') {
                $payloadMessages[] = ['role' => $role, 'content' => $content];
            }
        }

        $headers = [];
        if (filled($cfg['api_key'])) {
            $headers['Authorization'] = 'Bearer '.$cfg['api_key'];
        }
        if ($cfg['provider'] === 'openrouter') {
            $headers['HTTP-Referer'] = (string) config('app.url', 'http://localhost');
            $headers['X-Title'] = (string) config('app.name', 'LMS');
        }

        $baseUrl = rtrim((string) $cfg['base_url'], '/');
        if (str_ends_with(strtolower($baseUrl), '/chat/completions')) {
            $endpoint = $baseUrl;
        } else {
            $endpoint = $baseUrl.'/chat/completions';
        }

        $response = Http::timeout((int) $cfg['timeout'])
            ->acceptJson()
            ->withHeaders($headers)
            ->post($endpoint, [
                'model' => $cfg['model'],
                'messages' => $payloadMessages,
                'temperature' => (float) $cfg['temperature'],
                'max_tokens' => $maxTokens,
            ]);

        $durationMs = $this->elapsedMs($startedAt);

        if (! $response->successful()) {
            $errMsg = $response->json('error.message')
                ?? $response->json('message')
                ?? ('HTTP '.$response->status().' from provider');

            return [
                'ok' => false,
                'reply' => null,
                'provider' => $cfg['provider'],
                'model' => $cfg['model'],
                'http_status' => $response->status(),
                'prompt_tokens' => null,
                'completion_tokens' => null,
                'total_tokens' => null,
                'duration_ms' => $durationMs,
                'error' => is_string($errMsg) ? $errMsg : json_encode($errMsg),
            ];
        }

        $data = $response->json();
        $rawContent = $data['choices'][0]['message']['content'] ?? null;

        if (is_array($rawContent)) {
            $rawContent = collect($rawContent)
                ->map(fn ($part) => is_array($part) ? ($part['text'] ?? '') : (string) $part)
                ->implode("\n");
        }

        $reply = is_string($rawContent) ? trim($rawContent) : '';
        if ($reply === '') {
            return [
                'ok' => false,
                'reply' => null,
                'provider' => $cfg['provider'],
                'model' => $cfg['model'],
                'http_status' => $response->status(),
                'prompt_tokens' => null,
                'completion_tokens' => null,
                'total_tokens' => null,
                'duration_ms' => $durationMs,
                'error' => 'Provider returned an empty response.',
            ];
        }

        $usage = is_array($data['usage'] ?? null) ? $data['usage'] : [];
        $promptTokens = isset($usage['prompt_tokens']) ? (int) $usage['prompt_tokens'] : null;
        $completionTokens = isset($usage['completion_tokens']) ? (int) $usage['completion_tokens'] : null;
        $totalTokens = isset($usage['total_tokens'])
            ? (int) $usage['total_tokens']
            : (($promptTokens !== null || $completionTokens !== null) ? (($promptTokens ?? 0) + ($completionTokens ?? 0)) : null);

        return [
            'ok' => true,
            'reply' => $reply,
            'provider' => $cfg['provider'],
            'model' => (string) ($data['model'] ?? $cfg['model']),
            'http_status' => $response->status(),
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
            'duration_ms' => $durationMs,
            'error' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @param  array<int, array{role: string, content: string}>  $messages
     * @return array<string, mixed>
     */
    private function completeGemini(
        array $cfg,
        array $messages,
        string $systemPrompt,
        int $maxTokens,
        int $startedAt
    ): array {
        $contents = [];
        foreach ($messages as $msg) {
            $role = ($msg['role'] ?? 'user') === 'assistant' ? 'model' : 'user';
            $content = trim((string) ($msg['content'] ?? ''));
            if ($content === '') {
                continue;
            }

            // Gemini expects alternating user/model turns; merge consecutive same-role
            // messages (e.g. after an interrupted turn) instead of triggering HTTP 400.
            $lastIndex = count($contents) - 1;
            if ($lastIndex >= 0 && $contents[$lastIndex]['role'] === $role) {
                $contents[$lastIndex]['parts'][0]['text'] .= "\n\n".$content;
            } else {
                $contents[] = [
                    'role' => $role,
                    'parts' => [['text' => $content]],
                ];
            }
        }

        $modelName = preg_replace('#^models/#i', '', trim((string) $cfg['model']));
        if ($modelName === '' || $modelName === null) {
            $modelName = 'gemini-2.5-flash';
        }

        $baseUrl = rtrim((string) $cfg['base_url'], '/');
        if (preg_match('#^(https?://[^/]+/v1(?:beta)?)(?:/.*)?$#i', $baseUrl, $m)) {
            $baseUrl = $m[1];
        } elseif (preg_match('#^https?://generativelanguage\.googleapis\.com$#i', $baseUrl)) {
            $baseUrl .= '/v1beta';
        }

        $result = $this->callGeminiModel($baseUrl, $modelName, $cfg, $contents, $systemPrompt, $maxTokens, $startedAt);

        // Automatic fallback if a retired Gemini model returns 404 (e.g. gemini-1.5-flash / gemini-2.0-flash)
        // or if gemini-2.5-flash is temporarily overloaded (503).
        if (! $result['ok']) {
            $fallbackModel = null;
            if ($result['http_status'] === 404 && strcasecmp($modelName, 'gemini-2.5-flash') !== 0) {
                $fallbackModel = 'gemini-2.5-flash';
            } elseif (in_array($result['http_status'], [429, 503], true) && strcasecmp($modelName, 'gemini-2.5-flash') === 0) {
                $fallbackModel = 'gemini-2.5-flash-lite';
            }

            if ($fallbackModel !== null && ! app()->runningUnitTests()) {
                $retry = $this->callGeminiModel($baseUrl, $fallbackModel, $cfg, $contents, $systemPrompt, $maxTokens, $startedAt);
                if ($retry['ok']) {
                    return $retry;
                }
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @param  array<int, array<string, mixed>>  $contents
     * @return array<string, mixed>
     */
    private function callGeminiModel(
        string $baseUrl,
        string $modelName,
        array $cfg,
        array $contents,
        string $systemPrompt,
        int $maxTokens,
        int $startedAt
    ): array {
        $encodedModel = urlencode($modelName);
        $endpoint = "{$baseUrl}/models/{$encodedModel}:generateContent";

        $generationConfig = [
            'temperature' => (float) $cfg['temperature'],
            'maxOutputTokens' => $maxTokens,
        ];

        // Gemini 2.5 Flash counts internal thinking tokens against maxOutputTokens;
        // disabling the thinking budget prevents empty/truncated replies on low token caps.
        if (str_starts_with(strtolower($modelName), 'gemini-2.5-flash')) {
            $generationConfig['thinkingConfig'] = ['thinkingBudget' => 0];
        }

        $response = Http::timeout((int) $cfg['timeout'])
            ->acceptJson()
            ->withHeaders([
                'x-goog-api-key' => (string) $cfg['api_key'],
            ])
            ->post($endpoint, [
                'systemInstruction' => [
                    'parts' => [['text' => $systemPrompt]],
                ],
                'contents' => $contents,
                'generationConfig' => $generationConfig,
            ]);

        $durationMs = $this->elapsedMs($startedAt);

        if (! $response->successful()) {
            $errMsg = $response->json('error.message')
                ?? ('HTTP '.$response->status().' from Gemini API');

            return [
                'ok' => false,
                'reply' => null,
                'provider' => $cfg['provider'],
                'model' => $modelName,
                'http_status' => $response->status(),
                'prompt_tokens' => null,
                'completion_tokens' => null,
                'total_tokens' => null,
                'duration_ms' => $durationMs,
                'error' => is_string($errMsg) ? $errMsg : json_encode($errMsg),
            ];
        }

        $data = $response->json();
        $parts = is_array($data['candidates'][0]['content']['parts'] ?? null)
            ? $data['candidates'][0]['content']['parts']
            : [];

        // Gemini 2.5 models may include internal thought parts (`thought: true`);
        // prefer non-thought text parts for the student-visible reply.
        $visibleParts = collect($parts)->filter(fn ($part) => is_array($part) && empty($part['thought']));
        $reply = trim($visibleParts->pluck('text')->filter()->implode("\n"));
        if ($reply === '') {
            $reply = trim(collect($parts)->pluck('text')->filter()->implode("\n"));
        }

        if ($reply === '') {
            $finishReason = $data['candidates'][0]['finishReason'] ?? $data['promptFeedback']['blockReason'] ?? null;
            $suffix = $finishReason ? " (finishReason: {$finishReason})" : '';

            return [
                'ok' => false,
                'reply' => null,
                'provider' => $cfg['provider'],
                'model' => $modelName,
                'http_status' => $response->status(),
                'prompt_tokens' => null,
                'completion_tokens' => null,
                'total_tokens' => null,
                'duration_ms' => $durationMs,
                'error' => 'Gemini returned an empty response.'.$suffix,
            ];
        }

        $usage = is_array($data['usageMetadata'] ?? null) ? $data['usageMetadata'] : [];
        $promptTokens = isset($usage['promptTokenCount']) ? (int) $usage['promptTokenCount'] : null;
        $completionTokens = isset($usage['candidatesTokenCount']) ? (int) $usage['candidatesTokenCount'] : null;
        $totalTokens = isset($usage['totalTokenCount'])
            ? (int) $usage['totalTokenCount']
            : (($promptTokens !== null || $completionTokens !== null) ? (($promptTokens ?? 0) + ($completionTokens ?? 0)) : null);

        return [
            'ok' => true,
            'reply' => $reply,
            'provider' => $cfg['provider'],
            'model' => (string) ($data['modelVersion'] ?? $modelName),
            'http_status' => $response->status(),
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
            'duration_ms' => $durationMs,
            'error' => null,
        ];
    }

    private function elapsedMs(int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }
}
