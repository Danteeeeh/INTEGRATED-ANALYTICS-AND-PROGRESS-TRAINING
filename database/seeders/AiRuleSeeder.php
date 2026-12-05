<?php

namespace Database\Seeders;

use App\Models\AiRule;
use Illuminate\Database\Seeder;

/**
 * The out-of-the-box school rule book. Conditions are plain numeric thresholds;
 * administrators can edit every value from Train Your AI.
 */
class AiRuleSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->rules() as $definition) {
            $rule = AiRule::firstOrCreate(
                ['code' => $definition['code']],
                collect($definition)->except('conditions')->all()
            );

            if ($rule->wasRecentlyCreated) {
                foreach ($definition['conditions'] as $index => $condition) {
                    $rule->conditions()->create([
                        'field' => $condition['field'],
                        'operator' => $condition['operator'],
                        'value' => $condition['value'],
                        'value2' => $condition['value2'] ?? null,
                        'sort_order' => $index,
                    ]);
                }
            }
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rules(): array
    {
        return [
            [
                'name' => 'Critical attendance follow-up',
                'code' => 'critical-attendance-follow-up',
                'description' => 'Flags students whose recorded attendance is below half of the school standard.',
                'category' => AiRule::CATEGORY_ATTENDANCE,
                'logic_operator' => AiRule::LOGIC_AND,
                'priority' => 140,
                'enabled' => true,
                'action_type' => AiRule::ACTION_RISK,
                'outcome_label' => 'Critical attendance follow-up',
                'outcome_message' => 'Recorded attendance is below 50%. The adviser should check in with the student.',
                'recommendation' => 'Contact the student and document an attendance recovery plan.',
                'conflict_group' => 'attendance_monitoring',
                'conditions' => [
                    ['field' => 'attendance_rate', 'operator' => 'lt', 'value' => 50],
                ],
            ],
            [
                'name' => 'Academic risk classification',
                'code' => 'academic-risk-classification',
                'description' => 'Classifies a student as high risk when any core academic or attendance signal falls below the support floor.',
                'category' => AiRule::CATEGORY_RISK,
                'logic_operator' => AiRule::LOGIC_OR,
                'priority' => 120,
                'enabled' => true,
                'action_type' => AiRule::ACTION_CLASSIFICATION,
                'outcome_label' => 'Academic risk: high',
                'outcome_message' => 'At least one core support threshold was crossed: quiz average below 60%, attendance below 75%, or assignment completion below 60%.',
                'recommendation' => 'Schedule an academic support conversation and review the student’s learning plan.',
                'conflict_group' => 'academic_risk',
                'conditions' => [
                    ['field' => 'quiz_score', 'operator' => 'lt', 'value' => 60],
                    ['field' => 'attendance_rate', 'operator' => 'lt', 'value' => 75],
                    ['field' => 'assignment_rate', 'operator' => 'lt', 'value' => 60],
                ],
            ],
            [
                'name' => 'Attendance follow-up',
                'code' => 'attendance-follow-up',
                'description' => 'Flags students below the 75% attendance standard.',
                'category' => AiRule::CATEGORY_ATTENDANCE,
                'logic_operator' => AiRule::LOGIC_AND,
                'priority' => 90,
                'enabled' => true,
                'action_type' => AiRule::ACTION_FLAG,
                'outcome_label' => 'Attendance follow-up',
                'outcome_message' => 'Attendance is below the school’s 75% standard.',
                'recommendation' => 'Review absences and late records with the student.',
                'conflict_group' => 'attendance_monitoring',
                'conditions' => [
                    ['field' => 'attendance_rate', 'operator' => 'lt', 'value' => 75],
                ],
            ],
            [
                'name' => 'Assignment completion gap',
                'code' => 'assignment-completion-gap',
                'description' => 'Flags students whose submitted work is below the 80% completion target.',
                'category' => AiRule::CATEGORY_ASSIGNMENTS,
                'logic_operator' => AiRule::LOGIC_AND,
                'priority' => 85,
                'enabled' => true,
                'action_type' => AiRule::ACTION_FLAG,
                'outcome_label' => 'Assignment recovery plan',
                'outcome_message' => 'Assignment completion is below the 80% target.',
                'recommendation' => 'List the missing work and agree on the next submission date.',
                'conflict_group' => 'assignment_completion',
                'conditions' => [
                    ['field' => 'assignment_rate', 'operator' => 'lt', 'value' => 80],
                ],
            ],
            [
                'name' => 'Academic performance watch',
                'code' => 'academic-performance-watch',
                'description' => 'Flags students whose quiz and exam average is below the 75% target band.',
                'category' => AiRule::CATEGORY_ACADEMIC,
                'logic_operator' => AiRule::LOGIC_AND,
                'priority' => 80,
                'enabled' => true,
                'action_type' => AiRule::ACTION_FLAG,
                'outcome_label' => 'Academic support recommended',
                'outcome_message' => 'Quiz and exam average is below the 75% target band.',
                'recommendation' => 'Review the lowest quiz topics and schedule a review session.',
                'conflict_group' => 'academic_performance',
                'conditions' => [
                    ['field' => 'quiz_score', 'operator' => 'lt', 'value' => 75],
                ],
            ],
            [
                'name' => 'On-track performance recommendation',
                'code' => 'on-track-performance-recommendation',
                'description' => 'Recognises students who are progressing through lessons and maintaining a learning streak.',
                'category' => AiRule::CATEGORY_RECOMMENDATION,
                'logic_operator' => AiRule::LOGIC_AND,
                'priority' => 50,
                'enabled' => true,
                'action_type' => AiRule::ACTION_RECOMMENDATION,
                'outcome_label' => 'On track — keep momentum',
                'outcome_message' => 'Lesson progress is at least 70% and the learning streak is at least 3 days.',
                'recommendation' => 'Continue the current study routine and attempt the next available practice activity.',
                'conflict_group' => null,
                'conditions' => [
                    ['field' => 'lesson_progress', 'operator' => 'gte', 'value' => 70],
                    ['field' => 'study_streak', 'operator' => 'gte', 'value' => 3],
                ],
            ],
        ];
    }
}
