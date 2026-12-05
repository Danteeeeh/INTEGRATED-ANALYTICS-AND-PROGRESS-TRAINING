@extends('layouts.instructor')

@section('title', 'Edit Assignment — ' . $assignment->title)
@php
    $activeNav = 'assignments';
    $pageTitle = 'Edit Assignment';
    $pageIcon = '<i class="fa-solid fa-pen-to-square"></i>';
@endphp

@section('page-title-bar')
    <div class="page-title-bar assignment-editor-page-title">
        <h2 class="page-title">
            <i class="fa-solid fa-pen-to-square"></i>
            Edit Assignment — {{ $assignment->title }}
        </h2>
        <div class="page-actions">
            <a href="{{ route('instructor.courses.assignments.show', [$course, $assignment]) }}" class="btn-modal-cancel" style="padding: 10px 18px; border-radius: 8px; font-size: 0.85rem; font-weight: 600; text-decoration: none;">
                <i class="fa-solid fa-arrow-left"></i>
                Back
            </a>
        </div>
    </div>
@endsection

@section('content')
    <div class="assignment-editor-page">
        <div class="assignment-editor-card">
            <div class="assignment-editor-card-head">
                <div class="assignment-editor-card-identity">
                    <div class="assignment-editor-card-icon"><i class="fa-solid fa-file-pen"></i></div>
                    <div>
                        <span class="assignment-editor-card-kicker">Assignment settings</span>
                        <h3>{{ $assignment->title }}</h3>
                    </div>
                </div>
                <span class="assignment-editor-status assignment-editor-status--{{ $assignment->status }}">
                    <i class="fa-solid fa-circle"></i> {{ ucfirst($assignment->status) }}
                </span>
            </div>

            <form method="POST" action="{{ route('instructor.courses.assignments.update', [$course, $assignment]) }}" id="assignmentEditorForm" data-dirty-warn="true">
                @csrf
                @method('PUT')

                <section class="assignment-editor-section">
                    <div class="assignment-editor-section-heading">
                        <i class="fa-solid fa-sliders"></i>
                        <div>
                            <h4>Core details</h4>
                            <p>Set the title, class, scoring, and availability students will see.</p>
                        </div>
                    </div>

                    <div class="assignment-editor-grid">
                        <div class="assignment-editor-field assignment-editor-field--full">
                            <label for="assignmentTitle">Assignment title <span class="required">*</span></label>
                            <input id="assignmentTitle" type="text" name="title" value="{{ old('title', $assignment->title) }}" required maxlength="255" placeholder="e.g. Chapter 1 Exercise">
                            @error('title')<span class="assignment-editor-error">{{ $message }}</span>@enderror
                        </div>

                        <div class="assignment-editor-field">
                            <label for="assignmentClass">Class</label>
                            <select id="assignmentClass" name="class_id">
                                <option value="">Select class</option>
                                @foreach($classes as $class)
                                    <option value="{{ $class->id }}" {{ old('class_id', $assignment->class_id) == $class->id ? 'selected' : '' }}>{{ $class->code }}</option>
                                @endforeach
                            </select>
                            @error('class_id')<span class="assignment-editor-error">{{ $message }}</span>@enderror
                        </div>

                        <div class="assignment-editor-field">
                            <label for="submissionType">Submission type <span class="required" data-required-marker>*</span></label>
                            <select id="submissionType" name="submission_type">
                                @foreach($submissionTypes as $key => $label)
                                    <option value="{{ $key }}" {{ old('submission_type', $assignment->submission_type) == $key ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('submission_type')<span class="assignment-editor-error">{{ $message }}</span>@enderror
                        </div>

                        <div class="assignment-editor-field">
                            <label for="assignmentPoints">Points <span class="required" data-required-marker>*</span></label>
                            <input id="assignmentPoints" type="number" name="points" value="{{ old('points', $assignment->points) }}" min="0" inputmode="numeric">
                            <span class="assignment-editor-hint">Maximum score for this assignment.</span>
                            @error('points')<span class="assignment-editor-error">{{ $message }}</span>@enderror
                        </div>

                        <div class="assignment-editor-field">
                            <label for="assignmentDueDate">Due date</label>
                            <input id="assignmentDueDate" type="datetime-local" name="due_date" value="{{ old('due_date', $assignment->due_date?->format('Y-m-d\TH:i')) }}">
                            @error('due_date')<span class="assignment-editor-error">{{ $message }}</span>@enderror
                        </div>

                        <div class="assignment-editor-field">
                            <label for="assignmentStatus">Status <span class="required">*</span></label>
                            <select id="assignmentStatus" name="status" required>
                                <option value="draft" {{ old('status', $assignment->status) === 'draft' ? 'selected' : '' }}>Draft</option>
                                <option value="published" {{ old('status', $assignment->status) === 'published' ? 'selected' : '' }}>Published</option>
                                <option value="closed" {{ old('status', $assignment->status) === 'closed' ? 'selected' : '' }}>Closed</option>
                            </select>
                            @error('status')<span class="assignment-editor-error">{{ $message }}</span>@enderror
                        </div>

                        <div class="assignment-editor-field">
                            <label>Submission policy</label>
                            <label class="assignment-editor-policy" for="allowResubmission">
                                <input id="allowResubmission" type="checkbox" name="allow_resubmission" value="1" {{ old('allow_resubmission', $assignment->allow_resubmission) ? 'checked' : '' }}>
                                <span>Allow students to resubmit</span>
                            </label>
                        </div>
                    </div>
                </section>

                <section class="assignment-editor-section">
                    <div class="assignment-editor-section-heading">
                        <i class="fa-solid fa-list-check"></i>
                        <div>
                            <h4>Student instructions</h4>
                            <p>This text appears on the student's assignment page before they submit.</p>
                        </div>
                    </div>

                    <div class="assignment-editor-field">
                        <label for="assignmentInstructions">Instructions <span class="required" id="instructionsRequired">*</span></label>
                        <textarea id="assignmentInstructions" name="instructions" rows="8" placeholder="Explain what students need to do, what to submit, and any requirements.">{{ old('instructions', $assignment->instructions) }}</textarea>
                        <span class="assignment-editor-hint">Use a new line for each step so the instructions are easy to scan.</span>
                        @error('instructions')<span class="assignment-editor-error">{{ $message }}</span>@enderror
                    </div>
                </section>

                <div class="assignment-editor-footer">
                    <a href="{{ route('instructor.courses.assignments.show', [$course, $assignment]) }}" class="assignment-editor-button">Cancel</a>
                    <button type="submit" class="assignment-editor-button assignment-editor-button--primary">
                        <i class="fa-solid fa-check"></i>
                        Save changes
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        (() => {
            const form = document.getElementById('assignmentEditorForm');
            const status = document.getElementById('assignmentStatus');
            const instructions = document.getElementById('assignmentInstructions');
            const points = document.getElementById('assignmentPoints');
            const submissionType = document.getElementById('submissionType');
            const requiredMarkers = document.querySelectorAll('[data-required-marker]');
            const instructionsRequired = document.getElementById('instructionsRequired');
            let dirty = false;

            const updateRequiredFields = () => {
                const isDraft = status?.value === 'draft';
                [instructions, points, submissionType].forEach((field) => {
                    if (field) field.toggleAttribute('required', !isDraft);
                });
                requiredMarkers.forEach((marker) => { marker.hidden = isDraft; });
                if (instructionsRequired) instructionsRequired.hidden = isDraft;
            };

            form?.addEventListener('input', () => { dirty = true; });
            form?.addEventListener('change', () => { dirty = true; });
            form?.addEventListener('submit', () => { dirty = false; });
            status?.addEventListener('change', updateRequiredFields);
            window.addEventListener('beforeunload', (event) => {
                if (dirty) { event.preventDefault(); event.returnValue = ''; }
            });
            updateRequiredFields();
        })();
    </script>
@endsection
