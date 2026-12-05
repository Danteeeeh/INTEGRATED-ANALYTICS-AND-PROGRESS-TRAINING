<?php

return [

    /*
    |--------------------------------------------------------------------------
    | External AI integration
    |--------------------------------------------------------------------------
    |
    | This LMS ships with deterministic, rule-based "AI" features and calls no
    | external model by default. An administrator who wires a real provider
    | sets AI_API_PROVIDER and AI_API_KEY; only then does the monitoring
    | dashboard report an integration as configured.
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
        'models' => [],
    ],

];
