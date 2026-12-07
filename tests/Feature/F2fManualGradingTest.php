<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\Assignment;
use App\Models\ClassModel;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeItem;
use App\Models\GradeSheet;
use App\Models\GradingScheme;
use App\Models\StudentGradeRecord;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class F2fManualGradingTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $otherInstructor;

    private User $student;

    private User $admin;

    private User $aaStaff;

    private ClassModel $class;

    private AcademicPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, PermissionSeeder::class]);

        $this->instructor = User::factory()->instructor()->create(['status' => 'active']);
        $this->otherInstructor = User::factory()->instructor()->create(['status' => 'active']);
        $this->student = User::factory()->student()->create(['status' => 'active']);
        $this->admin = User::factory()->admin()->create(['status' => 'active']);
        $this->aaStaff = User::factory()->aaStaff()->create(['status' => 'active']);

        $this->period = AcademicPeriod::factory()->create(['is_current' => true]);
        $course = Course::factory()->create([
            'status' => 'published',
            'academic_period_id' => $this->period->id,
        ]);

        $this->class = ClassModel::factory()->create([
            'course_id' => $course->id,
            'instructor_id' => $this->instructor->id,
            'academic_period_id' => $this->period->id,
            'status' => 'active',
        ]);

        Enrollment::create([
            'student_id' => $this->student->id,
            'class_id' => $this->class->id,
            'status' => Enrollment::STATUS_ACTIVE,
            'enrolled_at' => now(),
        ]);

        GradingScheme::create([
            'class_id' => $this->class->id,
            'academic_period_id' => $this->period->id,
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

    public function test_faculty_can_create_f2f_items_encode_scores_and_compute_combined_f2f_and_online_grade(): void
    {
        // Existing Online Assignment item (WW = 100%, 20/20)
        $onlineItem = GradeItem::create([
            'class_id' => $this->class->id,
            'title' => 'Online Assignment 1',
            'max_points' => 20,
            'item_type' => GradeItem::TYPE_ASSIGNMENT,
            'component' => GradingScheme::WW,
            'delivery_mode' => GradeItem::DELIVERY_ONLINE,
            'related_type' => Assignment::class,
            'related_id' => 1,
            'is_home_based' => false,
            'is_released' => true,
            'released_at' => now(),
            'position' => 1,
        ]);

        Grade::create([
            'grade_item_id' => $onlineItem->id,
            'student_id' => $this->student->id,
            'points' => 20,
            'score_percent' => 100,
            'letter_grade' => 'A',
            'status' => 'graded',
            'graded_by' => $this->instructor->id,
            'graded_at' => now(),
        ]);

        // Faculty opens F2F grading workspace
        $this->actingAs($this->instructor)
            ->get(route('instructor.classes.grading.f2f.index', $this->class))
            ->assertOk()
            ->assertSee('Face-to-Face (F2F) Manual Grading');

        // Faculty creates 3 F2F items across WW, PT, QA
        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.grading.f2f.items.store', $this->class), [
                'title' => 'F2F Quiz 1',
                'component' => 'ww',
                'item_type' => 'quiz',
                'max_points' => 20,
            ])
            ->assertRedirect();

        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.grading.f2f.items.store', $this->class), [
                'title' => 'F2F Lab Practical',
                'component' => 'pt',
                'item_type' => 'project',
                'max_points' => 50,
            ])
            ->assertRedirect();

        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.grading.f2f.items.store', $this->class), [
                'title' => 'F2F Midterm Paper Exam',
                'component' => 'qa',
                'item_type' => 'exam',
                'max_points' => 100,
            ])
            ->assertRedirect();

        $wwF2f = GradeItem::where('title', 'F2F Quiz 1')->firstOrFail();
        $ptF2f = GradeItem::where('title', 'F2F Lab Practical')->firstOrFail();
        $qaF2f = GradeItem::where('title', 'F2F Midterm Paper Exam')->firstOrFail();

        $this->assertTrue($wwF2f->isFaceToFace());
        $this->assertSame('f2f', $wwF2f->modalityBucket());
        $this->assertSame('online', $onlineItem->modalityBucket());

        // Encode manual F2F scores + recompute Grade Sheet in one action:
        // WW = (20 online + 16 f2f) / 40 = 90.00%
        // PT = 40 / 50 = 80.00%
        // QA = 85 / 100 = 85.00%
        // Weighted = 90*0.30 + 80*0.50 + 85*0.20 = 27 + 40 + 17 = 84.00
        // F2F total = (16 + 40 + 85) / (20 + 50 + 100) = 141 / 170 = 82.94%
        // Online total = 20 / 20 = 100.00%
        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.grading.f2f.scores.save', $this->class), [
                'scores' => [
                    $this->student->id => [
                        $wwF2f->id => 16,
                        $ptF2f->id => 40,
                        $qaF2f->id => 85,
                    ],
                ],
                'statuses' => [
                    $this->student->id => [
                        $wwF2f->id => 'graded',
                        $ptF2f->id => 'graded',
                        $qaF2f->id => 'graded',
                    ],
                ],
                'recompute_sheet' => 1,
            ])
            ->assertRedirect();

        $record = StudentGradeRecord::where('class_id', $this->class->id)
            ->where('student_id', $this->student->id)
            ->firstOrFail();

        $this->assertEquals(90.0, (float) $record->ww_percent);
        $this->assertEquals(80.0, (float) $record->pt_percent);
        $this->assertEquals(85.0, (float) $record->qa_percent);
        $this->assertEquals(84.0, (float) $record->final_grade);
        $this->assertFalse($record->is_official);

        $modality = $record->calculation_payload['modality_breakdown'] ?? [];
        $this->assertEquals(82.94, (float) ($modality['f2f']['percent'] ?? 0));
        $this->assertEquals(100.0, (float) ($modality['online']['percent'] ?? 0));

        // Grade Sheet shows F2F % and Online % columns
        $this->actingAs($this->instructor)
            ->get(route('instructor.classes.gradebook.sheet.show', $this->class))
            ->assertOk()
            ->assertSee('F2F Manual Grading')
            ->assertSee('82.94%')
            ->assertSee('100.00%');

        // CSV Export succeeds
        $csv = $this->actingAs($this->instructor)
            ->get(route('instructor.classes.grading.f2f.export', $this->class))
            ->assertOk();
        $this->assertStringContainsString('F2F Quiz 1', $csv->streamedContent());
    }

    public function test_score_exceeding_max_points_is_rejected_with_validation_error(): void
    {
        $item = GradeItem::create([
            'class_id' => $this->class->id,
            'title' => 'F2F Seatwork',
            'max_points' => 20,
            'item_type' => GradeItem::TYPE_QUIZ,
            'component' => GradingScheme::WW,
            'delivery_mode' => GradeItem::DELIVERY_IN_PERSON,
            'is_home_based' => false,
            'is_released' => true,
            'released_at' => now(),
        ]);

        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.grading.f2f.scores.save', $this->class), [
                'scores' => [
                    $this->student->id => [$item->id => 25],
                ],
                'statuses' => [
                    $this->student->id => [$item->id => 'graded'],
                ],
            ])
            ->assertSessionHasErrors("scores.{$this->student->id}.{$item->id}");

        $this->assertDatabaseMissing('grades', [
            'grade_item_id' => $item->id,
            'student_id' => $this->student->id,
        ]);
    }

    public function test_only_assigned_faculty_can_access_f2f_manual_grading(): void
    {
        $url = route('instructor.classes.grading.f2f.index', $this->class);

        $this->actingAs($this->otherInstructor)->get($url)->assertForbidden();
        $this->actingAs($this->student)->get($url)->assertForbidden();
        $this->actingAs($this->admin)->get($url)->assertForbidden();
        $this->actingAs($this->aaStaff)->get($url)->assertForbidden();
    }

    public function test_frozen_grade_sheet_blocks_f2f_edits(): void
    {
        GradeSheet::create([
            'class_id' => $this->class->id,
            'academic_period_id' => $this->period->id,
            'instructor_id' => $this->instructor->id,
            'status' => GradeSheet::STATUS_SUBMITTED_FOR_REVIEW,
            'submitted_at' => now(),
            'submitted_by' => $this->instructor->id,
        ]);

        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.grading.f2f.items.store', $this->class), [
                'title' => 'Late F2F Quiz',
                'component' => 'ww',
                'item_type' => 'quiz',
                'max_points' => 10,
            ])
            ->assertSessionHasErrors('status');

        $this->assertDatabaseMissing('grade_items', ['title' => 'Late F2F Quiz']);
    }
}
