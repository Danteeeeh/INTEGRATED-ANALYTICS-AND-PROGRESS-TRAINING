<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Exam integrity monitoring
    |--------------------------------------------------------------------------
    |
    | Thresholds are data (exam_integrity_rules), not code. These values only
    | control retention and the risk bands used to label a session. Nothing
    | here trains a model or calls an external service.
    |
    */

    'retention_days' => (int) env('EXAM_MONITORING_RETENTION_DAYS', 365),

    'ai_usage_retention_days' => (int) env('AI_USAGE_RETENTION_DAYS', 365),

    'max_risk_score' => 100,

    // Lower bounds. 0-24 low, 25-49 medium, 50-74 high, 75-100 critical.
    'risk_bands' => [
        'medium' => 25,
        'high' => 50,
        'critical' => 75,
    ],

    /*
     * The event names the browser beacon may submit. The student endpoint
     * validates against this list; unknown events are rejected before any row
     * is written. Clipboard contents are never part of the payload.
     */
    'event_types' => [
        'tab_switch',
        'focus_lost',
        'focus_regained',
        'copy_paste',
        'page_navigation',
    ],

    /*
     * Metadata is allowlisted before it is stored. Copy/paste text, chat
     * content, passwords and unrelated history can never be persisted because
     * no matching key exists here.
     */
    'metadata_keys' => [
        'source',
        'trigger',
        'visibility_state',
        'attempt_number',
        'time_spent_seconds',
        'duration_seconds',
        'percent_of_duration',
        'answered',
        'total_questions',
        'answered_percent',
    ],

];
