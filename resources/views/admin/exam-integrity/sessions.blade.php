@extends('layouts.admin')

@section('title', 'Exam Sessions')
@php $activeNav = 'exam_integrity'; @endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-display"></i> Student Exam Sessions</h2>
    </div>
@endsection

@section('content')
<div class="user-page">
    <x-user-page-header
        title="Exam Sessions"
        subtitle="One monitoring session per exam attempt. Risk score is the capped sum of the enabled rules that matched."
        icon="fa-display"
        kicker="Sessions"
    />

    @include('admin.exam-integrity._nav')

    <div class="user-panel">
        <div class="user-panel-head"><h3><i class="fa-solid fa-filter"></i> Filters</h3></div>
        <form method="GET" action="{{ route('admin.exam-integrity.sessions') }}" class="integrity-filters">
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
            <a href="{{ route('admin.exam-integrity.sessions') }}" class="btn btn-secondary btn-sm">Reset</a>
        </form>
    </div>

    <div class="user-panel">
        <div class="user-panel-head"><h3><i class="fa-solid fa-list"></i> Sessions ({{ $sessions->total() }})</h3></div>
        <div class="user-panel-body">
            @if($sessions->isEmpty())
                <x-user-empty-state icon="fa-display" title="No sessions found" description="Sessions are created automatically when an exam attempt starts." />
            @else
                <div class="user-table-wrap">
                    <table class="user-table">
                        <thead>
                            <tr><th>Student</th><th>Exam</th><th>Attempt</th><th>Risk</th><th>Events</th><th>Alerts</th><th>Flagged</th><th>Review</th><th></th></tr>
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
                                        <div class="user-email">{{ $session->exam?->class?->code }} · {{ $session->exam?->class?->course?->code }}</div>
                                    </td>
                                    <td>#{{ $session->attempt?->attempt_number ?? '—' }}</td>
                                    <td>
                                        <span class="integrity-chip {{ $session->risk_level }}">{{ $session->riskLevelLabel() }}</span>
                                        <span class="user-email">{{ $session->risk_score }} pts</span>
                                    </td>
                                    <td>{{ $session->event_count }} <span class="user-email">({{ $session->suspicious_event_count }} suspicious)</span></td>
                                    <td>{{ $session->alerts_count }}</td>
                                    <td>{{ $session->flagged_for_review ? 'Yes' : 'No' }}</td>
                                    <td><span class="integrity-chip {{ $session->review_status }}">{{ $session->reviewStatusLabel() }}</span></td>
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
