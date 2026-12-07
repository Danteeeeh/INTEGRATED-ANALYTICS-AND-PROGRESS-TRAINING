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
        $envProviderRaw = $this->resolveEnvValue(config('ai_usage.integration.provider'), 'AI_API_PROVIDER');
        $envProvider = $envProviderRaw !== null ? strtolower($envProviderRaw) : null;

        $dbKey = $setting->safeApiKey();
        $envKey = $this->resolveEnvValue(config('ai_usage.integration.api_key'), 'AI_API_KEY');

        $provider = $dbProvider ?? $envProvider;
        $preset = $provider && isset($presets[$provider])
            ? $presets[$provider]
            : [
                'label' => $provider ? ucfirst($provider) : 'Not configured',
                'protocol' => 'openai_compatible',
                'default_base_url' => '',
                'default_model' => 'gpt-4o-mini',
                'requires_key' => true,
            ];

        $envModel = $this->resolveEnvValue(config('ai_usage.integration.model'), 'AI_API_MODEL');
        $model = filled($setting->model)
            ? trim((string) $setting->model)
            : ($envModel ?? ($preset['default_model'] ?? null));

        $envBaseUrl = $this->resolveEnvValue(config('ai_usage.integration.base_url'), 'AI_API_BASE_URL');
        $baseUrl = filled($setting->base_url)
            ? trim((string) $setting->base_url)
            : ($envBaseUrl ?? ($preset['default_base_url'] ?? ''));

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
     */
    private function resolveEnvValue(mixed $configValue, string $envKey): ?string
    {
        $trimmed = trim((string) ($configValue ?? ''));
        if ($trimmed !== '') {
            return $trimmed;
        }

        if (app()->runningUnitTests()) {
            return null;
        }

        $runtime = $_ENV[$envKey] ?? $_SERVER[$envKey] ?? getenv($envKey);
        if ($runtime === false || $runtime === null) {
            return null;
        }

        $runtimeTrimmed = trim((string) $runtime);

        return $runtimeTrimmed !== '' ? $runtimeTrimmed : null;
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
                'error' => 'No external AI provider is configured.',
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
            128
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

        $endpoint = rtrim((string) $cfg['base_url'], '/').'/chat/completions';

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

        $model = urlencode((string) $cfg['model']);
        $endpoint = rtrim((string) $cfg['base_url'], '/')."/models/{$model}:generateContent";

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
                'generationConfig' => [
                    'temperature' => (float) $cfg['temperature'],
                    'maxOutputTokens' => $maxTokens,
                ],
            ]);

        $durationMs = $this->elapsedMs($startedAt);

        if (! $response->successful()) {
            $errMsg = $response->json('error.message')
                ?? ('HTTP '.$response->status().' from Gemini API');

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
                'error' => 'Gemini returned an empty response.',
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
            'model' => (string) ($data['modelVersion'] ?? $cfg['model']),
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
