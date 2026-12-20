<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Curriculum System Integration Configuration
    |--------------------------------------------------------------------------
    |
    | Default grading percentages per subject classification (major vs. minor).
    | Adjust these values once confirmed by the Curriculum office, or override
    | them in the `curriculum_grading_templates` table via sync / admin UI.
    |
    */

    'connection' => env('CURRICULUM_DB_CONNECTION', 'aa'),

    'default_weights' => [
        'major' => [
            'ww_weight' => 20.00,
            'pt_weight' => 50.00,
            'qa_weight' => 30.00,
            'is_locked' => true,
            'version' => 'default-v1',
            'notes' => 'Default Major subject grading weights (placeholder — confirm with Curriculum office).',
        ],
        'minor' => [
            'ww_weight' => 30.00,
            'pt_weight' => 40.00,
            'qa_weight' => 30.00,
            'is_locked' => true,
            'version' => 'default-v1',
            'notes' => 'Default Minor subject grading weights (placeholder — confirm with Curriculum office).',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Registrar Grade Handoff API
    |--------------------------------------------------------------------------
    |
    | Optional shared secret for machine-to-machine Pull API calls from the
    | Registrar system via `X-Registrar-Token` header. Users authenticated via
    | Sanctum with admin/aa_staff role are also accepted.
    |
    */
    'registrar_export_token' => env('REGISTRAR_EXPORT_TOKEN'),

];
