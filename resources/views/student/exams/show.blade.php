@extends('layouts.student')

@section('title', $exam->title)
@php
    $activeNav = 'exams';
    $questionsCount = $exam->questions_count ?? $exam->questions()->count();
    $hasQuestions = $exam->questions->isNotEmpty();
@endphp

@section('content')
<div class="assess-shell">
    <x-user-page-header
        title="{{ $exam->title }}"
        subtitle="{{ $course->title }} — Exam Details"
        icon="fa-file-signature"
    >
        <x-slot name="meta">
            <x-user-status-badge status="{{ $exam->status }}" />
            @if($exam->duration_minutes)
                <span class="user-status"><i class="fa-solid fa-clock"></i> {{ $exam->duration_minutes }} min</span>
            @endif
            <span class="user-status"><i class="fa-solid fa-list-ol"></i> {{ $questionsCount }} {{ \Illuminate\Support\Str::plural('question', $questionsCount) }}</span>
            @if($isOverdue)
                <span class="user-status inactive">Overdue</span>
            @endif
        </x-slot>
        <x-slot name="actions">
            @unless($hasQuestions)
                <button type="button" disabled class="btn btn-secondary" style="opacity:.6;cursor:not-allowed;">
                    <i class="fa-solid fa-hourglass-half"></i> No Questions Yet
                </button>
            @elseif($inProgressAttempt)
                <a href="{{ route('student.courses.exams.attempt.start', [$course, $exam]) }}" class="btn btn-primary">
                    <i class="fa-solid fa-play"></i> Continue Attempt
                </a>
            @elseif($exam->available() && !$isOverdue)
                @if($exam->attempt_limit && $myAttempts->count() >= $exam->attempt_limit)
                    <button type="button" disabled class="btn btn-secondary" style="opacity:.6;cursor:not-allowed;">
                        <i class="fa-solid fa-ban"></i> Attempt Limit Reached
                    </button>
                @else
                    <a href="{{ route('student.courses.exams.confirm', [$course, $exam]) }}" class="btn btn-success">
                        <i class="fa-solid fa-play"></i> Start Exam
                    </a>
                @endif
            @elseif($isOverdue)
                <button type="button" disabled class="btn btn-secondary" style="opacity:.6;cursor:not-allowed;">
                    <i class="fa-solid fa-clock"></i> Exam Overdue
                </button>
            @else
                <button type="button" disabled class="btn btn-secondary" style="opacity:.6;cursor:not-allowed;">
                    <i class="fa-solid fa-clock"></i> Not Available
                </button>
            @endunless
            <a href="{{ route('student.courses.exams.index', $course) }}" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Back to Exams
            </a>
        </x-slot>
    </x-user-page-header>

    @if($effectiveDeadline)
        <div class="assess-notice {{ $isOverdue ? 'is-proctor' : '' }}">
            <div class="assess-notice-title">
                <i class="fa-solid fa-clock"></i>
                Deadline: {{ $effectiveDeadline->format('F d, Y g:i A') }}
            </div>
        </div>
    @endif

    <div class="assess-stat-row">
        <div class="assess-stat-tile">
            <span><i class="fa-solid fa-clock"></i> Duration</span>
            <strong>{{ $exam->duration_minutes ? $exam->duration_minutes.' min' : 'Untimed' }}</strong>
        </div>
        <div class="assess-stat-tile">
            <span><i class="fa-solid fa-list-ol"></i> Questions</span>
            <strong>{{ $questionsCount }}</strong>
        </div>
        <div class="assess-stat-tile">
            <span><i class="fa-solid fa-rotate-right"></i> Attempt Limit</span>
            <strong>{{ $exam->attempt_limit ? $exam->attempt_limit.' '. \Illuminate\Support\Str::plural('attempt', $exam->attempt_limit) : 'Unlimited' }}</strong>
        </div>
        <div class="assess-stat-tile">
            <span><i class="fa-solid fa-award"></i> Passing Score</span>
            <strong>{{ $exam->passing_score_percent ? $exam->passing_score_percent.'%' : '—' }}</strong>
        </div>
    </div>

    @if($exam->description || $exam->instructions)
        <div class="user-panel" style="margin-bottom:20px;">
            <div class="user-panel-head">
                <h3><i class="fa-solid fa-circle-info"></i> Overview &amp; Instructions</h3>
            </div>
            <div class="user-panel-body" style="line-height:1.65;">
                @if($exam->description)
                    <p style="margin:0 0 10px;">{{ $exam->description }}</p>
                @endif
                @if($exam->instructions)
                    <div style="white-space:pre-line;color:var(--assess-muted);">{{ $exam->instructions }}</div>
                @endif
            </div>
        </div>
    @endif

    <div class="user-panel">
        <div class="user-panel-head">
            <h3><i class="fa-solid fa-clock-rotate-left"></i> Your Attempts</h3>
            <span class="user-status">{{ $myAttempts->total() }} {{ \Illuminate\Support\Str::plural('attempt', $myAttempts->total()) }}</span>
        </div>
        <div class="user-panel-body">
            @if($myAttempts->count() > 0)
                <div class="user-table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Attempt</th>
                                <th>Submitted</th>
                                <th>Result</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($myAttempts as $attempt)
                                <tr>
                                    <td><strong>Attempt #{{ $attempt->attempt_number }}</strong></td>
                                    <td>{{ $attempt->submitted_at ? $attempt->submitted_at->format('M d, Y g:i A') : 'In progress' }}</td>
                                    <td>
                                        @if(in_array($attempt->status, ['submitted', 'auto_submitted', 'graded', 'reviewed'], true))
                                            @if($exam->show_score)
                                                <strong>{{ $attempt->score_percent }}%</strong>
                                                <span style="margin-left:8px;font-size:.78rem;color:var(--assess-muted);">
                                                    @if($attempt->is_passed === null)
                                                        Pending grading
                                                    @elseif($attempt->is_passed)
                                                        Passed
                                                    @else
                                                        Failed
                                                    @endif
                                                </span>
                                            @else
                                                <span style="color:var(--assess-muted);">Score hidden</span>
                                            @endif
                                        @else
                                            <x-user-status-badge status="{{ $attempt->status }}" />
                                        @endif
                                    </td>
                                    <td>
                                        <a href="{{ route('student.courses.exams.attempts.show', [$course, $exam, $attempt]) }}" class="btn btn-secondary btn-sm">
                                            <i class="fa-solid fa-eye"></i> View Details
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($myAttempts->hasPages())
                    <div class="pagination" style="margin-top:14px;">{{ $myAttempts->links() }}</div>
                @endif
            @else
                <x-user-empty-state
                    icon="fa-file-signature"
                    title="No attempts yet"
                    description="Start the exam when you are ready. Make sure you have a stable connection."
                />
            @endif
        </div>
    </div>
</div>
@endsection
