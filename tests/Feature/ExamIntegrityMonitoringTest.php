<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ClassModel;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamActivityLog;
use App\Models\ExamAttempt;
use App\Models\ExamIntegrityAlert;
use App\Models\ExamIntegrityRule;
use App\Models\ExamInvestigationNote;
use App\Models\ExamMonitoringSession;
use App\Models\Role;
use App\Models\User;
use App\Services\AiMonitoringService;
use App\Services\ExamIntegrityService;
use App\Services\ExamService;
use Database\Seeders\ExamIntegrityRuleSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Deterministic exam integrity monitoring: events in, explained alerts out.
 * A flag is a review signal; no test here asserts that cheating occurred.
 */
class ExamIntegrityMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $instructor;

    private User $otherInstructor;

    private User $admin;

    private Course $course;

    private ClassModel $class;

    private Exam $exam;

    private ExamIntegrityService $integrity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, PermissionSeeder::class, ExamIntegrityRuleSeeder::class]);

        $this->integrity = app(ExamIntegrityService::class);

        $this->admin = User::factory()->admin()->create(['status' => 'active']);
        $this->instructor = User::factory()->instructor()->create(['status' => 'active']);
        $this->otherInstructor = User::factory()->instructor()->create(['status' => 'active']);
        $this->student = User::factory()->student()->create(['status' => 'active']);

        $this->course = Course::factory()->create(['status' => 'published']);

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

        $this->exam = Exam::create([
            'class_id' => $this->class->id,
            'course_id' => $this->course->id,
            'title' => 'Prelim Exam',
            'slug' => 'prelim-integrity-'.uniqid(),
            'exam_type' => Exam::TYPE_PRELIM,
            'duration_minutes' => 60,
            'total_points' => 100,
            'attempt_limit' => 5,
            'detect_tab_switch' => true,
            'detect_copy_paste' => true,
            'status' => Exam::STATUS_PUBLISHED,
            'created_by' => $this->instructor->id,
        ]);
    }

    private function beginAttempt(?Exam $exam = null): ExamAttempt
    {
        $exam ??= $this->exam;

        $this->actingAs($this->student);

        return app(ExamService::class)->startAttempt($exam);
    }

    private function proctor(string $event)
    {
        return $this->actingAs($this->student)->postJson(
            route('student.courses.exams.attempt.proctor', [$this->course, $this->exam]),
            ['event' => $event]
        );
    }

    public function test_starting_an_attempt_creates_a_session_and_a_server_timestamped_event(): void
    {
        $attempt = $this->beginAttempt();

        $session = ExamMonitoringSession::where('exam_attempt_id', $attempt->id)->first();

        $this->assertNotNull($session);
        $this->assertSame($this->exam->id, $session->exam_id);
        $this->assertSame($this->student->id, $session->student_id);
        $this->assertSame(ExamMonitoringSession::REVIEW_OPEN, $session->review_status);

        $event = ExamActivityLog::where('exam_monitoring_session_id', $session->id)
            ->where('event_type', 'attempt_started')
            ->first();

        $this->assertNotNull($event);
        $this->assertSame(1, (int) $event->metadata['attempt_number']);
        $this->assertNotNull($event->occurred_at);
        $this->assertTrue($event->occurred_at->between(now()->subMinute(), now()->addMinute()));
    }

    public function test_repeated_tab_switching_flags_the_session_with_an_explanation(): void
    {
        $this->beginAttempt();

        foreach (range(1, 3) as $ignored) {
            $this->proctor('tab_switch')->assertNoContent();
        }

        $session = ExamMonitoringSession::firstOrFail();
        $alert = ExamIntegrityAlert::where('exam_monitoring_session_id', $session->id)->firstOrFail();

        $this->assertTrue($session->flagged_for_review);
        $this->assertSame(30, $session->risk_score);
        $this->assertSame('medium', $session->risk_level);
        $this->assertSame('repeated-tab-switching', $alert->rule->code);
        $this->assertStringContainsString('not proof of cheating', $alert->explanation);
        $this->assertStringContainsString('tab switch events', $alert->explanation);

        // A flag mirrors onto the existing attempt column for the instructor page.
        $this->assertTrue((bool) $session->attempt->fresh()->flagged_for_review);
    }

    public function test_clipboard_events_are_recorded_without_their_contents(): void
    {
        $attempt = $this->beginAttempt();

        $this->proctor('copy_paste')->assertNoContent();

        $log = ExamActivityLog::where('exam_monitoring_session_id', $attempt->monitoringSession->id)
            ->where('event_type', 'copy_paste')
            ->firstOrFail();

        $this->assertTrue($log->is_suspicious);
        $this->assertArrayNotHasKey('clipboard_text', $log->metadata ?? []);

        // Even a caller that tries to smuggle content through is filtered by the
        // metadata allowlist.
        $this->integrity->recordActivity($attempt, 'copy_paste', [
            'clipboard_text' => 'the secret answer',
            'source' => 'attempt_page',
        ]);

        $again = ExamActivityLog::where('exam_monitoring_session_id', $attempt->monitoringSession->id)
            ->where('event_type', 'copy_paste')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(['source' => 'attempt_page'], $again->metadata);
    }

    public function test_clipboard_events_are_ignored_when_the_detector_is_off(): void
    {
        $this->exam->update(['detect_copy_paste' => false]);

        $this->beginAttempt();

        $this->proctor('copy_paste')->assertNoContent();

        $this->assertSame(0, ExamActivityLog::where('event_type', 'copy_paste')->count());
    }

    public function test_unknown_monitoring_events_are_rejected(): void
    {
        $this->beginAttempt();

        $this->proctor('clipboard_contents')->assertStatus(422);
        $this->assertSame(0, ExamActivityLog::where('event_type', 'clipboard_contents')->count());
    }

    public function test_multiple_attempts_flag_the_session_for_review(): void
    {
        $this->beginAttempt();
        $second = $this->beginAttempt();

        $session = ExamMonitoringSession::where('exam_attempt_id', $second->id)->firstOrFail();
        $alert = ExamIntegrityAlert::where('exam_monitoring_session_id', $session->id)->firstOrFail();

        $this->assertSame('multiple-exam-attempts', $alert->rule->code);
        $this->assertSame(25, $session->risk_score);
        $this->assertTrue($session->flagged_for_review);
    }

    public function test_repeated_evaluation_does_not_duplicate_alerts_or_inflate_the_score(): void
    {
        $this->beginAttempt();

        foreach (range(1, 3) as $ignored) {
            $this->proctor('tab_switch')->assertNoContent();
        }

        $session = ExamMonitoringSession::firstOrFail();

        $this->integrity->evaluateSession($session);
        $this->integrity->evaluateSession($session->fresh());

        $this->assertSame(1, ExamIntegrityAlert::where('exam_monitoring_session_id', $session->id)->count());
        $this->assertSame(30, $session->fresh()->risk_score);
    }

    public function test_a_suspicious_event_burst_increases_the_risk_score(): void
    {
        $attempt = $this->beginAttempt();

        // Three suspicious events inside the 30-minute window: clipboard events
        // are suspicious by definition.
        foreach (range(1, 3) as $ignored) {
            $this->proctor('copy_paste')->assertNoContent();
        }

        $session = ExamMonitoringSession::firstOrFail();

        $this->assertTrue(
            ExamIntegrityAlert::where('exam_monitoring_session_id', $session->id)
                ->whereHas('rule', fn ($q) => $q->where('code', 'suspicious-event-burst'))
                ->exists()
        );

        // Clipboard rule (15) + burst rule (20) = 35. Neither rule uses the
        // flag_review action, so no session flag is raised by them alone.
        $this->assertSame(35, $session->risk_score);
        $this->assertFalse($session->flagged_for_review);
    }

    public function test_risk_bands_are_configurable(): void
    {
        $this->assertSame('low', $this->integrity->riskLevel(0));
        $this->assertSame('medium', $this->integrity->riskLevel(25));
        $this->assertSame('high', $this->integrity->riskLevel(50));
        $this->assertSame('critical', $this->integrity->riskLevel(75));
    }

    public function test_session_relationships_are_intact(): void
    {
        $attempt = $this->beginAttempt();
        $this->proctor('copy_paste')->assertNoContent();

        $session = ExamMonitoringSession::with(['activityLogs', 'alerts.rule', 'attempt', 'exam', 'student'])->firstOrFail();

        $this->assertCount(2, $session->activityLogs); // started + clipboard
        $this->assertCount(1, $session->alerts);
        $this->assertSame($this->student->id, $session->student->id);
        $this->assertSame($attempt->id, $session->attempt->id);
        $this->assertNotNull($session->alerts->first()->rule);
    }

    public function test_students_cannot_reach_the_integrity_consoles(): void
    {
        $this->beginAttempt();
        $session = ExamMonitoringSession::firstOrFail();

        $this->actingAs($this->student)->get(route('admin.exam-integrity.index'))->assertForbidden();
        $this->actingAs($this->student)->get(route('instructor.exam-integrity.index'))->assertForbidden();
        $this->actingAs($this->student)->get(route('instructor.exam-integrity.show', $session))->assertForbidden();
    }

    public function test_instructors_only_see_sessions_for_their_own_exams(): void
    {
        $this->beginAttempt();
        $session = ExamMonitoringSession::firstOrFail();

        $this->actingAs($this->instructor)
            ->get(route('instructor.exam-integrity.index'))
            ->assertOk()
            ->assertSee($this->student->name);

        $this->actingAs($this->instructor)
            ->get(route('instructor.exam-integrity.show', $session))
            ->assertOk()
            ->assertSee('Event timeline');

        $this->actingAs($this->otherInstructor)
            ->get(route('instructor.exam-integrity.show', $session))
            ->assertForbidden();
    }

    public function test_instructors_can_add_notes_and_mark_a_case_reviewed(): void
    {
        $this->beginAttempt();
        $session = ExamMonitoringSession::firstOrFail();

        $this->actingAs($this->instructor)
            ->post(route('instructor.exam-integrity.notes.store', $session), [
                'note' => 'Checked the student\'s connection logs; no follow-up needed.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('exam_investigation_notes', [
            'exam_monitoring_session_id' => $session->id,
            'user_id' => $this->instructor->id,
        ]);

        $this->actingAs($this->instructor)
            ->post(route('instructor.exam-integrity.review', $session), [
                'review_status' => ExamMonitoringSession::REVIEW_RESOLVED,
                'note' => 'Cleared after review.',
            ])
            ->assertRedirect();

        $session->refresh();
        $this->assertSame(ExamMonitoringSession::REVIEW_RESOLVED, $session->review_status);
        $this->assertSame($this->instructor->id, $session->reviewed_by);
        $this->assertNotNull($session->reviewed_at);
        $this->assertSame(2, ExamInvestigationNote::where('exam_monitoring_session_id', $session->id)->count());
        $this->assertTrue(AuditLog::where('action', 'exam_integrity_review')->exists());
    }

    public function test_admins_can_open_every_integrity_page(): void
    {
        $this->beginAttempt();
        $session = ExamMonitoringSession::firstOrFail();

        foreach ([
            route('admin.exam-integrity.index'),
            route('admin.exam-integrity.activity'),
            route('admin.exam-integrity.alerts'),
            route('admin.exam-integrity.sessions'),
            route('admin.exam-integrity.rules'),
            route('admin.exam-integrity.investigations'),
        ] as $url) {
            $response = $this->actingAs($this->admin)->get($url);
            $this->assertSame(200, $response->status(), 'Failed to render: '.$url);
        }

        $this->actingAs($this->admin)
            ->get(route('admin.exam-integrity.sessions.show', $session))
            ->assertOk()
            ->assertSee('Event timeline')
            ->assertSee('a flag is not proof of cheating');
    }

    public function test_admin_review_settles_open_alerts_and_is_audited(): void
    {
        $this->beginAttempt();

        foreach (range(1, 3) as $ignored) {
            $this->proctor('tab_switch')->assertNoContent();
        }

        $session = ExamMonitoringSession::firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('admin.exam-integrity.sessions.review', $session), [
                'review_status' => ExamMonitoringSession::REVIEW_DISMISSED,
                'note' => 'Device restarted mid-exam; no integrity concern.',
            ])
            ->assertRedirect();

        $this->assertSame(ExamMonitoringSession::REVIEW_DISMISSED, $session->fresh()->review_status);
        $this->assertSame(
            ExamIntegrityAlert::STATUS_DISMISSED,
            ExamIntegrityAlert::where('exam_monitoring_session_id', $session->id)->firstOrFail()->status
        );
        $this->assertTrue(AuditLog::where('action', 'exam_integrity_review')->exists());
    }

    public function test_admins_can_change_rule_thresholds_with_an_audit_trail(): void
    {
        $rule = ExamIntegrityRule::where('code', 'repeated-tab-switching')->firstOrFail();

        $this->actingAs($this->admin)
            ->put(route('admin.exam-integrity.rules.update', $rule), [
                'name' => 'Repeated tab switching',
                'description' => $rule->description,
                'comparison' => 'gte',
                'threshold' => 5,
                'window_minutes' => 10,
                'risk_points' => 40,
                'action' => 'flag_review',
                'priority' => 110,
                'enabled' => 1,
            ])
            ->assertRedirect();

        $rule->refresh();
        $this->assertSame(5, $rule->threshold);
        $this->assertSame(10, $rule->window_minutes);
        $this->assertSame(40, $rule->risk_points);
        $this->assertTrue($rule->enabled);

        $audit = AuditLog::where('resource_type', ExamIntegrityRule::class)
            ->where('action', 'exam_integrity_rule_updated')
            ->firstOrFail();

        $this->assertSame(3, $audit->old_values['threshold']);
        $this->assertSame(5, $audit->new_values['threshold']);

        $this->actingAs($this->admin)
            ->post(route('admin.exam-integrity.rules.toggle', $rule))
            ->assertRedirect();

        $this->assertFalse($rule->fresh()->enabled);
        $this->assertTrue(AuditLog::where('action', 'exam_integrity_rule_disabled')->exists());
    }

    public function test_students_are_told_monitoring_is_enabled_before_the_exam(): void
    {
        $this->actingAs($this->student)
            ->get(route('student.courses.exams.confirm', [$this->course, $this->exam]))
            ->assertOk()
            ->assertSee('Exam activity monitoring is enabled for this exam')
            ->assertSee('never the copied text')
            ->assertSee('not proof of cheating');
    }

    public function test_retention_command_prunes_old_events_but_keeps_recent_ones(): void
    {
        $attempt = $this->beginAttempt();
        $session = ExamMonitoringSession::firstOrFail();

        $old = ExamActivityLog::create([
            'exam_monitoring_session_id' => $session->id,
            'exam_id' => $this->exam->id,
            'student_id' => $this->student->id,
            'event_type' => 'tab_switch',
            'occurred_at' => now()->subDays(90),
            'is_suspicious' => false,
        ]);

        $recent = ExamActivityLog::create([
            'exam_monitoring_session_id' => $session->id,
            'exam_id' => $this->exam->id,
            'student_id' => $this->student->id,
            'event_type' => 'tab_switch',
            'occurred_at' => now()->subDay(),
            'is_suspicious' => false,
        ]);

        $aiLog = app(AiMonitoringService::class)->log($this->student, 'ai_tutor', 'chat');
        DB::table('ai_usage_logs')->where('id', $aiLog->id)->update(['created_at' => now()->subDays(90)]);

        $this->artisan('monitoring:prune', ['--event-days' => 30, '--ai-days' => 30])
            ->assertExitCode(0);

        $this->assertDatabaseMissing('exam_activity_logs', ['id' => $old->id]);
        $this->assertDatabaseHas('exam_activity_logs', ['id' => $recent->id]);
        $this->assertDatabaseMissing('ai_usage_logs', ['id' => $aiLog->id]);

        // Sessions and their review history survive log retention.
        $this->assertDatabaseHas('exam_monitoring_sessions', ['id' => $session->id]);
        $this->assertNotNull($attempt->fresh());
    }
}
