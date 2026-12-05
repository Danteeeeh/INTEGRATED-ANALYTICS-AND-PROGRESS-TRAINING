@extends('layouts.admin')

@section('title', 'Suspicious Activity')
@php $activeNav = 'exam_integrity'; @endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-triangle-exclamation"></i> Suspicious Activity Reports</h2>
    </div>
@endsection

@section('content')
<div class="user-page">
    <x-user-page-header
        title="Suspicious Activity"
        subtitle="Every alert stores the rule that matched, the metric value and an explanation. An alert is a review request, not a verdict."
        icon="fa-triangle-exclamation"
        kicker="Rule output"
    />

    @include('admin.exam-integrity._nav')

    <div class="user-panel">
        <div class="user-panel-head"><h3><i class="fa-solid fa-filter"></i> Filters</h3></div>
        <form method="GET" action="{{ route('admin.exam-integrity.alerts') }}" class="integrity-filters">
            <div>
                <label for="student_id">Student</label>
                <select id="student_id" name="student_id">
                    <option value="">All students</option>
                    @foreach($students as $student)
                        <option value="{{ $student->id }}" @selected((string) request('student_id') === (string) $student->id)>{{ $student->name }}</option>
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
                <label for="status">Alert status</label>
                <select id="status" name="status">
                    <option value="">All statuses</option>
                    @foreach($alertStatuses as $key => $label)
                        <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="event_type">Event type</label>
                <select id="event_type" name="event_type">
                    <option value="">All events</option>
                    @foreach($eventLabels as $key => $label)
                        <option value="{{ $key }}" @selected(request('event_type') === $key)>{{ $label }}</option>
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
                <label for="from">From</label>
                <input id="from" type="date" name="from" value="{{ request('from') }}">
            </div>
            <div>
                <label for="to">To</label>
                <input id="to" type="date" name="to" value="{{ request('to') }}">
            </div>
            <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-filter"></i> Apply</button>
            <a href="{{ route('admin.exam-integrity.alerts') }}" class="btn btn-secondary btn-sm">Reset</a>
        </form>
    </div>

    <div class="user-panel">
        <div class="user-panel-head"><h3><i class="fa-solid fa-flag"></i> Alerts ({{ $alerts->total() }})</h3></div>
        <div class="user-panel-body">
            @if($alerts->isEmpty())
                <x-user-empty-state icon="fa-flag" title="No alerts found" description="Alerts appear when a configured rule's threshold is reached." />
            @else
                <div class="user-table-wrap">
                    <table class="user-table">
                        <thead>
                            <tr><th>When</th><th>Student</th><th>Exam</th><th>Rule</th><th>Risk</th><th>Status</th><th>Explanation</th><th></th></tr>
                        </thead>
                        <tbody>
                            @foreach($alerts as $alert)
                                <tr>
                                    <td style="white-space:nowrap;">{{ $alert->created_at?->format('M j, Y g:i A') }}</td>
                                    <td>{{ $alert->student?->name ?? '—' }}</td>
                                    <td>{{ $alert->exam?->title ?? '—' }}</td>
                                    <td>{{ $alert->rule?->name ?? $alert->event_type }}</td>
                                    <td>
                                        <span class="integrity-chip {{ $alert->session?->risk_level ?? 'low' }}">{{ $alert->session?->riskLevelLabel() ?? '—' }}</span>
                                        <span class="user-email">+{{ $alert->risk_points }} pts</span>
                                    </td>
                                    <td><span class="integrity-chip {{ $alert->status }}">{{ $alert->statusLabel() }}</span></td>
                                    <td style="max-width:340px;font-size:.72rem;line-height:1.5;color:var(--dash-muted);">{{ $alert->explanation }}</td>
                                    <td>
                                        @if($alert->session)
                                            <a href="{{ route('admin.exam-integrity.sessions.show', $alert->session) }}" class="btn btn-secondary btn-sm"><i class="fa-solid fa-eye"></i></a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div style="padding:10px 0;">{{ $alerts->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
