<?php

return [

    /*
    |--------------------------------------------------------------------------
    | External AI integration
    |--------------------------------------------------------------------------
    |
    | By default, no external model is called until an administrator configures
    | AI_API_PROVIDER and AI_API_KEY (or sets them in Admin -> Chatbot Training).
    | Supported providers: openai, gemini, groq, openrouter, ollama, custom.
    |
    | No usage row is ever written from these values alone. Rows are written by
    | AiMonitoringService only when a feature actually executes, or when code
    | that really performed an HTTP request records its outcome.
    |
    */

    'integration' => [
        'provider' => env('AI_API_PROVIDER'),
        'model' => env('AI_API_MODEL'),
        'api_key' => env('AI_API_KEY'),
        'base_url' => env('AI_API_BASE_URL'),
        'timeout' => (int) env('AI_API_TIMEOUT', 30),
        'max_tokens' => (int) env('AI_API_MAX_TOKENS', 900),
        'temperature' => (float) env('AI_API_TEMPERATURE', 0.4),
    ],

    /*
    |--------------------------------------------------------------------------
    | Supported LLM provider presets
    |--------------------------------------------------------------------------
    */

    'providers' => [
        'openai' => [
            'label' => 'OpenAI (ChatGPT)',
            'protocol' => 'openai_compatible',
            'default_base_url' => 'https://api.openai.com/v1',
            'default_model' => 'gpt-4o-mini',
            'requires_key' => true,
        ],
        'gemini' => [
            'label' => 'Google Gemini',
            'protocol' => 'gemini',
            'default_base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'default_model' => 'gemini-2.5-flash',
            'requires_key' => true,
        ],
        'groq' => [
            'label' => 'Groq (Fast Llama / Mixtral)',
            'protocol' => 'openai_compatible',
            'default_base_url' => 'https://api.groq.com/openai/v1',
            'default_model' => 'llama-3.3-70b-versatile',
            'requires_key' => true,
        ],
        'openrouter' => [
            'label' => 'OpenRouter (Multi-Model)',
            'protocol' => 'openai_compatible',
            'default_base_url' => 'https://openrouter.ai/api/v1',
            'default_model' => 'openai/gpt-4o-mini',
            'requires_key' => true,
        ],
        'ollama' => [
            'label' => 'Ollama (Self-Hosted / Local)',
            'protocol' => 'openai_compatible',
            'default_base_url' => 'http://127.0.0.1:11434/v1',
            'default_model' => 'llama3.2',
            'requires_key' => false,
        ],
        'custom' => [
            'label' => 'Custom OpenAI-Compatible API',
            'protocol' => 'openai_compatible',
            'default_base_url' => '',
            'default_model' => 'gpt-4o-mini',
            'requires_key' => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Token pricing (USD per 1,000 tokens)
    |--------------------------------------------------------------------------
    |
    | Leave the rates at 0 when no price list is known: the dashboard then shows
    | the estimated cost as "not configured" instead of inventing a figure.
    | Model-specific rates override the default:
    |
    | 'models' => ['openai' => ['gpt-4o-mini' => ['prompt_per_1k' => 0.00015, ...]]]
    |
    */

    'pricing' => [
        'default' => [
            'prompt_per_1k' => (float) env('AI_API_PROMPT_COST_PER_1K', 0),
            'completion_per_1k' => (float) env('AI_API_COMPLETION_COST_PER_1K', 0),
        ],
        'models' => [
            'openai' => [
                'gpt-4o-mini' => ['prompt_per_1k' => 0.00015, 'completion_per_1k' => 0.00060],
                'gpt-4o' => ['prompt_per_1k' => 0.00250, 'completion_per_1k' => 0.01000],
            ],
            'gemini' => [
                'gemini-2.5-flash' => ['prompt_per_1k' => 0.00015, 'completion_per_1k' => 0.00060],
                'gemini-2.0-flash' => ['prompt_per_1k' => 0.00010, 'completion_per_1k' => 0.00040],
            ],
        ],
    ],

];
