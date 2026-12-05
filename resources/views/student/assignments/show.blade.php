@extends('layouts.student')
@section('title', $assignment->title)
@php $activeNav = 'assignments'; @endphp

@section('content')
@php
    // The deadline is final (a granted extension clears $isOverdue), and an
    // existing submission can be replaced only when resubmission is on.
    $canSubmit = ! $isOverdue
        && (! $mySubmission || $assignment->allow_resubmission || in_array($mySubmission->status, ['draft', 'returned'], true));
    $submissionTypeLabels = [
        'text' => 'Text response',
        'file' => 'File upload',
        'multiple_files' => 'Multiple files',
    ];
    $studentInstructions = trim((string) ($assignment->instructions ?? ''));
    if ($studentInstructions === '') {
        // Older assignment records may have their prompt in description.
        $studentInstructions = trim((string) ($assignment->description ?? ''));
    }
@endphp
<div class="learning-shell">
    <x-user-page-header
        title="{{ $assignment->title }}"
        subtitle="{{ $course->title }} — assignment details"
        icon="fa-tasks"
    >
        <x-slot name="meta">
            @if($effectiveDeadline)
                <span class="user-status">{{ $isOverdue ? 'Overdue' : 'Open' }}</span>
                <span>Due {{ $effectiveDeadline->format('l, F j, Y g:i A') }}</span>
            @endif
        </x-slot>
        <x-slot name="actions">
            @if($canSubmit)
                <a href="{{ route('student.courses.assignments.submit', [$course, $assignment]) }}" class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> {{ $mySubmission ? 'Resubmit' : 'Submit' }}</a>
            @endif
            <a href="{{ route('student.courses.assignments.index', $course) }}" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> Back</a>
        </x-slot>
    </x-user-page-header>

    @if($isOverdue)
        <div class="alert alert-danger" style="margin-bottom: 20px;">
            <i class="fa-solid fa-triangle-exclamation"></i>
            <strong>This assignment is overdue.</strong>
            @if($effectiveDeadline)
                The deadline was {{ $effectiveDeadline->format('F j, Y g:i A') }}.
            @else
                The deadline has passed.
            @endif
            No new submissions are allowed.
        </div>
    @elseif($effectiveDeadline)
        <div class="alert alert-info" style="margin-bottom: 20px;">
            <i class="fa-solid fa-clock"></i>
            <strong>Deadline:</strong> {{ $effectiveDeadline->format('F j, Y g:i A') }}
        </div>
    @endif

    <div class="assignment-content-grid">
        <section class="user-panel assignment-panel assignment-instructions-panel">
            <div class="user-panel-head assignment-panel-head">
                <div>
                    <span class="assignment-panel-kicker">Read before you begin</span>
                    <h3><i class="fa-solid fa-list-check"></i> Instructions</h3>
                </div>
                <span class="assignment-panel-chip"><i class="fa-solid fa-book-open"></i> Student guide</span>
            </div>
            <div class="user-panel-body assignment-instructions-body">
                @if($studentInstructions !== '')
                    <div class="assignment-instructions-copy">{{ $studentInstructions }}</div>
                @else
                    <div class="assignment-instructions-empty">
                        <i class="fa-regular fa-note-sticky"></i>
                        <div>
                            <strong>No additional instructions</strong>
                            <span>Check the assignment title, description, and attached files for the requirements.</span>
                        </div>
                    </div>
                @endif

                @if($assignment->description)
                    <div class="assignment-description">
                        <span class="assignment-content-label"><i class="fa-solid fa-circle-info"></i> Overview</span>
                        <div class="assignment-description-copy">{{ $assignment->description }}</div>
                    </div>
                @endif

                @if($assignment->attachments && $assignment->attachments->count() > 0)
                    <div class="assignment-attachments">
                        <span class="assignment-content-label"><i class="fa-solid fa-paperclip"></i> Attachments</span>
                        <div class="assignment-attachment-list">
                            @foreach($assignment->attachments as $file)
                                <a href="{{ $file->url ?? '#' }}" target="_blank" rel="noopener" class="assignment-attachment">
                                    <i class="fa-solid fa-file-lines"></i>
                                    <span>{{ $file->original_name ?? $file->name ?? 'File' }}</span>
                                    <i class="fa-solid fa-arrow-up-right-from-square assignment-attachment-arrow"></i>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </section>

        <aside class="assignment-side-column">
            <section class="user-panel assignment-panel">
                <div class="user-panel-head">
                    <h3><i class="fa-solid fa-circle-info"></i> Assignment info</h3>
                </div>
                <div class="user-panel-body assignment-info-body">
                    <div class="assignment-facts">
                        <div class="assignment-fact">
                            <span><i class="fa-solid fa-star"></i> Points</span>
                            <strong>{{ $assignment->points ?? 0 }}</strong>
                        </div>
                        <div class="assignment-fact">
                            <span><i class="fa-solid fa-upload"></i> Submission</span>
                            <strong>{{ $submissionTypeLabels[$assignment->submission_type] ?? ucfirst($assignment->submission_type ?? 'Text') }}</strong>
                        </div>
                        <div class="assignment-fact">
                            <span><i class="fa-solid fa-calendar-day"></i> Due date</span>
                            <strong>{{ $effectiveDeadline?->format('M j, Y') ?? 'No due date' }}</strong>
                            @if($effectiveDeadline)
                                <small>{{ $effectiveDeadline->format('g:i A') }}</small>
                            @endif
                        </div>
                        <div class="assignment-fact">
                            <span><i class="fa-solid fa-repeat"></i> Resubmission</span>
                            <strong>{{ $assignment->allow_resubmission ? 'Allowed' : 'Not allowed' }}</strong>
                        </div>
                    </div>
                </div>
            </section>

            <section class="assignment-tip-card">
                <div class="assignment-tip-icon"><i class="fa-solid fa-lightbulb"></i></div>
                <div>
                    <strong>Before you submit</strong>
                    <p>Review every instruction and make sure your file or answer is ready.</p>
                </div>
            </section>
        </aside>
    </div>

    <div class="user-panel">
        <div class="user-panel-head"><h3><i class="fa-solid fa-file-circle-check"></i> My Submission</h3></div>
        <div class="user-panel-body">
            @if($mySubmission)
                <div class="form-grid">
                    <div class="form-field">
                        <label>Status</label>
                        <div><x-user-status-badge status="{{ $mySubmission->status }}" /></div>
                    </div>
                    <div class="form-field">
                        <label>Submitted</label>
                        <div>{{ $mySubmission->submitted_at?->format('M j, Y g:i A') ?? $mySubmission->created_at?->format('M j, Y g:i A') }}</div>
                    </div>
                    @if($mySubmission->grade)
                        <div class="form-field">
                            <label>Score</label>
                            <div><strong>{{ number_format($mySubmission->grade->score_percent ?? 0, 1) }}%</strong> ({{ $mySubmission->grade->points ?? 0 }}/{{ $assignment->points }})</div>
                        </div>
                    @endif
                    @if($mySubmission->grade?->feedback)
                        <div class="form-field full">
                            <label>Feedback</label>
                            <div style="white-space:pre-line">{{ $mySubmission->grade->feedback }}</div>
                        </div>
                    @endif
                </div>

                <div class="user-actions" style="justify-content:flex-start;margin-top:12px">
                    <a href="{{ route('student.courses.assignments.submissions.show', [$course, $assignment, $mySubmission]) }}" class="btn btn-secondary btn-sm"><i class="fa-solid fa-eye"></i> View Submission</a>
                </div>
            @else
                <x-user-empty-state
                    icon="fa-file-circle-check"
                    title="Not submitted yet"
                    description="Submit your work before the due date."
                >
                    <x-slot name="action">
                        @if($canSubmit)
                            <a href="{{ route('student.courses.assignments.submit', [$course, $assignment]) }}" class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> Submit Now</a>
                        @endif
                    </x-slot>
                </x-user-empty-state>
            @endif
        </div>
    </div>

    @if($canSubmit)
        <div class="learning-next-action">
            <div>
                <strong>Ready to submit?</strong>
                <span>Make sure you have completed all parts of the assignment.</span>
            </div>
            <a href="{{ route('student.courses.assignments.submit', [$course, $assignment]) }}" class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> Go to Submission</a>
        </div>
    @endif
</div>
@endsection
