<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamActivityLog;
use App\Models\ExamIntegrityAlert;
use App\Models\ExamIntegrityRule;
use App\Models\ExamInvestigationNote;
use App\Models\ExamMonitoringSession;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Admin console for the deterministic exam integrity monitor.
 *
 * The pages read the event log, the stored alerts and their explanations. A
 * flag is a review signal: nothing here decides that a student cheated, and no
 * grading record is modified.
 */
class ExamIntegrityController extends Controller
{
    public function index(Request $request): View
    {
        $summary = [
            'sessions' => $this->sessionQuery($request)->count(),
            'flagged' => $this->sessionQuery($request)->where('flagged_for_review', true)->count(),
            'open_alerts' => ExamIntegrityAlert::whereIn('status', [
                ExamIntegrityAlert::STATUS_OPEN,
                ExamIntegrityAlert::STATUS_REVIEWING,
            ])->count(),
            'critical' => $this->sessionQuery($request)->where('risk_level', 'critical')->count(),
            'events_today' => ExamActivityLog::whereDate('occurred_at', today())->count(),
            'exams_monitored' => ExamMonitoringSession::distinct('exam_id')->count('exam_id'),
            'unreviewed' => $this->sessionQuery($request)->where('review_status', ExamMonitoringSession::REVIEW_OPEN)->count(),
        ];

        $riskDistribution = $this->sessionQuery($request)
            ->selectRaw('risk_level, COUNT(*) as total')
            ->groupBy('risk_level')
            ->pluck('total', 'risk_level')
            ->toArray();

        $alertsByStatus = ExamIntegrityAlert::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->toArray();

        $topRules = ExamIntegrityAlert::query()
            ->whereNotNull('rule_id')
            ->selectRaw('rule_id, COUNT(*) as total, COALESCE(SUM(risk_points), 0) as points')
            ->groupBy('rule_id')
            ->orderByDesc('total')
            ->limit(8)
            ->get();

        $ruleNames = ExamIntegrityRule::whereIn('id', $topRules->pluck('rule_id'))
            ->pluck('name', 'id');

        $recentSessions = $this->sessionQuery($request)
            ->with(['exam.class.course', 'student', 'attempt'])
            ->orderByDesc('flagged_for_review')
            ->orderByDesc('risk_score')
            ->orderByDesc('last_event_at')
            ->paginate(10)
            ->withQueryString();

        $eventsByDay = ExamActivityLog::query()
            ->where('occurred_at', '>=', now()->subDays(13)->startOfDay())
            ->selectRaw('DATE(occurred_at) as day, COUNT(*) as total, SUM(CASE WHEN is_suspicious = 1 THEN 1 ELSE 0 END) as suspicious')
            ->groupBy('day')
            ->orderBy('day')
            ->get();

        return view('admin.exam-integrity.index', [
            'summary' => $summary,
            'riskDistribution' => $riskDistribution,
            'alertsByStatus' => $alertsByStatus,
            'topRules' => $topRules,
            'ruleNames' => $ruleNames,
            'sessions' => $recentSessions,
            'eventsByDay' => $eventsByDay,
            'riskLevels' => ExamMonitoringSession::RISK_LEVELS,
            'reviewStatuses' => ExamMonitoringSession::REVIEW_STATUSES,
            'exams' => $this->examOptions(),
            'students' => $this->studentOptions(),
            'activeNav' => 'exam_integrity',
        ]);
    }

    public function activity(Request $request): View
    {
        $logs = $this->activityQuery($request)
            ->with(['exam', 'student', 'session'])
            ->latest('occurred_at')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.exam-integrity.activity', [
            'logs' => $logs,
            'eventLabels' => ExamActivityLog::EVENT_LABELS,
            'riskLevels' => ExamMonitoringSession::RISK_LEVELS,
            'reviewStatuses' => ExamMonitoringSession::REVIEW_STATUSES,
            'exams' => $this->examOptions(),
            'students' => $this->studentOptions(),
            'activeNav' => 'exam_integrity',
        ]);
    }

    public function alerts(Request $request): View
    {
        $alerts = ExamIntegrityAlert::query()
            ->with(['exam', 'student', 'rule', 'session'])
            ->when($request->filled('student_id'), fn (Builder $q) => $q->where('student_id', $request->integer('student_id')))
            ->when($request->filled('exam_id'), fn (Builder $q) => $q->where('exam_id', $request->integer('exam_id')))
            ->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('event_type'), fn (Builder $q) => $q->where('event_type', $request->string('event_type')->toString()))
            ->when($request->filled('risk_level'), fn (Builder $q) => $q->whereHas(
                'session',
                fn (Builder $sq) => $sq->where('risk_level', $request->string('risk_level')->toString())
            ))
            ->when($request->filled('from'), fn (Builder $q) => $q->whereDate('created_at', '>=', $request->date('from')->toDateString()))
            ->when($request->filled('to'), fn (Builder $q) => $q->whereDate('created_at', '<=', $request->date('to')->toDateString()))
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.exam-integrity.alerts', [
            'alerts' => $alerts,
            'eventLabels' => ExamActivityLog::EVENT_LABELS,
            'riskLevels' => ExamMonitoringSession::RISK_LEVELS,
            'reviewStatuses' => ExamMonitoringSession::REVIEW_STATUSES,
            'alertStatuses' => ExamIntegrityAlert::STATUSES,
            'exams' => $this->examOptions(),
            'students' => $this->studentOptions(),
            'activeNav' => 'exam_integrity',
        ]);
    }

    public function sessions(Request $request): View
    {
        $sessions = $this->sessionQuery($request)
            ->with(['exam.class.course', 'student', 'attempt'])
            ->withCount(['activityLogs', 'alerts'])
            ->orderByDesc('risk_score')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.exam-integrity.sessions', [
            'sessions' => $sessions,
            'riskLevels' => ExamMonitoringSession::RISK_LEVELS,
            'reviewStatuses' => ExamMonitoringSession::REVIEW_STATUSES,
            'exams' => $this->examOptions(),
            'students' => $this->studentOptions(),
            'activeNav' => 'exam_integrity',
        ]);
    }

    public function showSession(ExamMonitoringSession $session): View
    {
        $session->load([
            'exam.class.course',
            'student',
            'attempt',
            'reviewedBy',
            'activityLogs' => fn ($q) => $q->orderBy('occurred_at')->orderBy('id'),
            'alerts.rule',
            'alerts.reviewedBy',
            'notes.user',
        ]);

        return view('admin.exam-integrity.show', [
            'session' => $session,
            'reviewStatuses' => ExamMonitoringSession::REVIEW_STATUSES,
            'riskLevels' => ExamMonitoringSession::RISK_LEVELS,
            'activeNav' => 'exam_integrity',
        ]);
    }

    /**
     * Record a human review decision. Resolving or dismissing a session
     * settles its open alerts with the same decision; it never changes a
     * grade, an attempt status or the event log.
     */
    public function updateReview(Request $request, ExamMonitoringSession $session): RedirectResponse
    {
        $validated = $request->validate([
            'review_status' => ['required', Rule::in(array_keys(ExamMonitoringSession::REVIEW_STATUSES))],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $before = $session->review_status;
        $settled = in_array($validated['review_status'], [
            ExamMonitoringSession::REVIEW_RESOLVED,
            ExamMonitoringSession::REVIEW_DISMISSED,
        ], true);

        $session->update([
            'review_status' => $validated['review_status'],
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        if ($settled) {
            $session->alerts()
                ->whereIn('status', [ExamIntegrityAlert::STATUS_OPEN, ExamIntegrityAlert::STATUS_REVIEWING])
                ->update([
                    'status' => $validated['review_status'],
                    'reviewed_by' => auth()->id(),
                    'reviewed_at' => now(),
                ]);
        }

        if (! empty($validated['note'])) {
            ExamInvestigationNote::create([
                'exam_monitoring_session_id' => $session->id,
                'user_id' => auth()->id(),
                'note' => $validated['note'],
            ]);
        }

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'exam_integrity_review',
            'resource_type' => ExamMonitoringSession::class,
            'resource_id' => $session->id,
            'old_values' => ['review_status' => $before],
            'new_values' => ['review_status' => $validated['review_status']],
        ]);

        return back()->with('success', 'Review status saved. This decision does not change any grade.');
    }

    public function rules(): View
    {
        return view('admin.exam-integrity.rules', [
            'rules' => ExamIntegrityRule::ordered()->get(),
            'history' => AuditLog::where('resource_type', ExamIntegrityRule::class)
                ->with('user')
                ->latest('id')
                ->limit(25)
                ->get(),
            'eventTypes' => ExamIntegrityRule::EVENT_TYPES,
            'comparisons' => ExamIntegrityRule::COMPARISONS,
            'actions' => ExamIntegrityRule::ACTIONS,
            'activeNav' => 'exam_integrity',
        ]);
    }

    public function updateRule(Request $request, ExamIntegrityRule $rule): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'comparison' => ['required', Rule::in(array_keys(ExamIntegrityRule::COMPARISONS))],
            'threshold' => ['required', 'integer', 'min:0', 'max:100000'],
            'window_minutes' => ['nullable', 'integer', 'min:1', 'max:10080'],
            'risk_points' => ['required', 'integer', 'min:0', 'max:100'],
            'action' => ['required', Rule::in(array_keys(ExamIntegrityRule::ACTIONS))],
            'priority' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        $validated['enabled'] = $request->boolean('enabled');
        $before = $rule->only(array_keys($validated));

        $rule->update($validated);
        $rule->update(['updated_by' => auth()->id()]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'exam_integrity_rule_updated',
            'resource_type' => ExamIntegrityRule::class,
            'resource_id' => $rule->id,
            'old_values' => $before,
            'new_values' => $rule->fresh()->only(array_keys($validated)),
        ]);

        return back()->with('success', 'Rule updated. New events are evaluated with the new threshold.');
    }

    public function toggleRule(ExamIntegrityRule $rule): RedirectResponse
    {
        $rule->update([
            'enabled' => ! $rule->enabled,
            'updated_by' => auth()->id(),
        ]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => $rule->enabled ? 'exam_integrity_rule_enabled' : 'exam_integrity_rule_disabled',
            'resource_type' => ExamIntegrityRule::class,
            'resource_id' => $rule->id,
            'old_values' => ['enabled' => ! $rule->enabled],
            'new_values' => ['enabled' => $rule->enabled],
        ]);

        return back()->with('success', $rule->enabled ? 'Rule enabled.' : 'Rule disabled.');
    }

    public function investigations(Request $request): View
    {
        $notes = ExamInvestigationNote::query()
            ->with(['session.exam', 'session.student', 'user', 'alert.rule'])
            ->when($request->filled('student_id'), fn (Builder $q) => $q->whereHas(
                'session',
                fn (Builder $sq) => $sq->where('student_id', $request->integer('student_id'))
            ))
            ->when($request->filled('exam_id'), fn (Builder $q) => $q->whereHas(
                'session',
                fn (Builder $sq) => $sq->where('exam_id', $request->integer('exam_id'))
            ))
            ->when($request->filled('from'), fn (Builder $q) => $q->whereDate('created_at', '>=', $request->date('from')->toDateString()))
            ->when($request->filled('to'), fn (Builder $q) => $q->whereDate('created_at', '<=', $request->date('to')->toDateString()))
            ->when($request->filled('search'), fn (Builder $q) => $q->where('note', 'like', '%'.trim($request->string('search')->toString()).'%'))
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.exam-integrity.investigations', [
            'notes' => $notes,
            'exams' => $this->examOptions(),
            'students' => $this->studentOptions(),
            'activeNav' => 'exam_integrity',
        ]);
    }

    private function sessionQuery(Request $request): Builder
    {
        return ExamMonitoringSession::query()
            ->when($request->filled('student_id'), fn (Builder $q) => $q->where('student_id', $request->integer('student_id')))
            ->when($request->filled('exam_id'), fn (Builder $q) => $q->where('exam_id', $request->integer('exam_id')))
            ->when($request->filled('risk_level'), fn (Builder $q) => $q->where('risk_level', $request->string('risk_level')->toString()))
            ->when($request->filled('review_status'), fn (Builder $q) => $q->where('review_status', $request->string('review_status')->toString()))
            ->when($request->filled('from'), fn (Builder $q) => $q->whereDate('created_at', '>=', $request->date('from')->toDateString()))
            ->when($request->filled('to'), fn (Builder $q) => $q->whereDate('created_at', '<=', $request->date('to')->toDateString()));
    }

    private function activityQuery(Request $request): Builder
    {
        return ExamActivityLog::query()
            ->when($request->filled('student_id'), fn (Builder $q) => $q->where('student_id', $request->integer('student_id')))
            ->when($request->filled('exam_id'), fn (Builder $q) => $q->where('exam_id', $request->integer('exam_id')))
            ->when($request->filled('event_type'), fn (Builder $q) => $q->where('event_type', $request->string('event_type')->toString()))
            ->when($request->filled('risk_level'), fn (Builder $q) => $q->whereHas(
                'session',
                fn (Builder $sq) => $sq->where('risk_level', $request->string('risk_level')->toString())
            ))
            ->when($request->filled('review_status'), fn (Builder $q) => $q->whereHas(
                'session',
                fn (Builder $sq) => $sq->where('review_status', $request->string('review_status')->toString())
            ))
            ->when($request->filled('from'), fn (Builder $q) => $q->whereDate('occurred_at', '>=', $request->date('from')->toDateString()))
            ->when($request->filled('to'), fn (Builder $q) => $q->whereDate('occurred_at', '<=', $request->date('to')->toDateString()));
    }

    private function examOptions()
    {
        return Exam::orderBy('title')->get(['id', 'title']);
    }

    private function studentOptions()
    {
        return User::whereHas('role', fn (Builder $q) => $q->where('slug', Role::STUDENT))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'email']);
    }
}
