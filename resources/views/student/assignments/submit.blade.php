@extends('layouts.student')
@section('title', 'Submit Assignment')
@php
    $activeNav = 'assignments';
    $maxUploadMb = intdiv((int) config('lms.uploads.assignment_submission'), 1024);
    $instructionsText = trim((string) ($assignment->instructions ?? $assignment->description ?? ''));
@endphp

@section('content')
<div class="assess-shell">
    <x-user-page-header
        title="Submit Assignment"
        subtitle="{{ $assignment->title }} — {{ $course->title }}"
        icon="fa-paper-plane"
    >
        <x-slot name="meta">
            <span class="user-status active"><i class="fa-solid fa-star"></i> {{ $assignment->points ?? 0 }} pts</span>
            @if($effectiveDeadline)
                <span class="user-status"><i class="fa-solid fa-clock"></i> Due {{ $effectiveDeadline->format('M j, Y g:i A') }}</span>
            @endif
        </x-slot>
        <x-slot name="actions">
            <a href="{{ route('student.courses.assignments.show', [$course, $assignment]) }}" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Back to Assignment
            </a>
        </x-slot>
    </x-user-page-header>

    <div class="assess-grid">
        {{-- Left: Submission Studio --}}
        <section class="assess-paper">
            <div class="assess-paper-head">
                <div class="assess-q-meta">
                    <span class="assess-type-badge"><i class="fa-solid fa-upload"></i> Submission</span>
                    <span class="assess-q-type">
                        {{ $assignment->submission_type === 'text' ? 'Written Response' : ($assignment->submission_type === 'file' ? 'Single File Upload' : 'Multiple File Upload') }}
                    </span>
                </div>
                @if($existingSubmission)
                    <span class="user-status pending">Resubmitting · Last sent {{ $existingSubmission->created_at?->format('M j, g:i A') }}</span>
                @endif
            </div>

            <div class="assess-paper-body">
                <form action="{{ route('student.courses.assignments.submit.store', [$course, $assignment]) }}" method="POST" enctype="multipart/form-data" data-no-loading="true" id="assignmentSubmitForm">
                    @csrf

                    @if($assignment->submission_type === 'text')
                        <label for="submissionText" style="display:block;font-weight:700;font-size:.86rem;color:var(--assess-text);margin-bottom:10px;">
                            Your Answer <span class="required">*</span>
                        </label>
                        <div class="assess-editor-wrap">
                            <textarea id="submissionText"
                                      name="submission_text"
                                      class="assess-textarea"
                                      rows="12"
                                      required
                                      placeholder="Write your complete response here...">{{ old('submission_text', $existingSubmission->submission_text ?? '') }}</textarea>
                            <div class="assess-editor-bar">
                                <span><i class="fa-solid fa-pen-nib"></i> Clear, structured answers are easier to grade</span>
                                <span id="assignWordCount">0 words · 0 chars</span>
                            </div>
                        </div>
                        @if($errors->has('submission_text'))
                            <span class="field-error" style="display:block;margin-top:8px;">{{ $errors->first('submission_text') }}</span>
                        @endif
                    @else
                        <label for="assignmentFileInput" style="display:block;font-weight:700;font-size:.86rem;color:var(--assess-text);margin-bottom:10px;">
                            Attach {{ $assignment->submission_type === 'file' ? 'File' : 'Files' }} <span class="required">*</span>
                        </label>
                        <div class="assess-dropzone" id="assignDropzone">
                            <input type="file"
                                   id="assignmentFileInput"
                                   name="files[]"
                                   {{ $assignment->submission_type === 'file' ? '' : 'multiple' }}
                                   required>
                            <div class="assess-dropzone-icon"><i class="fa-solid fa-cloud-arrow-up"></i></div>
                            <strong>Click to browse or drag &amp; drop {{ $assignment->submission_type === 'file' ? 'your file' : 'your files' }} here</strong>
                            <small>
                                {{ $assignment->submission_type === 'file' ? 'Attach 1 file.' : 'You may attach one or more files.' }}
                                Max {{ $maxUploadMb }} MB per file.
                            </small>
                        </div>

                        <div class="assess-file-list" id="assignFileList"></div>

                        @if($errors->has('files'))
                            <span class="field-error" style="display:block;margin-top:8px;">{{ $errors->first('files') }}</span>
                        @endif
                        @foreach($errors->get('files.*') as $messages)
                            @foreach((array) $messages as $message)
                                <span class="field-error" style="display:block;margin-top:6px;">{{ $message }}</span>
                            @endforeach
                        @endforeach
                    @endif

                    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-top:22px;padding-top:18px;border-top:1px solid var(--assess-border);">
                        <a href="{{ route('student.courses.assignments.show', [$course, $assignment]) }}" class="btn btn-secondary">
                            <i class="fa-solid fa-xmark"></i> Cancel
                        </a>
                        <button type="submit" class="btn btn-primary" style="padding:11px 24px;font-weight:800;">
                            <i class="fa-solid fa-paper-plane"></i> {{ $existingSubmission ? 'Update Submission' : 'Submit Assignment' }}
                        </button>
                    </div>
                </form>
            </div>
        </section>

        {{-- Right: Instructions & Deadline Reference --}}
        <aside class="assess-sidebar">
            @if($effectiveDeadline)
                <div class="assess-side-card">
                    <div class="assess-side-head">
                        <h3><i class="fa-solid fa-clock"></i> Deadline</h3>
                    </div>
                    <div class="assess-side-body">
                        <strong style="display:block;font-size:.95rem;color:var(--assess-text);">
                            {{ $effectiveDeadline->format('l, M j, Y') }}
                        </strong>
                        <span style="display:block;margin-top:3px;font-size:.82rem;color:#60a5fa;font-weight:700;">
                            {{ $effectiveDeadline->format('g:i A') }}
                        </span>
                        <p style="margin:10px 0 0;font-size:.74rem;color:var(--assess-muted);line-height:1.5;">
                            Submit before the deadline. Overdue assignments are closed to new submissions.
                        </p>
                    </div>
                </div>
            @endif

            <div class="assess-side-card">
                <div class="assess-side-head">
                    <h3><i class="fa-solid fa-list-check"></i> Instructions</h3>
                </div>
                <div class="assess-side-body">
                    @if($instructionsText !== '')
                        <div style="font-size:.82rem;line-height:1.65;color:var(--assess-text);white-space:pre-line;max-height:320px;overflow-y:auto;">{{ $instructionsText }}</div>
                    @else
                        <p style="margin:0;font-size:.8rem;color:var(--assess-muted);">Follow your instructor's prompt and attach your completed work.</p>
                    @endif
                </div>
            </div>
        </aside>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const textarea = document.getElementById('submissionText');
        const wordCounter = document.getElementById('assignWordCount');
        if (textarea && wordCounter) {
            const syncCount = () => {
                const text = textarea.value.trim();
                const words = text === '' ? 0 : text.split(/\s+/).length;
                wordCounter.textContent = `${words} ${words === 1 ? 'word' : 'words'} · ${textarea.value.length} chars`;
            };
            textarea.addEventListener('input', syncCount);
            syncCount();
        }

        const fileInput = document.getElementById('assignmentFileInput');
        const dropzone = document.getElementById('assignDropzone');
        const fileList = document.getElementById('assignFileList');

        if (fileInput && dropzone && fileList) {
            const renderFiles = () => {
                fileList.innerHTML = '';
                [...fileInput.files].forEach((file) => {
                    const sizeKb = file.size / 1024;
                    const sizeLabel = sizeKb >= 1024
                        ? (sizeKb / 1024).toFixed(2) + ' MB'
                        : Math.max(1, Math.round(sizeKb)) + ' KB';
                    const row = document.createElement('div');
                    row.className = 'assess-file-item';
                    row.innerHTML = `<span><i class="fa-solid fa-file-lines" style="color:#60a5fa;margin-right:8px;"></i>${file.name.replace(/</g, '&lt;')}</span><small>${sizeLabel}</small>`;
                    fileList.appendChild(row);
                });
            };

            fileInput.addEventListener('change', renderFiles);
            ['dragenter', 'dragover'].forEach((evt) => {
                dropzone.addEventListener(evt, () => dropzone.classList.add('is-dragover'));
            });
            ['dragleave', 'drop'].forEach((evt) => {
                dropzone.addEventListener(evt, () => dropzone.classList.remove('is-dragover'));
            });
        }
    });
</script>
@endsection
