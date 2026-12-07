<?php

namespace Tests\Feature;

use App\Models\AiUsageLog;
use App\Models\StudentAiKnowledge;
use App\Models\StudentAiModel;
use App\Models\StudentAiTrainingSample;
use App\Models\User;
use App\Services\StudentAiTrainerService;
use Tests\TestCase;

/**
 * The student-facing `/student/ai-trainer` workspace has been removed in favor
 * of the upgraded AI Study Assistant, while the internal deterministic rule
 * book (`StudentAiTrainerService`) and admin AI Monitoring stay intact.
 */
class StudentAiTrainerTest extends TestCase
{
    public function test_student_ai_trainer_route_is_removed_and_not_linked_in_student_ui(): void
    {
        $student = User::factory()->student()->create(['status' => 'active']);

        $this->actingAs($student)->get('/student/ai-trainer')->assertNotFound();
        $this->actingAs($student)->post('/student/ai-trainer/train')->assertNotFound();

        $this->actingAs($student)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertDontSee('/student/ai-trainer')
            ->assertDontSee('Train Your AI');

        $this->actingAs($student)
            ->get(route('student.assistant.index'))
            ->assertOk()
            ->assertDontSee('/student/ai-trainer')
            ->assertDontSee('Train Your AI');
    }

    public function test_rule_engine_returns_the_same_result_for_the_same_inputs(): void
    {
        $student = User::factory()->student()->create(['status' => 'active']);
        $service = app(StudentAiTrainerService::class);

        $features = [
            'quiz_score' => 82,
            'assignment_rate' => 73,
            'lesson_progress' => 64,
            'study_streak' => 6,
            'attendance_rate' => 88,
            'study_hours' => 5,
        ];

        $first = $service->predict($student, $features);
        $second = $service->predict($student, $features);

        $this->assertSame('rule_based', $first['engine']);
        $this->assertSame($first['readiness_percent'], $second['readiness_percent']);
        $this->assertSame($first['status'], $second['status']);
        $this->assertSame(
            collect($first['drivers'])->pluck('awarded')->all(),
            collect($second['drivers'])->pluck('awarded')->all()
        );
        $this->assertGreaterThanOrEqual(0, $first['readiness_percent']);
        $this->assertLessThanOrEqual(100, $first['readiness_percent']);
    }

    public function test_recalculating_a_profile_stores_a_rule_snapshot_not_a_trained_model(): void
    {
        $student = User::factory()->student()->create(['status' => 'active']);
        $service = app(StudentAiTrainerService::class);

        $model = $service->calibrateProfile($student);

        $this->assertSame(StudentAiModel::MODEL_RULE_BASED, $model->model_type);
        $this->assertNotNull($model->last_trained_at);
        $this->assertSame(1, $model->epochs);
        $this->assertSame(0.0, $model->learning_rate);
        $this->assertNull($model->final_loss);
        $this->assertNull($model->loss_history);
        $this->assertSame('rule_based', $model->weights['engine'] ?? null);
        $this->assertArrayNotHasKey('gradient', $model->weights ?? []);
        $this->assertTrue($model->isCalibrated());
    }

    public function test_checkins_measure_rule_agreement_and_never_change_the_bands(): void
    {
        $student = User::factory()->student()->create(['status' => 'active']);

        StudentAiTrainingSample::create([
            'student_id' => $student->id,
            'source' => StudentAiTrainingSample::SOURCE_SELF_CHECKIN,
            'quiz_score' => 95,
            'assignment_rate' => 100,
            'lesson_progress' => 100,
            'study_streak' => 14,
            'attendance_rate' => 100,
            'study_hours' => 10,
            'outcome_label' => 1,
        ]);

        StudentAiTrainingSample::create([
            'student_id' => $student->id,
            'source' => StudentAiTrainingSample::SOURCE_SELF_CHECKIN,
            'quiz_score' => 0,
            'assignment_rate' => 0,
            'lesson_progress' => 0,
            'study_streak' => 0,
            'attendance_rate' => 0,
            'study_hours' => 0,
            'outcome_label' => 0,
        ]);

        $model = app(StudentAiTrainerService::class)->calibrateProfile($student);

        $this->assertSame(100.0, $model->accuracy);
        $this->assertSame(2, $model->samples_count);
        $this->assertSame('rule_based', $model->weights['engine'] ?? null);
        $this->assertSame(
            array_keys(StudentAiTrainerService::FEATURE_META),
            array_keys($model->weights['bands'] ?? [])
        );
        $this->assertArrayNotHasKey('bias', $model->weights ?? []);
    }

    public function test_custom_note_matching_is_deterministic(): void
    {
        $student = User::factory()->student()->create(['status' => 'active']);
        $entry = StudentAiKnowledge::create([
            'student_id' => $student->id,
            'topic' => 'Photosynthesis',
            'question' => 'What is photosynthesis?',
            'answer' => 'Plants convert light into chemical energy.',
            'keywords' => 'photosynthesis, chlorophyll, plants',
        ]);

        $service = app(StudentAiTrainerService::class);

        $first = $service->searchKnowledge($student, 'What is photosynthesis in plants?');
        $second = $service->searchKnowledge($student, 'What is photosynthesis in plants?');

        $this->assertNotNull($first);
        $this->assertSame($entry->id, $first['entry']->id);
        $this->assertSame($first['entry']->id, $second['entry']->id);
        $this->assertSame($first['score'], $second['score']);
        $this->assertContains('photosynthesis', $first['matched_keywords']);
    }

    public function test_legacy_ml_profile_is_replaced_by_the_rule_snapshot_without_training(): void
    {
        $student = User::factory()->student()->create(['status' => 'active']);

        $legacy = StudentAiModel::create([
            'student_id' => $student->id,
            'model_type' => StudentAiModel::MODEL_LOGISTIC_REGRESSION,
            'epochs' => 150,
            'learning_rate' => 0.15,
            'accuracy' => 88.0,
            'final_loss' => 0.042,
            'weights' => ['engine' => 'logistic_regression', 'coefficients' => [0.7, -0.2]],
            'loss_history' => [0.9, 0.5, 0.04],
            'samples_count' => 3,
            'last_trained_at' => now()->subDay(),
        ]);

        $payload = app(StudentAiTrainerService::class)->workspacePayload($student);
        $legacy->refresh();

        $this->assertSame(StudentAiModel::MODEL_RULE_BASED, $legacy->model_type);
        $this->assertNull($legacy->accuracy);
        $this->assertNull($legacy->weights);
        $this->assertNull($legacy->loss_history);
        $this->assertNull($legacy->last_trained_at);
        $this->assertSame(StudentAiModel::MODEL_RULE_BASED, $payload['model']->model_type);
        $this->assertFalse($payload['model']->isCalibrated());
        $this->assertSame('rule_based', $payload['prediction']['engine']);
    }

    public function test_admin_can_review_ai_monitoring_but_students_cannot(): void
    {
        $admin = User::factory()->admin()->create(['status' => 'active']);
        $student = User::factory()->student()->create(['status' => 'active']);

        $this->actingAs($admin)
            ->get(route('admin.ai-monitoring.index'))
            ->assertOk()
            ->assertSee('AI Monitoring')
            ->assertSee('No model is trained here');

        $this->actingAs($student)
            ->get(route('admin.ai-monitoring.index'))
            ->assertForbidden();
    }

    public function test_ai_monitoring_reports_rule_agreement_instead_of_model_accuracy(): void
    {
        $admin = User::factory()->admin()->create(['status' => 'active']);
        $student = User::factory()->student()->create(['status' => 'active']);

        StudentAiModel::create([
            'student_id' => $student->id,
            'model_type' => StudentAiModel::MODEL_RULE_BASED,
            'accuracy' => 87.5,
            'samples_count' => 4,
            'last_trained_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.ai-monitoring.index'))
            ->assertOk()
            ->assertSee('Rule agreement')
            ->assertSee('87.5%')
            ->assertSee('No model is trained here');
    }

    public function test_ai_monitoring_records_rule_engine_events(): void
    {
        $student = User::factory()->student()->create(['status' => 'active']);

        app(StudentAiTrainerService::class)->calibrateProfile($student);

        $this->assertDatabaseHas('ai_usage_logs', [
            'user_id' => $student->id,
            'feature' => AiUsageLog::FEATURE_AI_TRAINER_RULES,
            'action' => 'calibrate_profile',
        ]);
    }
}
