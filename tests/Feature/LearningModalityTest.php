<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\ClassModel;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\LearningSession;
use App\Models\Program;
use App\Models\Section;
use App\Models\User;
use App\Models\VirtualClass;
use App\Services\LearningModalityAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LearningModalityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $instructor;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->instructor = User::factory()->instructor()->create();
        $this->student = User::factory()->student()->create();
    }

    public function test_attendance_creates_one_completed_f2f_session(): void
    {
        [$course, $class] = $this->makeClass($this->instructor);

        Enrollment::create([
            'student_id' => $this->student->id,
            'class_id' => $class->id,
            'status' => Enrollment::STATUS_ACTIVE,
        ]);

        $payload = [
            'attendance_date' => '2026-01-10',
            'week_number' => 2,
            'session_title' => 'Week 2 lecture',
            'modality' => 'f2f',
            'records' => [
                ['student_id' => $this->student->id, 'status' => 'present'],
            ],
        ];

        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.attendance.store', $class), $payload)
            ->assertRedirect();

        // A second save for the same class/day must update, not duplicate.
        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.attendance.store', $class), $payload)
            ->assertRedirect();

        $this->assertDatabaseCount('learning_sessions', 1);
        $this->assertDatabaseCount('attendance_records', 1);

        $session = LearningSession::firstOrFail();
        $this->assertSame(LearningSession::MODALITY_F2F, $session->modality);
        $this->assertSame(LearningSession::STATUS_COMPLETED, $session->status);
        $this->assertSame($class->id, $session->class_id);

        $this->assertDatabaseHas('attendance_records', [
            'class_id' => $class->id,
            'student_id' => $this->student->id,
            'modality' => LearningSession::MODALITY_F2F,
            'learning_session_id' => $session->id,
        ]);

        $summary = $this->service()->summary([], $this->admin);
        $this->assertSame(1, $summary['total']);
        $this->assertSame(1, $summary['f2f']);
        $this->assertSame(0, $summary['online']);
        $this->assertSame(100.0, $summary['f2f_percentage']);
        $this->assertSame(0.0, $summary['online_percentage']);
    }

    public function test_virtual_class_classification_and_cancellation(): void
    {
        [$course, $class] = $this->makeClass($this->instructor);

        $completed = $this->makeVirtualClass($class, $this->instructor, [
            'title' => 'Completed online class',
            'meeting_date' => now()->subDay()->toDateString(),
            'status' => VirtualClass::STATUS_COMPLETED,
        ]);

        $cancelled = $this->makeVirtualClass($class, $this->instructor, [
            'title' => 'Cancelled online class',
            'meeting_date' => now()->subDays(2)->toDateString(),
            'status' => VirtualClass::STATUS_CANCELLED,
        ]);

        $completedSession = LearningSession::where('virtual_class_id', $completed->id)->firstOrFail();
        $cancelledSession = LearningSession::where('virtual_class_id', $cancelled->id)->firstOrFail();

        $this->assertSame(LearningSession::MODALITY_ONLINE, $completedSession->modality);
        $this->assertSame(LearningSession::STATUS_COMPLETED, $completedSession->status);
        $this->assertSame(LearningSession::STATUS_CANCELLED, $cancelledSession->status);

        $summary = $this->service()->summary([], $this->admin);
        $this->assertSame(1, $summary['total']);
        $this->assertSame(1, $summary['online']);
        $this->assertSame(0, $summary['f2f']);
        $this->assertSame(100.0, $summary['online_percentage']);
    }

    public function test_cancelling_a_virtual_class_removes_it_from_the_percentage(): void
    {
        [$course, $class] = $this->makeClass($this->instructor);

        $virtualClass = $this->makeVirtualClass($class, $this->instructor, [
            'meeting_date' => now()->subDay()->toDateString(),
            'status' => VirtualClass::STATUS_SCHEDULED,
        ]);

        $this->assertSame(1, $this->service()->summary([], $this->admin)['total']);

        $virtualClass->update(['status' => VirtualClass::STATUS_CANCELLED]);

        $session = LearningSession::where('virtual_class_id', $virtualClass->id)->firstOrFail();
        $this->assertSame(LearningSession::STATUS_CANCELLED, $session->status);

        $summary = $this->service()->summary([], $this->admin);
        $this->assertSame(0, $summary['total']);
        $this->assertSame(0.0, $summary['online_percentage']);
    }

    public function test_admin_can_record_and_classify_an_online_session(): void
    {
        [$course, $class] = $this->makeClass($this->instructor);

        Enrollment::create([
            'student_id' => $this->student->id,
            'class_id' => $class->id,
            'status' => Enrollment::STATUS_ACTIVE,
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.attendance.store'), [
                'class_id' => $class->id,
                'attendance_date' => '2026-04-01',
                'session_title' => 'Admin online session',
                'modality' => 'online',
                'student_ids' => [$this->student->id],
                'statuses' => ['present'],
                'notes' => [null],
            ])
            ->assertRedirect(route('admin.attendance.index'));

        $session = LearningSession::firstOrFail();
        $this->assertSame(LearningSession::MODALITY_ONLINE, $session->modality);
        $this->assertSame(LearningSession::STATUS_COMPLETED, $session->status);
        $this->assertSame(1, $this->service()->summary([], $this->admin)['online']);
    }

    public function test_percentage_formula_and_zero_session_guard(): void
    {
        [$course, $class] = $this->makeClass($this->instructor);

        $empty = $this->service()->summary([], $this->admin);
        $this->assertSame(0, $empty['total']);
        $this->assertSame(0.0, $empty['f2f_percentage']);
        $this->assertSame(0.0, $empty['online_percentage']);

        $this->completeSession($class, LearningSession::MODALITY_F2F, '2026-01-01');
        $this->completeSession($class, LearningSession::MODALITY_F2F, '2026-01-02');
        $this->completeSession($class, LearningSession::MODALITY_ONLINE, '2026-01-03');
        $this->completeSession($class, LearningSession::MODALITY_ONLINE, '2026-01-04', LearningSession::STATUS_CANCELLED);
        $this->completeSession($class, LearningSession::MODALITY_F2F, '2026-01-05', LearningSession::STATUS_SCHEDULED);

        $summary = $this->service()->summary([], $this->admin);

        $this->assertSame(3, $summary['total']);
        $this->assertSame(2, $summary['f2f']);
        $this->assertSame(1, $summary['online']);
        $this->assertSame(66.67, $summary['f2f_percentage']);
        $this->assertSame(33.33, $summary['online_percentage']);
    }

    public function test_online_attendance_joins_the_same_virtual_class_session(): void
    {
        [$course, $class] = $this->makeClass($this->instructor);

        Enrollment::create([
            'student_id' => $this->student->id,
            'class_id' => $class->id,
            'status' => Enrollment::STATUS_ACTIVE,
        ]);

        $virtualClass = $this->makeVirtualClass($class, $this->instructor, [
            'meeting_date' => '2026-02-10',
            'start_time' => '09:00',
            'end_time' => '10:00',
            'status' => VirtualClass::STATUS_SCHEDULED,
        ]);

        $this->actingAs($this->instructor)
            ->post(route('instructor.classes.attendance.store', $class), [
                'attendance_date' => '2026-02-10',
                'session_title' => 'Online session',
                'modality' => 'online',
                'records' => [
                    ['student_id' => $this->student->id, 'status' => 'present'],
                ],
            ])->assertRedirect();

        $this->assertSame(1, LearningSession::count(), 'Online attendance must not create a duplicate session.');
        $this->assertDatabaseHas('attendance_records', [
            'class_id' => $class->id,
            'virtual_class_id' => $virtualClass->id,
            'learning_session_id' => LearningSession::firstOrFail()->id,
            'modality' => LearningSession::MODALITY_ONLINE,
        ]);
    }

    public function test_every_requested_filter_narrows_the_aggregates(): void
    {
        $periodA = $this->makePeriod('2025-2026', '1st Semester');
        $periodB = $this->makePeriod('2026-2027', '2nd Semester');

        [$courseA, $classA, $sectionA] = $this->makeClass($this->instructor, $periodA, [
            'department' => 'College of Computing',
            'program' => 'BSIT',
            'section' => 'BSIT 1A',
            'year_level' => '1st Year',
        ]);
        $otherInstructor = User::factory()->instructor()->create();

        [$courseB, $classB, $sectionB] = $this->makeClass($otherInstructor, $periodB, [
            'department' => 'College of Business',
            'program' => 'BSBA',
            'section' => 'BSBA 2B',
            'year_level' => '2nd Year',
        ]);

        $this->completeSession($classA, LearningSession::MODALITY_F2F, '2026-01-10');
        $this->completeSession($classB, LearningSession::MODALITY_ONLINE, '2026-02-10');

        $service = $this->service();

        $this->assertSame(1, $service->summary(['academic_year' => '2025-2026'], $this->admin)['total']);
        $this->assertSame(1, $service->summary(['semester' => '2nd Semester'], $this->admin)['total']);
        $this->assertSame(1, $service->summary(['academic_period_id' => $periodA->id], $this->admin)['total']);
        $this->assertSame(1, $service->summary(['department_id' => $sectionA->program->department_id], $this->admin)['total']);
        $this->assertSame(1, $service->summary(['program_id' => $sectionB->program_id], $this->admin)['total']);
        $this->assertSame(1, $service->summary(['year_level' => '1st Year'], $this->admin)['total']);
        $this->assertSame(1, $service->summary(['section_id' => $sectionB->id], $this->admin)['total']);
        $this->assertSame(1, $service->summary(['course_id' => $courseA->id], $this->admin)['total']);
        $this->assertSame(1, $service->summary(['instructor_id' => $this->instructor->id], $this->admin)['total']);
        $this->assertSame(1, $service->summary(['modality' => 'online'], $this->admin)['total']);
        $this->assertSame(1, $service->summary(['date_from' => '2026-02-01', 'date_to' => '2026-02-28'], $this->admin)['total']);
        $this->assertSame(0, $service->summary(['date_from' => '2026-03-01'], $this->admin)['total']);
    }

    public function test_instructor_student_and_admin_scopes_are_separated(): void
    {
        $otherInstructor = User::factory()->instructor()->create();

        [$ownCourse, $ownClass] = $this->makeClass($this->instructor);
        [$otherCourse, $otherClass] = $this->makeClass($otherInstructor);

        Enrollment::create([
            'student_id' => $this->student->id,
            'class_id' => $ownClass->id,
            'status' => Enrollment::STATUS_ACTIVE,
        ]);

        $this->completeSession($ownClass, LearningSession::MODALITY_F2F, '2026-01-10');
        $this->completeSession($otherClass, LearningSession::MODALITY_ONLINE, '2026-01-11');

        $service = $this->service();

        $this->assertSame(1, $service->summary([], $this->instructor)['total']);
        $this->assertSame(1, $service->summary([], $this->student)['total']);
        $this->assertSame(2, $service->summary([], $this->admin)['total']);

        $this->actingAs($this->instructor)->get(route('instructor.modality.index'))->assertOk();
        $this->actingAs($this->student)->get(route('student.modality.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.modality.index'))->assertOk();

        $this->actingAs($this->instructor)->get(route('admin.modality.index'))->assertForbidden();
        $this->actingAs($this->student)->get(route('admin.modality.index'))->assertForbidden();
        $this->actingAs(User::factory()->aaStaff()->create())->get(route('admin.modality.index'))->assertForbidden();

        // Students have no export route at all.
        $this->actingAs($this->student)->get('/student/modality/export')->assertNotFound();
    }

    public function test_admin_report_page_and_csv_export_are_filtered_and_accurate(): void
    {
        [$courseA, $classA] = $this->makeClass($this->instructor);
        [$courseB, $classB] = $this->makeClass($this->instructor);

        $this->completeSession($classA, LearningSession::MODALITY_F2F, '2026-01-10');
        $this->completeSession($classB, LearningSession::MODALITY_ONLINE, '2026-01-11');

        $response = $this->actingAs($this->admin)
            ->get(route('admin.modality.index', ['course_id' => $courseA->id]));

        $response->assertOk();
        $response->assertSee('Face-to-Face Share');
        $response->assertSee('modalityDoughnut');
        $response->assertViewHas('summary', function (array $summary) use ($courseA) {
            return $summary['total'] === 1
                && $summary['f2f'] === 1
                && $summary['by_subject'][0]['label'] === $courseA->code;
        });

        $export = $this->actingAs($this->admin)
            ->get(route('admin.modality.export', ['course_id' => $courseA->id]));

        $export->assertOk();
        $csv = $export->streamedContent();

        $this->assertStringContainsString($classA->code, $csv);
        $this->assertStringContainsString($courseA->code, $csv);
        $this->assertStringNotContainsString($classB->code, $csv);
        $this->assertStringContainsString('F2F %', $csv);
    }

    public function test_faculty_export_only_contains_own_classes(): void
    {
        $otherInstructor = User::factory()->instructor()->create();

        [$ownCourse, $ownClass] = $this->makeClass($this->instructor);
        [$otherCourse, $otherClass] = $this->makeClass($otherInstructor);

        $this->completeSession($ownClass, LearningSession::MODALITY_F2F, '2026-01-10');
        $this->completeSession($otherClass, LearningSession::MODALITY_F2F, '2026-01-11');

        $export = $this->actingAs($this->instructor)->get(route('instructor.modality.export'));
        $export->assertOk();
        $csv = $export->streamedContent();

        $this->assertStringContainsString($ownClass->code, $csv);
        $this->assertStringNotContainsString($otherClass->code, $csv);
        $this->assertStringContainsString($ownCourse->code, $csv);
    }

    public function test_zero_state_page_and_invalid_filter_validation(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.modality.index'))
            ->assertOk()
            ->assertSee('No completed sessions match the filters')
            ->assertViewHas('summary', fn (array $summary) => $summary['total'] === 0
                && $summary['f2f_percentage'] === 0.0
                && $summary['online_percentage'] === 0.0);

        $this->actingAs($this->admin)
            ->get(route('admin.modality.index', [
                'date_from' => '2026-02-01',
                'date_to' => '2026-01-01',
            ]))
            ->assertSessionHasErrors('date_to');

        // A single-sided range is valid: only compare when both dates exist.
        $this->actingAs($this->admin)
            ->get(route('admin.modality.index', ['date_to' => '2026-01-31']))
            ->assertOk();

        $this->actingAs($this->admin)
            ->get(route('admin.modality.index', ['modality' => 'hybrid']))
            ->assertSessionHasErrors('modality');
    }

    private function service(): LearningModalityAnalyticsService
    {
        return app(LearningModalityAnalyticsService::class);
    }

    private function makePeriod(string $year, string $semester): AcademicPeriod
    {
        return AcademicPeriod::create([
            'name' => $semester.' '.$year,
            'code' => 'AY-'.Str::random(8),
            'academic_year' => $year,
            'semester' => $semester,
            'start_date' => '2025-06-01',
            'end_date' => '2026-03-31',
        ]);
    }

    /**
     * @return array{0: Course, 1: ClassModel, 2: Section}
     */
    private function makeClass(User $instructor, ?AcademicPeriod $period = null, array $dimensions = []): array
    {
        $suffix = Str::upper(Str::random(6));

        $period ??= $this->makePeriod('2025-2026', '1st Semester');

        $department = Department::create([
            'name' => $dimensions['department'] ?? 'Department '.$suffix,
            'code' => 'D-'.$suffix,
        ]);

        $program = Program::create([
            'department_id' => $department->id,
            'name' => $dimensions['program'] ?? 'Program '.$suffix,
            'code' => 'P-'.$suffix,
        ]);

        $section = Section::create([
            'program_id' => $program->id,
            'academic_period_id' => $period->id,
            'name' => $dimensions['section'] ?? 'Section '.$suffix,
            'code' => 'S-'.$suffix,
            'year_level' => $dimensions['year_level'] ?? '1st Year',
        ]);

        $course = Course::create([
            'code' => 'SUB-'.$suffix,
            'title' => 'Subject '.$suffix,
            'status' => 'published',
            'academic_period_id' => $period->id,
            'department_id' => $department->id,
            'program_id' => $program->id,
            'created_by' => $instructor->id,
        ]);

        $class = ClassModel::create([
            'code' => 'CLS-'.$suffix,
            'course_id' => $course->id,
            'instructor_id' => $instructor->id,
            'academic_period_id' => $period->id,
            'section_id' => $section->id,
            'status' => 'active',
        ]);

        return [$course, $class, $section];
    }

    private function completeSession(
        ClassModel $class,
        string $modality,
        string $date,
        string $status = LearningSession::STATUS_COMPLETED,
    ): LearningSession {
        return LearningSession::create([
            'class_id' => $class->id,
            'academic_period_id' => $class->academic_period_id,
            'title' => ucfirst($modality).' session '.$date,
            'session_date' => $date,
            'modality' => $modality,
            'status' => $status,
            'source' => LearningSession::SOURCE_ATTENDANCE,
            'dedupe_key' => 'test:'.Str::uuid(),
        ]);
    }

    private function makeVirtualClass(ClassModel $class, User $instructor, array $attributes = []): VirtualClass
    {
        return VirtualClass::create(array_merge([
            'course_id' => $class->course_id,
            'class_id' => $class->id,
            'instructor_id' => $instructor->id,
            'title' => 'Online class',
            'meeting_date' => now()->toDateString(),
            'start_time' => '09:00',
            'end_time' => '10:00',
            'meeting_provider' => VirtualClass::PROVIDER_LIVEKIT,
            'status' => VirtualClass::STATUS_SCHEDULED,
            'created_by' => $instructor->id,
        ], $attributes));
    }
}
