@extends('layouts.admin')

@section('title', 'Investigations')
@php $activeNav = 'exam_integrity'; @endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-magnifying-glass"></i> Investigation History</h2>
    </div>
@endsection

@section('content')
<div class="user-page">
    <x-user-page-header
        title="Investigations"
        subtitle="Review notes written by administrators and faculty. Notes are attributed and timestamped."
        icon="fa-magnifying-glass"
        kicker="Human review"
    />

    @include('admin.exam-integrity._nav')

    <div class="user-panel">
        <div class="user-panel-head"><h3><i class="fa-solid fa-filter"></i> Filters</h3></div>
        <form method="GET" action="{{ route('admin.exam-integrity.investigations') }}" class="integrity-filters">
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
                <label for="search">Note text</label>
                <input id="search" type="search" name="search" value="{{ request('search') }}" placeholder="Search notes...">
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
            <a href="{{ route('admin.exam-integrity.investigations') }}" class="btn btn-secondary btn-sm">Reset</a>
        </form>
    </div>

    <div class="user-panel">
        <div class="user-panel-head"><h3><i class="fa-solid fa-comments"></i> Notes ({{ $notes->total() }})</h3></div>
        <div class="user-panel-body">
            @if($notes->isEmpty())
                <x-user-empty-state icon="fa-comments" title="No investigation notes" description="Notes added during a session review appear here." />
            @else
                <div class="user-table-wrap">
                    <table class="user-table">
                        <thead>
                            <tr><th>When</th><th>Author</th><th>Student</th><th>Exam</th><th>Note</th><th>Session</th></tr>
                        </thead>
                        <tbody>
                            @foreach($notes as $note)
                                <tr>
                                    <td style="white-space:nowrap;">{{ $note->created_at?->format('M j, Y g:i A') }}</td>
                                    <td>{{ $note->user?->name ?? 'System' }}</td>
                                    <td>{{ $note->session?->student?->name ?? '—' }}</td>
                                    <td>{{ $note->session?->exam?->title ?? '—' }}</td>
                                    <td style="max-width:380px;font-size:.74rem;line-height:1.5;white-space:pre-wrap;">{{ $note->note }}</td>
                                    <td>
                                        @if($note->session)
                                            <a href="{{ route('admin.exam-integrity.sessions.show', $note->session) }}" class="btn btn-secondary btn-sm"><i class="fa-solid fa-eye"></i></a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div style="padding:10px 0;">{{ $notes->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
