<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\ClassModel;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\Notification;
use App\Models\Quiz;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentPublishNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $student;

    private User $otherStudent;

    private Course $course;

    private ClassModel $class;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, PermissionSeeder::class]);

        $instructorRoleId = Role::where('slug', 'instructor')->firstOrFail()->id;
        $studentRoleId = Role::where('slug', 'student')->firstOrFail()->id;

        $this->instructor = User::factory()->create([
            'role_id' => $instructorRoleId,
            'status' => 'active',
        ]);

        $this->student = User::factory()->create([
            'role_id' => $studentRoleId,
            'status' => 'active',
        ]);

        $this->otherStudent = User::factory()->create([
            'role_id' => $studentRoleId,
            'status' => 'active',
        ]);

        $this->course = Course::factory()->create([
            'code' => 'IT-301',
            'title' => 'Systems Integration',
            'created_by' => $this->instructor->id,
        ]);

        $this->class = ClassModel::factory()->create([
            'course_id' => $this->course->id,
            'instructor_id' => $this->instructor->id,
            'status' => 'active',
        ]);

        Enrollment::create([
            'class_id' => $this->class->id,
            'student_id' => $this->student->id,
            'status' => 'active',
            'enrolled_at' => now()->subDays(5),
        ]);
    }

    public function test_publishing_module_notifies_student_lights_up_course_card_and_clears_on_visit(): void
    {
        $module = Module::factory()->create([
            'course_id' => $this->course->id,
            'title' => 'Week 1: API Gateways',
            'status' => Module::STATUS_DRAFT,
            'created_by' => $this->instructor->id,
        ]);

        $this->assertSame(0, Notification::where('user_id', $this->student->id)->count());

        $this->actingAs($this->instructor)
            ->post(route('instructor.courses.modules.publish', [$this->course, $module]))
            ->assertRedirect();

        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->student->id,
            'type' => 'module',
            'notifiable_type' => Module::class,
            'notifiable_id' => $module->id,
        ]);

        $this->assertDatabaseMissing('notifications', [
            'user_id' => $this->otherStudent->id,
            'notifiable_type' => Module::class,
            'notifiable_id' => $module->id,
        ]);

        // Re-publishing should remain deduplicated.
        $this->actingAs($this->instructor)
            ->post(route('instructor.courses.modules.publish', [$this->course, $module]))
            ->assertRedirect();

        $this->assertSame(
            1,
            Notification::where('user_id', $this->student->id)->where('type', 'module')->count()
        );

        // Course workspace shows the badge and new module title.
        $this->actingAs($this->student)
            ->get(route('student.courses.show', $this->course))
            ->assertOk()
            ->assertSee('1 New', false)
            ->assertSee('Week 1: API Gateways', false);

        // My Courses also shows the unread pill.
        $this->actingAs($this->student)
            ->get(route('student.courses.index'))
            ->assertOk()
            ->assertSee('1 New', false);

        // Visiting Modules clears the unread module notifications for this course.
        $this->actingAs($this->student)
            ->get(route('student.courses.modules.index', $this->course))
            ->assertOk();

        $this->assertSame(
            0,
            Notification::where('user_id', $this->student->id)->whereNull('read_at')->count()
        );
    }

    public function test_publishing_assignment_quiz_and_exam_notify_student_and_highlight_cards(): void
    {
        $assignment = Assignment::create([
            'class_id' => $this->class->id,
            'title' => 'REST API Lab 1',
            'slug' => 'rest-api-lab-1',
            'instructions' => 'Build the REST endpoints.',
            'points' => 100,
            'submission_type' => Assignment::TYPE_TEXT,
            'due_date' => now()->addDays(4),
            'status' => Assignment::STATUS_DRAFT,
            'created_by' => $this->instructor->id,
        ]);

        $quiz = Quiz::create([
            'class_id' => $this->class->id,
            'title' => 'Architecture Quick Quiz',
            'slug' => 'architecture-quick-quiz',
            'description' => 'Quick knowledge check',
            'time_limit_minutes' => 15,
            'attempt_limit' => 1,
            'passing_score_percent' => 60,
            'result_visibility' => Quiz::VISIBILITY_AFTER_GRADING,
            'status' => Quiz::STATUS_DRAFT,
            'created_by' => $this->instructor->id,
        ]);

        $exam = Exam::create([
            'class_id' => $this->class->id,
            'course_id' => $this->course->id,
            'title' => 'Midterm Comprehensive Exam',
            'slug' => 'midterm-comprehensive-exam',
            'exam_type' => Exam::TYPE_MIDTERM,
            'duration_minutes' => 60,
            'total_points' => 100,
            'passing_score_percent' => 60,
            'attempt_limit' => 1,
            'status' => Exam::STATUS_DRAFT,
            'created_by' => $this->instructor->id,
        ]);

        $this->actingAs($this->instructor)
            ->post(route('instructor.courses.assignments.publish', [$this->course, $assignment]))
            ->assertRedirect();

        $this->actingAs($this->instructor)
            ->post(route('instructor.courses.quizzes.publish', [$this->course, $quiz]))
            ->assertRedirect();

        $this->actingAs($this->instructor)
            ->post(route('instructor.courses.exams.publish', [$this->course, $exam]))
            ->assertRedirect();

        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->student->id,
            'type' => 'assignment',
            'notifiable_id' => $assignment->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->student->id,
            'type' => 'quiz',
            'notifiable_id' => $quiz->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->student->id,
            'type' => 'exam',
            'notifiable_id' => $exam->id,
        ]);

        $coursePage = $this->actingAs($this->student)
            ->get(route('student.courses.show', $this->course));

        $coursePage->assertOk();
        $coursePage->assertSee('REST API Lab 1', false);
        $coursePage->assertSee('Architecture Quick Quiz', false);
        $coursePage->assertSee('Midterm Comprehensive Exam', false);

        // Visiting each section clears its category's unread notifications.
        $this->actingAs($this->student)->get(route('student.courses.assignments.index', $this->course))->assertOk();
        $this->actingAs($this->student)->get(route('student.courses.quizzes.index', $this->course))->assertOk();
        $this->actingAs($this->student)->get(route('student.courses.exams.index', $this->course))->assertOk();

        $this->assertSame(
            0,
            Notification::where('user_id', $this->student->id)->whereNull('read_at')->count()
        );
    }

    public function test_creating_published_lesson_notifies_student_while_draft_does_not(): void
    {
        $module = Module::factory()->create([
            'course_id' => $this->course->id,
            'status' => Module::STATUS_PUBLISHED,
            'created_by' => $this->instructor->id,
        ]);

        $this->actingAs($this->instructor)
            ->post(route('instructor.courses.modules.lessons.store', [$this->course, $module]), [
                'title' => 'Hidden Draft Lesson',
                'lesson_type' => 'text',
                'content' => 'Draft only',
                'status' => Lesson::STATUS_DRAFT,
            ])
            ->assertRedirect();

        $this->assertSame(0, Notification::where('user_id', $this->student->id)->where('type', 'lesson')->count());

        $this->actingAs($this->instructor)
            ->post(route('instructor.courses.modules.lessons.store', [$this->course, $module]), [
                'title' => 'Published Microservices Lesson',
                'lesson_type' => 'text',
                'content' => 'Live content',
                'status' => Lesson::STATUS_PUBLISHED,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->student->id,
            'type' => 'lesson',
            'title' => 'New lesson published',
        ]);
    }
}
