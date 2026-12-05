<?php

namespace Database\Seeders;

use App\Models\ExamIntegrityRule;
use Illuminate\Database\Seeder;

/**
 * Default deterministic school rules. Every value is editable from the admin
 * rule configuration page; a matched rule is a review signal, never a finding
 * of cheating.
 */
class ExamIntegrityRuleSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->rules() as $definition) {
            ExamIntegrityRule::firstOrCreate(
                ['code' => $definition['code']],
                $definition
            );
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rules(): array
    {
        return [
            [
                'code' => 'repeated-tab-switching',
                'name' => 'Repeated tab switching',
                'description' => 'Flags a session when the student leaves the exam tab repeatedly.',
                'event_type' => 'tab_switch',
                'comparison' => 'gte',
                'threshold' => 3,
                'window_minutes' => null,
                'risk_points' => 30,
                'action' => 'flag_review',
                'priority' => 100,
                'enabled' => true,
            ],
            [
                'code' => 'clipboard-activity',
                'name' => 'Clipboard activity',
                'description' => 'Records copy, cut or paste activity as a suspicious event. The clipboard text is never captured.',
                'event_type' => 'copy_paste',
                'comparison' => 'gte',
                'threshold' => 1,
                'window_minutes' => null,
                'risk_points' => 15,
                'action' => 'record_suspicious',
                'priority' => 90,
                'enabled' => true,
            ],
            [
                'code' => 'multiple-exam-attempts',
                'name' => 'Multiple exam attempts',
                'description' => 'Flags the session when a student starts more than one attempt for the same exam.',
                'event_type' => 'session_attempt',
                'comparison' => 'gte',
                'threshold' => 2,
                'window_minutes' => null,
                'risk_points' => 25,
                'action' => 'flag_review',
                'priority' => 80,
                'enabled' => true,
            ],
            [
                'code' => 'suspicious-event-burst',
                'name' => 'Suspicious event burst',
                'description' => 'Raises the risk score when multiple suspicious events happen inside the window.',
                'event_type' => 'suspicious_events',
                'comparison' => 'gte',
                'threshold' => 3,
                'window_minutes' => 30,
                'risk_points' => 20,
                'action' => 'increase_risk',
                'priority' => 70,
                'enabled' => true,
            ],
            [
                'code' => 'rapid-submission',
                'name' => 'Rapid submission',
                'description' => 'Raises the risk score when a student submits within a small percentage of the available exam time.',
                'event_type' => 'rapid_submission',
                'comparison' => 'lte',
                'threshold' => 20,
                'window_minutes' => null,
                'risk_points' => 20,
                'action' => 'increase_risk',
                'priority' => 60,
                'enabled' => true,
            ],
        ];
    }
}
