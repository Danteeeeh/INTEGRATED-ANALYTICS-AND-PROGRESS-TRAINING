<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\ClassModel;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeItem;
use App\Models\GradeSheet;
use App\Models\GradingScheme;
use App\Models\StudentGradeRecord;
use App\Models\User;
use App\Services\GradeComputationService;
use App\Services\GradeWorkflowService;
use App\Services\GradingSchemeService;
use App\Services\HomeBasedAssessmentService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdvancedGradingTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $otherInstructor;

    private User $student;

    private User $otherStudent;

    private User $aa;

    private ClassModel $class;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, PermissionSeeder::class]);

        $this->instructor = User::factory()->instructor()->create(['status' => 'active']);
        $this->otherInstructor = User::factory()->instructor()->create(['status' => 'active']);
        $this->aa = User::factory()->aaStaff()->create(['status' => 'active']);
        $this->student = User::factory()->student()->create(['status' => 'active']);
        $this->otherStudent = User::factory()->student()->create(['status' => 'active']);

        $period = AcademicPeriod::factory()->create();
        $course = Course::factory()->create([
            'code' => 'GRD101',
            'title' => 'Advanced Grading',
            'status' => 'published',
            'academic_period_id' => $period->id,
        ]);

        $this->class = ClassModel::factory()->create([
            'course_id' => $course->id,
            'instructor_id' => $this->instructor->id,
            'academic_period_id' => $period->id,
            'code' => 'GRD101-A',
            'status' => 'active',
        ]);

        foreach ([$this->student, $this->otherStudent] as $student) {
            Enrollment::create([
                'class_id' => $this->class->id,
                'student_id' => $student->id,
                'status' => 'active',
                'enrolled_at' => now()->subDays(20),
            ]);
        }
    }

    private function scheme(array $attributes = []): GradingScheme
    {
        return GradingScheme::create($attributes + [
            'class_id' => $this->class->id,
            'academic_period_id' => $this->class->academic_period_id,
            'version' => 1,
            'ww_weight' => 30,
            'pt_weight' => 50,
            'qa_weight' => 20,
            'missing_score_policy' => GradingScheme::POLICY_INCOMPLETE,
            'decimal_places' => 2,
            'status' => GradingScheme::STATUS_ACTIVE,
            'effective_at' => now(),
            'created_by' => $this->instructor->id,
        ]);
    }

    private function item(string $component, float $max = 100, string $type = 'assignment'): GradeItem
    {
        return GradeItem::create([
            'class_id' => $this->class->id,
            'title' => strtoupper($component).' item',
            'item_type' => $type,
            'component' => $component,
            'max_points' => $max,
            'factor' => 1,
            'is_released' => true,
            'released_at' => now()->subDay(),
            'position' => (int) GradeItem::where('class_id', $this->class->id)->max('position') + 1,
        ]);
    }

    private function score(GradeItem $item, float $points, ?User $student = null, string $status = 'graded'): Grade
    {
        return Grade::create([
            'grade_item_id' => $item->id,
            'student_id' => ($student ?? $this->student)->id,
            'points' => $points,
            'score_percent' => $points,
            'status' => $status,
            'graded_at' => now(),
        ]);
    }

    public function test_weighted_example_produces_86_50(): void
    {
        $scheme = $this->scheme();

        $this->score($this->item('ww'), 85);
        $this->score($this->item('pt'), 90);
        $this->score($this->item('qa'), 80);

        $result = app(GradeComputationService::class)->forClass($this->class, $scheme)[$this->student->id];

        $this->assertSame(85.0, $result['ww_percent']);
        $this->assertSame(90.0, $result['pt_percent']);
        $this->assertSame(80.0, $result['qa_percent']);
        $this->assertSame(86.5, $result['final_grade']);
        $this->assertSame('passed', $result['remarks']);
        $this->assertTrue($result['is_complete']);
    }

    public function test_existing_lms_item_types_map_to_ww_pt_qa_without_copying_scores(): void
    {
        $scheme = $this->scheme(['ww_weight' => 50, 'pt_weight' => 25, 'qa_weight' => 25]);

        $this->score($this->item('', 100, GradeItem::TYPE_QUIZ), 90);
        $this->score($this->item('', 100, GradeItem::TYPE_PROJECT), 80);
        $this->score($this->item('', 100, GradeItem::TYPE_EXAM), 70);

        $result = app(GradeComputationService::class)->forClass($this->class, $scheme)[$this->student->id];

        $this->assertSame(90.0, $result['ww_percent']);
        $this->assertSame(80.0, $result['pt_percent']);
        $this->assertSame(70.0, $result['qa_percent']);
        $this->assertSame(82.5, $result['final_grade']);
        $this->assertDatabaseCount('grades', 3);
    }

    public function test_missing_policy_never_turns_a_missing_score_into_zero_by_default(): void
    {
        $scheme = $this->scheme(['ww_weight' => 100, 'pt_weight' => 0, 'qa_weight' => 0]);

        $this->score($this->item('ww'), 90);
        $this->item('ww');

        $result = app(GradeComputationService::class)->forClass($this->class, $scheme)[$this->student->id];

        $this->assertSame(90.0, $result['ww_percent']);
        $this->assertSame(90.0, $result['provisional_grade']);
        $this->assertNull($result['final_grade']);
        $this->assertFalse($result['is_complete']);
        $this->assertSame('incomplete', $result['remarks']);
    }

    public function test_explicit_zero_policy_counts_the_missing_item_in_the_denominator(): void
    {
        $scheme = $this->scheme([
            'ww_weight' => 100,
            'pt_weight' => 0,
            'qa_weight' => 0,
            'missing_score_policy' => GradingScheme::POLICY_ZERO,
        ]);

        $this->score($this->item('ww'), 90);
        $this->item('ww');

        $result = app(GradeComputationService::class)->forClass($this->class, $scheme)[$this->student->id];

        // 90 earned over 200 possible is a 45%, not a 90% renormalized score.
        $this->assertSame(45.0, $result['final_grade']);
        $this->assertSame('failed', $result['remarks']);
    }

    public function test_unreleased_items_do_not_block_or_penalize_a_final_grade(): void
    {
        $scheme = $this->scheme(['ww_weight' => 100, 'pt_weight' => 0, 'qa_weight' => 0]);

        $this->score($this->item('ww'), 88);

        GradeItem::create([
            'class_id' => $this->class->id,
            'title' => 'Hidden future quiz',
            'item_type' => 'quiz',
            'component' => 'ww',
            'max_points' => 100,
            'factor' => 1,
            'is_released' => false,
            'position' => 99,
        ]);

        $result = app(GradeComputationService::class)->forClass($this->class, $scheme)[$this->student->id];

        $this->assertSame(88.0, $result['final_grade']);
        $this->assertTrue($result['is_complete']);
    }

    public function test_excused_scores_are_ignored_instead_of_becoming_zero(): void
    {
        $scheme = $this->scheme(['ww_weight' => 100, 'pt_weight' => 0, 'qa_weight' => 0]);

        $item = $this->item('ww');
        $this->score($item, 0, null, 'excused');

        $result = app(GradeComputationService::class)->forClass($this->class, $scheme)[$this->student->id];

        $this->assertNull($result['ww_percent']);
        $this->assertNull($result['final_grade']);
        $this->assertFalse($result['is_complete']);
    }

    public function test_schemes_are_versioned_and_published_sheets_keep_their_original_version(): void
    {
        $service = app(GradingSchemeService::class);

        $v1 = $service->save($this->class, [
            'ww_weight' => 30,
            'pt_weight' => 50,
            'qa_weight' => 20,
            'missing_score_policy' => GradingScheme::POLICY_INCOMPLETE,
            'decimal_places' => 2,
        ], $this->instructor);

        $published = GradeSheet::create([
            'class_id' => $this->class->id,
            'academic_period_id' => $this->class->academic_period_id,
            'grading_scheme_id' => $v1->id,
            'instructor_id' => $this->instructor->id,
            'status' => GradeSheet::STATUS_PUBLISHED,
        ]);

        $v2 = $service->save($this->class, [
            'ww_weight' => 20,
            'pt_weight' => 60,
            'qa_weight' => 20,
            'missing_score_policy' => GradingScheme::POLICY_INCOMPLETE,
            'decimal_places' => 2,
        ], $this->instructor);

        $this->assertSame(2, $v2->version);
        $this->assertSame(GradingScheme::STATUS_SUPERSEDED, $v1->fresh()->status);
        $this->assertSame($v1->id, $published->fresh()->grading_scheme_id);
        $this->assertSame($v2->id, $service->activeFor($this->class)->id);
    }

    public function test_weights_must_total_exactly_100(): void
    {
        $this->expectException(ValidationException::class);

        app(GradingSchemeService::class)->save($this->class, [
            'ww_weight' => 30,
            'pt_weight' => 50,
            'qa_weight' => 30,
        ], $this->instructor);
    }

    public function test_recomputing_does_not_duplicate_student_records(): void
    {
        $scheme = $this->scheme();
        $this->score($this->item('ww'), 85);
        $this->score($this->item('pt'), 90);
        $this->score($this->item('qa'), 80);

        $workflow = app(GradeWorkflowService::class);
        $sheet = GradeSheet::create([
            'class_id' => $this->class->id,
            'academic_period_id' => $this->class->academic_period_id,
            'grading_scheme_id' => $scheme->id,
            'instructor_id' => $this->instructor->id,
            'status' => GradeSheet::STATUS_DRAFT,
        ]);

        $workflow->compute($sheet, $this->instructor);
        $workflow->compute($sheet->fresh(), $this->instructor);

        $this->assertDatabaseCount('student_grade_records', 2);
        $record = StudentGradeRecord::where('student_id', $this->student->id)->firstOrFail();
        $this->assertSame(1, $record->revision);
        $this->assertCount(3, $record->calculation_payload['source_items']);
        $this->assertSame(3, collect($record->calculation_payload['source_items'])->pluck('grade_item_id')->unique()->count());
    }

    public function test_teacher_submits_but_only_aa_can_publish_and_teachers_cannot_overwrite(): void
    {
        $this->scheme();
        $this->score($this->item('ww'), 85);
        $this->score($this->item('pt'), 90);
        $this->score($this->item('qa'), 80);

        $this->actingAs($this->instructor)
            ->get(route('instructor.classes.gradebook.sheet.show', $this->class))
            ->assertOk()
            ->assertSee('Compute Preliminary Grades');

        $this->actingAs($this->instructor)
            ->get(route('instructor.classes.gradebook.scheme.edit', $this->class))
            ->assertOk()
            ->assertSee('Weights must total exactly 100%');

        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.gradebook.sheet.compute', $this->class))
            ->assertRedirect();

        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.gradebook.sheet.submit', $this->class), ['notes' => 'For AA review'])
            ->assertRedirect();

        $sheet = GradeSheet::firstOrFail();
        $this->assertSame(GradeSheet::STATUS_SUBMITTED_FOR_REVIEW, $sheet->status);

        // A teacher has no publish route at all.
        $this->actingAs($this->instructor)
            ->post('/instructor/classes/'.$this->class->id.'/gradebook/sheet/publish')
            ->assertNotFound();

        // AA cannot skip review or approval.
        $this->actingAs($this->aa)->post(route('aa.grading.publish', $sheet))->assertForbidden();
        $this->actingAs($this->aa)->post(route('aa.grading.approve', $sheet))->assertForbidden();

        $this->actingAs($this->aa)->post(route('aa.grading.start-review', $sheet))->assertRedirect();
        $this->actingAs($this->aa)->post(route('aa.grading.approve', $sheet), ['review_notes' => 'Checked'])->assertRedirect();
        $this->actingAs($this->aa)->post(route('aa.grading.publish', $sheet))->assertRedirect();

        $record = StudentGradeRecord::where('student_id', $this->student->id)->firstOrFail();
        $this->assertTrue($record->is_official);
        $this->assertSame(86.5, $record->final_grade);
        $this->assertEquals(86.5, (float) $this->class->enrollments()->where('student_id', $this->student->id)->first()->final_grade);

        // The teacher may not recompute a published sheet.
        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.gradebook.sheet.compute', $this->class))
            ->assertForbidden();
    }

    public function test_aa_adjustment_keeps_an_immutable_revision_history_and_lock_blocks_teacher(): void
    {
        $this->scheme();
        $this->score($this->item('ww'), 85);
        $this->score($this->item('pt'), 90);
        $this->score($this->item('qa'), 80);

        $workflow = app(GradeWorkflowService::class);
        $sheet = $workflow->ensureSheet($this->class, $this->instructor);
        $workflow->compute($sheet, $this->instructor);
        $workflow->submit($sheet->fresh(), $this->instructor);
        $workflow->startReview($sheet->fresh(), $this->aa);
        $workflow->approve($sheet->fresh(), $this->aa);
        $workflow->publish($sheet->fresh(), $this->aa);

        $record = StudentGradeRecord::where('student_id', $this->student->id)->firstOrFail();

        $this->actingAs($this->aa)
            ->post(route('aa.grading.adjust', $record), [
                'final_grade' => 88,
                'reason' => 'Verified lab score',
            ])->assertRedirect();

        $record->refresh();
        $this->assertSame(88.0, $record->final_grade);
        $this->assertSame(2, $record->revision);
        $this->assertDatabaseHas('student_grade_revisions', [
            'student_grade_record_id' => $record->id,
            'revision' => 2,
            'reason' => 'Verified lab score',
        ]);

        $this->actingAs($this->aa)->post(route('aa.grading.lock', $sheet->fresh()))->assertRedirect();
        $this->assertSame(GradeSheet::STATUS_LOCKED, $sheet->fresh()->status);

        // Authorized AA adjustment is still possible after the period is locked.
        $this->actingAs($this->aa)->post(route('aa.grading.adjust', $record->fresh()), [
            'final_grade' => 89,
            'reason' => 'Registrar correction',
        ])->assertRedirect();
        $this->assertSame(3, $record->fresh()->revision);

        // The teacher is frozen out of the locked period.
        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.gradebook.sheet.compute', $this->class))
            ->assertForbidden();
    }

    public function test_incomplete_grades_cannot_be_published(): void
    {
        $this->scheme();
        $this->score($this->item('ww'), 90);

        $workflow = app(GradeWorkflowService::class);
        $sheet = $workflow->ensureSheet($this->class, $this->instructor);
        $workflow->compute($sheet, $this->instructor);
        $workflow->submit($sheet->fresh(), $this->instructor);
        $workflow->startReview($sheet->fresh(), $this->aa);
        $workflow->approve($sheet->fresh(), $this->aa);

        $this->expectException(ValidationException::class);
        $workflow->publish($sheet->fresh(), $this->aa);
    }

    public function test_other_instructors_and_students_are_kept_out_of_the_grade_workflow(): void
    {
        $this->scheme();
        $this->score($this->item('ww'), 85);

        $this->actingAs($this->otherInstructor)
            ->get(route('instructor.classes.gradebook.sheet.show', $this->class))
            ->assertForbidden();

        $this->actingAs($this->student)
            ->get('/aa/grading')
            ->assertForbidden();

        $this->actingAs($this->instructor)
            ->get('/aa/grading')
            ->assertForbidden();

        $this->actingAs($this->otherInstructor)
            ->get('/instructor/grading')
            ->assertOk()
            ->assertDontSee($this->class->code);
    }

    public function test_home_based_assessment_submission_is_timestamped_and_evaluated_into_the_same_formula(): void
    {
        $scheme = $this->scheme(['ww_weight' => 0, 'pt_weight' => 100, 'qa_weight' => 0]);
        $service = app(HomeBasedAssessmentService::class);

        $home = $service->createItem($this->class, [
            'title' => 'Household measurement task',
            'component' => 'pt',
            'item_type' => 'project',
            'delivery_mode' => 'home_based',
            'max_points' => 100,
            'home_instructions' => 'Submit a photo and a short write-up.',
        ], $this->instructor);

        $this->actingAs($this->student);

        $submission = $service->submit($home, $this->student, [
            'content' => 'Measured the kitchen and computed the area.',
        ]);

        $this->assertNotNull($submission->submitted_at);
        $this->assertSame('submitted', $submission->status);

        $this->expectException(ValidationException::class);
        $service->submit($home, $this->student, ['content' => 'Duplicate']);
    }

    public function test_home_based_evaluation_creates_one_grade_and_never_adds_a_bonus(): void
    {
        $scheme = $this->scheme(['ww_weight' => 0, 'pt_weight' => 100, 'qa_weight' => 0]);
        $service = app(HomeBasedAssessmentService::class);

        $home = $service->createItem($this->class, [
            'title' => 'Home task',
            'component' => 'pt',
            'item_type' => 'project',
            'delivery_mode' => 'home_based',
            'max_points' => 100,
        ], $this->instructor);

        $regular = $this->item('pt');
        $this->score($regular, 90);

        $submission = $service->submit($home, $this->student, ['content' => 'Done at home.']);
        $service->evaluate($submission, $this->instructor, 80, 'Good work.');

        $this->assertDatabaseHas('grades', [
            'grade_item_id' => $home->id,
            'student_id' => $this->student->id,
            'points' => 80,
            'status' => 'graded',
        ]);

        $result = app(GradeComputationService::class)->forClass($this->class, $scheme)[$this->student->id];
        $this->assertSame(85.0, $result['pt_percent']);
        $this->assertSame(85.0, $result['final_grade']);
    }

    public function test_home_based_submission_routes_are_enrollment_scoped(): void
    {
        $home = app(HomeBasedAssessmentService::class)->createItem($this->class, [
            'title' => 'Home task',
            'component' => 'pt',
            'item_type' => 'project',
            'delivery_mode' => 'online',
            'max_points' => 100,
        ], $this->instructor);

        $this->actingAs($this->student)
            ->get(route('student.classes.grading.home.index', $this->class))
            ->assertOk()
            ->assertSee('Home task');

        $this->actingAs($this->instructor)
            ->get(route('instructor.classes.grading.home.show', [$this->class, $home]))
            ->assertOk()
            ->assertSee('Home task');

        $this->actingAs($this->student)
            ->post(route('student.classes.grading.home.submit', [$this->class, $home]), [
                'content' => 'Submitted online.',
            ])->assertRedirect();

        $this->assertDatabaseHas('home_based_submissions', [
            'grade_item_id' => $home->id,
            'student_id' => $this->student->id,
            'status' => 'submitted',
        ]);

        // A student from another class cannot submit into this class.
        $outsider = User::factory()->student()->create(['status' => 'active']);

        $this->actingAs($outsider)
            ->post(route('student.classes.grading.home.submit', [$this->class, $home]), [
                'content' => 'Should fail.',
            ])->assertForbidden();
    }

    public function test_aa_dashboard_and_student_official_portal_show_real_database_records(): void
    {
        $this->scheme();
        $this->score($this->item('ww'), 85);
        $this->score($this->item('pt'), 90);
        $this->score($this->item('qa'), 80);

        $workflow = app(GradeWorkflowService::class);
        $sheet = $workflow->ensureSheet($this->class, $this->instructor);
        $workflow->compute($sheet, $this->instructor);
        $workflow->submit($sheet->fresh(), $this->instructor);
        $workflow->startReview($sheet->fresh(), $this->aa);
        $workflow->approve($sheet->fresh(), $this->aa);
        $workflow->publish($sheet->fresh(), $this->aa);

        $this->actingAs($this->aa)
            ->get(route('aa.grading.index'))
            ->assertOk()
            ->assertSee('Academic Affairs Grading Dashboard')
            ->assertSee('GRD101-A')
            ->assertSee('86.50');

        $this->actingAs($this->aa)
            ->get(route('aa.grading.show', $sheet->fresh()))
            ->assertOk()
            ->assertSee($this->student->name)
            ->assertSee('Published');

        $export = $this->actingAs($this->aa)->get(route('aa.grading.export'));
        $export->assertOk();
        $this->assertStringContainsString('Final Grade', $export->streamedContent());
        $this->assertStringContainsString($this->student->name, $export->streamedContent());

        $this->actingAs($this->student)
            ->get(route('student.grades.index'))
            ->assertOk()
            ->assertSee('Official Grades')
            ->assertSee('86.50');

        // Official records are isolated per student.
        $this->actingAs($this->otherStudent)
            ->get(route('student.grades.index'))
            ->assertOk()
            ->assertDontSee('86.50');
    }

    public function test_admin_can_configure_class_weights_and_they_drive_computation(): void
    {
        $admin = User::factory()->admin()->create(['status' => 'active']);

        $this->actingAs($admin)
            ->get(route('admin.grading-schemes.index'))
            ->assertOk()
            ->assertSee($this->class->code);

        $this->actingAs($admin)
            ->get(route('admin.grading-schemes.edit', $this->class))
            ->assertOk()
            ->assertSee('WW / PT / QA weights');

        $this->actingAs($admin)
            ->get(route('admin.grading-scales.create'))
            ->assertOk()
            ->assertSee('Transmutation table');

        $this->actingAs($admin)
            ->post(route('admin.grading-schemes.update', $this->class), [
                'ww_weight' => 40,
                'pt_weight' => 40,
                'qa_weight' => 20,
                'missing_score_policy' => 'incomplete',
                'decimal_places' => 2,
            ])->assertRedirect(route('admin.grading-schemes.edit', $this->class));

        $this->assertDatabaseHas('grading_schemes', [
            'class_id' => $this->class->id,
            'version' => 1,
            'ww_weight' => 40,
            'pt_weight' => 40,
            'qa_weight' => 20,
        ]);

        $this->score($this->item('ww'), 85);
        $this->score($this->item('pt'), 90);
        $this->score($this->item('qa'), 80);

        $result = app(GradeComputationService::class)
            ->forClass($this->class, app(GradingSchemeService::class)->activeFor($this->class))[$this->student->id];

        // 85*.40 + 90*.40 + 80*.20 = 86.
        $this->assertSame(86.0, $result['final_grade']);
    }

    public function test_admin_can_configure_a_transmutation_scale_and_it_is_applied(): void
    {
        $admin = User::factory()->admin()->create(['status' => 'active']);

        $this->actingAs($admin)
            ->post(route('admin.grading-scales.store'), [
                'name' => 'Transmuted Scale',
                'code' => 'TRANS',
                'passing_grade' => 75,
                'decimal_places' => 2,
                'is_active' => 1,
                'transmutation_text' => json_encode([
                    ['min' => 85, 'max' => 100, 'grade' => 1.5],
                ]),
            ])->assertRedirect(route('admin.grading-scales.index'));

        $scale = \App\Models\GradingScale::where('code', 'TRANS')->firstOrFail();

        $scheme = $this->scheme(['grading_scale_id' => $scale->id]);
        $this->score($this->item('ww'), 85);
        $this->score($this->item('pt'), 90);
        $this->score($this->item('qa'), 80);

        $result = app(GradeComputationService::class)->forClass($this->class, $scheme)[$this->student->id];

        $this->assertSame(86.5, $result['initial_grade']);
        $this->assertSame(1.5, $result['final_grade']);
    }

    public function test_opening_grade_sheet_without_preconfigured_scheme_auto_initializes_default_weights(): void
    {
        $this->assertDatabaseMissing('grading_schemes', ['class_id' => $this->class->id]);

        $response = $this->actingAs($this->instructor)
            ->get(route('instructor.classes.gradebook.sheet.show', $this->class));

        $response->assertOk()
            ->assertSee('Grade Sheet')
            ->assertSee('WW 30%')
            ->assertSee('PT 50%')
            ->assertSee('QA 20%')
            ->assertDontSee('Configure the WW/PT/QA weights before computing grades.');

        $this->assertDatabaseHas('grading_schemes', [
            'class_id' => $this->class->id,
            'version' => 1,
            'ww_weight' => 30.0,
            'pt_weight' => 50.0,
            'qa_weight' => 20.0,
            'status' => GradingScheme::STATUS_ACTIVE,
        ]);
    }
}
