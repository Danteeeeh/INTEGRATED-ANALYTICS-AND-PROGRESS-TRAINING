<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\ClassModel;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Module;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HybridGradebookMatrixTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $student;

    private User $aaStaff;

    private ClassModel $class;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RoleSeeder::class);
        $this->seed(\Database\Seeders\PermissionSeeder::class);

        $period = AcademicPeriod::create([
            'name' => 'AY 2026-2027 1st Sem',
            'code' => '2026-1ST',
            'academic_year' => '2026-2027',
            'semester' => '1st',
            'start_date' => '2026-08-01',
            'end_date' => '2026-12-20',
            'is_current' => true,
        ]);

        $this->instructor = User::factory()->instructor()->create();
        $this->student = User::factory()->student()->create([
            'first_name' => 'Elon',
            'last_name' => 'Musk',
        ]);
        $this->aaStaff = User::factory()->aaStaff()->create();

        $this->course = Course::create([
            'code' => 'IT-201',
            'title' => 'Systems Integration',
            'status' => 'active',
            'created_by' => $this->instructor->id,
        ]);

        $this->class = ClassModel::create([
            'code' => 'IT201-A',
            'course_id' => $this->course->id,
            'academic_period_id' => $period->id,
            'instructor_id' => $this->instructor->id,
            'delivery_mode' => 'hybrid',
            'online_schedule' => 'Mon/Wed 1:00 PM - 2:30 PM',
            'f2f_schedule' => 'Fri 1:00 PM - 4:00 PM',
            'is_registrar_synced' => true,
            'status' => 'active',
        ]);

        Enrollment::create([
            'class_id' => $this->class->id,
            'student_id' => $this->student->id,
            'status' => 'active',
            'enrolled_at' => now(),
        ]);

        Module::create([
            'course_id' => $this->course->id,
            'title' => 'Week 1: Integration Basics',
            'week_number' => 1,
            'position' => 1,
            'status' => Module::STATUS_PUBLISHED,
            'aa_review_status' => Module::AA_REVIEW_REVIEWED,
            'created_by' => $this->instructor->id,
        ]);
    }

    public function test_instructor_can_view_and_save_hybrid_matrix_scores(): void
    {
        $this->actingAs($this->instructor)
            ->get(route('instructor.classes.gradebook.matrix', ['class' => $this->class, 'term' => 'prelim']))
            ->assertOk()
            ->assertSee('PRELIM')
            ->assertSee('Class Standing 35%')
            ->assertSee('Elon Musk')
            ->assertSee('W1')
            ->assertSee('W2')
            ->assertSee('W3');

        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.gradebook.matrix.store', $this->class), [
                'term' => 'prelim',
                'scores' => [
                    $this->student->id => [
                        'quiz.W1' => '20',
                        'quiz.W2' => '18',
                        'quiz.W3' => '20',
                        'performance_task.TERM' => '90',
                        'exam.TERM' => '85',
                    ],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('hybrid_gradebook_entries', [
            'class_id' => $this->class->id,
            'student_id' => $this->student->id,
            'term' => 'prelim',
            'component' => 'quiz',
            'week_label' => 'W1',
            'score' => 20.00,
        ]);
    }

    public function test_excel_and_pdf_exports_match_prelim_matrix_layout(): void
    {
        $excel = $this->actingAs($this->instructor)
            ->get(route('instructor.classes.gradebook.matrix.export.excel', ['class' => $this->class, 'term' => 'prelim']));

        $excel->assertOk();
        $this->assertStringContainsString('PRELIM', $excel->getContent());
        $this->assertStringContainsString('Class Standing 35%', $excel->getContent());
        $this->assertStringContainsString('Online Class (LMS)', $excel->getContent());
        $this->assertStringContainsString('Elon Musk', $excel->getContent());

        $pdf = $this->actingAs($this->instructor)
            ->get(route('instructor.classes.gradebook.matrix.export.pdf', ['class' => $this->class, 'term' => 'prelim']));

        $pdf->assertOk()
            ->assertSee('PRELIM')
            ->assertSee('Elon Musk')
            ->assertSee('Print / Save as PDF');
    }

    public function test_instructor_whole_semester_meeting_link_is_built_in_livekit_only(): void
    {
        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.semester-meeting.update', $this->class), [
                'semester_meeting_provider' => 'gmeet',
                'semester_meeting_url' => 'https://meet.google.com/abc-defg-hij',
            ])
            ->assertRedirect();

        $this->class->refresh();
        $this->assertSame('livekit', $this->class->semester_meeting_provider);
        $this->assertNull($this->class->semester_meeting_url);
        $this->assertFalse($this->class->hasExternalSemesterMeeting());
        $this->assertSame(
            route('student.classes.virtual_classes.live', $this->class),
            $this->class->effectiveSemesterMeetingUrl('student')
        );
    }

    public function test_aa_staff_can_inspect_synced_schedules_and_teacher_modules_read_only(): void
    {
        $this->actingAs($this->aaStaff)
            ->get(route('aa.courses.show', $this->course))
            ->assertOk()
            ->assertSee('Registrar')
            ->assertSee('Mon/Wed 1:00 PM - 2:30 PM')
            ->assertSee('Teacher-Uploaded Modules (AA Inspection — View Only)')
            ->assertSee('Week 1: Integration Basics')
            ->assertSee('reviewed');
    }

    public function test_closing_livekit_session_syncs_per_section_attendance_to_matrix(): void
    {
        $absentStudent = User::factory()->student()->create([
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
        ]);

        Enrollment::create([
            'class_id' => $this->class->id,
            'student_id' => $absentStudent->id,
            'status' => 'active',
            'enrolled_at' => now(),
        ]);

        $vc = \App\Models\VirtualClass::create([
            'course_id' => $this->course->id,
            'class_id' => $this->class->id,
            'instructor_id' => $this->instructor->id,
            'title' => 'Week 1 Live Lecture',
            'meeting_provider' => \App\Models\VirtualClass::PROVIDER_LIVEKIT,
            'livekit_room_name' => 'lms-class-test-room',
            'meeting_date' => now()->toDateString(),
            'start_time' => now()->subHour(),
            'end_time' => now(),
            'status' => \App\Models\VirtualClass::STATUS_COMPLETED,
            'created_by' => $this->instructor->id,
        ]);

        \App\Models\VirtualClassAttendee::create([
            'virtual_class_id' => $vc->id,
            'user_id' => $this->student->id,
            'joined_at' => now()->subMinutes(45),
            'attendance_status' => \App\Models\VirtualClassAttendee::STATUS_PRESENT,
        ]);

        app(\App\Services\VirtualClassSessionCloser::class)->syncToAttendanceRecords($vc);

        $this->assertDatabaseHas('attendance_records', [
            'class_id' => $this->class->id,
            'virtual_class_id' => $vc->id,
            'student_id' => $this->student->id,
            'modality' => 'online',
            'status' => 'present',
        ]);

        $this->assertDatabaseHas('attendance_records', [
            'class_id' => $this->class->id,
            'virtual_class_id' => $vc->id,
            'student_id' => $absentStudent->id,
            'modality' => 'online',
            'status' => 'absent',
        ]);

        $matrix = app(\App\Services\HybridGradebookService::class)->buildMatrix($this->class, 'prelim');
        $byStudent = collect($matrix['rows'])->keyBy(fn ($r) => $r['student']->id);

        $this->assertSame(100.0, $byStudent[$this->student->id]['online']['attendance']);
        $this->assertSame(0.0, $byStudent[$absentStudent->id]['online']['attendance']);
    }

    public function test_instructor_manual_attendance_edit_is_saved_and_preserved_on_close(): void
    {
        $vc = \App\Models\VirtualClass::create([
            'course_id' => $this->course->id,
            'class_id' => $this->class->id,
            'instructor_id' => $this->instructor->id,
            'title' => 'Week 2 Live Class',
            'meeting_provider' => \App\Models\VirtualClass::PROVIDER_LIVEKIT,
            'livekit_room_name' => 'lms-class-manual-override',
            'meeting_date' => now()->toDateString(),
            'start_time' => now()->subHour()->format('H:i:s'),
            'end_time' => now()->addHour()->format('H:i:s'),
            'status' => \App\Models\VirtualClass::STATUS_ONGOING,
            'created_by' => $this->instructor->id,
        ]);

        \App\Models\VirtualClassAttendee::create([
            'virtual_class_id' => $vc->id,
            'user_id' => $this->student->id,
            'joined_at' => now()->subMinutes(50),
            'left_at' => now()->subMinutes(45),
            'duration_minutes' => 5,
            'attendance_status' => \App\Models\VirtualClassAttendee::STATUS_PRESENT,
        ]);

        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.virtual_classes.attendance.update', [$this->class, $vc, $this->student->id]), [
                'attendance_status' => 'absent',
                'notes' => 'Left after roll call',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('attendance_records', [
            'class_id' => $this->class->id,
            'virtual_class_id' => $vc->id,
            'student_id' => $this->student->id,
            'status' => 'absent',
            'notes' => 'Manual: Left after roll call',
        ]);

        // Even after session closer runs, manual instructor override stays intact.
        app(\App\Services\VirtualClassSessionCloser::class)->syncToAttendanceRecords($vc);

        $this->assertDatabaseHas('attendance_records', [
            'class_id' => $this->class->id,
            'virtual_class_id' => $vc->id,
            'student_id' => $this->student->id,
            'status' => 'absent',
            'notes' => 'Manual: Left after roll call',
        ]);
    }

    public function test_instructor_can_bulk_mark_unjoined_students_absent(): void
    {
        $unjoined = User::factory()->student()->create([
            'first_name' => 'Grace',
            'last_name' => 'Hopper',
        ]);

        Enrollment::create([
            'class_id' => $this->class->id,
            'student_id' => $unjoined->id,
            'status' => 'active',
            'enrolled_at' => now(),
        ]);

        $vc = \App\Models\VirtualClass::create([
            'course_id' => $this->course->id,
            'class_id' => $this->class->id,
            'instructor_id' => $this->instructor->id,
            'title' => 'Week 3 Live Class',
            'meeting_provider' => \App\Models\VirtualClass::PROVIDER_LIVEKIT,
            'livekit_room_name' => 'lms-class-bulk-room',
            'meeting_date' => now()->toDateString(),
            'start_time' => now()->subHour()->format('H:i:s'),
            'end_time' => now()->addHour()->format('H:i:s'),
            'status' => \App\Models\VirtualClass::STATUS_ONGOING,
            'created_by' => $this->instructor->id,
        ]);

        \App\Models\VirtualClassAttendee::create([
            'virtual_class_id' => $vc->id,
            'user_id' => $this->student->id,
            'joined_at' => now()->subMinutes(30),
            'attendance_status' => \App\Models\VirtualClassAttendee::STATUS_PRESENT,
        ]);

        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.virtual_classes.attendance.bulk', [$this->class, $vc]), [
                'action' => 'mark_unjoined_absent',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('attendance_records', [
            'class_id' => $this->class->id,
            'virtual_class_id' => $vc->id,
            'student_id' => $unjoined->id,
            'status' => 'absent',
        ]);
    }

    public function test_other_instructor_cannot_access_or_export_another_teachers_matrix(): void
    {
        $otherInstructor = User::factory()->instructor()->create();

        $this->actingAs($otherInstructor)
            ->get(route('instructor.classes.gradebook.matrix', $this->class))
            ->assertForbidden();

        $this->actingAs($otherInstructor)
            ->get(route('instructor.classes.gradebook.matrix.export.excel', $this->class))
            ->assertForbidden();

        $this->actingAs($otherInstructor)
            ->post(route('instructor.classes.gradebook.matrix.store', $this->class), [
                'term' => 'prelim',
                'scores' => [],
            ])
            ->assertForbidden();
    }

    public function test_matrix_save_writes_tamper_proof_audit_log(): void
    {
        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.gradebook.matrix.store', $this->class), [
                'term' => 'prelim',
                'scores' => [
                    $this->student->id => ['quiz.W1' => '19'],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->instructor->id,
            'action' => 'hybrid_gradebook_updated',
            'resource_type' => 'class',
            'resource_id' => $this->class->id,
        ]);
    }
}
