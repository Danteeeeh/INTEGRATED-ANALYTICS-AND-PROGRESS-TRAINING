@extends('layouts.instructor')

@section('title', 'Hybrid Gradebook Matrix — '.$class->code)
@php
    $activeNav = 'gradebook';
    $term = $matrix['term'];
    $termLabel = $matrix['term_label'];
    $weeks = $matrix['weeks'];
    $categories = $matrix['categories'];
    $rows = $matrix['rows'];

    $totalCols = 2;
    foreach ($categories as $catDef) {
        foreach ($catDef['components'] as $compDef) {
            $totalCols += !empty($compDef['weekly']) ? count($weeks) : 1;
        }
    }
    $totalCols += 3;

    $termTotals = collect($rows)->pluck('term_total')->filter(fn ($v) => $v !== null);
    $onlineTotals = collect($rows)->pluck('online_avg')->filter(fn ($v) => $v !== null);
    $classAvg = $termTotals->isNotEmpty() ? round($termTotals->avg(), 1) : null;
    $onlineClassAvg = $onlineTotals->isNotEmpty() ? round($onlineTotals->avg(), 1) : null;

    $nextWeekNum = 1;
    foreach ($weeks as $w) {
        $n = (int) preg_replace('/\D+/', '', $w);
        if ($n >= $nextWeekNum) {
            $nextWeekNum = $n + 1;
        }
    }
    $expandedWeeks = implode(',', array_merge($weeks, ['W'.$nextWeekNum]));
    $currentMeetingUrl = $class->effectiveSemesterMeetingUrl('student');

    $catColors = [
        'class_standing' => ['bg' => '#1e3a5f', 'sub' => '#162b47', 'accent' => '#60a5fa'],
        'project' => ['bg' => '#2e2459', 'sub' => '#231b44', 'accent' => '#a78bfa'],
        'exam' => ['bg' => '#4c2638', 'sub' => '#3b1d2b', 'accent' => '#fb7185'],
    ];
@endphp

@push('styles')
<style>
    .hgm-wrap {
        display: flex;
        flex-direction: column;
        gap: 22px;
        max-width: 100%;
        padding: 18px 22px 36px;
        box-sizing: border-box;
    }
    .hgm-hero {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-start;
        justify-content: space-between;
        gap: 18px;
        padding: 24px 28px;
        border-radius: 14px;
        background: var(--dash-surface);
        border: 1px solid var(--dash-line);
        box-shadow: var(--sds-shadow-card, 0 2px 10px rgba(2, 6, 23, 0.14));
    }
    .hgm-breadcrumb {
        display: flex;
        align-items: center;
        gap: 6px;
        font-size: 12px;
        color: var(--dash-muted);
        margin-bottom: 6px;
    }
    .hgm-breadcrumb a { color: var(--dash-accent); text-decoration: none; font-weight: 500; }
    .hgm-breadcrumb a:hover { text-decoration: underline; }
    .hgm-title {
        margin: 0;
        font-size: 1.4rem;
        font-weight: 700;
        letter-spacing: -0.02em;
        color: var(--dash-text);
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
    }
    .hgm-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 3px 10px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 600;
        letter-spacing: 0.01em;
    }
    .hgm-pill-blue { background: rgba(59, 130, 246, 0.18); color: #93c5fd; border: 1px solid rgba(59, 130, 246, 0.3); }
    .hgm-pill-emerald { background: rgba(16, 185, 129, 0.16); color: #6ee7b7; border: 1px solid rgba(16, 185, 129, 0.3); }
    .hgm-pill-amber { background: rgba(245, 158, 11, 0.16); color: #fcd34d; border: 1px solid rgba(245, 158, 11, 0.3); }
    .hgm-meta {
        margin: 6px 0 0;
        font-size: 13px;
        color: #94a3b8;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
    }
    .hgm-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
    }

    /* KPI Cards */
    .hgm-kpis {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
        gap: 16px;
    }
    .hgm-kpi {
        display: flex;
        align-items: center;
        gap: 15px;
        padding: 18px 20px;
        border-radius: 12px;
        background: var(--dash-surface);
        border: 1px solid var(--dash-line);
        box-shadow: var(--sds-shadow-card, 0 2px 10px rgba(2, 6, 23, 0.14));
    }
    .hgm-kpi-icon {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 17px;
        flex-shrink: 0;
    }
    .hgm-kpi-label { font-size: 11px; text-transform: uppercase; letter-spacing: 0.06em; color: var(--dash-muted); font-weight: 700; margin-bottom: 2px; }
    .hgm-kpi-val { font-size: 1.3rem; font-weight: 700; color: var(--dash-text); line-height: 1.25; font-variant-numeric: tabular-nums; }
    .hgm-kpi-sub { font-size: 11.5px; color: var(--dash-muted); margin-top: 2px; }

    /* Toolbar */
    .hgm-toolbar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        padding: 14px 18px;
        border-radius: 12px;
        background: var(--dash-surface);
        border: 1px solid var(--dash-line);
    }
    .hgm-tabs {
        display: inline-flex;
        padding: 3px;
        border-radius: 10px;
        background: var(--dash-surface-2);
        border: 1px solid var(--dash-line);
        gap: 3px;
    }
    .hgm-tab {
        padding: 7px 16px;
        border-radius: 7px;
        font-size: 12px;
        font-weight: 700;
        letter-spacing: 0.04em;
        color: var(--dash-muted);
        text-decoration: none;
        transition: all 0.15s ease;
    }
    .hgm-tab:hover { color: var(--dash-text); background: rgba(91, 156, 255, 0.1); }
    .hgm-tab.is-active {
        background: linear-gradient(135deg, #2563eb, #1d4ed8);
        color: #fff;
        box-shadow: 0 2px 8px rgba(37, 99, 235, 0.35);
    }
    .hgm-toolbar-right {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
    }
    .hgm-search {
        position: relative;
        min-width: 210px;
    }
    .hgm-search i {
        position: absolute;
        left: 10px;
        top: 50%;
        transform: translateY(-50%);
        color: #64748b;
        font-size: 12px;
        pointer-events: none;
    }
    .hgm-search input {
        width: 100%;
        padding: 8px 12px 8px 32px;
        border-radius: 8px;
        background: var(--dash-surface-2);
        border: 1px solid var(--dash-line);
        color: var(--dash-text);
        font-size: 12.5px;
        outline: none;
    }
    .hgm-search input:focus { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.18); }

    /* Alerts */
    .hgm-alert {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 11px 16px;
        border-radius: 10px;
        font-size: 13px;
        font-weight: 500;
    }
    .hgm-alert-success { background: rgba(16, 185, 129, 0.14); border: 1px solid rgba(16, 185, 129, 0.32); color: #6ee7b7; }
    .hgm-alert-error { background: rgba(239, 68, 68, 0.14); border: 1px solid rgba(239, 68, 68, 0.32); color: #fca5a5; }

    /* Matrix Card */
    .hgm-card {
        background: var(--dash-surface);
        border: 1px solid var(--dash-line);
        border-radius: 12px;
        overflow: hidden;
        box-shadow: var(--sds-shadow-card, 0 4px 18px rgba(2, 6, 23, 0.16));
    }
    .hgm-legend {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 12px 20px;
        background: var(--dash-surface-2);
        border-bottom: 1px solid var(--dash-line);
        font-size: 12px;
        color: var(--dash-muted);
    }
    .hgm-legend-items { display: flex; flex-wrap: wrap; gap: 16px; align-items: center; }
    .hgm-dot { width: 9px; height: 9px; border-radius: 2px; display: inline-block; margin-right: 5px; }

    .hgm-scroll {
        overflow-x: auto;
        overflow-y: visible;
        scrollbar-width: thin;
        scrollbar-color: #475569 #0b1120;
    }
    .hgm-scroll::-webkit-scrollbar { height: 9px; }
    .hgm-scroll::-webkit-scrollbar-track { background: #0b1120; }
    .hgm-scroll::-webkit-scrollbar-thumb { background: #475569; border-radius: 999px; }
    .hgm-scroll::-webkit-scrollbar-thumb:hover { background: #64748b; }

    .hgm-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        font-size: 12px;
        color: #e2e8f0;
        min-width: 1120px;
    }
    .hgm-table th, .hgm-table td {
        border-right: 1px solid rgba(148, 163, 184, 0.12);
        border-bottom: 1px solid rgba(148, 163, 184, 0.12);
    }
    .hgm-table th:last-child, .hgm-table td:last-child { border-right: 0; }

    .hgm-banner {
        background: linear-gradient(90deg, #1e3a8a, #2563eb, #1e3a8a);
        color: #fff;
        padding: 12px 18px;
        font-size: 13.5px;
        font-weight: 800;
        letter-spacing: 0.12em;
        text-align: center;
    }
    .hgm-th-group {
        padding: 10px 12px;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #f8fafc;
        text-align: center;
    }
    .hgm-th-comp {
        padding: 9px 10px;
        font-size: 11px;
        font-weight: 600;
        text-align: center;
        white-space: nowrap;
        color: #e2e8f0;
    }
    .hgm-th-comp span {
        display: block;
        font-size: 10px;
        font-weight: 500;
        opacity: 0.78;
        margin-top: 2px;
    }
    .hgm-th-week {
        background: #0b1120;
        padding: 7px 6px;
        font-size: 10px;
        font-weight: 700;
        color: #94a3b8;
        text-align: center;
        min-width: 68px;
    }

    /* Sticky left & right columns — exact box-sizing so nothing overlaps */
    .hgm-table th, .hgm-table td { box-sizing: border-box; }
    .hgm-sticky-id {
        position: sticky;
        left: 0;
        z-index: 4;
        width: 96px;
        min-width: 96px;
        max-width: 96px;
        background: #131c31;
    }
    .hgm-sticky-name {
        position: sticky;
        left: 96px;
        z-index: 4;
        width: 196px;
        min-width: 196px;
        max-width: 196px;
        background: #131c31;
        box-shadow: 4px 0 12px rgba(2, 6, 23, 0.5);
    }
    .hgm-sticky-lead-span {
        position: sticky;
        left: 0;
        z-index: 6;
        width: 292px;
        min-width: 292px;
        max-width: 292px;
        background: #131c31;
        box-shadow: 4px 0 12px rgba(2, 6, 23, 0.5);
    }
    thead .hgm-sticky-id, thead .hgm-sticky-name { z-index: 7; background: #1e293b; }

    .hgm-sticky-total {
        position: sticky;
        right: 0;
        z-index: 4;
        width: 94px;
        min-width: 94px;
        max-width: 94px;
        background: #0d1f1d;
        box-shadow: -4px 0 12px rgba(2, 6, 23, 0.5);
    }
    thead .hgm-sticky-total { z-index: 7; background: #064e3b; }

    /* Zoom & Fullscreen mode */
    .hgm-view-controls {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 3px 4px;
        border-radius: 8px;
        background: #0f172a;
        border: 1px solid rgba(148, 163, 184, 0.2);
    }
    .hgm-zoom-btn {
        background: transparent;
        color: #cbd5e1;
        border: 0;
        border-radius: 6px;
        padding: 4px 8px;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        line-height: 1;
        transition: all 0.12s ease;
    }
    .hgm-zoom-btn:hover { background: rgba(148, 163, 184, 0.16); color: #fff; }
    .hgm-zoom-val {
        min-width: 42px;
        text-align: center;
        font-size: 11px;
        font-weight: 700;
        color: #93c5fd;
        cursor: pointer;
        font-variant-numeric: tabular-nums;
    }
    .hgm-card.is-fullscreen {
        position: fixed;
        inset: 0;
        z-index: 9999;
        border-radius: 0;
        border: 0;
        display: flex;
        flex-direction: column;
        width: 100vw;
        height: 100vh;
        padding: 14px 18px;
        box-sizing: border-box;
        background: #020617;
    }
    .hgm-card.is-fullscreen .hgm-scroll {
        flex: 1 1 auto;
        overflow: auto;
        border: 1px solid rgba(148, 163, 184, 0.16);
        border-radius: 10px;
        margin: 10px 0;
    }
    .hgm-card.is-fullscreen .hgm-legend,
    .hgm-card.is-fullscreen .hgm-footer-bar {
        border-radius: 10px;
        border: 1px solid rgba(148, 163, 184, 0.14);
    }
    .hgm-zoom-stage {
        transform-origin: top left;
        display: inline-block;
        min-width: 100%;
    }

    .hgm-row td { background: #0f172a; transition: background 0.12s ease; }
    .hgm-row:nth-child(even) td { background: #111b30; }
    .hgm-row:nth-child(even) .hgm-sticky-id,
    .hgm-row:nth-child(even) .hgm-sticky-name { background: #162038; }
    .hgm-row:hover td { background: #1a2744; }
    .hgm-row:hover .hgm-sticky-id,
    .hgm-row:hover .hgm-sticky-name { background: #1e2d4d; }
    .hgm-row:hover .hgm-sticky-total { background: #10322b; }

    .hgm-cell-input {
        width: 58px;
        background: rgba(15, 23, 42, 0.72);
        color: #f8fafc;
        border: 1px solid rgba(148, 163, 184, 0.22);
        border-radius: 6px;
        padding: 6px 5px;
        text-align: center;
        font-size: 12px;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        outline: none;
        transition: all 0.12s ease;
        margin: 2px 0;
    }
    .hgm-cell-input:hover { border-color: #64748b; }
    .hgm-cell-input:focus {
        border-color: #3b82f6;
        background: #0b1120;
        box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.35);
    }
    .hgm-cell-input.is-dirty {
        border-color: #f59e0b;
        background: rgba(245, 158, 11, 0.12);
    }
    .hgm-cell-input.is-invalid {
        border-color: #ef4444;
        background: rgba(239, 68, 68, 0.18);
        color: #fca5a5;
    }
    .hgm-student-avatar {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 24px;
        height: 24px;
        border-radius: 999px;
        background: rgba(59, 130, 246, 0.2);
        color: #93c5fd;
        font-size: 10px;
        font-weight: 700;
        margin-right: 8px;
        flex-shrink: 0;
    }
    .hgm-grade-pill {
        display: inline-block;
        padding: 3px 9px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
    }
    .hgm-grade-pass { background: rgba(16, 185, 129, 0.18); color: #6ee7b7; }
    .hgm-grade-warn { background: rgba(245, 158, 11, 0.18); color: #fcd34d; }
    .hgm-grade-risk { background: rgba(239, 68, 68, 0.18); color: #fca5a5; }
    .hgm-grade-empty { color: #64748b; }

    .hgm-footer-bar {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: 14px;
        padding: 15px 22px;
        background: var(--dash-surface-2);
        border-top: 1px solid var(--dash-line);
    }
    .hgm-dirty-badge {
        display: none;
        align-items: center;
        gap: 6px;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 600;
        background: rgba(245, 158, 11, 0.16);
        color: #fcd34d;
        border: 1px solid rgba(245, 158, 11, 0.3);
    }
    .hgm-dirty-badge.is-visible { display: inline-flex; }

    /* Meeting Link Card */
    .hgm-meeting-card {
        background: var(--dash-surface);
        border: 1px solid var(--dash-line);
        border-radius: 12px;
        padding: 22px 26px;
        display: flex;
        flex-direction: column;
        gap: 16px;
        box-shadow: var(--sds-shadow-card, 0 2px 10px rgba(2, 6, 23, 0.14));
    }
    @media (max-width: 768px) {
        .hgm-wrap { padding: 12px 12px 28px; gap: 16px; }
        .hgm-hero { padding: 18px 18px; }
        .hgm-meeting-card { padding: 16px 18px; }
    }
    .hgm-meeting-head {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .hgm-meeting-preview {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 7px 12px;
        border-radius: 8px;
        background: var(--dash-surface-2);
        border: 1px solid var(--dash-line);
        font-size: 12px;
        color: var(--dash-accent);
        max-width: 100%;
    }
    .hgm-meeting-preview span {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        max-width: 340px;
    }
    .hgm-field-label {
        display: block;
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #94a3b8;
        margin-bottom: 5px;
    }
    .hgm-field-control {
        width: 100%;
        padding: 9px 12px;
        border-radius: 8px;
        background: #0b1120;
        color: #f8fafc;
        border: 1px solid rgba(148, 163, 184, 0.22);
        font-size: 13px;
        outline: none;
    }
    .hgm-field-control:focus { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.18); }

    /* Remove number input spinners */
    .hgm-cell-input::-webkit-outer-spin-button,
    .hgm-cell-input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    .hgm-cell-input[type=number] { -moz-appearance: textfield; }

    /* Light Mode Spreadsheet Parity */
    body.light-mode .hgm-table { color: #0f172a; }
    body.light-mode .hgm-table th,
    body.light-mode .hgm-table td { border-color: rgba(15, 23, 42, 0.12); }
    body.light-mode .hgm-row td { background: #ffffff; color: #0f172a; }
    body.light-mode .hgm-row:nth-child(even) td { background: #f8fafc; }
    body.light-mode .hgm-row:hover td { background: #eff6ff; }
    body.light-mode .hgm-sticky-id,
    body.light-mode .hgm-sticky-name,
    body.light-mode .hgm-sticky-lead-span { background: #f8fafc; color: #0f172a; }
    body.light-mode .hgm-row:nth-child(even) .hgm-sticky-id,
    body.light-mode .hgm-row:nth-child(even) .hgm-sticky-name { background: #f1f5f9; }
    body.light-mode thead .hgm-sticky-id,
    body.light-mode thead .hgm-sticky-name { background: #e2e8f0; color: #0f172a; }
    body.light-mode .hgm-sticky-total { background: #ecfdf5; }
    body.light-mode thead .hgm-sticky-total { background: #047857; color: #ffffff; }
    body.light-mode .hgm-th-week { background: #f1f5f9; color: #334155; }
    body.light-mode .hgm-th-summary-group { background: #e2e8f0 !important; color: #0f172a !important; }
    body.light-mode .hgm-th-online { background: #dbeafe !important; color: #1e40af !important; }
    body.light-mode .hgm-th-f2f { background: #f1f5f9 !important; color: #334155 !important; }
    body.light-mode .hgm-th-grade-sub { background: #d1fae5 !important; color: #065f46 !important; }
    body.light-mode .hgm-cell-input { background: #ffffff; color: #0f172a; border-color: #cbd5e1; }
    body.light-mode .hgm-cell-input:focus { background: #ffffff; border-color: #2563eb; }
    body.light-mode .hgm-grade-pass { background: #dcfce7; color: #065f46; }
    body.light-mode .hgm-grade-warn { background: #fef3c7; color: #92400e; }
    body.light-mode .hgm-grade-risk { background: #fee2e2; color: #991b1b; }
    body.light-mode .hgm-view-controls { background: #f1f5f9; border-color: #cbd5e1; }
    body.light-mode .hgm-zoom-btn { color: #334155; }
    body.light-mode .hgm-zoom-val { color: #1d4ed8; }
    body.light-mode .hgm-card.is-fullscreen { background: #f1f5f9; }
</style>
@endpush

@section('content')
<div class="hgm-wrap">
    <x-class-command-bar :class="$class" active="matrix" />

    {{-- 3-Step Micro Guide (Zero Confusion) --}}
    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:14px;padding:10px 16px;border-radius:10px;background:var(--dash-surface-2);border:1px solid var(--dash-line);font-size:12px;color:var(--dash-muted);">
        <strong style="color:var(--dash-text);"><i class="fa-solid fa-bolt" style="color:var(--dash-accent);"></i> Quick Guide:</strong>
        <span><strong style="color:var(--dash-accent);">1.</strong> Online scores auto-pull from LMS</span>
        <span>→</span>
        <span><strong style="color:var(--dash-accent);">2.</strong> Type or <strong>Ctrl+V paste</strong> a column from Excel</span>
        <span>→</span>
        <span><strong style="color:var(--dash-accent);">3.</strong> Press <strong>Ctrl+S</strong> / Save & Export (Excel / PDF)</span>
    </div>

    {{-- Executive Hero Header --}}
    <div class="hgm-hero">
        <div>
            <div class="hgm-breadcrumb">
                <a href="{{ route('instructor.dashboard') }}">Dashboard</a>
                <span>/</span>
                <a href="{{ route('instructor.classes.gradebook.index', $class) }}">Gradebook</a>
                <span>/</span>
                <span>{{ $termLabel }} Matrix</span>
            </div>
            <h2 class="hgm-title">
                <span>{{ $termLabel }} Gradebook Matrix</span>
                <span class="hgm-pill hgm-pill-blue">{{ $class->code }}</span>
                @if($class->is_registrar_synced)
                    <span class="hgm-pill hgm-pill-emerald">
                        <i class="fa-solid fa-lock"></i> Registrar Synced
                    </span>
                @endif
            </h2>
            <div class="hgm-meta">
                <span><i class="fa-solid fa-book-open"></i> {{ $class->course?->code }} · {{ $class->course?->title }}</span>
                @if($class->section)
                    <span><i class="fa-solid fa-users-rectangle"></i> Section: <strong>{{ $class->section->name }}</strong></span>
                @endif
                @if($class->online_schedule)
                    <span><i class="fa-solid fa-video"></i> Online: <strong>{{ $class->online_schedule }}</strong></span>
                @endif
                @if($class->f2f_schedule)
                    <span><i class="fa-solid fa-chalkboard-user"></i> F2F: <strong>{{ $class->f2f_schedule }}</strong></span>
                @endif
            </div>
        </div>
        <div class="hgm-actions">
            <a href="{{ route('instructor.classes.gradebook.index', $class) }}" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-arrow-left"></i> Standard View
            </a>
            <a href="{{ route('instructor.classes.gradebook.matrix.export.excel', ['class' => $class, 'term' => $term, 'weeks' => implode(',', $weeks)]) }}"
               class="btn btn-success btn-sm">
                <i class="fa-solid fa-file-excel"></i> Export Excel
            </a>
            <a href="{{ route('instructor.classes.gradebook.matrix.export.pdf', ['class' => $class, 'term' => $term, 'weeks' => implode(',', $weeks)]) }}"
               target="_blank"
               class="btn btn-primary btn-sm">
                <i class="fa-solid fa-file-pdf"></i> Export PDF
            </a>
        </div>
    </div>

    {{-- Alerts --}}
    @if(session('success'))
        <div class="hgm-alert hgm-alert-success">
            <i class="fa-solid fa-circle-check"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if($errors->any())
        <div class="hgm-alert hgm-alert-error">
            <i class="fa-solid fa-triangle-exclamation"></i>
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    {{-- KPI Summary Strip --}}
    <div class="hgm-kpis">
        <div class="hgm-kpi">
            <div class="hgm-kpi-icon" style="background:rgba(59,130,246,.16);color:#60a5fa;">
                <i class="fa-solid fa-user-graduate"></i>
            </div>
            <div>
                <div class="hgm-kpi-label">Active Students</div>
                <div class="hgm-kpi-val">{{ count($rows) }}</div>
                <div class="hgm-kpi-sub">Synced from AA / Registrar</div>
            </div>
        </div>
        <div class="hgm-kpi">
            <div class="hgm-kpi-icon" style="background:rgba(16,185,129,.16);color:#34d399;">
                <i class="fa-solid fa-chart-line"></i>
            </div>
            <div>
                <div class="hgm-kpi-label">{{ $termLabel }} Class Avg</div>
                <div class="hgm-kpi-val">{{ $classAvg !== null ? number_format($classAvg, 1).'%' : '—' }}</div>
                <div class="hgm-kpi-sub">Combined Online + F2F</div>
            </div>
        </div>
        <div class="hgm-kpi">
            <div class="hgm-kpi-icon" style="background:rgba(139,92,246,.16);color:#a78bfa;">
                <i class="fa-solid fa-cloud-arrow-down"></i>
            </div>
            <div>
                <div class="hgm-kpi-label">Online Avg (LMS)</div>
                <div class="hgm-kpi-val">{{ $onlineClassAvg !== null ? number_format($onlineClassAvg, 1).'%' : '—' }}</div>
                <div class="hgm-kpi-sub">Auto-pulled from LMS</div>
            </div>
        </div>
        <div class="hgm-kpi">
            <div class="hgm-kpi-icon" style="background:rgba(245,158,11,.16);color:#fbbf24;">
                <i class="fa-solid fa-scale-balanced"></i>
            </div>
            <div>
                <div class="hgm-kpi-label">Term Weights</div>
                <div class="hgm-kpi-val" style="font-size:1rem;">
                    @foreach($categories as $catDef)
                        {{ rtrim(rtrim(number_format((float) $catDef['weight'], 2), '0'), '.') }}%{{ !$loop->last ? ' / ' : '' }}
                    @endforeach
                </div>
                <div class="hgm-kpi-sub">CS · Project · Exam</div>
            </div>
        </div>
    </div>

    {{-- Toolbar: Term Tabs, Search, Add Week --}}
    <div class="hgm-toolbar">
        <div class="hgm-tabs" role="tablist" aria-label="Semester Terms">
            @foreach($matrix['terms'] as $tKey => $tLabel)
                <a href="{{ route('instructor.classes.gradebook.matrix', ['class' => $class, 'term' => $tKey]) }}"
                   class="hgm-tab {{ $term === $tKey ? 'is-active' : '' }}"
                   role="tab"
                   aria-selected="{{ $term === $tKey ? 'true' : 'false' }}">
                    {{ $tLabel }}
                </a>
            @endforeach
        </div>

        <div class="hgm-toolbar-right">
            <div class="hgm-search">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" id="hgmStudentSearch" placeholder="Search student or ID..." autocomplete="off">
            </div>
            <button type="button" id="hgmFillZeroBtn" class="btn btn-secondary btn-sm" title="Fill empty score cells with 0">
                <i class="fa-solid fa-fill-drip"></i> Fill Blanks = 0
            </button>
            <a href="{{ route('instructor.classes.gradebook.matrix', ['class' => $class, 'term' => $term, 'weeks' => $expandedWeeks]) }}"
               class="btn btn-secondary btn-sm"
               title="Add another weekly column (W{{ $nextWeekNum }})">
                <i class="fa-solid fa-plus"></i> Add W{{ $nextWeekNum }}
            </a>
        </div>
    </div>

    {{-- Spreadsheet Matrix Card --}}
    <form method="POST" action="{{ route('instructor.classes.gradebook.matrix.store', $class) }}" id="hgmMatrixForm" class="hgm-card">
        @csrf
        <input type="hidden" name="term" value="{{ $term }}">

        <div class="hgm-legend">
            <div class="hgm-legend-items">
                <span><span class="hgm-dot" style="background:#3b82f6;"></span>Online (Auto from LMS)</span>
                <span><span class="hgm-dot" style="background:#475569;"></span>F2F / Manual Input</span>
                <span><span class="hgm-dot" style="background:#10b981;"></span>Passing (≥ 75%)</span>
                <span><span class="hgm-dot" style="background:#f59e0b;"></span>Watch (60–74%)</span>
                <span><span class="hgm-dot" style="background:#ef4444;"></span>At Risk (&lt; 60%)</span>
            </div>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <span style="font-size:11px;color:#64748b;">
                    <i class="fa-regular fa-keyboard"></i> Enter / ↑ / ↓ moves vertically
                </span>
                <div class="hgm-view-controls" aria-label="Matrix zoom and fullscreen controls">
                    <button type="button" class="hgm-zoom-btn" id="hgmZoomOut" title="Zoom out">−</button>
                    <span class="hgm-zoom-val" id="hgmZoomVal" title="Click to reset zoom to 100%">100%</span>
                    <button type="button" class="hgm-zoom-btn" id="hgmZoomIn" title="Zoom in">+</button>
                    <span style="width:1px;height:14px;background:rgba(148,163,184,.2);margin:0 2px;"></span>
                    <button type="button" class="hgm-zoom-btn" id="hgmFullscreenBtn" title="Toggle Full Screen (Esc to exit)">
                        <i class="fa-solid fa-expand" id="hgmFullscreenIcon"></i>
                        <span id="hgmFullscreenLabel" style="margin-left:4px;">Full Screen</span>
                    </button>
                </div>
            </div>
        </div>

        <div class="hgm-scroll" id="hgmScrollBox">
          <div class="hgm-zoom-stage" id="hgmZoomStage">
            <table class="hgm-table" id="hgmMatrixTable">
                <thead>
                    {{-- Row 1: Term Banner --}}
                    <tr>
                        <th colspan="{{ $totalCols }}" class="hgm-banner">{{ $termLabel }}</th>
                    </tr>

                    {{-- Row 2: Category Groups --}}
                    <tr>
                        <th rowspan="2" class="hgm-th-group hgm-sticky-id">Student ID</th>
                        <th rowspan="2" class="hgm-th-group hgm-sticky-name" style="text-align:left;padding-left:12px;">Student Name</th>
                        @foreach($categories as $catKey => $catDef)
                            @php
                                $span = 0;
                                foreach ($catDef['components'] as $cDef) {
                                    $span += !empty($cDef['weekly']) ? count($weeks) : 1;
                                }
                                $palette = $catColors[$catKey] ?? ['bg' => '#334155', 'sub' => '#1e293b', 'accent' => '#94a3b8'];
                            @endphp
                            <th colspan="{{ $span }}"
                                class="hgm-th-group"
                                style="background:{{ $palette['bg'] }};border-bottom:2px solid {{ $palette['accent'] }};">
                                {{ $catDef['label'] }} {{ rtrim(rtrim(number_format((float) $catDef['weight'], 2), '0'), '.') }}%
                            </th>
                        @endforeach
                        <th colspan="3" class="hgm-th-group hgm-th-summary-group" style="background:#111827;border-bottom:2px solid #10b981;">SUMMARY</th>
                    </tr>

                    {{-- Row 3: Component Names --}}
                    <tr>
                        @foreach($categories as $catKey => $catDef)
                            @php $palette = $catColors[$catKey] ?? ['bg' => '#334155', 'sub' => '#1e293b', 'accent' => '#94a3b8']; @endphp
                            @foreach($catDef['components'] as $compDef)
                                @php $span = !empty($compDef['weekly']) ? count($weeks) : 1; @endphp
                                <th colspan="{{ $span }}" class="hgm-th-comp" style="background:{{ $palette['sub'] }};">
                                    {{ $compDef['label'] }}
                                    <span>{{ rtrim(rtrim(number_format((float) $compDef['weight'], 2), '0'), '.') }}%</span>
                                </th>
                            @endforeach
                        @endforeach
                        <th class="hgm-th-comp hgm-th-online" style="background:#172554;color:#93c5fd;min-width:88px;">Online (LMS)<span>Auto</span></th>
                        <th class="hgm-th-comp hgm-th-f2f" style="background:#1e293b;min-width:82px;">F2F / CS<span>Input</span></th>
                        <th class="hgm-th-comp hgm-sticky-total" style="color:#6ee7b7;">TOTAL %<span>Term</span></th>
                    </tr>

                    {{-- Row 4: Week sub-headers --}}
                    <tr>
                        <th colspan="2" class="hgm-th-week hgm-sticky-lead-span" style="text-align:right;padding-right:12px;">
                            Weekly Sub-Columns →
                        </th>
                        @foreach($categories as $catDef)
                            @foreach($catDef['components'] as $compDef)
                                @if(!empty($compDef['weekly']))
                                    @foreach($weeks as $w)
                                        <th class="hgm-th-week">{{ $w }}</th>
                                    @endforeach
                                @else
                                    <th class="hgm-th-week">Score</th>
                                @endif
                            @endforeach
                        @endforeach
                        <th class="hgm-th-week hgm-th-online" style="color:#60a5fa;">Auto</th>
                        <th class="hgm-th-week hgm-th-f2f" style="color:#cbd5e1;">CS Avg</th>
                        <th class="hgm-th-week hgm-sticky-total hgm-th-grade-sub" style="color:#34d399;background:#052e27;">Grade</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $rowIndex => $row)
                        @php
                            $sid = $row['student']->id;
                            $initials = strtoupper(mb_substr($row['student']->first_name ?? $row['student']->name, 0, 1).mb_substr($row['student']->last_name ?? '', 0, 1));
                            $totalVal = $row['term_total'];
                            $pillClass = $totalVal === null
                                ? 'hgm-grade-empty'
                                : ($totalVal >= 75 ? 'hgm-grade-pass' : ($totalVal >= 60 ? 'hgm-grade-warn' : 'hgm-grade-risk'));
                        @endphp
                        <tr class="hgm-row"
                            data-search="{{ strtolower($row['student']->name.' '.$row['student_identifier']) }}"
                            data-online-quizzes="{{ $row['online']['quizzes'] ?? '' }}"
                            data-online-assignments="{{ $row['online']['assignments'] ?? '' }}"
                            data-online-attendance="{{ $row['online']['attendance'] ?? '' }}"
                            data-online-exams="{{ $row['online']['exams'] ?? '' }}">
                            <td class="hgm-sticky-id" style="padding:7px 10px;color:#94a3b8;font-variant-numeric:tabular-nums;white-space:nowrap;">
                                {{ $row['student_identifier'] }}
                            </td>
                            <td class="hgm-sticky-name" style="padding:7px 12px;font-weight:600;white-space:nowrap;">
                                <div style="display:flex;align-items:center;">
                                    <span class="hgm-student-avatar">{{ $initials }}</span>
                                    <span>{{ $row['student']->name }}</span>
                                </div>
                            </td>

                            @php $colIdx = 0; @endphp
                            @foreach($categories as $catKey => $catDef)
                                @foreach($catDef['components'] as $compKey => $compDef)
                                    @php $weekLabels = !empty($compDef['weekly']) ? $weeks : ['TERM']; @endphp
                                    @foreach($weekLabels as $w)
                                        @php
                                            $cellKey = "{$compKey}.{$w}";
                                            $val = $row['cells'][$cellKey]['score'] ?? null;
                                            $max = $row['cells'][$cellKey]['max_score'] ?? ($compDef['default_max'] ?? 20);
                                            $formatted = $val !== null ? rtrim(rtrim(number_format((float) $val, 2, '.', ''), '0'), '.') : '';
                                        @endphp
                                        <td style="padding:4px 3px;text-align:center;">
                                            <input type="number"
                                                   step="0.01"
                                                   min="0"
                                                   max="{{ $max }}"
                                                   name="scores[{{ $sid }}][{{ $cellKey }}]"
                                                   value="{{ $formatted }}"
                                                   data-row="{{ $rowIndex }}"
                                                   data-col="{{ $colIdx }}"
                                                   data-cat="{{ $catKey }}"
                                                   data-comp="{{ $compKey }}"
                                                   data-original="{{ $formatted }}"
                                                   data-max="{{ $max }}"
                                                   title="{{ $compDef['label'] }} {{ $w }} — Max {{ rtrim(rtrim(number_format((float) $max, 2), '0'), '.') }} pts"
                                                   placeholder="—"
                                                   class="hgm-cell-input">
                                        </td>
                                        @php $colIdx++; @endphp
                                    @endforeach
                                @endforeach
                            @endforeach

                            <td style="padding:7px 6px;text-align:center;color:#93c5fd;font-weight:600;font-variant-numeric:tabular-nums;">
                                {{ $row['online_avg'] !== null ? number_format($row['online_avg'], 1).'%' : '—' }}
                            </td>
                            <td class="hgm-live-cs" style="padding:7px 6px;text-align:center;color:#cbd5e1;font-variant-numeric:tabular-nums;">
                                {{ $row['f2f_avg'] !== null ? number_format($row['f2f_avg'], 1).'%' : '—' }}
                            </td>
                            <td class="hgm-sticky-total" style="padding:7px 6px;text-align:center;">
                                <span class="hgm-grade-pill {{ $pillClass }} hgm-live-total">
                                    {{ $totalVal !== null ? number_format($totalVal, 2).'%' : '—' }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $totalCols }}" style="padding:44px 20px;text-align:center;color:#94a3b8;">
                                <i class="fa-solid fa-users-slash" style="font-size:28px;opacity:.45;margin-bottom:10px;display:block;"></i>
                                <div style="font-weight:600;color:#e2e8f0;margin-bottom:4px;">Wala pang active enrolled students sa class na ito</div>
                                <div style="font-size:12px;">Ang student enrollment ay nanggagaling sa AA / Registrar sync.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
          </div>
        </div>

        <div class="hgm-footer-bar">
            <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                <span class="hgm-dirty-badge" id="hgmDirtyBadge">
                    <i class="fa-solid fa-circle-dot"></i>
                    <span id="hgmDirtyCount">0</span> unsaved change(s)
                </span>
                <span style="font-size:12px;color:#94a3b8;">
                    I-save ang F2F scores para ma-recompute ang <strong>TOTAL %</strong>. Ang <strong>Online (LMS)</strong> ay auto-pulled mula sa quizzes, assignments, at attendance.
                </span>
            </div>
            <button type="submit" class="btn btn-primary btn-sm" id="hgmSaveBtn" style="padding:8px 18px;font-weight:600;">
                <i class="fa-solid fa-floppy-disk"></i> Save {{ $termLabel }} Scores
            </button>
        </div>
    </form>

    {{-- Whole-Semester Permanent Meeting Link Card (Built-in LiveKit Only) --}}
    <div class="hgm-meeting-card">
        <div class="hgm-meeting-head">
            <div>
                <h3 style="margin:0;font-size:1rem;font-weight:700;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                    <i class="fa-solid fa-video" style="color:#60a5fa;"></i>
                    Built-in Virtual Classroom (LiveKit)
                    <span class="hgm-pill hgm-pill-emerald">Same Link Buong Semester</span>
                </h3>
                <p style="margin:4px 0 0;font-size:12.5px;color:#94a3b8;">
                    Iisang permanent LiveKit room link lang ang gagamitin ng section na ito buong semester — walang third-party links.
                </p>
            </div>
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;">
                <div class="hgm-meeting-preview">
                    <i class="fa-solid fa-door-open"></i>
                    <span id="hgmActiveLinkText" title="{{ $currentMeetingUrl }}">{{ $currentMeetingUrl }}</span>
                    <button type="button" class="btn btn-secondary btn-sm" id="hgmCopyLinkBtn" style="padding:3px 9px;font-size:11px;">
                        <i class="fa-regular fa-copy"></i> Copy
                    </button>
                </div>
                <a href="{{ route('instructor.classes.virtual_classes.index', $class) }}" class="btn btn-primary btn-sm">
                    <i class="fa-solid fa-video"></i> Open Virtual Classes
                </a>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const searchInput = document.getElementById('hgmStudentSearch');
    const rows = Array.from(document.querySelectorAll('#hgmMatrixTable tbody .hgm-row'));
    const inputs = Array.from(document.querySelectorAll('.hgm-cell-input'));
    const dirtyBadge = document.getElementById('hgmDirtyBadge');
    const dirtyCountEl = document.getElementById('hgmDirtyCount');
    const matrixForm = document.getElementById('hgmMatrixForm');
    const fillZeroBtn = document.getElementById('hgmFillZeroBtn');
    const categoryConfig = @json($categories);
    let dirtyCount = 0;
    let isSubmitting = false;

    const recomputeRow = (tr) => {
        if (!tr) return;
        const rowInputs = Array.from(tr.querySelectorAll('.hgm-cell-input'));
        const onlineMap = {
            quizzes: tr.dataset.onlineQuizzes !== '' ? parseFloat(tr.dataset.onlineQuizzes) : null,
            assignments: tr.dataset.onlineAssignments !== '' ? parseFloat(tr.dataset.onlineAssignments) : null,
            attendance: tr.dataset.onlineAttendance !== '' ? parseFloat(tr.dataset.onlineAttendance) : null,
            exams: tr.dataset.onlineExams !== '' ? parseFloat(tr.dataset.onlineExams) : null,
        };

        let termWeighted = 0;
        let termWeightSum = 0;
        let csAvg = null;

        Object.entries(categoryConfig).forEach(([catKey, catDef]) => {
            let catWeighted = 0;
            let catWeightUsed = 0;

            Object.entries(catDef.components || {}).forEach(([compKey, compDef]) => {
                const ratios = [];
                rowInputs
                    .filter((el) => el.dataset.cat === catKey && el.dataset.comp === compKey)
                    .forEach((el) => {
                        const raw = el.value.trim();
                        if (raw === '') return;
                        const val = parseFloat(raw);
                        const max = parseFloat(el.dataset.max || '0');
                        if (!isNaN(val) && max > 0) {
                            ratios.push(Math.min(100, Math.max(0, (val / max) * 100)));
                        }
                    });

                const onlineSrc = compDef.online_source;
                if (onlineSrc && onlineMap[onlineSrc] !== null && !isNaN(onlineMap[onlineSrc])) {
                    ratios.push(onlineMap[onlineSrc]);
                }

                if (ratios.length > 0) {
                    const avg = ratios.reduce((a, b) => a + b, 0) / ratios.length;
                    const w = parseFloat(compDef.weight || '0');
                    catWeighted += avg * (w / 100);
                    catWeightUsed += w;
                }
            });

            if (catWeightUsed > 0) {
                const catPct = catWeighted / (catWeightUsed / 100);
                if (catKey === 'class_standing') csAvg = catPct;
                const cw = parseFloat(catDef.weight || '0');
                termWeighted += catPct * (cw / 100);
                termWeightSum += cw;
            }
        });

        const csCell = tr.querySelector('.hgm-live-cs');
        if (csCell) csCell.textContent = csAvg !== null ? csAvg.toFixed(1) + '%' : '—';

        const totalEl = tr.querySelector('.hgm-live-total');
        if (totalEl) {
            if (termWeightSum > 0) {
                const total = termWeighted / (termWeightSum / 100);
                totalEl.textContent = total.toFixed(2) + '%';
                totalEl.className = 'hgm-grade-pill hgm-live-total ' + (total >= 75 ? 'hgm-grade-pass' : (total >= 60 ? 'hgm-grade-warn' : 'hgm-grade-risk'));
            } else {
                totalEl.textContent = '—';
                totalEl.className = 'hgm-grade-pill hgm-live-total hgm-grade-empty';
            }
        }
    };

    // 1. Live student search
    if (searchInput) {
        searchInput.addEventListener('input', () => {
            const q = searchInput.value.trim().toLowerCase();
            rows.forEach((tr) => {
                const hay = tr.dataset.search || '';
                tr.style.display = (!q || hay.includes(q)) ? '' : 'none';
            });
        });
    }

    // 2. Dirty state + max score validation
    const updateDirtyState = () => {
        let dirty = 0;
        inputs.forEach((inp) => {
            const changed = inp.value.trim() !== (inp.dataset.original || '').trim();
            inp.classList.toggle('is-dirty', changed);
            if (changed) dirty++;

            const max = parseFloat(inp.dataset.max || '9999');
            const val = parseFloat(inp.value);
            inp.classList.toggle('is-invalid', inp.value.trim() !== '' && (isNaN(val) || val < 0 || val > max));
        });

        if (dirtyBadge && dirtyCountEl) {
            dirtyCountEl.textContent = String(dirty);
            dirtyBadge.classList.toggle('is-visible', dirty > 0);
        }
        dirtyCount = dirty;
    };

    if (matrixForm) {
        matrixForm.addEventListener('submit', () => { isSubmitting = true; });
    }
    window.addEventListener('beforeunload', (e) => {
        if (dirtyCount > 0 && !isSubmitting) {
            e.preventDefault();
            e.returnValue = '';
        }
    });
    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's' && matrixForm) {
            e.preventDefault();
            isSubmitting = true;
            matrixForm.requestSubmit();
        }
    });
    if (fillZeroBtn) {
        fillZeroBtn.addEventListener('click', () => {
            const blanks = inputs.filter((inp) => inp.value.trim() === '');
            if (blanks.length === 0) return;
            if (!window.confirm(`Fill ${blanks.length} empty cell(s) with 0? You can still review before saving.`)) return;
            blanks.forEach((inp) => { inp.value = '0'; });
            rows.forEach(recomputeRow);
            updateDirtyState();
        });
    }

    inputs.forEach((inp) => {
        inp.addEventListener('input', () => {
            updateDirtyState();
            recomputeRow(inp.closest('.hgm-row'));
        });

        // Paste-from-Excel column support (vertical multi-row paste)
        inp.addEventListener('paste', (e) => {
            const text = (e.clipboardData || window.clipboardData)?.getData('text') || '';
            if (!text.includes('\n') && !text.includes('\r')) return;
            const values = text.split(/\r?\n/).map((v) => v.trim()).filter((v) => v !== '');
            if (values.length <= 1) return;
            e.preventDefault();

            const startRow = parseInt(inp.dataset.row || '0', 10);
            const col = parseInt(inp.dataset.col || '0', 10);
            values.forEach((val, offset) => {
                const target = document.querySelector(`.hgm-cell-input[data-row="${startRow + offset}"][data-col="${col}"]`);
                if (!target) return;
                const clean = val.replace(/[^0-9.\-]/g, '');
                if (clean !== '') {
                    target.value = clean;
                    recomputeRow(target.closest('.hgm-row'));
                }
            });
            updateDirtyState();
        });

        // 3. Excel-style keyboard navigation (Enter / ArrowUp / ArrowDown)
        inp.addEventListener('keydown', (e) => {
            const r = parseInt(inp.dataset.row || '0', 10);
            const c = parseInt(inp.dataset.col || '0', 10);
            let target = null;

            if (e.key === 'Enter' || e.key === 'ArrowDown') {
                e.preventDefault();
                target = document.querySelector(`.hgm-cell-input[data-row="${r + 1}"][data-col="${c}"]`);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                target = document.querySelector(`.hgm-cell-input[data-row="${r - 1}"][data-col="${c}"]`);
            }

            if (target) {
                target.focus();
                target.select();
            }
        });
    });

    // 4. Copy permanent link button
    const copyBtn = document.getElementById('hgmCopyLinkBtn');
    const linkText = document.getElementById('hgmActiveLinkText');
    if (copyBtn && linkText) {
        copyBtn.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(linkText.textContent.trim());
                const orig = copyBtn.innerHTML;
                copyBtn.innerHTML = '<i class="fa-solid fa-check"></i> Copied';
                setTimeout(() => { copyBtn.innerHTML = orig; }, 1600);
            } catch (_) {}
        });
    }

    // 5. Matrix Zoom In / Out / Reset + Full Screen (Esc to exit)
    const matrixCard = document.getElementById('hgmMatrixForm');
    const zoomStage = document.getElementById('hgmZoomStage');
    const zoomValEl = document.getElementById('hgmZoomVal');
    const zoomInBtn = document.getElementById('hgmZoomIn');
    const zoomOutBtn = document.getElementById('hgmZoomOut');
    const fsBtn = document.getElementById('hgmFullscreenBtn');
    const fsIcon = document.getElementById('hgmFullscreenIcon');
    const fsLabel = document.getElementById('hgmFullscreenLabel');

    let zoomPct = 100;
    const applyZoom = (next) => {
        zoomPct = Math.max(70, Math.min(150, next));
        if (zoomStage) {
            zoomStage.style.zoom = (zoomPct / 100).toString();
        }
        if (zoomValEl) zoomValEl.textContent = zoomPct + '%';
    };

    if (zoomInBtn) zoomInBtn.addEventListener('click', () => applyZoom(zoomPct + 10));
    if (zoomOutBtn) zoomOutBtn.addEventListener('click', () => applyZoom(zoomPct - 10));
    if (zoomValEl) zoomValEl.addEventListener('click', () => applyZoom(100));

    const setFullscreen = (on) => {
        if (!matrixCard) return;
        matrixCard.classList.toggle('is-fullscreen', on);
        document.body.style.overflow = on ? 'hidden' : '';
        if (fsIcon) {
            fsIcon.classList.toggle('fa-expand', !on);
            fsIcon.classList.toggle('fa-compress', on);
        }
        if (fsLabel) fsLabel.textContent = on ? 'Exit Full Screen' : 'Full Screen';
    };

    if (fsBtn) {
        fsBtn.addEventListener('click', () => {
            setFullscreen(!matrixCard.classList.contains('is-fullscreen'));
        });
    }
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && matrixCard && matrixCard.classList.contains('is-fullscreen')) {
            setFullscreen(false);
        }
    });
});
</script>
@endpush
