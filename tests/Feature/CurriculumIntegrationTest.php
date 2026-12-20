<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\ClassModel;
use App\Models\Course;
use App\Models\CurriculumGradingTemplate;
use App\Models\GradeSubmission;
use App\Models\GradingScheme;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\User;
use App\Services\CurriculumSyncService;
use App\Services\GradingSchemeService;
use Database\Seeders\CurriculumGradingTemplateSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CurriculumIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $instructor;

    protected User $student;

    protected AcademicPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class,
            PermissionSeeder::class,
            CurriculumGradingTemplateSeeder::class,
        ]);

        $this->admin = User::factory()->admin()->create(['status' => 'active']);
        $this->instructor = User::factory()->instructor()->create(['status' => 'active']);
        $this->student = User::factory()->student()->create(['status' => 'active']);
        $this->period = AcademicPeriod::create([
            'name' => 'SY 2026-2027 1st Sem',
            'academic_year' => '2026-2027',
            'semester' => '1st',
            'code' => '2026-1ST',
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(4)->toDateString(),
            'is_current' => true,
        ]);
    }

    public function test_major_and_minor_subjects_adapt_distinct_curriculum_grading_percentages(): void
    {
        $majorCourse = Course::factory()->create([
            'code' => 'CS-301',
            'subject_type' => 'major',
            'academic_period_id' => $this->period->id,
        ]);
        $minorCourse = Course::factory()->create([
            'code' => 'GE-101',
            'subject_type' => 'minor',
            'academic_period_id' => $this->period->id,
        ]);

        $majorClass = ClassModel::factory()->create([
            'course_id' => $majorCourse->id,
            'instructor_id' => $this->instructor->id,
            'academic_period_id' => $this->period->id,
        ]);
        $minorClass = ClassModel::factory()->create([
            'course_id' => $minorCourse->id,
            'instructor_id' => $this->instructor->id,
            'academic_period_id' => $this->period->id,
        ]);

        $schemes = app(GradingSchemeService::class);
        $majorScheme = $schemes->ensureActiveFor($majorClass, $this->instructor);
        $minorScheme = $schemes->ensureActiveFor($minorClass, $this->instructor);

        $this->assertSame(GradingScheme::SOURCE_CURRICULUM, $majorScheme->source);
        $this->assertSame('major', $majorScheme->subject_type_snapshot);
        $this->assertSame(20.0, $majorScheme->ww_weight);
        $this->assertSame(50.0, $majorScheme->pt_weight);
        $this->assertSame(30.0, $majorScheme->qa_weight);
        $this->assertTrue($majorScheme->is_locked);

        $this->assertSame(GradingScheme::SOURCE_CURRICULUM, $minorScheme->source);
        $this->assertSame('minor', $minorScheme->subject_type_snapshot);
        $this->assertSame(30.0, $minorScheme->ww_weight);
        $this->assertSame(40.0, $minorScheme->pt_weight);
        $this->assertSame(30.0, $minorScheme->qa_weight);
        $this->assertTrue($minorScheme->is_locked);
    }

    public function test_instructor_cannot_override_locked_curriculum_weights_but_curriculum_sync_can_update(): void
    {
        $course = Course::factory()->create([
            'subject_type' => 'major',
            'academic_period_id' => $this->period->id,
        ]);
        $class = ClassModel::factory()->create([
            'course_id' => $course->id,
            'instructor_id' => $this->instructor->id,
            'academic_period_id' => $this->period->id,
        ]);

        $schemes = app(GradingSchemeService::class);
        $schemes->ensureActiveFor($class, $this->instructor);

        try {
            $schemes->save($class, [
                'ww_weight' => 40,
                'pt_weight' => 40,
                'qa_weight' => 20,
            ], $this->instructor);
            $this->fail('Expected ValidationException when instructor tries to edit locked Curriculum weights.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('ww_weight', $e->errors());
        }

        // Course-specific Curriculum override takes priority and creates v2
        $sync = app(CurriculumSyncService::class);
        $template = $sync->syncGradingTemplate([
            'subject_type' => 'major',
            'course_id' => $course->id,
            'academic_period_id' => $this->period->id,
            'ww_weight' => 25,
            'pt_weight' => 45,
            'qa_weight' => 30,
            'external_id' => 'CUR-CS301-2026',
            'version' => '2026-Rev2',
        ], $this->admin);

        $applied = $sync->applyTemplateToCourseClasses($course, $this->admin, $this->period->id);
        $this->assertSame(1, $applied);

        $active = $schemes->activeFor($class, $this->period->id);
        $this->assertSame(2, $active->version);
        $this->assertSame($template->id, $active->curriculum_template_id);
        $this->assertSame(25.0, $active->ww_weight);
        $this->assertSame(45.0, $active->pt_weight);
        $this->assertSame(30.0, $active->qa_weight);
    }

    public function test_weekly_syllabus_sync_is_idempotent_and_preserves_instructor_lessons(): void
    {
        $course = Course::factory()->create(['subject_type' => 'major']);
        $sync = app(CurriculumSyncService::class);

        $first = $sync->syncWeeklySyllabus($course, [
            ['week_number' => 1, 'external_id' => 'SYL-W1', 'title' => 'Intro to Algorithms', 'description' => 'Big-O basics'],
            ['week_number' => 2, 'external_id' => 'SYL-W2', 'title' => 'Arrays & Lists', 'description' => 'Linear structures'],
        ], $this->admin);

        $this->assertSame(['created' => 2, 'updated' => 0, 'skipped' => 0], $first);

        $week1 = Module::where('course_id', $course->id)->where('week_number', 1)->firstOrFail();
        $lesson = Lesson::factory()->create([
            'module_id' => $week1->id,
            'title' => 'Instructor Slide Deck',
            'created_by' => $this->instructor->id,
        ]);

        // Re-sync updates title/description without duplicating modules or deleting lessons
        $second = $sync->syncWeeklySyllabus($course, [
            ['week_number' => 1, 'external_id' => 'SYL-W1', 'title' => 'Introduction to Algorithms (Updated)', 'description' => 'Updated syllabus'],
            ['week_number' => 2, 'external_id' => 'SYL-W2', 'title' => 'Arrays & Linked Lists', 'description' => 'Updated'],
        ], $this->admin);

        $this->assertSame(['created' => 0, 'updated' => 2, 'skipped' => 0], $second);
        $this->assertSame(2, Module::where('course_id', $course->id)->count());
        $this->assertSame('Introduction to Algorithms (Updated)', $week1->fresh()->title);
        $this->assertDatabaseHas('lessons', ['id' => $lesson->id, 'module_id' => $week1->id, 'deleted_at' => null]);
    }

    public function test_registrar_pull_api_exposes_only_submitted_batches_and_supports_acknowledgement(): void
    {
        config(['curriculum_sync.registrar_export_token' => 'secret-registrar-token-123']);

        $course = Course::factory()->create(['code' => 'IT-201', 'subject_type' => 'major']);
        $class = ClassModel::factory()->create([
            'course_id' => $course->id,
            'instructor_id' => $this->instructor->id,
            'code' => 'IT201-A',
        ]);

        $previewed = GradeSubmission::create([
            'class_id' => $class->id,
            'instructor_id' => $this->instructor->id,
            'submitted_by' => $this->instructor->id,
            'status' => GradeSubmission::STATUS_PREVIEWED,
            'student_count' => 1,
            'graded_count' => 1,
            'missing_count' => 0,
        ]);

        $submitted = GradeSubmission::create([
            'class_id' => $class->id,
            'instructor_id' => $this->instructor->id,
            'submitted_by' => $this->instructor->id,
            'batch_code' => 'GRD-2026-IT201A-001',
            'status' => GradeSubmission::STATUS_SUBMITTED,
            'period_label' => 'SY 2026-2027 1st Sem',
            'student_count' => 2,
            'graded_count' => 2,
            'missing_count' => 0,
            'average_percent' => 88.50,
            'payload' => [['student_no' => '2026-00001', 'lms_percent' => 88.5]],
            'submitted_at' => now(),
        ]);

        // Unauthenticated requests are rejected
        $this->getJson('/api/v1/registrar/grade-submissions')->assertStatus(401);
        $this->getJson('/api/v1/registrar/grade-submissions', ['X-Registrar-Token' => 'wrong'])->assertStatus(401);

        // Authorized Registrar Pull API returns only the submitted batch
        $list = $this->getJson('/api/v1/registrar/grade-submissions', [
            'X-Registrar-Token' => 'secret-registrar-token-123',
        ]);

        $list->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.batch_code', 'GRD-2026-IT201A-001')
            ->assertJsonPath('data.0.subject_type', 'major')
            ->assertJsonPath('data.0.class_code', 'IT201-A')
            ->assertJsonPath('data.0.registrar_export_status', 'pending');

        // Acknowledge receipt
        $ack = $this->postJson("/api/v1/registrar/grade-submissions/{$submitted->id}/acknowledge", [
            'external_batch_ref' => 'REG-RCPT-9001',
        ], [
            'X-Registrar-Token' => 'secret-registrar-token-123',
        ]);

        $ack->assertOk()
            ->assertJsonPath('registrar_export_status', 'exported')
            ->assertJsonPath('external_batch_ref', 'REG-RCPT-9001');

        $this->assertDatabaseHas('grade_submissions', [
            'id' => $submitted->id,
            'registrar_export_status' => 'exported',
            'external_batch_ref' => 'REG-RCPT-9001',
        ]);

        // Previewed batches cannot be acknowledged
        $this->postJson("/api/v1/registrar/grade-submissions/{$previewed->id}/acknowledge", [], [
            'X-Registrar-Token' => 'secret-registrar-token-123',
        ])->assertStatus(422);
    }
}
