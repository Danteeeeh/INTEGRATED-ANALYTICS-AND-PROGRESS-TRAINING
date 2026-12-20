<?php

namespace Database\Seeders;

use App\Models\CurriculumGradingTemplate;
use Illuminate\Database\Seeder;

class CurriculumGradingTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = (array) config('curriculum_sync.default_weights', []);

        foreach (CurriculumGradingTemplate::SUBJECT_TYPES as $type) {
            $cfg = $defaults[$type] ?? null;
            if (! is_array($cfg)) {
                continue;
            }

            CurriculumGradingTemplate::firstOrCreate(
                [
                    'subject_type' => $type,
                    'course_id' => null,
                    'academic_period_id' => null,
                    'source_system' => 'curriculum',
                ],
                [
                    'ww_weight' => (float) ($cfg['ww_weight'] ?? 30.0),
                    'pt_weight' => (float) ($cfg['pt_weight'] ?? 50.0),
                    'qa_weight' => (float) ($cfg['qa_weight'] ?? 20.0),
                    'version' => (string) ($cfg['version'] ?? 'default-v1'),
                    'is_active' => true,
                    'is_locked' => (bool) ($cfg['is_locked'] ?? true),
                    'notes' => $cfg['notes'] ?? null,
                    'synced_at' => now(),
                ]
            );
        }
    }
}
