@extends('layouts.admin')

@section('title', 'Exam Integrity')
@php $activeNav = 'exam_integrity'; @endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-shield-halved"></i> Exam Integrity Monitoring</h2>
    </div>
@endsection

@section('content')
<div class="user-page">
    <x-user-page-header
        title="Exam Integrity"
        subtitle="Event-based monitoring for exam sessions. Deterministic rules, stored explanations, human review."
        icon="fa-shield-halved"
        kicker="Academic integrity"
    />

    @include('admin.exam-integrity._nav')

    @if(session('success'))
        <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ session('success') }}</div>
    @endif

    <div class="user-stat-grid">
        <x-user-stat-card label="Sessions monitored" :value="$summary['sessions']" icon="fa-display" trend="Matching filters" />
        <x-user-stat-card label="Flagged for review" :value="$summary['flagged']" icon="fa-flag" trend="Rule matched" />
        <x-user-stat-card label="Open alerts" :value="$summary['open_alerts']" icon="fa-triangle-exclamation" trend="Awaiting a person" />
        <x-user-stat-card label="Critical risk" :value="$summary['critical']" icon="fa-fire" trend="Risk score ≥ 75" />
        <x-user-stat-card label="Events today" :value="$summary['events_today']" icon="fa-bolt" trend="Server timestamped" />
        <x-user-stat-card label="Exams monitored" :value="$summary['exams_monitored']" icon="fa-file-signature" trend="All time" />
    </div>

    <div class="user-panel">
        <div class="user-panel-head"><h3><i class="fa-solid fa-filter"></i> Filters</h3></div>
        <form method="GET" action="{{ route('admin.exam-integrity.index') }}" class="integrity-filters">
            <div>
                <label for="student_id">Student</label>
                <select id="student_id" name="student_id">
                    <option value="">All students</option>
                    @foreach($students as $student)
                        <option value="{{ $student->id }}" @selected((string) request('student_id') === (string) $student->id)>{{ $student->name }} ({{ $student->email }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="exam_id">Exam</label>
                <select id="exam_id" name="exam_id">
                    <option value="">All exams</option>
                    @foreach($exams as $exam)
                        <option value="{{ $exam->id }}" @selected((string) request('exam_id') === (string) $exam->id)>{{ $exam->title }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="risk_level">Risk level</label>
                <select id="risk_level" name="risk_level">
                    <option value="">All levels</option>
                    @foreach($riskLevels as $key => $label)
                        <option value="{{ $key }}" @selected(request('risk_level') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="review_status">Review status</label>
                <select id="review_status" name="review_status">
                    <option value="">All statuses</option>
                    @foreach($reviewStatuses as $key => $label)
                        <option value="{{ $key }}" @selected(request('review_status') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="from">From</label>
                <input id="from" type="date" name="from" value="{{ request('from') }}">
            </div>
            <div>
                <label for="to">To</label>
                <input id="to" type="date" name="to" value="{{ request('to') }}">
            </div>
            <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-filter"></i> Apply</button>
            <a href="{{ route('admin.exam-integrity.index') }}" class="btn btn-secondary btn-sm">Reset</a>
        </form>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px;">
        <div class="user-panel">
            <div class="user-panel-head"><h3><i class="fa-solid fa-chart-simple"></i> Risk level analytics</h3></div>
            <div class="user-panel-body">
                @foreach($riskLevels as $key => $label)
                    @php($count = (int) ($riskDistribution[$key] ?? 0))
                    <div style="display:grid;grid-template-columns:90px 1fr 40px;gap:10px;align-items:center;margin-bottom:9px;font-size:.75rem;">
                        <span class="integrity-chip {{ $key }}">{{ $label }}</span>
                        <div style="height:7px;border-radius:999px;background:rgba(148,163,184,.16);overflow:hidden;">
                            <span style="display:block;height:100%;width:{{ $summary['sessions'] > 0 ? max(2, round($count / $summary['sessions'] * 100)) : 0 }}%;background:linear-gradient(90deg,#4d8ff0,#62c9f5);"></span>
                        </div>
                        <strong style="text-align:right;">{{ $count }}</strong>
                    </div>
                @endforeach

                <h4 style="margin:16px 0 8px;font-size:.7rem;text-transform:uppercase;letter-spacing:.06em;color:var(--dash-muted);">Alerts by status</h4>
                @forelse($alertsByStatus as $status => $count)
                    <div style="display:flex;justify-content:space-between;font-size:.75rem;padding:4px 0;">
                        <span>{{ \App\Models\ExamIntegrityAlert::STATUSES[$status] ?? ucfirst($status) }}</span>
                        <strong>{{ $count }}</strong>
                    </div>
                @empty
                    <p style="color:var(--dash-muted);font-size:.75rem;">No alerts yet.</p>
                @endforelse
            </div>
        </div>

        <div class="user-panel">
            <div class="user-panel-head"><h3><i class="fa-solid fa-sliders"></i> Most matched rules</h3></div>
            <div class="user-panel-body">
                @forelse($topRules as $row)
                    <div style="display:flex;justify-content:space-between;gap:10px;font-size:.75rem;padding:6px 0;border-bottom:1px solid var(--dash-line,rgba(153,174,214,.12));">
                        <span>{{ $ruleNames[$row->rule_id] ?? 'Deleted rule' }}</span>
                        <span style="white-space:nowrap;"><strong>{{ $row->total }}</strong> · {{ $row->points }} pts</span>
                    </div>
                @empty
                    <p style="color:var(--dash-muted);font-size:.75rem;">No rule has matched yet.</p>
                @endforelse

                <h4 style="margin:16px 0 8px;font-size:.7rem;text-transform:uppercase;letter-spacing:.06em;color:var(--dash-muted);">Events, last 14 days</h4>
                @forelse($eventsByDay as $day)
                    <div style="display:flex;justify-content:space-between;font-size:.72rem;padding:3px 0;">
                        <span>{{ \Illuminate\Support\Carbon::parse($day->day)->format('M j') }}</span>
                        <span>{{ $day->total }} events · {{ $day->suspicious }} suspicious</span>
                    </div>
                @empty
                    <p style="color:var(--dash-muted);font-size:.75rem;">No events recorded.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="user-panel">
        <div class="user-panel-head">
            <h3><i class="fa-solid fa-display"></i> Sessions needing attention</h3>
            <a href="{{ route('admin.exam-integrity.sessions') }}" class="btn btn-secondary btn-sm">All sessions</a>
        </div>
        <div class="user-panel-body">
            @if($sessions->isEmpty())
                <x-user-empty-state icon="fa-shield-halved" title="No monitored sessions" description="Sessions appear when a student starts an exam under integrity monitoring." />
            @else
                <div class="user-table-wrap">
                    <table class="user-table">
                        <thead>
                            <tr><th>Student</th><th>Exam</th><th>Risk</th><th>Events</th><th>Flagged</th><th>Review</th><th>Last event</th><th></th></tr>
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
                                        <span class="integrity-chip {{ $session->risk_level }}">{{ $session->riskLevelLabel() }}</span>
                                        <span class="user-email">{{ $session->risk_score }} pts</span>
                                    </td>
                                    <td>{{ $session->event_count }} <span class="user-email">({{ $session->suspicious_event_count }} suspicious)</span></td>
                                    <td>{{ $session->flagged_for_review ? 'Yes' : 'No' }}</td>
                                    <td><span class="integrity-chip {{ $session->review_status }}">{{ $session->reviewStatusLabel() }}</span></td>
                                    <td>{{ $session->last_event_at?->format('M j, Y g:i A') ?? '—' }}</td>
                                    <td><a href="{{ route('admin.exam-integrity.sessions.show', $session) }}" class="btn btn-secondary btn-sm"><i class="fa-solid fa-eye"></i> Open</a></td>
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
