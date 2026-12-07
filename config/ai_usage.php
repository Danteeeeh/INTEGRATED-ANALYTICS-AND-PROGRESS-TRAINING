<?php

return [

    /*
    |--------------------------------------------------------------------------
    | External AI integration
    |--------------------------------------------------------------------------
    |
    | By default, no external model is called until an administrator configures
    | AI_API_PROVIDER and AI_API_KEY (or connects a Free AI API directly inside
    | Super Admin -> AI Monitoring).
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
    | Supported LLM provider presets (Free-tier first)
    |--------------------------------------------------------------------------
    */

    'providers' => [
        'gemini' => [
            'label' => 'Google Gemini (Free Tier)',
            'protocol' => 'gemini',
            'default_base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'default_model' => 'gemini-2.5-flash',
            'requires_key' => true,
            'free_tier' => true,
            'free_note' => 'Free API key via Google AI Studio — generous daily quota, great Taglish/English tutor.',
            'key_url' => 'https://aistudio.google.com/apikey',
        ],
        'groq' => [
            'label' => 'Groq (Free Tier · Llama 3.3 70B)',
            'protocol' => 'openai_compatible',
            'default_base_url' => 'https://api.groq.com/openai/v1',
            'default_model' => 'llama-3.3-70b-versatile',
            'requires_key' => true,
            'free_tier' => true,
            'free_note' => 'Ultra-fast free tier with Llama 3.3 70B — no credit card required.',
            'key_url' => 'https://console.groq.com/keys',
        ],
        'openrouter' => [
            'label' => 'OpenRouter (Free :free Models)',
            'protocol' => 'openai_compatible',
            'default_base_url' => 'https://openrouter.ai/api/v1',
            'default_model' => 'meta-llama/llama-3.3-70b-instruct:free',
            'requires_key' => true,
            'free_tier' => true,
            'free_note' => 'Access multiple free models ending in :free (Llama, Mistral, Gemma, DeepSeek).',
            'key_url' => 'https://openrouter.ai/keys',
        ],
        'cerebras' => [
            'label' => 'Cerebras (Free Tier · Fast Llama)',
            'protocol' => 'openai_compatible',
            'default_base_url' => 'https://api.cerebras.ai/v1',
            'default_model' => 'llama3.1-8b',
            'requires_key' => true,
            'free_tier' => true,
            'free_note' => 'High-speed free inference tier for Llama models.',
            'key_url' => 'https://cloud.cerebras.ai/',
        ],
        'huggingface' => [
            'label' => 'Hugging Face Router (Free Tier)',
            'protocol' => 'openai_compatible',
            'default_base_url' => 'https://router.huggingface.co/v1',
            'default_model' => 'meta-llama/Llama-3.3-70B-Instruct',
            'requires_key' => true,
            'free_tier' => true,
            'free_note' => 'Free monthly inference credits using a Hugging Face access token.',
            'key_url' => 'https://huggingface.co/settings/tokens',
        ],
        'mistral' => [
            'label' => 'Mistral AI (Free Experiment Tier)',
            'protocol' => 'openai_compatible',
            'default_base_url' => 'https://api.mistral.ai/v1',
            'default_model' => 'mistral-small-latest',
            'requires_key' => true,
            'free_tier' => true,
            'free_note' => 'Free Experiment tier on Mistral La Plateforme — crisp multilingual explanations.',
            'key_url' => 'https://console.mistral.ai/api-keys',
        ],
        'github_models' => [
            'label' => 'GitHub Models (Free GPT-4o-mini)',
            'protocol' => 'openai_compatible',
            'default_base_url' => 'https://models.inference.ai.azure.com',
            'default_model' => 'gpt-4o-mini',
            'requires_key' => true,
            'free_tier' => true,
            'free_note' => 'Free access to GPT-4o-mini & Llama using a GitHub Personal Access Token.',
            'key_url' => 'https://github.com/settings/tokens',
        ],
        'nvidia' => [
            'label' => 'NVIDIA NIM (Free Dev Credits)',
            'protocol' => 'openai_compatible',
            'default_base_url' => 'https://integrate.api.nvidia.com/v1',
            'default_model' => 'meta/llama-3.3-70b-instruct',
            'requires_key' => true,
            'free_tier' => true,
            'free_note' => 'Free developer inference credits for Llama 3.3 70B, DeepSeek & Nemotron.',
            'key_url' => 'https://build.nvidia.com/',
        ],
        'sambanova' => [
            'label' => 'SambaNova Cloud (Free Fast Llama)',
            'protocol' => 'openai_compatible',
            'default_base_url' => 'https://api.sambanova.ai/v1',
            'default_model' => 'Meta-Llama-3.3-70B-Instruct',
            'requires_key' => true,
            'free_tier' => true,
            'free_note' => 'High-speed free tier for Llama 3.3 70B with OpenAI-compatible API.',
            'key_url' => 'https://cloud.sambanova.ai/apis',
        ],
        'ollama' => [
            'label' => 'Ollama (100% Free Local · No Key)',
            'protocol' => 'openai_compatible',
            'default_base_url' => 'http://127.0.0.1:11434/v1',
            'default_model' => 'llama3.2',
            'requires_key' => false,
            'free_tier' => true,
            'free_note' => 'Runs completely free on your own server or localhost — no API key needed.',
            'key_url' => 'https://ollama.com/download',
        ],
        'openai' => [
            'label' => 'OpenAI (ChatGPT)',
            'protocol' => 'openai_compatible',
            'default_base_url' => 'https://api.openai.com/v1',
            'default_model' => 'gpt-4o-mini',
            'requires_key' => true,
            'free_tier' => false,
            'free_note' => 'Official ChatGPT API (requires funded OpenAI API account).',
            'key_url' => 'https://platform.openai.com/api-keys',
        ],
        'custom' => [
            'label' => 'Custom OpenAI-Compatible API',
            'protocol' => 'openai_compatible',
            'default_base_url' => '',
            'default_model' => 'gpt-4o-mini',
            'requires_key' => true,
            'free_tier' => false,
            'free_note' => 'Connect any OpenAI-compatible /chat/completions endpoint.',
            'key_url' => null,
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
