<?php

namespace Tests\Feature;

use App\Models\ClassModel;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Role;
use App\Models\User;
use App\Models\VirtualClass;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VirtualClassNavigationTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $instructor;

    private Course $course;

    private ClassModel $class;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, PermissionSeeder::class]);

        $this->instructor = User::factory()->create([
            'role_id' => Role::where('slug', 'instructor')->firstOrFail()->id,
            'status' => 'active',
        ]);

        $this->student = User::factory()->create([
            'role_id' => Role::where('slug', 'student')->firstOrFail()->id,
            'status' => 'active',
        ]);

        $this->course = Course::factory()->create(['title' => 'Web Systems and Technologies']);

        $this->class = ClassModel::factory()->create([
            'course_id' => $this->course->id,
            'instructor_id' => $this->instructor->id,
            'status' => 'active',
        ]);

        Enrollment::create([
            'class_id' => $this->class->id,
            'student_id' => $this->student->id,
            'status' => 'active',
            'enrolled_at' => now()->subDays(3),
        ]);
    }

    public function test_student_virtual_classes_page_shows_direct_virtual_class_button_per_enrolled_class(): void
    {
        $response = $this->actingAs($this->student)
            ->get(route('student.classes.index', ['feature' => 'virtual_classes']));

        $response->assertOk();
        $response->assertSee(route('student.classes.virtual_classes.index', $this->class), false);
        $response->assertSee('Virtual Class', false);
        $response->assertSee(route('student.classes.gradebook.index', $this->class), false);
    }

    public function test_student_virtual_classes_page_shows_direct_join_live_button_when_session_is_ongoing(): void
    {
        $liveSession = VirtualClass::create([
            'course_id' => $this->course->id,
            'class_id' => $this->class->id,
            'instructor_id' => $this->instructor->id,
            'created_by' => $this->instructor->id,
            'title' => 'Live Architecture Review',
            'meeting_date' => now()->toDateString(),
            'start_time' => now()->subMinutes(5)->format('H:i'),
            'end_time' => now()->addMinutes(55)->format('H:i'),
            'meeting_provider' => VirtualClass::PROVIDER_LIVEKIT,
            'livekit_room_name' => 'lms-class-'.$this->class->id.'-testroom123456',
            'status' => VirtualClass::STATUS_ONGOING,
        ]);

        $response = $this->actingAs($this->student)
            ->get(route('student.classes.index', ['feature' => 'virtual_classes']));

        $response->assertOk();
        $response->assertSee('Join Live', false);
        $response->assertSee(route('student.classes.virtual_classes.join', [$this->class, $liveSession]), false);
    }

    public function test_student_course_workspace_includes_virtual_classes_card(): void
    {
        $response = $this->actingAs($this->student)
            ->get(route('student.courses.show', $this->course));

        $response->assertOk();
        $response->assertSee('Virtual Classes', false);
        $response->assertSee(route('student.classes.virtual_classes.index', $this->class), false);
    }

    public function test_instructor_virtual_classes_picker_shows_virtual_class_and_schedule_buttons(): void
    {
        $response = $this->actingAs($this->instructor)
            ->get(route('instructor.classes.index', ['feature' => 'virtual_classes']));

        $response->assertOk();
        $response->assertSee(route('instructor.classes.virtual_classes.index', $this->class), false);
        $response->assertSee(route('instructor.classes.virtual_classes.create', $this->class), false);
        $response->assertSee('Schedule Session', false);
    }
}
