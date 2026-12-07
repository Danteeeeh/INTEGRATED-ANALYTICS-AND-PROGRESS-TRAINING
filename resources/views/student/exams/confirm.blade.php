@extends('layouts.student')

@section('title', 'Confirm Exam Start')
@php
    $activeNav = 'exams';
    $questionsCount = $exam->questions_count ?? $exam->questions()->count();
@endphp

@section('content')
<div class="assess-shell" style="max-width:860px;">
    <x-user-page-header
        title="Start Exam"
        subtitle="{{ $exam->title }} — Please review the exam details before starting"
        icon="fa-shield-halved"
    >
        <x-slot name="actions">
            <a href="{{ route('student.courses.exams.show', [$course, $exam]) }}" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Back to Exam
            </a>
        </x-slot>
    </x-user-page-header>

    @if($exam->description)
        <div class="user-panel" style="margin-bottom:18px;">
            <div class="user-panel-body" style="line-height:1.65;">
                {{ $exam->description }}
            </div>
        </div>
    @endif

    <div class="assess-stat-row">
        @if($exam->duration_minutes)
            <div class="assess-stat-tile">
                <span><i class="fa-solid fa-clock"></i> Time Limit</span>
                <strong>{{ $exam->duration_minutes }} minutes</strong>
            </div>
        @endif
        @if($questionsCount)
            <div class="assess-stat-tile">
                <span><i class="fa-solid fa-list-ol"></i> Number of Questions</span>
                <strong>{{ $questionsCount }}</strong>
            </div>
        @endif
        @if($exam->attempt_limit)
            <div class="assess-stat-tile">
                <span><i class="fa-solid fa-redo"></i> Attempts Allowed</span>
                <strong>{{ $exam->attempt_limit }} attempt(s)</strong>
            </div>
        @endif
        @if($exam->passing_score_percent)
            <div class="assess-stat-tile">
                <span><i class="fa-solid fa-check-circle"></i> Passing Score</span>
                <strong>{{ $exam->passing_score_percent }}%</strong>
            </div>
        @endif
    </div>

    @if($exam->auto_submit_on_timeout)
        <div class="assess-notice is-proctor">
            <div class="assess-notice-title">
                <i class="fa-solid fa-exclamation-triangle" style="color:#f59e0b;"></i>
                Auto-Submit Enabled
            </div>
            <div class="assess-notice-body">
                Your answers will be automatically submitted when the time expires.
            </div>
        </div>
    @endif

    @if($exam->requires_proctoring || $exam->proctoring_method || $exam->proctoring_instructions || $exam->detect_tab_switch || $exam->detect_copy_paste)
        <div class="assess-notice is-proctor">
            <div class="assess-notice-title">
                <i class="fa-solid fa-shield-halved" style="color:#f59e0b;"></i>
                Proctored Exam
            </div>
            <div class="assess-notice-body">
                @if($exam->proctoringMethodLabel())
                    <p style="margin:0 0 6px;"><strong>Method:</strong> {{ $exam->proctoringMethodLabel() }}</p>
                @endif
                @if($exam->proctoring_instructions)
                    <p style="margin:0 0 6px;white-space:pre-wrap;">{{ $exam->proctoring_instructions }}</p>
                @endif
                @if($exam->detect_tab_switch || $exam->detect_copy_paste)
                    <ul>
                        @if($exam->detect_tab_switch)<li>Tab switches and leaving the page are recorded</li>@endif
                        @if($exam->detect_copy_paste)<li>Copying, cutting and pasting are recorded</li>@endif
                    </ul>
                @endif
            </div>
        </div>
    @endif

    {{-- Transparency Disclosure (Section 7) --}}
    <div class="assess-notice">
        <div class="assess-notice-title">
            <i class="fa-solid fa-circle-info" style="color:#3b82f6;"></i>
            Exam activity monitoring is enabled for this exam
        </div>
        <div class="assess-notice-body">
            <p style="margin:0 0 6px;">
                Your attempt is monitored so the school can review exam integrity. Recorded events use server timestamps and are visible to your instructor and the school.
            </p>
            <ul>
                <li>When the attempt starts, is submitted, or is auto-submitted</li>
                <li>The attempt number for this exam</li>
                @if($exam->detect_tab_switch)
                    <li>Tab switches, window focus loss/regain, and leaving the exam page</li>
                @endif
                @if($exam->detect_copy_paste)
                    <li>Copy, cut and paste events — only that the event happened, never the copied text</li>
                @endif
            </ul>
            <p style="margin:6px 0 0;">
                <strong>Not recorded:</strong> clipboard contents, passwords, private messages, unrelated browsing history, or page content.
                A flag is a review signal, <strong>not proof of cheating</strong>, and is reviewed by a person.
            </p>
        </div>
    </div>

    <div class="user-panel" style="margin-bottom:20px;">
        <div class="user-panel-head">
            <h3><i class="fa-solid fa-circle-exclamation"></i> Important Reminders</h3>
        </div>
        <div class="user-panel-body">
            <ul style="margin:0;padding-left:20px;line-height:1.8;font-size:.86rem;color:var(--assess-muted);">
                <li>Once you start, the timer will begin immediately.</li>
                <li>You cannot pause or restart the exam.</li>
                <li>Make sure you have a stable internet connection before proceeding.</li>
                <li>Avoid refreshing or closing the browser tab while answering.</li>
            </ul>
        </div>
    </div>

    <form action="{{ route('student.courses.exams.attempt.begin', [$course, $exam]) }}" method="POST">
        @csrf
        <div style="display:flex;justify-content:flex-end;gap:12px;flex-wrap:wrap;">
            <a href="{{ route('student.courses.exams.show', [$course, $exam]) }}" class="btn btn-secondary">
                Cancel
            </a>
            <button type="submit" class="btn btn-success" style="padding:12px 28px;font-weight:800;">
                <i class="fa-solid fa-play"></i> Start Exam
            </button>
        </div>
    </form>
</div>
@endsection
