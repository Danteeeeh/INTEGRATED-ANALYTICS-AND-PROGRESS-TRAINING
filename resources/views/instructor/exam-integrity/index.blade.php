@extends('layouts.instructor')

@section('title', 'Exam Integrity')
@php $activeNav = 'exam_integrity'; @endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-shield-halved"></i> Exam Integrity</h2>
    </div>
@endsection

@section('content')
<div class="user-page">
    <x-user-page-header
        title="Exam Integrity"
        subtitle="Monitoring reports for your own examinations. Every alert carries the rule and the measured value behind it."
        icon="fa-shield-halved"
        kicker="My classes"
    />

    <div class="integrity-notice" style="display:flex;align-items:flex-start;gap:10px;padding:12px 15px;border:1px solid rgba(251,191,36,.3);border-radius:11px;background:rgba(251,191,36,.07);font-size:.74rem;line-height:1.55;margin-bottom:16px;">
        <i class="fa-solid fa-circle-info" style="color:#fbbf24;margin-top:2px;"></i>
        <div>
            <strong>A flag is not proof of cheating.</strong>
            Tab switches, focus changes and clipboard events are review signals only. Review the event timeline and your own class context before drawing any conclusion. Clipboard contents are never recorded, and reviewing a case never changes a student's grade.
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ session('success') }}</div>
    @endif

    <div class="user-stat-grid">
        <x-user-stat-card label="Sessions" :value="$stats['sessions']" icon="fa-display" trend="Your exams" />
        <x-user-stat-card label="Flagged" :value="$stats['flagged']" icon="fa-flag" trend="Rule matched" />
        <x-user-stat-card label="High / critical" :value="$stats['high_risk']" icon="fa-fire" trend="Risk ≥ 50" />
        <x-user-stat-card label="Open reviews" :value="$stats['open']" icon="fa-user-clock" trend="Awaiting you" />
    </div>

    <div class="user-panel">
        <div class="user-panel-head"><h3><i class="fa-solid fa-filter"></i> Filters</h3></div>
        <div class="user-panel-body">
            <form method="GET" action="{{ route('instructor.exam-integrity.index') }}" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
                <div>
                    <label for="exam_id" style="display:block;font-size:.68rem;color:var(--dash-muted);margin-bottom:5px;">Exam</label>
                    <select id="exam_id" name="exam_id" style="padding:7px 10px;border-radius:8px;border:1px solid var(--dash-line);background:var(--dash-input,#0f172a);color:inherit;font-size:.78rem;">
                        <option value="">All my exams</option>
                        @foreach($exams as $exam)
                            <option value="{{ $exam->id }}" @selected((string) request('exam_id') === (string) $exam->id)>{{ $exam->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="student_id" style="display:block;font-size:.68rem;color:var(--dash-muted);margin-bottom:5px;">Student</label>
                    <select id="student_id" name="student_id" style="padding:7px 10px;border-radius:8px;border:1px solid var(--dash-line);background:var(--dash-input,#0f172a);color:inherit;font-size:.78rem;">
                        <option value="">All students</option>
                        @foreach($students as $student)
                            <option value="{{ $student->id }}" @selected((string) request('student_id') === (string) $student->id)>{{ $student->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="risk_level" style="display:block;font-size:.68rem;color:var(--dash-muted);margin-bottom:5px;">Risk level</label>
                    <select id="risk_level" name="risk_level" style="padding:7px 10px;border-radius:8px;border:1px solid var(--dash-line);background:var(--dash-input,#0f172a);color:inherit;font-size:.78rem;">
                        <option value="">All levels</option>
                        @foreach($riskLevels as $key => $label)
                            <option value="{{ $key }}" @selected(request('risk_level') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="review_status" style="display:block;font-size:.68rem;color:var(--dash-muted);margin-bottom:5px;">Review status</label>
                    <select id="review_status" name="review_status" style="padding:7px 10px;border-radius:8px;border:1px solid var(--dash-line);background:var(--dash-input,#0f172a);color:inherit;font-size:.78rem;">
                        <option value="">All statuses</option>
                        @foreach($reviewStatuses as $key => $label)
                            <option value="{{ $key }}" @selected(request('review_status') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="from" style="display:block;font-size:.68rem;color:var(--dash-muted);margin-bottom:5px;">From</label>
                    <input id="from" type="date" name="from" value="{{ request('from') }}" style="padding:7px 10px;border-radius:8px;border:1px solid var(--dash-line);background:var(--dash-input,#0f172a);color:inherit;font-size:.78rem;">
                </div>
                <div>
                    <label for="to" style="display:block;font-size:.68rem;color:var(--dash-muted);margin-bottom:5px;">To</label>
                    <input id="to" type="date" name="to" value="{{ request('to') }}" style="padding:7px 10px;border-radius:8px;border:1px solid var(--dash-line);background:var(--dash-input,#0f172a);color:inherit;font-size:.78rem;">
                </div>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-filter"></i> Apply</button>
                <a href="{{ route('instructor.exam-integrity.index') }}" class="btn btn-secondary btn-sm">Reset</a>
            </form>
        </div>
    </div>

    <div class="user-panel">
        <div class="user-panel-head"><h3><i class="fa-solid fa-list"></i> Sessions ({{ $sessions->total() }})</h3></div>
        <div class="user-panel-body">
            @if($sessions->isEmpty())
                <x-user-empty-state icon="fa-shield-halved" title="No monitored sessions" description="Sessions appear for your exams once a student starts one." />
            @else
                <div class="user-table-wrap">
                    <table class="user-table">
                        <thead>
                            <tr><th>Student</th><th>Exam</th><th>Risk</th><th>Events</th><th>Alerts</th><th>Flagged</th><th>Review</th><th></th></tr>
                        </thead>
                        <tbody>
                            @foreach($sessions as $session)
                                <tr>
                                    <td>
                                        <div class="user-cell-primary">{{ $session->student?->name ?? '—' }}</div>
                                        <div class="user-email">{{ $session->student?->email }}</div>
                                    </td>
                                    <td>
                                        <div>{{ $session->exam?->title ?? '—' }}</div>
                                        <div class="user-email">{{ $session->exam?->class?->code }}</div>
                                    </td>
                                    <td>
                                        <span style="font-weight:700;">{{ $session->riskLevelLabel() }}</span>
                                        <span class="user-email">{{ $session->risk_score }} pts</span>
                                    </td>
                                    <td>{{ $session->event_count }}</td>
                                    <td>{{ $session->alerts_count }}</td>
                                    <td>{{ $session->flagged_for_review ? 'Yes' : 'No' }}</td>
                                    <td>{{ $session->reviewStatusLabel() }}</td>
                                    <td><a href="{{ route('instructor.exam-integrity.show', $session) }}" class="btn btn-secondary btn-sm"><i class="fa-solid fa-eye"></i> Review</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div style="padding:10px 0;">{{ $sessions->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
