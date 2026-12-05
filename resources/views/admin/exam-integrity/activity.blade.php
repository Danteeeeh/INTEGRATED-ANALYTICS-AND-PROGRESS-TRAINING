@extends('layouts.admin')

@section('title', 'Exam Activity')
@php $activeNav = 'exam_integrity'; @endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-timeline"></i> Exam Activity Monitoring</h2>
    </div>
@endsection

@section('content')
<div class="user-page">
    <x-user-page-header
        title="Exam Activity"
        subtitle="Every recorded monitoring event, with a server timestamp. Clipboard contents and page text are never stored."
        icon="fa-timeline"
        kicker="Event log"
    />

    @include('admin.exam-integrity._nav')

    <div class="user-panel">
        <div class="user-panel-head"><h3><i class="fa-solid fa-filter"></i> Filters</h3></div>
        <form method="GET" action="{{ route('admin.exam-integrity.activity') }}" class="integrity-filters">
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
            <a href="{{ route('admin.exam-integrity.activity') }}" class="btn btn-secondary btn-sm">Reset</a>
        </form>
    </div>

    <div class="user-panel">
        <div class="user-panel-head"><h3><i class="fa-solid fa-list"></i> Recorded events ({{ $logs->total() }})</h3></div>
        <div class="user-panel-body">
            @if($logs->isEmpty())
                <x-user-empty-state icon="fa-timeline" title="No events found" description="Monitoring events appear here as students sit monitored exams." />
            @else
                <div class="user-table-wrap">
                    <table class="user-table">
                        <thead>
                            <tr><th>When (server)</th><th>Student</th><th>Exam</th><th>Event</th><th>Suspicious</th><th>Risk / review</th><th>Metadata</th><th></th></tr>
                        </thead>
                        <tbody>
                            @foreach($logs as $log)
                                <tr>
                                    <td style="white-space:nowrap;">
                                        <div>{{ $log->occurred_at?->format('M j, Y') }}</div>
                                        <span class="user-email">{{ $log->occurred_at?->format('g:i:s A') }}</span>
                                    </td>
                                    <td>{{ $log->student?->name ?? '—' }}</td>
                                    <td>{{ $log->exam?->title ?? '—' }}</td>
                                    <td>{{ $log->eventLabel() }}</td>
                                    <td>{{ $log->is_suspicious ? 'Yes' : 'No' }}</td>
                                    <td>
                                        @if($log->session)
                                            <span class="integrity-chip {{ $log->session->risk_level }}">{{ $log->session->riskLevelLabel() }}</span>
                                            <span class="integrity-chip {{ $log->session->review_status }}">{{ $log->session->reviewStatusLabel() }}</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>
                                        @if($log->metadata)
                                            <code style="font-size:.66rem;">{{ collect($log->metadata)->map(fn ($v, $k) => $k.': '.(\is_bool($v) ? ($v ? 'yes' : 'no') : $v))->implode(', ') }}</code>
                                        @else
                                            <span class="user-email">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($log->session)
                                            <a href="{{ route('admin.exam-integrity.sessions.show', $log->session) }}" class="btn btn-secondary btn-sm"><i class="fa-solid fa-eye"></i></a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div style="padding:10px 0;">{{ $logs->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
