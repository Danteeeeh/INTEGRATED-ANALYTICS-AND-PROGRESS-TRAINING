@extends('layouts.student')

@section('title', 'Exam Results')
@php
    $activeNav = 'exams';
@endphp

@section('content')
<div class="assess-shell">
    <x-user-page-header
        title="Exam Results"
        subtitle="{{ $exam->title }} — Attempt #{{ $attempt->attempt_number }}"
        icon="fa-clipboard-check"
    >
        <x-slot name="meta">
            <x-user-status-badge status="{{ $attempt->status }}" />
            @if($attempt->submitted_at)
                <span class="user-status"><i class="fa-solid fa-calendar-check"></i> {{ $attempt->submitted_at->format('M d, Y g:i A') }}</span>
            @endif
        </x-slot>
        <x-slot name="actions">
            <a href="{{ route('student.courses.exams.show', [$course, $exam]) }}" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Back to Exam
            </a>
        </x-slot>
    </x-user-page-header>

    @if(!$showResults)
        <div class="assess-notice is-proctor">
            <div class="assess-notice-title">
                <i class="fa-solid fa-clock" style="color:#f59e0b;"></i>
                Results Not Available Yet
            </div>
            <div class="assess-notice-body">
                @if($exam->result_visibility === 'after_grading')
                    Your results will be available after grading is complete.
                @elseif($exam->result_visibility === 'after_all_submissions')
                    Your results will be available after all students have submitted.
                @elseif($exam->result_visibility === 'after_date' && $exam->results_release_date)
                    Your results will be available on {{ $exam->results_release_date->format('F d, Y g:i A') }}.
                @else
                    Results are not available for this exam.
                @endif
            </div>
        </div>
    @else
        @php
            $showScore = (bool) $exam->show_score;
            $showReview = (bool) $exam->allow_review;
            $showAnswerKey = $showReview && (bool) $exam->show_correct_answers;
        @endphp

        <div class="assess-stat-row">
            @if($showScore)
                <div class="assess-stat-tile">
                    <span>Score</span>
                    <strong style="color: {{ $attempt->is_passed === null ? 'var(--assess-text)' : ($attempt->is_passed ? '#10b981' : '#ef4444') }};">
                        {{ $attempt->score_percent }}%
                    </strong>
                </div>
                <div class="assess-stat-tile">
                    <span>Status</span>
                    <strong style="color: {{ $attempt->is_passed === null ? '#f59e0b' : ($attempt->is_passed ? '#10b981' : '#ef4444') }};">
                        @if($attempt->is_passed === null)
                            Pending grading
                        @elseif($attempt->is_passed)
                            Passed
                        @else
                            Failed
                        @endif
                    </strong>
                </div>
            @else
                <div class="assess-stat-tile">
                    <span>Score</span>
                    <strong>Hidden by your instructor</strong>
                </div>
            @endif
            <div class="assess-stat-tile">
                <span>Time Spent</span>
                <strong>{{ floor($attempt->time_spent_seconds / 60) }}m {{ $attempt->time_spent_seconds % 60 }}s</strong>
            </div>
            <div class="assess-stat-tile">
                <span>Submitted</span>
                <strong style="font-size:.95rem;">{{ $attempt->submitted_at ? $attempt->submitted_at->format('M d, Y g:i A') : 'N/A' }}</strong>
            </div>
        </div>

        @if($showReview)
            <div class="user-panel">
                <div class="user-panel-head">
                    <h3><i class="fa-solid fa-list-check"></i> Question Breakdown</h3>
                    <span class="user-status">{{ $attempt->answers->count() }} items</span>
                </div>
                <div class="user-panel-body">
                    @foreach($attempt->answers as $index => $answer)
                        @php
                            $snap = $answer->snapshotArray();
                            $qtype = $snap['question_type'] ?? $answer->question?->question_type;
                            $pending = $answer->is_correct === null;
                            $correctAnswers = $showAnswerKey ? $answer->correctAnswerTexts() : [];
                            $itemClass = $pending ? 'is-pending' : ($answer->is_correct ? 'is-correct' : 'is-wrong');
                        @endphp
                        <div class="assess-review-item {{ $itemClass }}">
                            <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:8px;">
                                <div style="display:flex;align-items:center;gap:10px;">
                                    <span class="assess-q-type">Q{{ $index + 1 }}</span>
                                    @if($pending)
                                        <span style="color:#f59e0b;font-weight:700;font-size:.82rem;">
                                            <i class="fa-solid fa-hourglass-half"></i> Pending review
                                        </span>
                                    @elseif($answer->is_correct)
                                        <span style="color:#10b981;font-weight:700;font-size:.82rem;">
                                            <i class="fa-solid fa-check-circle"></i> Correct
                                        </span>
                                    @else
                                        <span style="color:#ef4444;font-weight:700;font-size:.82rem;">
                                            <i class="fa-solid fa-times-circle"></i> Incorrect
                                        </span>
                                    @endif
                                </div>
                                @if($showScore)
                                    <span style="font-size:.78rem;font-weight:700;color:var(--assess-muted);">
                                        @if($pending || $answer->points_awarded === null)
                                            Pending
                                        @else
                                            {{ $answer->points_awarded }} / {{ rtrim(rtrim(number_format((float) ($snap['points'] ?? $answer->question?->default_points ?? 1), 2), '0'), '.') }} pts
                                        @endif
                                    </span>
                                @endif
                            </div>

                            <div style="font-weight:600;color:var(--assess-text);margin-bottom:8px;line-height:1.6;">
                                {{ $answer->renderedQuestionText() }}
                            </div>

                            @if($answer->answer_text)
                                @php
                                    $picked = $answer->answer_text;
                                    $labelled = is_numeric($picked) && $snap
                                        ? ($answer->renderedChoices()->firstWhere('id', (int) $picked)['text'] ?? null)
                                        : null;
                                @endphp
                                <div style="font-size:.84rem;color:var(--assess-muted);">
                                    <strong style="color:var(--assess-text);">Your Answer:</strong>
                                    {{ $labelled ?? (is_array(json_decode($answer->answer_text)) ? implode(', ', json_decode($answer->answer_text)) : $answer->answer_text) }}
                                </div>
                            @endif

                            @if($showAnswerKey && $correctAnswers !== [])
                                <div style="font-size:.84rem;color:#10b981;margin-top:6px;">
                                    <strong>Correct Answer:</strong> {{ implode(', ', $correctAnswers) }}
                                </div>
                            @elseif($showAnswerKey && $qtype === 'essay')
                                <div style="font-size:.84rem;color:var(--assess-muted);margin-top:6px;">
                                    <strong>Correct Answer:</strong> graded by the instructor
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @else
            <div class="user-panel">
                <div class="user-panel-body" style="display:flex;align-items:center;gap:14px;">
                    <i class="fa-solid fa-eye-slash" style="font-size:1.3rem;color:var(--assess-muted);"></i>
                    <div>
                        <strong style="display:block;color:var(--assess-text);">Review not available</strong>
                        <span style="font-size:.84rem;color:var(--assess-muted);">Your instructor has not enabled answer review for this exam.</span>
                    </div>
                </div>
            </div>
        @endif
    @endif
</div>

@if($attempt->submitted_at)
    <script>
        try {
            localStorage.removeItem('examAnswers_{{ $attempt->id }}');
        } catch (e) {
            // Storage may be blocked; the attempt itself is already stored.
        }
    </script>
@endif
@endsection
