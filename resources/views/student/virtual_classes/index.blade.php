@extends('layouts.student')

@section('title', 'Virtual Classes — ' . $class->name)
@php
    $activeNav = 'virtual_classes';
    $pageTitle = $class->name . ' — Virtual Classes';
    $pageIcon = '<i class="fa-solid fa-video"></i>';

    $summaryData = $summary ?? [
        'total' => $virtualClasses->total(),
        'live' => 0,
        'upcoming' => 0,
        'completed' => 0,
        'attended' => 0,
    ];
    $completedOrLive = max(0, (int) $summaryData['completed'] + (int) $summaryData['live']);
    $attendancePct = $completedOrLive > 0
        ? min(100, (int) round(($summaryData['attended'] / $completedOrLive) * 100))
        : 0;
    $enrollStatus = strtolower((string) ($enrollment->status ?? 'active'));
@endphp

@push('styles')
<style>
    .svc-page { display: flex; flex-direction: column; gap: 18px; }

    /* Hero Banner */
    .svc-hero {
        position: relative;
        border-radius: 16px;
        padding: 22px 24px;
        background: var(--dash-surface, #101d35);
        border: 1px solid var(--dash-border, rgba(148,163,184,.22));
        box-shadow: 0 12px 28px rgba(2, 6, 23, .14);
        overflow: hidden;
    }
    .svc-hero::before {
        content: "";
        position: absolute;
        inset: 0 0 auto 0;
        height: 4px;
        background: linear-gradient(90deg, #2563eb, #06b6d4, #10b981);
    }
    .svc-hero-top {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        flex-wrap: wrap;
    }
    .svc-badges {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        margin-bottom: 10px;
    }
    .svc-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 11px;
        border-radius: 999px;
        font-size: .74rem;
        font-weight: 700;
        background: var(--dash-surface-2, rgba(148,163,184,.10));
        border: 1px solid var(--dash-border, rgba(148,163,184,.22));
        color: var(--dash-text, #eef4ff);
    }
    .svc-chip.active { background: rgba(16,185,129,.15); border-color: rgba(16,185,129,.38); color: #10b981; }
    .svc-chip.completed { background: rgba(59,130,246,.15); border-color: rgba(59,130,246,.38); color: #60a5fa; }
    .svc-chip.dropped { background: rgba(239,68,68,.15); border-color: rgba(239,68,68,.38); color: #f87171; }
    :root[data-theme="light"] .svc-chip.active { color: #047857; }
    :root[data-theme="light"] .svc-chip.completed { color: #1d4ed8; }
    :root[data-theme="light"] .svc-chip.dropped { color: #b91c1c; }

    .svc-hero-title {
        margin: 0 0 6px;
        font-size: 1.42rem;
        font-weight: 800;
        color: var(--dash-text, #eef4ff);
        line-height: 1.25;
    }
    .svc-hero-meta {
        display: flex;
        align-items: center;
        gap: 16px;
        flex-wrap: wrap;
        font-size: .85rem;
        color: var(--dash-muted, #94a3b8);
    }
    .svc-hero-meta span { display: inline-flex; align-items: center; gap: 6px; }
    .svc-hero-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }

    /* Live Spotlight Banner */
    .svc-live-banner {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
        padding: 16px 20px;
        border-radius: 14px;
        background: linear-gradient(135deg, rgba(6, 78, 59, .85) 0%, rgba(14, 116, 144, .82) 100%);
        border: 1px solid rgba(52, 211, 153, .42);
        color: #ecfdf5;
        box-shadow: 0 10px 26px rgba(16, 185, 129, .16);
    }
    .svc-live-dot {
        width: 9px;
        height: 9px;
        border-radius: 50%;
        background: #34d399;
        box-shadow: 0 0 0 4px rgba(52, 211, 153, .28);
        display: inline-block;
        animation: svcPulse 1.6s infinite;
    }
    @keyframes svcPulse { 0%, 100% { opacity: 1; } 50% { opacity: .35; } }
    .svc-live-pill {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 3px 10px;
        border-radius: 999px;
        background: rgba(16, 185, 129, .24);
        border: 1px solid rgba(52, 211, 153, .45);
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .06em;
        text-transform: uppercase;
        color: #a7f3d0;
        margin-bottom: 6px;
    }

    /* 4-Card KPI Strip */
    .svc-kpi-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
    }
    .svc-kpi-card {
        background: var(--dash-surface, #101d35);
        border: 1px solid var(--dash-border, rgba(148,163,184,.22));
        border-radius: 14px;
        padding: 15px 18px;
        display: flex;
        flex-direction: column;
        gap: 6px;
        transition: transform .16s ease, border-color .16s ease;
    }
    .svc-kpi-card:hover { transform: translateY(-2px); border-color: rgba(59, 130, 246, .42); }
    .svc-kpi-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: .72rem;
        font-weight: 750;
        text-transform: uppercase;
        letter-spacing: .05em;
        color: var(--dash-muted, #94a3b8);
    }
    .svc-kpi-icon {
        width: 30px;
        height: 30px;
        border-radius: 9px;
        display: grid;
        place-items: center;
        font-size: .85rem;
        background: rgba(59,130,246,.14);
        color: #60a5fa;
    }
    .svc-kpi-icon.green { background: rgba(16,185,129,.15); color: #10b981; }
    .svc-kpi-icon.amber { background: rgba(245,158,11,.15); color: #f59e0b; }
    .svc-kpi-icon.cyan { background: rgba(14,165,233,.15); color: #38bdf8; }
    .svc-kpi-val {
        font-size: 1.35rem;
        font-weight: 800;
        color: var(--dash-text, #eef4ff);
        line-height: 1.15;
    }
    .svc-kpi-sub { font-size: .78rem; color: var(--dash-muted, #94a3b8); }
    .svc-bar {
        height: 6px;
        border-radius: 999px;
        background: var(--dash-surface-2, rgba(148,163,184,.16));
        overflow: hidden;
        margin-top: 4px;
    }
    .svc-bar-fill {
        height: 100%;
        border-radius: 999px;
        background: linear-gradient(90deg, #3b82f6, #10b981);
    }

    /* Sessions Panel */
    .svc-panel {
        background: var(--dash-surface, #101d35);
        border: 1px solid var(--dash-border, rgba(148,163,184,.22));
        border-radius: 16px;
        overflow: hidden;
    }
    .svc-panel-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        padding: 15px 20px;
        border-bottom: 1px solid var(--dash-border, rgba(148,163,184,.18));
        background: var(--dash-surface-2, rgba(148,163,184,.05));
    }
    .svc-panel-head h3 {
        margin: 0;
        font-size: .98rem;
        font-weight: 750;
        color: var(--dash-text, #eef4ff);
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }
    .svc-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
        padding: 12px 20px;
        border-bottom: 1px solid var(--dash-border, rgba(148,163,184,.14));
    }
    .svc-filters { display: flex; gap: 6px; flex-wrap: wrap; }
    .svc-pill {
        border: 1px solid var(--dash-border, rgba(148,163,184,.24));
        background: transparent;
        color: var(--dash-muted, #94a3b8);
        border-radius: 999px;
        padding: 5px 12px;
        font-size: .76rem;
        font-weight: 700;
        cursor: pointer;
        transition: all .15s ease;
    }
    .svc-pill:hover { color: var(--dash-text, #eef4ff); border-color: rgba(59,130,246,.45); }
    .svc-pill.active {
        background: rgba(59,130,246,.16);
        border-color: rgba(59,130,246,.45);
        color: #60a5fa;
    }
    :root[data-theme="light"] .svc-pill.active { color: #1d4ed8; }

    .svc-search {
        min-width: 220px;
        padding: 7px 12px;
        border-radius: 9px;
        font-size: .82rem;
        background: var(--dash-surface-2, rgba(148,163,184,.08));
        border: 1px solid var(--dash-border, rgba(148,163,184,.24));
        color: var(--dash-text, #eef4ff);
    }

    .svc-session-title {
        font-weight: 750;
        color: var(--dash-text, #eef4ff);
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .svc-session-title:hover { color: #60a5fa; text-decoration: underline; }
    :root[data-theme="light"] .svc-session-title:hover { color: #1d4ed8; }
    .svc-session-desc {
        font-size: .78rem;
        color: var(--dash-muted, #94a3b8);
        margin-top: 3px;
        max-width: 300px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Status & Attendance Badges (Dark + Light safe) */
    .svc-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: .73rem;
        font-weight: 700;
        white-space: nowrap;
    }
    .svc-badge.ongoing { background: rgba(16,185,129,.16); color: #10b981; border: 1px solid rgba(16,185,129,.38); }
    .svc-badge.scheduled { background: rgba(59,130,246,.15); color: #60a5fa; border: 1px solid rgba(59,130,246,.36); }
    .svc-badge.completed { background: rgba(148,163,184,.16); color: var(--dash-muted, #94a3b8); border: 1px solid rgba(148,163,184,.3); }
    .svc-badge.cancelled { background: rgba(239,68,68,.15); color: #f87171; border: 1px solid rgba(239,68,68,.36); }
    .svc-badge.present { background: rgba(16,185,129,.15); color: #10b981; border: 1px solid rgba(16,185,129,.34); }
    .svc-badge.late { background: rgba(245,158,11,.15); color: #f59e0b; border: 1px solid rgba(245,158,11,.34); }
    .svc-badge.absent { background: rgba(239,68,68,.15); color: #f87171; border: 1px solid rgba(239,68,68,.34); }
    .svc-badge.excused { background: rgba(99,102,241,.15); color: #818cf8; border: 1px solid rgba(99,102,241,.36); }
    :root[data-theme="light"] .svc-badge.ongoing,
    :root[data-theme="light"] .svc-badge.present { color: #047857; }
    :root[data-theme="light"] .svc-badge.scheduled { color: #1d4ed8; }
    :root[data-theme="light"] .svc-badge.late { color: #b45309; }
    :root[data-theme="light"] .svc-badge.cancelled,
    :root[data-theme="light"] .svc-badge.absent { color: #b91c1c; }
    :root[data-theme="light"] .svc-badge.excused { color: #4338ca; }

    .svc-join-btn {
        background: #10b981 !important;
        border-color: #10b981 !important;
        color: #fff !important;
        font-weight: 700;
    }
    .svc-join-btn:hover { background: #059669 !important; border-color: #059669 !important; }

    .svc-reason {
        display: block;
        font-size: .72rem;
        color: var(--dash-muted, #94a3b8);
        margin-top: 4px;
        max-width: 195px;
        line-height: 1.35;
    }

    .svc-empty {
        text-align: center;
        padding: 40px 20px;
        color: var(--dash-muted, #94a3b8);
    }
    .svc-empty i { font-size: 2.2rem; opacity: .5; display: block; margin-bottom: 10px; }

    @media (max-width: 1024px) {
        .svc-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 600px) {
        .svc-kpi-grid { grid-template-columns: 1fr; }
        .svc-hero { padding: 18px; }
        .svc-search { width: 100%; min-width: 0; }
    }
</style>
@endpush

@section('content')
<div class="user-page svc-page">
    {{-- A broken video setup shows up while scanning the list, not only after opening a class. --}}
    @if($livekitProblem)
        @include('partials.livekit-config-warning', ['problem' => $livekitProblem])
    @endif

    @if(session('status'))
        <div class="alert alert-success" role="status" style="margin:0;">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger" role="alert" style="margin:0;">
            <i class="fa-solid fa-triangle-exclamation"></i> {{ session('error') }}
        </div>
    @endif

    {{-- ═══ CLASS HERO HEADER ═══ --}}
    <section class="svc-hero">
        <div class="svc-hero-top">
            <div style="min-width:0;flex:1;">
                <div class="svc-badges">
                    <span class="svc-chip"><i class="fa-solid fa-chalkboard"></i> {{ $class->code }}</span>
                    @if($class->course?->code)
                        <span class="svc-chip"><i class="fa-solid fa-book"></i> {{ $class->course->code }}</span>
                    @endif
                    <span class="svc-chip {{ in_array($enrollStatus, ['active', 'completed', 'dropped'], true) ? $enrollStatus : '' }}">
                        <i class="fa-solid fa-user-check"></i> {{ ucfirst($enrollment->status) }}
                    </span>
                </div>

                <h1 class="svc-hero-title">Virtual Classes &mdash; {{ $class->name }}</h1>

                <div class="svc-hero-meta">
                    <span><i class="fa-solid fa-book-open"></i> {{ $class->course->title ?? $class->course->name ?? 'Course' }}</span>
                    <span><i class="fa-solid fa-user-tie"></i> {{ $class->instructor->full_name ?? 'Instructor TBD' }}</span>
                    <span><i class="fa-regular fa-clock"></i> {{ $class->schedule ?? 'Schedule TBD' }}</span>
                </div>
            </div>

            <div class="svc-hero-actions">
                <a href="{{ $class->course ? route('student.courses.show', $class->course) : route('student.classes.index', ['feature' => 'virtual_classes']) }}" class="btn btn-secondary btn-sm">
                    <i class="fa-solid fa-arrow-left"></i> Back to Course
                </a>
                <a href="{{ route('student.classes.index', ['feature' => 'virtual_classes']) }}" class="btn btn-secondary btn-sm">
                    <i class="fa-solid fa-layer-group"></i> All My Classes
                </a>
            </div>
        </div>
    </section>

    {{-- ═══ LIVE SESSION SPOTLIGHT (only when a session is actively joinable) ═══ --}}
    @if(!empty($liveSession) && $liveSession->studentCanJoin())
        <section class="svc-live-banner">
            <div style="min-width:0;flex:1;">
                <div class="svc-live-pill"><span class="svc-live-dot"></span> Live Classroom Open Now</div>
                <div style="font-size:1.12rem;font-weight:800;color:#fff;margin-bottom:4px;">{{ $liveSession->title }}</div>
                <div style="font-size:.84rem;color:#d1fae5;display:flex;gap:14px;flex-wrap:wrap;">
                    <span><i class="fa-regular fa-clock"></i> {{ $liveSession->start_time ? \Carbon\Carbon::parse($liveSession->start_time)->format('g:i A') : '' }} &ndash; {{ $liveSession->end_time ? \Carbon\Carbon::parse($liveSession->end_time)->format('g:i A') : '' }}</span>
                    <span><i class="fa-solid fa-video"></i> {{ $liveSession->providerLabel() }}</span>
                </div>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <a href="{{ route('student.classes.virtual_classes.show', [$class, $liveSession]) }}" class="btn btn-secondary btn-sm" style="background:rgba(255,255,255,.15);border-color:rgba(255,255,255,.28);color:#fff;">
                    <i class="fa-solid fa-circle-info"></i> Details
                </a>
                <form action="{{ route('student.classes.virtual_classes.join', [$class, $liveSession]) }}" method="POST" style="display:inline;margin:0;">
                    @csrf
                    <button type="submit" class="btn svc-join-btn">
                        <i class="fa-solid fa-right-to-bracket"></i> Join Classroom Now
                    </button>
                </form>
            </div>
        </section>
    @endif

    {{-- ═══ 4-CARD KPI STRIP ═══ --}}
    <section class="svc-kpi-grid">
        <div class="svc-kpi-card">
            <div class="svc-kpi-head">
                <span>Total Sessions</span>
                <span class="svc-kpi-icon"><i class="fa-solid fa-video"></i></span>
            </div>
            <div class="svc-kpi-val">{{ $summaryData['total'] }}</div>
            <div class="svc-kpi-sub">Scheduled in {{ $class->code }}</div>
        </div>

        <div class="svc-kpi-card">
            <div class="svc-kpi-head">
                <span>Live Right Now</span>
                <span class="svc-kpi-icon green"><i class="fa-solid fa-tower-broadcast"></i></span>
            </div>
            <div class="svc-kpi-val" style="{{ $summaryData['live'] > 0 ? 'color:#10b981;' : '' }}">{{ $summaryData['live'] }}</div>
            <div class="svc-kpi-sub">{{ $summaryData['live'] > 0 ? 'Open and ready to join' : 'No active room at the moment' }}</div>
        </div>

        <div class="svc-kpi-card">
            <div class="svc-kpi-head">
                <span>Upcoming</span>
                <span class="svc-kpi-icon cyan"><i class="fa-regular fa-calendar-check"></i></span>
            </div>
            <div class="svc-kpi-val">{{ $summaryData['upcoming'] }}</div>
            <div class="svc-kpi-sub">Scheduled future sessions</div>
        </div>

        <div class="svc-kpi-card">
            <div class="svc-kpi-head">
                <span>My Attendance</span>
                <span class="svc-kpi-icon amber"><i class="fa-solid fa-user-check"></i></span>
            </div>
            <div class="svc-kpi-val">
                {{ $summaryData['attended'] }}@if($completedOrLive > 0)<span style="font-size:.86rem;font-weight:600;color:var(--dash-muted,#94a3b8);"> / {{ $completedOrLive }}</span>@endif
            </div>
            <div class="svc-kpi-sub">
                @if($completedOrLive > 0)
                    {{ $attendancePct }}% attendance rate
                    <div class="svc-bar"><div class="svc-bar-fill" style="width:{{ $attendancePct }}%;"></div></div>
                @else
                    Recorded automatically when you join
                @endif
            </div>
        </div>
    </section>

    {{-- ═══ SESSIONS TABLE PANEL ═══ --}}
    <section class="svc-panel">
        <div class="svc-panel-head">
            <h3><i class="fa-solid fa-calendar-days"></i> Class Sessions ({{ $virtualClasses->total() }})</h3>
            <span style="font-size:.78rem;color:var(--dash-muted,#94a3b8);">Live sessions appear first for quick access.</span>
        </div>

        @if($virtualClasses->count() > 0)
            <div class="svc-toolbar">
                <div class="svc-filters" role="group" aria-label="Filter sessions by status">
                    <button type="button" class="svc-pill active" data-filter="all">All</button>
                    <button type="button" class="svc-pill" data-filter="ongoing">Live</button>
                    <button type="button" class="svc-pill" data-filter="scheduled">Scheduled</button>
                    <button type="button" class="svc-pill" data-filter="completed">Completed</button>
                    <button type="button" class="svc-pill" data-filter="cancelled">Cancelled</button>
                </div>
                <input type="search" id="svcSearch" class="svc-search" placeholder="Search session title or topic…" aria-label="Search virtual classes">
            </div>

            <div class="table-responsive">
                <table class="table" id="svcTable" style="margin:0;">
                    <thead>
                        <tr>
                            <th>Session</th>
                            <th>Date &amp; Time</th>
                            <th>Platform</th>
                            <th>Status</th>
                            <th>My Attendance</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($virtualClasses as $vc)
                            @php
                                $myAtt = $vc->attendees->first();
                                // LiveKit sessions have no meeting_url, so the row asks the model instead of testing for a link.
                                $canJoin = $vc->studentCanJoin();
                                $startStr = $vc->start_time ? \Carbon\Carbon::parse($vc->start_time)->format('g:i A') : 'TBD';
                                $endStr = $vc->end_time ? \Carbon\Carbon::parse($vc->end_time)->format('g:i A') : 'TBD';
                            @endphp
                            <tr data-status="{{ $vc->status }}" data-search="{{ strtolower($vc->title . ' ' . ($vc->description ?? '') . ' ' . $vc->providerLabel()) }}">
                                <td>
                                    <a href="{{ route('student.classes.virtual_classes.show', [$class, $vc]) }}" class="svc-session-title">
                                        {{ $vc->title }}
                                    </a>
                                    @if($vc->description)
                                        <div class="svc-session-desc">{{ Str::limit($vc->description, 72) }}</div>
                                    @endif
                                </td>
                                <td style="white-space:nowrap;">
                                    <div style="font-weight:650;color:var(--dash-text,#eef4ff);">
                                        {{ $vc->meeting_date ? $vc->meeting_date->format('M d, Y') : 'TBD' }}
                                    </div>
                                    <div style="font-size:.78rem;color:var(--dash-muted,#94a3b8);margin-top:2px;">
                                        @if($vc->start_time && $vc->end_time)
                                            {{ $startStr }} &ndash; {{ $endStr }} &middot; {{ $vc->durationLabel() }}
                                        @else
                                            TBD
                                        @endif
                                    </div>
                                </td>
                                <td style="white-space:nowrap;">
                                    @switch($vc->meeting_provider)
                                        @case(\App\Models\VirtualClass::PROVIDER_ZOOM)
                                            <span style="display:inline-flex;align-items:center;gap:6px;font-size:.82rem;">
                                                <i class="fa-solid fa-video" style="color:#2D8CFF;"></i> Zoom
                                            </span>
                                            @break
                                        @case(\App\Models\VirtualClass::PROVIDER_GOOGLE_MEET)
                                            <span style="display:inline-flex;align-items:center;gap:6px;font-size:.82rem;">
                                                <i class="fa-brands fa-google" style="color:#34a853;"></i> Meet
                                            </span>
                                            @break
                                        @case(\App\Models\VirtualClass::PROVIDER_MICROSOFT_TEAMS)
                                            <span style="display:inline-flex;align-items:center;gap:6px;font-size:.82rem;">
                                                <i class="fa-brands fa-microsoft" style="color:#6264a7;"></i> Teams
                                            </span>
                                            @break
                                        @case(\App\Models\VirtualClass::PROVIDER_LIVEKIT)
                                            <span style="display:inline-flex;align-items:center;gap:6px;font-size:.82rem;">
                                                <i class="fa-solid fa-video" style="color:#0ea5e9;"></i> {{ $vc->providerLabel() }}
                                            </span>
                                            @break
                                        @default
                                            <span style="display:inline-flex;align-items:center;gap:6px;font-size:.82rem;color:var(--dash-muted,#94a3b8);">
                                                <i class="fa-solid fa-link"></i> {{ $vc->providerLabel() }}
                                            </span>
                                    @endswitch
                                </td>
                                <td>
                                    @if($vc->status === \App\Models\VirtualClass::STATUS_ONGOING)
                                        <span class="svc-badge ongoing"><span class="svc-live-dot" style="width:7px;height:7px;"></span> Live</span>
                                    @elseif($vc->status === \App\Models\VirtualClass::STATUS_SCHEDULED)
                                        <span class="svc-badge scheduled"><i class="fa-regular fa-calendar"></i> Scheduled</span>
                                    @elseif($vc->status === \App\Models\VirtualClass::STATUS_COMPLETED)
                                        <span class="svc-badge completed"><i class="fa-solid fa-check"></i> Completed</span>
                                    @elseif($vc->status === \App\Models\VirtualClass::STATUS_CANCELLED)
                                        <span class="svc-badge cancelled"><i class="fa-solid fa-ban"></i> Cancelled</span>
                                    @else
                                        <span class="svc-badge completed">{{ ucfirst($vc->status) }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if($myAtt)
                                        @php
                                            $attCls = in_array($myAtt->attendance_status, ['present', 'late', 'absent', 'excused'], true)
                                                ? $myAtt->attendance_status
                                                : 'completed';
                                        @endphp
                                        <span class="svc-badge {{ $attCls }}">
                                            <i class="fa-solid {{ $attCls === 'present' ? 'fa-check' : ($attCls === 'late' ? 'fa-clock' : ($attCls === 'absent' ? 'fa-xmark' : 'fa-circle-info')) }}"></i>
                                            {{ ucfirst($myAtt->attendance_status) }}
                                        </span>
                                        @if($myAtt->joined_at)
                                            <div style="font-size:.73rem;color:var(--dash-muted,#94a3b8);margin-top:3px;">
                                                Joined {{ $myAtt->joined_at->format('g:i A') }}
                                            </div>
                                        @endif
                                    @else
                                        @if($vc->status === \App\Models\VirtualClass::STATUS_COMPLETED)
                                            <span class="svc-badge absent"><i class="fa-solid fa-xmark"></i> Absent</span>
                                        @else
                                            <span style="color:var(--dash-muted,#94a3b8);font-size:.8rem;">Not joined yet</span>
                                        @endif
                                    @endif
                                </td>
                                <td>
                                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                                        @if($canJoin)
                                            <form action="{{ route('student.classes.virtual_classes.join', [$class, $vc]) }}" method="POST" style="display:inline;margin:0;" onsubmit="return confirm('Join this virtual class? Your attendance will be recorded.');">
                                                @csrf
                                                <button type="submit" class="btn btn-sm svc-join-btn">
                                                    <i class="fa-solid fa-right-to-bracket"></i> Join now
                                                </button>
                                            </form>
                                        @endif
                                        <a href="{{ route('student.classes.virtual_classes.show', [$class, $vc]) }}" class="btn btn-secondary btn-sm">
                                            <i class="fa-solid fa-eye"></i> Details
                                        </a>
                                    </div>
                                    @if(! $canJoin && ($reason = $vc->joinUnavailableReason()))
                                        <span class="svc-reason">{{ $reason }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($virtualClasses->hasPages())
                <div style="display:flex;justify-content:flex-end;padding:14px 20px;border-top:1px solid var(--dash-border,rgba(148,163,184,.14));">
                    {{ $virtualClasses->links() }}
                </div>
            @endif
        @else
            <div class="svc-empty">
                <i class="fa-solid fa-video-slash"></i>
                <div style="font-weight:750;color:var(--dash-text,#eef4ff);margin-bottom:4px;">No virtual classes scheduled yet</div>
                <div style="font-size:.84rem;">When your instructor schedules an online session for {{ $class->code }}, it will appear here automatically.</div>
            </div>
        @endif
    </section>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const table = document.getElementById('svcTable');
    const search = document.getElementById('svcSearch');
    const pills = document.querySelectorAll('.svc-pill');
    if (!table) return;

    let activeFilter = 'all';
    const rows = Array.from(table.querySelectorAll('tbody tr'));
    const apply = () => {
        const q = (search?.value || '').trim().toLowerCase();
        rows.forEach((tr) => {
            const st = tr.dataset.status || '';
            const txt = tr.dataset.search || '';
            const okStatus = activeFilter === 'all' || st === activeFilter;
            const okQuery = !q || txt.includes(q);
            tr.style.display = (okStatus && okQuery) ? '' : 'none';
        });
    };

    pills.forEach((p) => {
        p.addEventListener('click', () => {
            pills.forEach((x) => x.classList.remove('active'));
            p.classList.add('active');
            activeFilter = p.dataset.filter || 'all';
            apply();
        });
    });
    if (search) search.addEventListener('input', apply);
})();
</script>
@endpush
