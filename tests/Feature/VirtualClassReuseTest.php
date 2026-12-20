<?php

namespace Tests\Feature;

use App\Models\ClassModel;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Models\VirtualClass;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class VirtualClassReuseTest extends TestCase
{
    use RefreshDatabase;

    protected User $instructor;

    protected User $otherInstructor;

    protected User $enrolledStudent;

    protected User $unenrolledStudent;

    protected ClassModel $class;

    protected ClassModel $otherClass;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, PermissionSeeder::class]);

        $this->instructor = User::factory()->instructor()->create(['status' => 'active']);
        $this->otherInstructor = User::factory()->instructor()->create(['status' => 'active']);

        $course = Course::factory()->create(['status' => 'published']);
        $this->class = ClassModel::factory()->create([
            'course_id' => $course->id,
            'instructor_id' => $this->instructor->id,
            'status' => 'active',
        ]);
        $this->otherClass = ClassModel::factory()->create([
            'course_id' => $course->id,
            'instructor_id' => $this->otherInstructor->id,
            'status' => 'active',
        ]);

        $this->enrolledStudent = User::factory()->student()->create(['status' => 'active']);
        $this->unenrolledStudent = User::factory()->student()->create(['status' => 'active']);

        Enrollment::create([
            'student_id' => $this->enrolledStudent->id,
            'class_id' => $this->class->id,
            'status' => Enrollment::STATUS_ACTIVE,
            'enrolled_at' => now(),
        ]);
    }

    protected function makeSession(ClassModel $class, User $instructor, string $status = VirtualClass::STATUS_COMPLETED, ?string $date = null): VirtualClass
    {
        return VirtualClass::create([
            'course_id' => $class->course_id,
            'class_id' => $class->id,
            'instructor_id' => $instructor->id,
            'title' => 'Weekly Lecture Room',
            'description' => 'Core class discussion',
            'meeting_date' => $date ?? now()->subDay()->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
            'meeting_provider' => VirtualClass::PROVIDER_LIVEKIT,
            'livekit_room_name' => 'lms-class-'.$class->id.'-'.Str::lower(Str::random(20)),
            'status' => $status,
            'created_by' => $instructor->id,
        ]);
    }

    public function test_instructor_can_schedule_new_session_reusing_existing_room(): void
    {
        $original = $this->makeSession($this->class, $this->instructor, VirtualClass::STATUS_COMPLETED);

        $createPage = $this->actingAs($this->instructor)
            ->get(route('instructor.classes.virtual_classes.create', [$this->class, 'reuse' => $original->id]));
        $createPage->assertOk();
        $createPage->assertSee('Weekly Lecture Room');
        // Raw LiveKit room name must never be exposed in HTML.
        $createPage->assertDontSee($original->livekit_room_name);

        $nextDate = now()->addDays(2)->toDateString();

        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.virtual_classes.store', $this->class), [
                'title' => 'Week 2 Lecture',
                'description' => 'Follow-up session',
                'meeting_date' => $nextDate,
                'start_time' => '09:00',
                'end_time' => '10:30',
                'reuse_virtual_class_id' => $original->id,
            ])
            ->assertRedirect(route('instructor.classes.virtual_classes.index', $this->class));

        $reused = VirtualClass::where('title', 'Week 2 Lecture')->firstOrFail();

        $this->assertSame($original->livekit_room_name, $reused->livekit_room_name);
        $this->assertSame($original->id, $reused->reused_from_id);
        $this->assertSame(VirtualClass::PROVIDER_LIVEKIT, $reused->meeting_provider);
        $this->assertSame(VirtualClass::STATUS_SCHEDULED, $reused->status);
    }

    public function test_instructor_cannot_reuse_room_from_another_class_or_instructor(): void
    {
        $foreignSession = $this->makeSession($this->otherClass, $this->otherInstructor, VirtualClass::STATUS_COMPLETED);

        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.virtual_classes.store', $this->class), [
                'title' => 'Unauthorized Reuse',
                'meeting_date' => now()->addDay()->toDateString(),
                'start_time' => '10:00',
                'end_time' => '11:00',
                'reuse_virtual_class_id' => $foreignSession->id,
            ])
            ->assertSessionHasErrors('reuse_virtual_class_id');

        $this->assertDatabaseMissing('virtual_classes', ['title' => 'Unauthorized Reuse']);
    }

    public function test_instructor_can_reopen_completed_session_keeping_exact_same_link_and_room(): void
    {
        $session = $this->makeSession($this->class, $this->instructor, VirtualClass::STATUS_COMPLETED);
        $originalRoomName = $session->livekit_room_name;
        $newDate = now()->addDay()->toDateString();

        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.virtual_classes.reuse', [$this->class, $session]), [
                'title' => 'Reopened Lecture',
                'meeting_date' => $newDate,
                'start_time' => '13:00',
                'end_time' => '14:30',
            ])
            ->assertRedirect(route('instructor.classes.virtual_classes.show', [$this->class, $session]));

        $fresh = $session->fresh();
        $this->assertSame($originalRoomName, $fresh->livekit_room_name);
        $this->assertSame('Reopened Lecture', $fresh->title);
        $this->assertSame($newDate, $fresh->meeting_date->toDateString());
        $this->assertSame(VirtualClass::STATUS_SCHEDULED, $fresh->status);
    }

    public function test_instructor_can_reopen_and_start_immediately(): void
    {
        $session = $this->makeSession($this->class, $this->instructor, VirtualClass::STATUS_CANCELLED);
        $originalRoomName = $session->livekit_room_name;
        $start = now()->subMinutes(5)->format('H:i');
        $end = now()->addHour()->format('H:i');
        $date = now()->toDateString();
        if ($end <= $start) {
            $date = now()->addDay()->toDateString();
            $start = '09:00';
            $end = '10:30';
        }

        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.virtual_classes.reuse', [$this->class, $session]), [
                'meeting_date' => $date,
                'start_time' => $start,
                'end_time' => $end,
                'start_now' => 1,
            ])
            ->assertRedirect(route('instructor.classes.virtual_classes.room', [$this->class, $session]));

        $fresh = $session->fresh();
        $this->assertSame($originalRoomName, $fresh->livekit_room_name);
        $this->assertSame(VirtualClass::STATUS_ONGOING, $fresh->status);
    }

    public function test_other_instructor_cannot_reopen_session(): void
    {
        $session = $this->makeSession($this->class, $this->instructor, VirtualClass::STATUS_COMPLETED);

        $this->actingAs($this->otherInstructor)
            ->post(route('instructor.classes.virtual_classes.reuse', [$this->class, $session]), [
                'meeting_date' => now()->addDay()->toDateString(),
                'start_time' => '10:00',
                'end_time' => '11:00',
            ])
            ->assertForbidden();

        $this->assertSame(VirtualClass::STATUS_COMPLETED, $session->fresh()->status);
    }

    public function test_permanent_class_live_link_routes_students_to_live_or_upcoming_session(): void
    {
        $scheduled = $this->makeSession(
            $this->class,
            $this->instructor,
            VirtualClass::STATUS_SCHEDULED,
            now()->addDay()->toDateString()
        );

        // No live session yet -> redirects to next upcoming waiting room.
        $this->actingAs($this->enrolledStudent)
            ->get(route('student.classes.virtual_classes.live', $this->class))
            ->assertRedirect(route('student.classes.virtual_classes.show', [$this->class, $scheduled]));

        // Once live -> redirects straight into the classroom room.
        $scheduled->update(['status' => VirtualClass::STATUS_ONGOING]);

        $this->actingAs($this->enrolledStudent)
            ->get(route('student.classes.virtual_classes.live', $this->class))
            ->assertRedirect(route('student.classes.virtual_classes.room', [$this->class, $scheduled]));

        // Non-enrolled student is blocked.
        $this->actingAs($this->unenrolledStudent)
            ->get(route('student.classes.virtual_classes.live', $this->class))
            ->assertForbidden();
    }

    public function test_instructor_can_soft_delete_own_non_live_virtual_class(): void
    {
        $session = $this->makeSession($this->class, $this->instructor, VirtualClass::STATUS_COMPLETED);

        $this->actingAs($this->instructor)
            ->get(route('instructor.classes.virtual_classes.index', $this->class))
            ->assertOk()
            ->assertSee(route('instructor.classes.virtual_classes.destroy', [$this->class, $session]), false);

        $this->actingAs($this->instructor)
            ->delete(route('instructor.classes.virtual_classes.destroy', [$this->class, $session]))
            ->assertRedirect(route('instructor.classes.virtual_classes.index', $this->class));

        $this->assertSoftDeleted('virtual_classes', ['id' => $session->id]);
    }

    public function test_instructor_cannot_delete_live_virtual_class(): void
    {
        $session = $this->makeSession(
            $this->class,
            $this->instructor,
            VirtualClass::STATUS_ONGOING,
            now()->toDateString()
        );
        $session->update([
            'start_time' => now()->subMinutes(10)->format('H:i:s'),
            'end_time' => now()->addHour()->format('H:i:s'),
        ]);

        if (! $session->fresh()->isLiveNow()) {
            $session->update([
                'meeting_date' => now()->addDay()->toDateString(),
                'start_time' => '09:00:00',
                'end_time' => '10:00:00',
            ]);
        }

        $this->actingAs($this->instructor)
            ->delete(route('instructor.classes.virtual_classes.destroy', [$this->class, $session]))
            ->assertRedirect(route('instructor.classes.virtual_classes.show', [$this->class, $session]));

        $this->assertDatabaseHas('virtual_classes', [
            'id' => $session->id,
            'deleted_at' => null,
        ]);
    }

    public function test_other_instructor_cannot_delete_virtual_class(): void
    {
        $session = $this->makeSession($this->class, $this->instructor, VirtualClass::STATUS_COMPLETED);

        $this->actingAs($this->otherInstructor)
            ->delete(route('instructor.classes.virtual_classes.destroy', [$this->class, $session]))
            ->assertForbidden();

        $this->assertDatabaseHas('virtual_classes', [
            'id' => $session->id,
            'deleted_at' => null,
        ]);
    }
}
