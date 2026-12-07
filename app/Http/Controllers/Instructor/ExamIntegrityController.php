<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamActivityLog;
use App\Models\ExamIntegrityAlert;
use App\Models\ExamInvestigationNote;
use App\Models\ExamMonitoringSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Faculty view of exam integrity monitoring, limited to the classes they
 * teach. Instructors can read the timeline, add investigation notes and mark a
 * case reviewed. A flag is a review signal, never a finding of cheating, and
 * nothing here changes a score or an official record.
 */
class ExamIntegrityController extends Controller
{
    public function index(Request $request): View
    {
        $query = $this->scopedSessions()
            ->with(['exam.class.course', 'student', 'attempt'])
            ->withCount(['activityLogs', 'alerts'])
            ->when($request->filled('exam_id'), fn (Builder $q) => $q->where('exam_id', $request->integer('exam_id')))
            ->when($request->filled('student_id'), fn (Builder $q) => $q->where('student_id', $request->integer('student_id')))
            ->when($request->filled('risk_level'), fn (Builder $q) => $q->where('risk_level', $request->string('risk_level')->toString()))
            ->when($request->filled('review_status'), fn (Builder $q) => $q->where('review_status', $request->string('review_status')->toString()))
            ->when($request->filled('from'), fn (Builder $q) => $q->whereDate('created_at', '>=', $request->date('from')->toDateString()))
            ->when($request->filled('to'), fn (Builder $q) => $q->whereDate('created_at', '<=', $request->date('to')->toDateString()));

        $stats = [
            'sessions' => (clone $query)->count(),
            'flagged' => (clone $query)->where('flagged_for_review', true)->count(),
            'high_risk' => (clone $query)->whereIn('risk_level', ['high', 'critical'])->count(),
            'open' => (clone $query)->where('review_status', ExamMonitoringSession::REVIEW_OPEN)->count(),
        ];

        return view('instructor.exam-integrity.index', [
            'sessions' => $query->orderByDesc('flagged_for_review')
                ->orderByDesc('risk_score')
                ->latest('id')
                ->paginate(10)
                ->withQueryString(),
            'stats' => $stats,
            'exams' => $this->scopedExams(),
            'students' => $this->scopedStudents(),
            'riskLevels' => ExamMonitoringSession::RISK_LEVELS,
            'reviewStatuses' => ExamMonitoringSession::REVIEW_STATUSES,
            'activeNav' => 'exam_integrity',
        ]);
    }

    public function show(ExamMonitoringSession $session): View
    {
        $this->authorizeSession($session);

        $session->load([
            'exam.class.course',
            'student',
            'attempt',
            'reviewedBy',
            'activityLogs' => fn ($q) => $q->orderBy('occurred_at')->orderBy('id'),
            'alerts.rule',
            'notes.user',
        ]);

        return view('instructor.exam-integrity.show', [
            'session' => $session,
            'reviewStatuses' => ExamMonitoringSession::REVIEW_STATUSES,
            'riskLevels' => ExamMonitoringSession::RISK_LEVELS,
            'activeNav' => 'exam_integrity',
        ]);
    }

    public function updateReview(Request $request, ExamMonitoringSession $session): RedirectResponse
    {
        $this->authorizeSession($session);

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
            $this->addNote($session, $validated['note']);
        }

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'exam_integrity_review',
            'resource_type' => ExamMonitoringSession::class,
            'resource_id' => $session->id,
            'old_values' => ['review_status' => $before],
            'new_values' => ['review_status' => $validated['review_status']],
        ]);

        return back()->with('success', 'Review saved. This is a human decision and does not change the student\'s grade.');
    }

    public function storeNote(Request $request, ExamMonitoringSession $session): RedirectResponse
    {
        $this->authorizeSession($session);

        $validated = $request->validate([
            'note' => ['required', 'string', 'max:2000'],
        ]);

        $this->addNote($session, $validated['note']);

        return back()->with('success', 'Investigation note added.');
    }

    private function addNote(ExamMonitoringSession $session, string $note): void
    {
        ExamInvestigationNote::create([
            'exam_monitoring_session_id' => $session->id,
            'user_id' => auth()->id(),
            'note' => $note,
        ]);
    }

    private function scopedSessions(): Builder
    {
        return ExamMonitoringSession::query()->whereHas('exam.class', function (Builder $q) {
            $q->where('instructor_id', auth()->id());
        });
    }

    private function scopedExams()
    {
        return Exam::whereHas('class', fn (Builder $q) => $q->where('instructor_id', auth()->id()))
            ->orderBy('title')
            ->get(['id', 'title']);
    }

    private function scopedStudents()
    {
        $ids = $this->scopedSessions()->distinct()->pluck('student_id');

        return User::whereIn('id', $ids)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'email']);
    }

    /**
     * An instructor may only open sessions for exams in classes they teach.
     */
    private function authorizeSession(ExamMonitoringSession $session): void
    {
        $session->loadMissing('exam.class');

        if ((int) $session->exam?->class?->instructor_id !== (int) auth()->id()) {
            abort(403);
        }
    }
}
