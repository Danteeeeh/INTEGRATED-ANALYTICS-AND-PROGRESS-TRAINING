<?php

namespace Tests\Feature;

use App\Models\ClassModel;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LearningSession;
use App\Models\Role;
use App\Models\User;
use App\Models\VirtualClass;
use Illuminate\Support\Facades\DB;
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

    public function test_backfilled_learning_session_without_virtual_class_id_does_not_500_on_show_or_start(): void
    {
        $vc = VirtualClass::create([
            'course_id' => $this->course->id,
            'class_id' => $this->class->id,
            'instructor_id' => $this->instructor->id,
            'created_by' => $this->instructor->id,
            'title' => 'Backfilled Legacy Session',
            'meeting_date' => now()->toDateString(),
            'start_time' => now()->subMinutes(10)->format('H:i'),
            'end_time' => now()->addMinutes(50)->format('H:i'),
            'meeting_provider' => VirtualClass::PROVIDER_LIVEKIT,
            'livekit_room_name' => 'lms-class-'.$this->class->id.'-backfillroom123',
            'status' => VirtualClass::STATUS_SCHEDULED,
        ]);

        // Reproduce the exact HostForge backfill state: dedupe_key exists while
        // virtual_class_id was left NULL.
        DB::table('learning_sessions')
            ->where('dedupe_key', 'virtual_class:'.$vc->id)
            ->update(['virtual_class_id' => null]);

        // Show page renders 200 with Start & Join Classroom option.
        $this->actingAs($this->instructor)
            ->get(route('instructor.classes.virtual_classes.show', [$this->class, $vc]))
            ->assertOk()
            ->assertSee('Start &amp; Join Classroom', false);

        // Starting with join=1 succeeds (no 500 duplicate dedupe_key) and goes straight to the room.
        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.virtual_classes.start', [$this->class, $vc]), ['join' => 1])
            ->assertRedirect(route('instructor.classes.virtual_classes.room', [$this->class, $vc]));

        // The learning_sessions row was healed in place instead of duplicated.
        $this->assertSame(1, LearningSession::where('dedupe_key', 'virtual_class:'.$vc->id)->count());
        $this->assertSame($vc->id, LearningSession::where('dedupe_key', 'virtual_class:'.$vc->id)->value('virtual_class_id'));

        // Once ongoing, show & index both display the Join Classroom button.
        $this->actingAs($this->instructor)
            ->get(route('instructor.classes.virtual_classes.show', [$this->class, $vc]))
            ->assertOk()
            ->assertSee('Join Virtual Classroom', false);

        $this->actingAs($this->instructor)
            ->get(route('instructor.classes.virtual_classes.index', $this->class))
            ->assertOk()
            ->assertSee('Join Classroom', false);
    }

    public function test_instructor_virtual_class_create_form_offers_course_module_titles_to_select(): void
    {
        \App\Models\Module::factory()->create([
            'course_id' => $this->course->id,
            'title' => 'Data Structures & Trees',
            'position' => 1,
            'status' => 'published',
        ]);
        \App\Models\Module::factory()->create([
            'course_id' => $this->course->id,
            'title' => 'Graph Traversal Algorithms',
            'position' => 2,
            'status' => 'published',
        ]);

        $this->actingAs($this->instructor)
            ->get(route('instructor.classes.virtual_classes.create', $this->class))
            ->assertOk()
            ->assertSee('Select Module Topic', false)
            ->assertSee('Data Structures &amp; Trees', false)
            ->assertSee('Graph Traversal Algorithms', false);
    }
}
