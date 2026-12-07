@extends('layouts.instructor')

@section('title', 'F2F Manual Grading — '.$class->code)

@php
    $activeNav = 'gradebook';
    $wwCount = $f2fItems->where('component', 'ww')->count();
    $ptCount = $f2fItems->where('component', 'pt')->count();
    $qaCount = $f2fItems->where('component', 'qa')->count();
@endphp

@push('styles')
<style>
    .f2f-notice {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
        padding: 13px 16px;
        border-radius: 12px;
        border: 1px solid var(--dash-line);
        background: var(--dash-surface-raised);
        font-size: .82rem;
        line-height: 1.5;
        color: var(--dash-text);
    }
    .f2f-notice i {
        color: var(--dash-cyan, #62c9f5);
        margin-right: 6px;
    }

    /* Quick add templates */
    .f2f-templates {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 7px;
        margin-bottom: 14px;
    }
    .f2f-templates-label {
        font-size: .7rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .06em;
        color: var(--dash-muted);
        margin-right: 2px;
    }
    .f2f-tpl-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 11px;
        border-radius: 999px;
        border: 1px solid var(--dash-line);
        background: var(--dash-surface-raised);
        color: var(--dash-text);
        font-size: .73rem;
        font-weight: 700;
        cursor: pointer;
        transition: border-color .15s, background .15s, color .15s;
    }
    .f2f-tpl-btn:hover {
        border-color: var(--dash-cyan, #62c9f5);
        background: rgba(77, 143, 240, .14);
        color: var(--dash-cyan, #62c9f5);
    }

    .f2f-form-grid {
        display: grid;
        grid-template-columns: 2fr 1.15fr 1.25fr .8fr 1fr 1fr;
        gap: 10px;
    }
    .f2f-form-grid .form-group {
        margin: 0;
    }
    .f2f-form-grid label {
        display: block;
        font-size: .73rem;
        font-weight: 700;
        color: var(--dash-muted);
        margin-bottom: 5px;
    }

    /* Toolbar inside matrix panel head */
    .f2f-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        width: 100%;
    }
    .f2f-toolbar-controls {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
    }
    .f2f-filter-pills {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 3px;
        border-radius: 10px;
        border: 1px solid var(--dash-line);
        background: var(--dash-bg);
    }
    body.light-mode .f2f-filter-pills {
        background: #f1f5f9;
    }
    .f2f-filter-pill {
        border: 0;
        background: transparent;
        color: var(--dash-muted);
        font-size: .72rem;
        font-weight: 750;
        padding: 5px 10px;
        border-radius: 7px;
        cursor: pointer;
        transition: background .15s, color .15s;
    }
    .f2f-filter-pill.is-active {
        background: linear-gradient(135deg, #2449c6, #173aa8);
        color: #ffffff;
    }
    .f2f-search-wrap {
        position: relative;
        min-width: 220px;
    }
    .f2f-search-wrap i {
        position: absolute;
        left: 11px;
        top: 50%;
        transform: translateY(-50%);
        font-size: .76rem;
        color: var(--dash-muted);
        pointer-events: none;
    }
    .f2f-search-wrap input {
        padding-left: 32px !important;
        min-height: 34px;
        font-size: .8rem;
    }

    /* F2F item pills strip (with Edit + Delete) */
    .f2f-item-strip {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 14px;
    }
    .f2f-item-pill {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 6px 11px;
        border-radius: 10px;
        font-size: .76rem;
        background: var(--dash-surface-raised);
        border: 1px solid var(--dash-line);
        color: var(--dash-text);
    }
    .f2f-item-pill small {
        color: var(--dash-muted);
        margin-left: 4px;
        font-weight: 600;
    }
    .f2f-pill-actions {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        margin-left: 4px;
        padding-left: 6px;
        border-left: 1px solid var(--dash-line);
    }
    .f2f-pill-btn {
        display: inline-grid;
        place-items: center;
        width: 24px;
        height: 24px;
        border-radius: 6px;
        border: 0;
        background: transparent;
        color: var(--dash-muted);
        cursor: pointer;
        font-size: .74rem;
        transition: background .15s, color .15s;
    }
    .f2f-pill-btn:hover {
        background: rgba(77, 143, 240, .16);
        color: var(--dash-cyan, #62c9f5);
    }
    .f2f-pill-btn--del:hover {
        background: rgba(244, 63, 94, .16);
        color: var(--dash-status-danger, #fda4af);
    }

    /* Spreadsheet table */
    .f2f-table-wrap {
        border: 1px solid var(--dash-line);
        border-radius: 12px;
        overflow: auto;
        max-height: 68vh;
    }
    .f2f-matrix-table {
        margin-bottom: 0;
        border-collapse: separate;
        border-spacing: 0;
        width: 100%;
    }
    .f2f-matrix-table thead th {
        position: sticky;
        top: 0;
        z-index: 3;
        vertical-align: top;
        padding: 11px 12px !important;
        white-space: nowrap;
    }
    .f2f-matrix-table td {
        vertical-align: middle;
        padding: 10px 12px !important;
    }
    .f2f-sticky-col {
        position: sticky;
        left: 0;
        z-index: 2;
        min-width: 215px;
        background: var(--dash-surface) !important;
        box-shadow: 4px 0 12px rgba(2, 6, 18, .16);
    }
    .f2f-matrix-table thead th.f2f-sticky-col {
        z-index: 5;
        background: linear-gradient(135deg, #2449c6, #173aa8) !important;
        vertical-align: middle;
    }
    body.light-mode .f2f-sticky-col {
        background: #ffffff !important;
        box-shadow: 4px 0 12px rgba(31, 52, 88, .08);
    }
    .f2f-student-cell {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .f2f-avatar {
        width: 32px;
        height: 32px;
        border-radius: 9px;
        display: grid;
        place-items: center;
        flex: 0 0 32px;
        font-size: .74rem;
        font-weight: 800;
        color: #ffffff;
        background: linear-gradient(135deg, #4d8ff0, #2449c6);
    }
    .f2f-student-name {
        font-weight: 700;
        font-size: .83rem;
        color: var(--dash-text);
        line-height: 1.25;
    }
    .f2f-student-id {
        font-size: .7rem;
        color: var(--dash-muted);
    }

    /* Column header details + bulk buttons */
    .f2f-col-title {
        font-weight: 750;
        font-size: .8rem;
        color: #ffffff;
        max-width: 155px;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .f2f-col-meta {
        display: flex;
        align-items: center;
        gap: 5px;
        margin-top: 4px;
        font-size: .68rem;
        color: rgba(219, 234, 254, .9);
    }
    .f2f-col-stats {
        margin-top: 4px;
        font-size: .66rem;
        color: rgba(191, 219, 254, .82);
        font-variant-numeric: tabular-nums;
    }
    .f2f-col-tools {
        display: flex;
        gap: 4px;
        margin-top: 6px;
    }
    .f2f-col-tool-btn {
        border: 1px solid rgba(255, 255, 255, .24);
        background: rgba(255, 255, 255, .10);
        color: #ffffff;
        font-size: .62rem;
        font-weight: 700;
        padding: 2px 6px;
        border-radius: 5px;
        cursor: pointer;
        transition: background .14s;
    }
    .f2f-col-tool-btn:hover {
        background: rgba(255, 255, 255, .24);
    }

    /* Cells */
    .f2f-cell {
        display: flex;
        flex-direction: column;
        gap: 4px;
        width: 122px;
    }
    .f2f-score-input {
        width: 100%;
        padding: 6px 9px !important;
        font-size: .84rem !important;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        text-align: right;
        border-radius: 8px !important;
    }
    .f2f-score-input:focus {
        border-color: var(--dash-cyan, #62c9f5) !important;
        box-shadow: 0 0 0 3px rgba(98, 201, 245, .22);
    }
    .f2f-score-input.is-invalid {
        border-color: #fb7185 !important;
        background: rgba(244, 63, 94, .14) !important;
    }
    .f2f-cell.is-excused .f2f-score-input {
        border-color: rgba(98, 201, 245, .4) !important;
        opacity: .6;
    }
    .f2f-cell.is-missing .f2f-score-input {
        border-color: rgba(251, 113, 133, .45) !important;
        opacity: .6;
    }
    .f2f-status-select {
        width: 100%;
        padding: 3px 6px !important;
        font-size: .69rem !important;
        font-weight: 600;
        border-radius: 6px !important;
        border: 1px solid var(--dash-line) !important;
        opacity: .88;
    }

    .f2f-comp-badge {
        display: inline-block;
        padding: 1px 6px;
        border-radius: 999px;
        font-weight: 800;
        font-size: .62rem;
        letter-spacing: .04em;
    }
    .f2f-comp-ww { background: rgba(96, 165, 250, .24); color: #dbeafe; }
    .f2f-comp-pt { background: rgba(52, 211, 153, .24); color: #d1fae5; }
    .f2f-comp-qa { background: rgba(251, 191, 36, .26); color: #fef3c7; }
    .f2f-item-pill .f2f-comp-ww { color: var(--dash-status-info, #93c5fd); }
    .f2f-item-pill .f2f-comp-pt { color: var(--dash-status-active, #6ee7b7); }
    .f2f-item-pill .f2f-comp-qa { color: var(--dash-warning, #fbbf24); }

    .f2f-calc-col {
        text-align: center;
        white-space: nowrap;
        font-size: .82rem;
        font-variant-numeric: tabular-nums;
    }
    .f2f-prelim-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 58px;
        padding: 4px 10px;
        border-radius: 999px;
        font-weight: 800;
        font-size: .8rem;
        font-variant-numeric: tabular-nums;
        background: rgba(77, 143, 240, .16);
        color: var(--dash-status-info, #93c5fd);
    }
    .f2f-prelim-pill.is-high {
        background: rgba(16, 185, 129, .16);
        color: var(--dash-status-active, #6ee7b7);
    }
    .f2f-prelim-pill.is-low {
        background: rgba(244, 63, 94, .16);
        color: var(--dash-status-danger, #fda4af);
    }
    .f2f-prelim-pill.is-empty {
        background: rgba(148, 163, 184, .14);
        color: var(--dash-muted);
    }

    /* Sticky bottom save bar */
    .f2f-save-bar {
        position: sticky;
        bottom: 12px;
        z-index: 10;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
        margin-top: 16px;
        padding: 12px 16px;
        border-radius: 12px;
        border: 1px solid var(--dash-line);
        background: var(--dash-surface-raised);
        box-shadow: 0 12px 30px rgba(2, 6, 18, .28);
    }
    body.light-mode .f2f-save-bar {
        box-shadow: 0 10px 26px rgba(31, 52, 88, .12);
    }
    .f2f-save-hint {
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: .78rem;
        color: var(--dash-muted);
    }
    .f2f-dirty-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: .72rem;
        font-weight: 800;
        background: rgba(251, 191, 36, .16);
        color: var(--dash-warning, #fbbf24);
    }
    .f2f-save-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    /* Edit F2F Item Modal */
    .f2f-modal-backdrop {
        position: fixed;
        inset: 0;
        z-index: 1500;
        display: none;
        place-items: center;
        padding: 18px;
        background: rgba(4, 9, 20, .66);
        backdrop-filter: blur(4px);
    }
    .f2f-modal-backdrop.is-open {
        display: grid;
    }
    .f2f-modal {
        width: min(520px, 100%);
        border-radius: 14px;
        border: 1px solid var(--dash-line);
        background: var(--dash-surface);
        color: var(--dash-text);
        box-shadow: 0 24px 60px rgba(0, 0, 0, .45);
        overflow: hidden;
    }
    .f2f-modal-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 14px 18px;
        border-bottom: 1px solid var(--dash-line);
        background: linear-gradient(90deg, rgba(77, 143, 240, .12), transparent);
    }
    .f2f-modal-head h4 {
        margin: 0;
        font-size: .92rem;
        font-weight: 800;
        color: var(--dash-text);
    }
    .f2f-modal-body {
        padding: 18px;
        display: grid;
        gap: 12px;
    }
    .f2f-modal-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }
    .f2f-modal-foot {
        display: flex;
        justify-content: flex-end;
        gap: 8px;
        padding: 12px 18px;
        border-top: 1px solid var(--dash-line);
    }

    .f2f-col-hidden {
        display: none !important;
    }

    @media (max-width: 1120px) {
        .f2f-form-grid { grid-template-columns: repeat(3, 1fr); }
    }
    @media (max-width: 720px) {
        .f2f-form-grid { grid-template-columns: 1fr 1fr; }
        .f2f-modal-grid { grid-template-columns: 1fr; }
        .f2f-sticky-col { min-width: 155px; }
    }
    @media (max-width: 520px) {
        .f2f-form-grid { grid-template-columns: 1fr; }
    }
</style>
@endpush

@section('content')
<div class="user-page">
    <x-user-page-header
        title="{{ $class->course?->title ?? $class->code }} — Face-to-Face (F2F) Manual Grading"
        subtitle="Create in-person assessments, encode raw scores in a spreadsheet grid, and auto-compute preliminary WW/PT/QA grades alongside Online LMS scores."
        icon="fa-chalkboard-user"
        kicker="Class {{ $class->code }}"
    >
        <x-slot name="actions">
            <a href="{{ route('instructor.classes.gradebook.index', $class) }}" class="btn btn-secondary">
                <i class="fa-solid fa-table"></i> Gradebook
            </a>
            <a href="{{ route('instructor.classes.gradebook.sheet.show', $class) }}" class="btn btn-secondary">
                <i class="fa-solid fa-table-list"></i> Grade Sheet
            </a>
            <a href="{{ route('instructor.classes.grading.f2f.export', $class) }}" class="btn btn-secondary">
                <i class="fa-solid fa-file-csv"></i> Export CSV
            </a>
        </x-slot>
    </x-user-page-header>

    @if(session('success'))
        <div class="alert alert-success" role="status">
            <i class="fa-solid fa-circle-check"></i> {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger" role="alert">
            <strong>Please check the encoded values:</strong>
            <ul style="margin:6px 0 0 18px;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if(! $canEdit)
        <div class="alert alert-info">
            <i class="fa-solid fa-lock"></i>
            This class's Grade Sheet is currently <strong>{{ $sheet?->statusLabel() }}</strong>. F2F scores are frozen for Academic Affairs review or publication.
        </div>
    @endif

    {{-- Summary KPIs --}}
    <div class="user-stat-grid">
        <x-user-stat-card label="Active Students" :value="$enrollments->count()" icon="fa-users" trend="Enrolled in class" />
        <x-user-stat-card label="F2F Items" :value="$f2fItems->count()" icon="fa-pen-to-square" :trend="$onlineItemCount.' online item(s)'" :footer="'WW '.$wwCount.' · PT '.$ptCount.' · QA '.$qaCount" />
        <x-user-stat-card label="F2F Average" :value="$f2fAverage !== null ? number_format($f2fAverage, 1).'%' : '—'" icon="fa-chalkboard-user" trend="Encoded in-person" />
        <x-user-stat-card label="Online Average" :value="$onlineAverage !== null ? number_format($onlineAverage, 1).'%' : '—'" icon="fa-laptop" :trend="'WW '.$effectiveScheme->ww_weight.' / PT '.$effectiveScheme->pt_weight.' / QA '.$effectiveScheme->qa_weight" />
    </div>

    {{-- Notice on AA Official Grades + Scheme --}}
    <div class="f2f-notice">
        <div>
            <i class="fa-solid fa-circle-info"></i>
            Computed values are <strong>preliminary LMS grades</strong> combining F2F + Online items using
            <strong>WW {{ $effectiveScheme->ww_weight }}% · PT {{ $effectiveScheme->pt_weight }}% · QA {{ $effectiveScheme->qa_weight }}%</strong>.
            Official final grades are approved and published by Academic Affairs (AA).
        </div>
        <a href="{{ route('instructor.classes.gradebook.scheme.edit', $class) }}" class="btn btn-secondary btn-sm">
            <i class="fa-solid fa-sliders"></i> {{ $scheme ? 'Edit Scheme' : 'Configure Scheme' }}
        </a>
    </div>

    {{-- Add New F2F Assessment Form --}}
    @if($canEdit)
        <div class="user-panel">
            <div class="user-panel-head">
                <h3><i class="fa-solid fa-plus-circle"></i> Add Face-to-Face (F2F) Assessment Item</h3>
            </div>
            <div class="user-panel-body">
                <div class="f2f-templates" aria-label="Quick F2F templates">
                    <span class="f2f-templates-label"><i class="fa-solid fa-bolt"></i> Quick fill:</span>
                    <button type="button" class="f2f-tpl-btn" data-tpl-title="F2F Quiz {{ $wwCount + 1 }}" data-tpl-comp="ww" data-tpl-type="quiz" data-tpl-max="20">Quiz (20 pts · WW)</button>
                    <button type="button" class="f2f-tpl-btn" data-tpl-title="Lab Practical {{ $ptCount + 1 }}" data-tpl-comp="pt" data-tpl-type="project" data-tpl-max="50">Lab Practical (50 pts · PT)</button>
                    <button type="button" class="f2f-tpl-btn" data-tpl-title="Recitation {{ $ptCount + 1 }}" data-tpl-comp="pt" data-tpl-type="participation" data-tpl-max="10">Recitation (10 pts · PT)</button>
                    <button type="button" class="f2f-tpl-btn" data-tpl-title="Written Exam {{ $qaCount + 1 }}" data-tpl-comp="qa" data-tpl-type="exam" data-tpl-max="100">Paper Exam (100 pts · QA)</button>
                    <button type="button" class="f2f-tpl-btn" data-tpl-title="F2F Attendance {{ $ptCount + 1 }}" data-tpl-comp="pt" data-tpl-type="attendance" data-tpl-max="10">Attendance (10 pts · PT)</button>
                </div>

                <form method="POST" action="{{ route('instructor.classes.grading.f2f.items.store', $class) }}">
                    @csrf
                    <div class="f2f-form-grid">
                        <div class="form-group">
                            <label for="f2f_title">Assessment Title</label>
                            <input id="f2f_title" name="title" type="text" class="form-control" required maxlength="255"
                                   value="{{ old('title') }}"
                                   placeholder="e.g. F2F Quiz 1, Lab Practical, Recitation, Midterm Paper Exam">
                        </div>
                        <div class="form-group">
                            <label for="f2f_component">Grading Component</label>
                            <select id="f2f_component" name="component" class="form-control" required>
                                <option value="ww" @selected(old('component', 'ww') === 'ww')>Written Works (WW)</option>
                                <option value="pt" @selected(old('component') === 'pt')>Performance Tasks (PT)</option>
                                <option value="qa" @selected(old('component') === 'qa')>Quarterly Assessment (QA)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="f2f_type">Activity Type</label>
                            <select id="f2f_type" name="item_type" class="form-control" required>
                                <option value="quiz" @selected(old('item_type', 'quiz') === 'quiz')>Quiz / Seatwork</option>
                                <option value="exam" @selected(old('item_type') === 'exam')>Written / Practical Exam</option>
                                <option value="project" @selected(old('item_type') === 'project')>Lab / Project / Output</option>
                                <option value="participation" @selected(old('item_type') === 'participation')>Recitation / Participation</option>
                                <option value="attendance" @selected(old('item_type') === 'attendance')>F2F Attendance Score</option>
                                <option value="assignment" @selected(old('item_type') === 'assignment')>Written Assignment</option>
                                <option value="other" @selected(old('item_type') === 'other')>Other F2F Activity</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="f2f_max_points">Max Points (HPS)</label>
                            <input id="f2f_max_points" name="max_points" type="number" step="0.5" min="1" max="1000"
                                   class="form-control" required value="{{ old('max_points', 20) }}">
                        </div>
                        <div class="form-group">
                            <label for="f2f_due_date">Session Date</label>
                            <input id="f2f_due_date" name="due_date" type="date" class="form-control" value="{{ old('due_date', now()->toDateString()) }}">
                        </div>
                        <div class="form-group" style="display:flex;align-items:flex-end;">
                            <button type="submit" class="btn btn-primary" style="width:100%;">
                                <i class="fa-solid fa-plus"></i> Add F2F Item
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Spreadsheet Score Matrix --}}
    <div class="user-panel">
        <div class="user-panel-head">
            <div class="f2f-toolbar">
                <h3><i class="fa-solid fa-table-cells"></i> Manual F2F Score Sheet &amp; Live Auto-Computation</h3>
                <div class="f2f-toolbar-controls">
                    @if($f2fItems->isNotEmpty())
                        <div class="f2f-filter-pills" role="group" aria-label="Filter by component">
                            <button type="button" class="f2f-filter-pill is-active" data-comp-filter="all">All ({{ $f2fItems->count() }})</button>
                            <button type="button" class="f2f-filter-pill" data-comp-filter="ww">WW ({{ $wwCount }})</button>
                            <button type="button" class="f2f-filter-pill" data-comp-filter="pt">PT ({{ $ptCount }})</button>
                            <button type="button" class="f2f-filter-pill" data-comp-filter="qa">QA ({{ $qaCount }})</button>
                        </div>
                    @endif
                    <div class="f2f-search-wrap">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input type="text" id="f2fStudentSearch" class="form-control" placeholder="Filter student name or ID...">
                    </div>
                </div>
            </div>
        </div>

        <div class="user-panel-body">
            @if($f2fItems->isEmpty())
                <div class="user-empty">
                    <i class="fa-solid fa-pen-ruler"></i>
                    <h3>No Face-to-Face (F2F) assessment items yet</h3>
                    <p>Use a quick-fill button or add your first F2F quiz, recitation, lab practical, or written exam above to start encoding scores.</p>
                </div>
            @else
                {{-- Manage F2F items strip (separate from score form to avoid nested forms) --}}
                @if($canEdit)
                    <div class="f2f-item-strip">
                        @foreach($f2fItems as $item)
                            @php
                                $hpsClean = rtrim(rtrim(number_format((float) $item->max_points, 2, '.', ''), '0'), '.');
                            @endphp
                            <div class="f2f-item-pill" data-pill-comp="{{ $item->component }}">
                                <span class="f2f-comp-badge f2f-comp-{{ $item->component }}">{{ strtoupper((string) $item->component) }}</span>
                                <span>
                                    <strong>{{ $item->title }}</strong>
                                    <small>{{ $hpsClean }} pts{{ $item->due_date ? ' · '.$item->due_date->format('M j') : '' }}</small>
                                </span>
                                <span class="f2f-pill-actions">
                                    <button type="button"
                                            class="f2f-pill-btn f2f-edit-item-btn"
                                            title="Edit F2F item"
                                            aria-label="Edit {{ $item->title }}"
                                            data-update-url="{{ route('instructor.classes.grading.f2f.items.update', [$class, $item]) }}"
                                            data-title="{{ $item->title }}"
                                            data-component="{{ $item->component }}"
                                            data-item-type="{{ $item->item_type }}"
                                            data-max-points="{{ $hpsClean }}"
                                            data-due-date="{{ $item->due_date?->format('Y-m-d') ?? '' }}">
                                        <i class="fa-solid fa-pen"></i>
                                    </button>
                                    <form method="POST" action="{{ route('instructor.classes.grading.f2f.items.destroy', [$class, $item]) }}"
                                          onsubmit="return confirm('Remove F2F item \"{{ addslashes($item->title) }}\" and its encoded scores?');" style="margin:0;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="f2f-pill-btn f2f-pill-btn--del" title="Remove F2F item" aria-label="Remove {{ $item->title }}">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    </form>
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif

                <form method="POST" action="{{ route('instructor.classes.grading.f2f.scores.save', $class) }}" id="f2fMatrixForm">
                    @csrf
                    <input type="hidden" name="recompute_sheet" id="recomputeSheetInput" value="0">

                    <div class="f2f-table-wrap">
                        <table class="table f2f-matrix-table" id="f2fMatrixTable">
                            <thead>
                                <tr>
                                    <th class="f2f-sticky-col">Student ({{ $enrollments->count() }})</th>
                                    @foreach($f2fItems as $item)
                                        @php
                                            $hps = rtrim(rtrim(number_format((float) $item->max_points, 2, '.', ''), '0'), '.');
                                        @endphp
                                        <th style="min-width:146px;" data-item-col="{{ $item->id }}" data-col-comp="{{ $item->component }}">
                                            <div class="f2f-col-title" title="{{ $item->title }}">{{ $item->title }}</div>
                                            <div class="f2f-col-meta">
                                                <span class="f2f-comp-badge f2f-comp-{{ $item->component }}">{{ strtoupper((string) $item->component) }}</span>
                                                <span>HPS: {{ $hps }}</span>
                                            </div>
                                            <div class="f2f-col-stats" data-col-stat="{{ $item->id }}">Avg: —</div>
                                            @if($canEdit && $enrollments->isNotEmpty())
                                                <div class="f2f-col-tools">
                                                    <button type="button" class="f2f-col-tool-btn" data-col-action="perfect" data-item-id="{{ $item->id }}" data-max="{{ (float) $item->max_points }}" title="Set full HPS for visible empty cells">Full</button>
                                                    <button type="button" class="f2f-col-tool-btn" data-col-action="fill" data-item-id="{{ $item->id }}" data-max="{{ (float) $item->max_points }}" data-title="{{ $item->title }}" title="Batch-fill a score for visible rows">Batch</button>
                                                    <button type="button" class="f2f-col-tool-btn" data-col-action="clear" data-item-id="{{ $item->id }}" title="Clear visible scores in this column">Clear</button>
                                                </div>
                                            @endif
                                        </th>
                                    @endforeach
                                    <th class="f2f-calc-col">F2F %</th>
                                    <th class="f2f-calc-col">Online %</th>
                                    <th class="f2f-calc-col">WW %</th>
                                    <th class="f2f-calc-col">PT %</th>
                                    <th class="f2f-calc-col">QA %</th>
                                    <th class="f2f-calc-col">Preliminary</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($enrollments as $enrollment)
                                    @php
                                        $student = $enrollment->student;
                                        $sid = $enrollment->student_id;
                                        $sGrades = $gradesByStudent->get($sid, collect());
                                        $calc = $computed[$sid] ?? [];
                                        $f2fPct = $calc['modality_breakdown']['f2f']['percent'] ?? null;
                                        $onlinePct = $calc['modality_breakdown']['online']['percent'] ?? null;
                                        $prelim = $calc['provisional_grade'] ?? ($calc['final_grade'] ?? null);
                                        $fullName = $student?->full_name ?: ($student?->name ?? 'Student #'.$sid);
                                        $initials = strtoupper(substr(trim($fullName), 0, 1));
                                        $prelimClass = $prelim === null ? 'is-empty' : ($prelim >= 85 ? 'is-high' : ($prelim < 75 ? 'is-low' : ''));
                                    @endphp
                                    <tr class="f2f-student-row"
                                        data-student-id="{{ $sid }}"
                                        data-search="{{ strtolower($fullName.' '.($student?->identifier ?? '')) }}">
                                        <td class="f2f-sticky-col">
                                            <div class="f2f-student-cell">
                                                <span class="f2f-avatar" aria-hidden="true">{{ $initials }}</span>
                                                <div>
                                                    <div class="f2f-student-name">{{ $fullName }}</div>
                                                    <div class="f2f-student-id">{{ $student?->identifier ?? 'ID #'.$sid }}</div>
                                                </div>
                                            </div>
                                        </td>

                                        @foreach($f2fItems as $item)
                                            @php
                                                $grade = $sGrades->get($item->id);
                                                $statusVal = $grade?->status ?? 'graded';
                                                $pointsVal = ($grade && $grade->points !== null) ? rtrim(rtrim(number_format((float) $grade->points, 2, '.', ''), '0'), '.') : '';
                                                $cellStateClass = $statusVal === 'excused' ? 'is-excused' : ($statusVal === 'missing' ? 'is-missing' : '');
                                            @endphp
                                            <td data-item-col="{{ $item->id }}" data-col-comp="{{ $item->component }}">
                                                <div class="f2f-cell {{ $cellStateClass }}">
                                                    <input type="number"
                                                           name="scores[{{ $sid }}][{{ $item->id }}]"
                                                           value="{{ old("scores.{$sid}.{$item->id}", $pointsVal) }}"
                                                           step="0.5"
                                                           min="0"
                                                           max="{{ (float) $item->max_points }}"
                                                           data-student="{{ $sid }}"
                                                           data-item="{{ $item->id }}"
                                                           data-component="{{ $item->component }}"
                                                           data-max="{{ (float) $item->max_points }}"
                                                           class="form-control f2f-score-input"
                                                           placeholder="0–{{ rtrim(rtrim(number_format((float) $item->max_points, 2), '0'), '.') }}"
                                                           @disabled(! $canEdit || $statusVal !== 'graded')>
                                                    <select name="statuses[{{ $sid }}][{{ $item->id }}]"
                                                            data-student="{{ $sid }}"
                                                            data-item="{{ $item->id }}"
                                                            class="f2f-status-select"
                                                            @disabled(! $canEdit)>
                                                        <option value="graded" @selected($statusVal === 'graded')>Score</option>
                                                        <option value="excused" @selected($statusVal === 'excused')>Excused</option>
                                                        <option value="missing" @selected($statusVal === 'missing')>Missing</option>
                                                    </select>
                                                </div>
                                            </td>
                                        @endforeach

                                        <td class="f2f-calc-col"><strong data-live-f2f="{{ $sid }}">{{ $f2fPct !== null ? number_format($f2fPct, 1).'%' : '—' }}</strong></td>
                                        <td class="f2f-calc-col">{{ $onlinePct !== null ? number_format($onlinePct, 1).'%' : '—' }}</td>
                                        <td class="f2f-calc-col" data-live-ww="{{ $sid }}">{{ isset($calc['ww_percent']) && $calc['ww_percent'] !== null ? number_format($calc['ww_percent'], 1).'%' : '—' }}</td>
                                        <td class="f2f-calc-col" data-live-pt="{{ $sid }}">{{ isset($calc['pt_percent']) && $calc['pt_percent'] !== null ? number_format($calc['pt_percent'], 1).'%' : '—' }}</td>
                                        <td class="f2f-calc-col" data-live-qa="{{ $sid }}">{{ isset($calc['qa_percent']) && $calc['qa_percent'] !== null ? number_format($calc['qa_percent'], 1).'%' : '—' }}</td>
                                        <td class="f2f-calc-col">
                                            <span class="f2f-prelim-pill {{ $prelimClass }}" data-live-prelim="{{ $sid }}">
                                                {{ $prelim !== null ? number_format($prelim, 2) : '—' }}
                                            </span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ $f2fItems->count() + 7 }}" style="text-align:center;padding:24px;color:var(--dash-muted);">
                                            No active enrolled students in this class yet.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if($canEdit && $enrollments->isNotEmpty())
                        <div class="f2f-save-bar">
                            <div class="f2f-save-hint">
                                <span><i class="fa-solid fa-keyboard"></i> Tip: Press <strong>Enter</strong> or <strong>↑ / ↓</strong> to move down a column like Excel.</span>
                                <span id="f2fDirtyBadge" class="f2f-dirty-pill" hidden>
                                    <i class="fa-solid fa-circle-dot"></i> Unsaved changes
                                </span>
                            </div>
                            <div class="f2f-save-actions">
                                <button type="submit" class="btn btn-secondary" onclick="document.getElementById('recomputeSheetInput').value='0';">
                                    <i class="fa-solid fa-floppy-disk"></i> Save F2F Scores
                                </button>
                                <button type="submit" class="btn btn-primary" onclick="document.getElementById('recomputeSheetInput').value='1';">
                                    <i class="fa-solid fa-calculator"></i> Save &amp; Compute Grade Sheet
                                </button>
                            </div>
                        </div>
                    @endif
                </form>
            @endif
        </div>
    </div>
</div>

{{-- Edit F2F Item Modal --}}
@if($canEdit && $f2fItems->isNotEmpty())
<div class="f2f-modal-backdrop" id="f2fEditModal" role="dialog" aria-modal="true" aria-labelledby="f2fEditModalTitle">
    <div class="f2f-modal">
        <div class="f2f-modal-head">
            <h4 id="f2fEditModalTitle"><i class="fa-solid fa-pen"></i> Edit F2F Assessment Item</h4>
            <button type="button" class="f2f-pill-btn" id="f2fEditModalClose" aria-label="Close modal">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <form method="POST" id="f2fEditForm">
            @csrf
            @method('PUT')
            <div class="f2f-modal-body">
                <div class="form-group" style="margin:0;">
                    <label for="edit_f2f_title" style="display:block;font-size:.75rem;font-weight:700;color:var(--dash-muted);margin-bottom:5px;">Assessment Title</label>
                    <input id="edit_f2f_title" name="title" type="text" class="form-control" required maxlength="255">
                </div>
                <div class="f2f-modal-grid">
                    <div class="form-group" style="margin:0;">
                        <label for="edit_f2f_component" style="display:block;font-size:.75rem;font-weight:700;color:var(--dash-muted);margin-bottom:5px;">Component</label>
                        <select id="edit_f2f_component" name="component" class="form-control" required>
                            <option value="ww">Written Works (WW)</option>
                            <option value="pt">Performance Tasks (PT)</option>
                            <option value="qa">Quarterly Assessment (QA)</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin:0;">
                        <label for="edit_f2f_type" style="display:block;font-size:.75rem;font-weight:700;color:var(--dash-muted);margin-bottom:5px;">Activity Type</label>
                        <select id="edit_f2f_type" name="item_type" class="form-control" required>
                            <option value="quiz">Quiz / Seatwork</option>
                            <option value="exam">Written / Practical Exam</option>
                            <option value="project">Lab / Project / Output</option>
                            <option value="participation">Recitation / Participation</option>
                            <option value="attendance">F2F Attendance Score</option>
                            <option value="assignment">Written Assignment</option>
                            <option value="other">Other F2F Activity</option>
                        </select>
                    </div>
                </div>
                <div class="f2f-modal-grid">
                    <div class="form-group" style="margin:0;">
                        <label for="edit_f2f_max" style="display:block;font-size:.75rem;font-weight:700;color:var(--dash-muted);margin-bottom:5px;">Max Points (HPS)</label>
                        <input id="edit_f2f_max" name="max_points" type="number" step="0.5" min="1" max="1000" class="form-control" required>
                    </div>
                    <div class="form-group" style="margin:0;">
                        <label for="edit_f2f_date" style="display:block;font-size:.75rem;font-weight:700;color:var(--dash-muted);margin-bottom:5px;">Session Date</label>
                        <input id="edit_f2f_date" name="due_date" type="date" class="form-control">
                    </div>
                </div>
            </div>
            <div class="f2f-modal-foot">
                <button type="button" class="btn btn-secondary btn-sm" id="f2fEditModalCancel">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-save"></i> Save Changes</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
(function () {
    // Quick-fill template buttons for adding a new F2F item
    document.querySelectorAll('.f2f-tpl-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const titleEl = document.getElementById('f2f_title');
            const compEl = document.getElementById('f2f_component');
            const typeEl = document.getElementById('f2f_type');
            const maxEl = document.getElementById('f2f_max_points');
            if (titleEl) { titleEl.value = btn.dataset.tplTitle || ''; titleEl.focus(); }
            if (compEl && btn.dataset.tplComp) compEl.value = btn.dataset.tplComp;
            if (typeEl && btn.dataset.tplType) typeEl.value = btn.dataset.tplType;
            if (maxEl && btn.dataset.tplMax) maxEl.value = btn.dataset.tplMax;
        });
    });

    // Edit F2F item modal
    const editModal = document.getElementById('f2fEditModal');
    const editForm = document.getElementById('f2fEditForm');
    if (editModal && editForm) {
        const closeEdit = function () { editModal.classList.remove('is-open'); };
        document.querySelectorAll('.f2f-edit-item-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                editForm.action = btn.dataset.updateUrl || '';
                document.getElementById('edit_f2f_title').value = btn.dataset.title || '';
                document.getElementById('edit_f2f_component').value = btn.dataset.component || 'ww';
                document.getElementById('edit_f2f_type').value = btn.dataset.itemType || 'quiz';
                document.getElementById('edit_f2f_max').value = btn.dataset.maxPoints || '20';
                document.getElementById('edit_f2f_date').value = btn.dataset.dueDate || '';
                editModal.classList.add('is-open');
                document.getElementById('edit_f2f_title').focus();
            });
        });
        document.getElementById('f2fEditModalClose')?.addEventListener('click', closeEdit);
        document.getElementById('f2fEditModalCancel')?.addEventListener('click', closeEdit);
        editModal.addEventListener('click', function (e) { if (e.target === editModal) closeEdit(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeEdit(); });
    }

    const searchInput = document.getElementById('f2fStudentSearch');
    const table = document.getElementById('f2fMatrixTable');
    const matrixForm = document.getElementById('f2fMatrixForm');
    const dirtyBadge = document.getElementById('f2fDirtyBadge');
    if (!table) return;

    const weights = {
        ww: {{ (float) $effectiveScheme->ww_weight }},
        pt: {{ (float) $effectiveScheme->pt_weight }},
        qa: {{ (float) $effectiveScheme->qa_weight }},
    };
    const nonF2fBase = @json($nonF2fBase);
    let isDirty = false;

    function markDirty() {
        isDirty = true;
        if (dirtyBadge) dirtyBadge.hidden = false;
    }

    if (matrixForm) {
        matrixForm.addEventListener('submit', function () {
            isDirty = false;
        });
    }

    window.addEventListener('beforeunload', function (e) {
        if (!isDirty) return;
        e.preventDefault();
        e.returnValue = '';
    });

    // Student filter
    if (searchInput) {
        searchInput.addEventListener('input', function () {
            const q = searchInput.value.trim().toLowerCase();
            table.querySelectorAll('.f2f-student-row').forEach(function (tr) {
                tr.style.display = (!q || (tr.dataset.search || '').includes(q)) ? '' : 'none';
            });
        });
    }

    // Component column filter (All / WW / PT / QA)
    document.querySelectorAll('.f2f-filter-pill').forEach(function (pill) {
        pill.addEventListener('click', function () {
            const target = pill.dataset.compFilter || 'all';
            document.querySelectorAll('.f2f-filter-pill').forEach(function (p) {
                p.classList.toggle('is-active', p === pill);
            });
            table.querySelectorAll('[data-col-comp]').forEach(function (cell) {
                const match = target === 'all' || cell.dataset.colComp === target;
                cell.classList.toggle('f2f-col-hidden', !match);
            });
            document.querySelectorAll('.f2f-item-pill[data-pill-comp]').forEach(function (itemPill) {
                const match = target === 'all' || itemPill.dataset.pillComp === target;
                itemPill.style.display = match ? '' : 'none';
            });
        });
    });

    function recalcColumnStats(itemId) {
        const statEl = table.querySelector('[data-col-stat="' + itemId + '"]');
        if (!statEl) return;

        const inputs = table.querySelectorAll('.f2f-score-input[data-item="' + itemId + '"]');
        let sum = 0;
        let count = 0;
        let total = inputs.length;
        let maxPts = 0;

        inputs.forEach(function (inp) {
            maxPts = Number(inp.dataset.max || maxPts);
            const sid = inp.dataset.student;
            const sel = table.querySelector('.f2f-status-select[data-student="' + sid + '"][data-item="' + itemId + '"]');
            const status = sel ? sel.value : 'graded';
            const valStr = inp.value.trim();
            const val = valStr === '' ? null : Number(valStr);

            if (status === 'graded' && val !== null && !isNaN(val) && val >= 0 && val <= maxPts) {
                sum += val;
                count++;
            }
        });

        statEl.textContent = count > 0
            ? 'Avg: ' + (sum / count).toFixed(1) + '/' + maxPts + ' · ' + count + '/' + total
            : '0/' + total + ' encoded';
    }

    function recalcAllColumns() {
        table.querySelectorAll('[data-col-stat]').forEach(function (el) {
            recalcColumnStats(el.dataset.colStat);
        });
    }

    function recalcRow(sid) {
        const row = table.querySelector('.f2f-student-row[data-student-id="' + sid + '"]');
        if (!row) return;

        const base = nonF2fBase[sid] || {
            ww: { earned: 0, possible: 0 },
            pt: { earned: 0, possible: 0 },
            qa: { earned: 0, possible: 0 },
        };

        const totals = {
            ww: { earned: Number(base.ww?.earned || 0), possible: Number(base.ww?.possible || 0) },
            pt: { earned: Number(base.pt?.earned || 0), possible: Number(base.pt?.possible || 0) },
            qa: { earned: Number(base.qa?.earned || 0), possible: Number(base.qa?.possible || 0) },
        };

        let f2fEarned = 0;
        let f2fPossible = 0;

        row.querySelectorAll('.f2f-score-input').forEach(function (inp) {
            const itemId = inp.dataset.item;
            const comp = inp.dataset.component || 'ww';
            const maxPts = Number(inp.dataset.max || 0);
            const sel = row.querySelector('.f2f-status-select[data-item="' + itemId + '"]');
            const status = sel ? sel.value : 'graded';

            const valStr = inp.value.trim();
            const val = valStr === '' ? null : Number(valStr);
            const invalid = status === 'graded' && val !== null && (isNaN(val) || val < 0 || val > maxPts);
            inp.classList.toggle('is-invalid', invalid);

            if (status === 'graded' && val !== null && !invalid && maxPts > 0) {
                f2fEarned += val;
                f2fPossible += maxPts;
                if (totals[comp]) {
                    totals[comp].earned += val;
                    totals[comp].possible += maxPts;
                }
            }
        });

        const f2fEl = row.querySelector('[data-live-f2f="' + sid + '"]');
        if (f2fEl) f2fEl.textContent = f2fPossible > 0 ? ((f2fEarned / f2fPossible) * 100).toFixed(1) + '%' : '—';

        let weightedSum = 0;
        let effectiveWeight = 0;

        ['ww', 'pt', 'qa'].forEach(function (c) {
            const el = row.querySelector('[data-live-' + c + '="' + sid + '"]');
            const pct = totals[c].possible > 0 ? (totals[c].earned / totals[c].possible) * 100 : null;
            if (el) el.textContent = pct !== null ? pct.toFixed(1) + '%' : '—';
            if (pct !== null && weights[c] > 0) {
                weightedSum += pct * (weights[c] / 100);
                effectiveWeight += weights[c];
            }
        });

        const prelimEl = row.querySelector('[data-live-prelim="' + sid + '"]');
        if (prelimEl) {
            if (effectiveWeight > 0) {
                const grade = weightedSum / (effectiveWeight / 100);
                prelimEl.textContent = grade.toFixed(2);
                prelimEl.className = 'f2f-prelim-pill ' + (grade >= 85 ? 'is-high' : (grade < 75 ? 'is-low' : ''));
            } else {
                prelimEl.textContent = '—';
                prelimEl.className = 'f2f-prelim-pill is-empty';
            }
        }
    }

    // Per-column bulk actions (Full / Batch / Clear)
    table.querySelectorAll('.f2f-col-tool-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const action = btn.dataset.colAction;
            const itemId = btn.dataset.itemId;
            const maxPts = Number(btn.dataset.max || 0);
            const visibleRows = Array.from(table.querySelectorAll('.f2f-student-row')).filter(function (r) {
                return r.style.display !== 'none';
            });

            let fillValue = null;
            if (action === 'fill') {
                const raw = window.prompt('Enter score to fill for visible students in "' + (btn.dataset.title || 'item') + '" (0 to ' + maxPts + '):', String(maxPts));
                if (raw === null) return;
                const parsed = Number(raw);
                if (isNaN(parsed) || parsed < 0 || parsed > maxPts) {
                    window.LMS?.toast?.('Enter a valid score between 0 and ' + maxPts + '.', 'error');
                    return;
                }
                fillValue = String(parsed);
            }

            visibleRows.forEach(function (row) {
                const sid = row.dataset.studentId;
                const inp = row.querySelector('.f2f-score-input[data-item="' + itemId + '"]');
                const sel = row.querySelector('.f2f-status-select[data-item="' + itemId + '"]');
                const cell = inp?.closest('.f2f-cell');
                if (!inp || !sel) return;

                if (action === 'perfect') {
                    if (sel.value === 'graded' && inp.value.trim() === '') {
                        inp.disabled = false;
                        inp.value = String(maxPts);
                    }
                } else if (action === 'fill') {
                    sel.value = 'graded';
                    inp.disabled = false;
                    inp.value = fillValue;
                    cell?.classList.remove('is-excused', 'is-missing');
                } else if (action === 'clear') {
                    sel.value = 'graded';
                    inp.disabled = false;
                    inp.value = '';
                    cell?.classList.remove('is-excused', 'is-missing');
                }
                recalcRow(sid);
            });

            recalcColumnStats(itemId);
            markDirty();
        });
    });

    // Live input & status handlers
    table.addEventListener('input', function (e) {
        if (e.target.classList.contains('f2f-score-input')) {
            recalcRow(e.target.dataset.student);
            recalcColumnStats(e.target.dataset.item);
            markDirty();
        }
    });

    table.addEventListener('change', function (e) {
        if (e.target.classList.contains('f2f-status-select')) {
            const sid = e.target.dataset.student;
            const itemId = e.target.dataset.item;
            const inp = table.querySelector('.f2f-score-input[data-student="' + sid + '"][data-item="' + itemId + '"]');
            const cell = e.target.closest('.f2f-cell');
            if (inp) {
                const isScored = e.target.value === 'graded';
                inp.disabled = !isScored;
                if (!isScored) inp.value = '';
            }
            if (cell) {
                cell.classList.toggle('is-excused', e.target.value === 'excused');
                cell.classList.toggle('is-missing', e.target.value === 'missing');
            }
            recalcRow(sid);
            recalcColumnStats(itemId);
            markDirty();
        }
    });

    // Excel-like vertical keyboard navigation (Enter / ArrowDown / ArrowUp)
    table.addEventListener('keydown', function (e) {
        if (!e.target.classList.contains('f2f-score-input')) return;
        if (e.key !== 'Enter' && e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;

        e.preventDefault();
        const itemId = e.target.dataset.item;
        const colInputs = Array.from(table.querySelectorAll('.f2f-score-input[data-item="' + itemId + '"]')).filter(function (inp) {
            const row = inp.closest('.f2f-student-row');
            return row && row.style.display !== 'none' && !inp.disabled;
        });

        const idx = colInputs.indexOf(e.target);
        if (idx === -1) return;
        const nextIdx = e.key === 'ArrowUp' ? idx - 1 : idx + 1;
        if (colInputs[nextIdx]) {
            colInputs[nextIdx].focus();
            colInputs[nextIdx].select();
        }
    });

    recalcAllColumns();
})();
</script>
@endpush
