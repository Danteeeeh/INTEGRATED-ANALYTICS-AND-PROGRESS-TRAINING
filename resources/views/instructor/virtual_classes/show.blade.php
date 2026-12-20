@extends('layouts.instructor')

@section('title', $virtualClass->title . ' - ' . $class->name)
@php
    $activeNav = 'virtual_classes';
    $pageTitle = 'Virtual Class Details';
    $pageIcon = '<i class="fa-solid fa-video"></i>';

    $isLiveNow = $virtualClass->isLiveNow();
    $isLiveKit = $virtualClass->isLiveKit();
    $attendees = $virtualClass->attendees;
    $attendeesCount = $attendees->count();
    $enrolledTotal = max(0, (int) ($enrolledCount ?? 0));
    $attendanceRate = $enrolledTotal > 0 ? min(100, (int) round(($attendeesCount / $enrolledTotal) * 100)) : 0;

    $presentCount = $attendees->where('attendance_status', 'present')->count();
    $lateCount = $attendees->where('attendance_status', 'late')->count();
    $absentCount = $attendees->where('attendance_status', 'absent')->count();
    $excusedCount = $attendees->where('attendance_status', 'excused')->count();

    $startFormatted = $virtualClass->start_time ? \Carbon\Carbon::parse($virtualClass->start_time)->format('g:i A') : 'TBD';
    $endFormatted = $virtualClass->end_time ? \Carbon\Carbon::parse($virtualClass->end_time)->format('g:i A') : 'TBD';
    $endsAt = $virtualClass->endsAt();
    $startsAt = $virtualClass->startsAt();
    $permanentClassLink = $permanentClassLink ?? route('student.classes.virtual_classes.live', $class);
    $relatedSessions = $relatedSessions ?? collect();
    $roomUsageCount = (int) ($roomUsageCount ?? 1);
    $reopenDefaultStart = old('start_time', now()->format('H:i'));
    $reopenDefaultEnd = old('end_time', now()->addHour()->format('H:i'));
    if ($reopenDefaultEnd <= $reopenDefaultStart) {
        $reopenDefaultStart = '09:00';
        $reopenDefaultEnd = '10:00';
    }
@endphp

@push('styles')
<style>
    .vc-show-wrap { display: flex; flex-direction: column; gap: 18px; }

    /* Hero Card */
    .vc-hero {
        position: relative;
        border-radius: 16px;
        padding: 22px 24px;
        background: var(--dash-surface, #101d35);
        border: 1px solid var(--dash-border, rgba(148,163,184,.22));
        box-shadow: 0 12px 30px rgba(2, 6, 23, .14);
        overflow: hidden;
    }
    .vc-hero::before {
        content: "";
        position: absolute;
        inset: 0 0 auto 0;
        height: 4px;
        background: linear-gradient(90deg, #3b82f6, #06b6d4);
    }
    .vc-hero.status-ongoing::before { background: linear-gradient(90deg, #10b981, #06b6d4); }
    .vc-hero.status-completed::before { background: linear-gradient(90deg, #64748b, #94a3b8); }
    .vc-hero.status-cancelled::before { background: linear-gradient(90deg, #ef4444, #f97316); }

    .vc-hero-top {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        flex-wrap: wrap;
    }
    .vc-hero-badges {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        margin-bottom: 10px;
    }
    .vc-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 11px;
        border-radius: 999px;
        font-size: .74rem;
        font-weight: 700;
        border: 1px solid var(--dash-border, rgba(148,163,184,.22));
        background: var(--dash-surface-2, rgba(148,163,184,.10));
        color: var(--dash-text, #eef4ff);
    }
    .vc-chip-live {
        background: rgba(16, 185, 129, .16);
        border-color: rgba(16, 185, 129, .42);
        color: #10b981;
    }
    .vc-chip-live .vc-dot-pulse {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: #10b981;
        box-shadow: 0 0 0 4px rgba(16, 185, 129, .24);
        animation: vcShowPulse 1.7s infinite;
    }
    @keyframes vcShowPulse { 0%, 100% { opacity: 1; } 50% { opacity: .35; } }
    .vc-chip-scheduled {
        background: rgba(59, 130, 246, .15);
        border-color: rgba(59, 130, 246, .38);
        color: #60a5fa;
    }
    .vc-chip-completed {
        background: rgba(148, 163, 184, .16);
        border-color: rgba(148, 163, 184, .34);
        color: var(--dash-muted, #94a3b8);
    }
    .vc-chip-cancelled {
        background: rgba(239, 68, 68, .15);
        border-color: rgba(239, 68, 68, .38);
        color: #f87171;
    }
    .vc-chip-provider {
        background: rgba(14, 165, 233, .14);
        border-color: rgba(14, 165, 233, .34);
        color: #38bdf8;
    }
    :root[data-theme="light"] .vc-chip-scheduled { color: #1d4ed8; }
    :root[data-theme="light"] .vc-chip-live { color: #047857; }
    :root[data-theme="light"] .vc-chip-cancelled { color: #b91c1c; }
    :root[data-theme="light"] .vc-chip-provider { color: #0369a1; }

    .vc-hero-title {
        margin: 0 0 6px;
        font-size: 1.45rem;
        font-weight: 800;
        color: var(--dash-text, #eef4ff);
        line-height: 1.25;
    }
    .vc-hero-sub {
        display: flex;
        align-items: center;
        gap: 14px;
        flex-wrap: wrap;
        font-size: .86rem;
        color: var(--dash-muted, #94a3b8);
    }
    .vc-hero-sub span { display: inline-flex; align-items: center; gap: 6px; }

    .vc-hero-actions {
        margin-top: 18px;
        padding-top: 16px;
        border-top: 1px solid var(--dash-border, rgba(148,163,184,.18));
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
    }
    .vc-action-group {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }
    .vc-action-group form { display: inline-flex; margin: 0; }
    .vc-btn-danger {
        background: #dc2626 !important;
        border-color: #dc2626 !important;
        color: #fff !important;
    }
    .vc-btn-danger:hover {
        background: #b91c1c !important;
        border-color: #b91c1c !important;
    }

    /* KPI Strip */
    .vc-kpi-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
    }
    .vc-kpi-card {
        background: var(--dash-surface, #101d35);
        border: 1px solid var(--dash-border, rgba(148,163,184,.22));
        border-radius: 14px;
        padding: 16px 18px;
        display: flex;
        flex-direction: column;
        gap: 6px;
        transition: transform .16s ease, border-color .16s ease;
    }
    .vc-kpi-card:hover { transform: translateY(-2px); border-color: rgba(59, 130, 246, .42); }
    .vc-kpi-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: .74rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .05em;
        color: var(--dash-muted, #94a3b8);
    }
    .vc-kpi-icon {
        width: 30px;
        height: 30px;
        border-radius: 9px;
        display: grid;
        place-items: center;
        font-size: .85rem;
        background: rgba(59, 130, 246, .14);
        color: #60a5fa;
    }
    .vc-kpi-icon.green { background: rgba(16, 185, 129, .15); color: #10b981; }
    .vc-kpi-icon.amber { background: rgba(245, 158, 11, .15); color: #f59e0b; }
    .vc-kpi-icon.red { background: rgba(239, 68, 68, .15); color: #f87171; }
    .vc-kpi-value {
        font-size: 1.28rem;
        font-weight: 800;
        color: var(--dash-text, #eef4ff);
        line-height: 1.2;
    }
    .vc-kpi-foot {
        font-size: .78rem;
        color: var(--dash-muted, #94a3b8);
    }
    .vc-progress-bar {
        height: 6px;
        border-radius: 999px;
        background: var(--dash-surface-2, rgba(148,163,184,.16));
        overflow: hidden;
        margin-top: 4px;
    }
    .vc-progress-fill {
        height: 100%;
        border-radius: 999px;
        background: linear-gradient(90deg, #3b82f6, #10b981);
        transition: width .3s ease;
    }

    /* Main 2-column Workspace */
    .vc-show-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.55fr) minmax(0, 1fr);
        gap: 18px;
        align-items: start;
    }
    .vc-stack { display: flex; flex-direction: column; gap: 18px; min-width: 0; }

    .vc-panel {
        background: var(--dash-surface, #101d35);
        border: 1px solid var(--dash-border, rgba(148,163,184,.22));
        border-radius: 14px;
        overflow: hidden;
    }
    .vc-panel-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        padding: 14px 18px;
        border-bottom: 1px solid var(--dash-border, rgba(148,163,184,.18));
        background: var(--dash-surface-2, rgba(148,163,184,.05));
    }
    .vc-panel-head h3 {
        margin: 0;
        font-size: .95rem;
        font-weight: 750;
        color: var(--dash-text, #eef4ff);
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }
    .vc-panel-body { padding: 18px; }

    /* Info Tile Grid */
    .vc-meta-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }
    .vc-meta-item {
        padding: 12px 14px;
        border-radius: 10px;
        background: var(--dash-surface-2, rgba(148,163,184,.07));
        border: 1px solid var(--dash-border, rgba(148,163,184,.14));
        min-width: 0;
    }
    .vc-meta-item.full { grid-column: 1 / -1; }
    .vc-meta-label {
        font-size: .7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .05em;
        color: var(--dash-muted, #94a3b8);
        margin-bottom: 4px;
    }
    .vc-meta-val {
        font-size: .88rem;
        font-weight: 650;
        color: var(--dash-text, #eef4ff);
        overflow-wrap: anywhere;
    }

    .vc-agenda-box {
        font-size: .88rem;
        line-height: 1.65;
        color: var(--dash-text, #eef4ff);
        white-space: pre-wrap;
        overflow-wrap: anywhere;
    }
    .vc-agenda-empty {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        font-size: .84rem;
        color: var(--dash-muted, #94a3b8);
    }

    /* Live Monitor + Share Link + Checklist */
    .vc-live-monitor {
        padding: 14px;
        border-radius: 12px;
        background: rgba(16, 185, 129, .09);
        border: 1px solid rgba(16, 185, 129, .28);
        margin-bottom: 14px;
    }
    .vc-live-monitor-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 8px;
        font-size: .82rem;
        font-weight: 750;
        color: #10b981;
    }
    .vc-live-roster {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        margin-top: 8px;
    }
    .vc-live-pill {
        font-size: .73rem;
        font-weight: 650;
        padding: 3px 9px;
        border-radius: 999px;
        background: var(--dash-surface, #101d35);
        border: 1px solid var(--dash-border, rgba(148,163,184,.22));
        color: var(--dash-text, #eef4ff);
    }

    .vc-share-box {
        display: flex;
        gap: 8px;
        align-items: stretch;
        margin-top: 6px;
    }
    .vc-share-input {
        flex: 1;
        min-width: 0;
        padding: 9px 12px;
        border-radius: 9px;
        font-size: .8rem;
        background: var(--dash-surface-2, rgba(148,163,184,.08));
        border: 1px solid var(--dash-border, rgba(148,163,184,.22));
        color: var(--dash-text, #eef4ff);
    }

    .vc-checklist {
        list-style: none;
        padding: 0;
        margin: 14px 0 0;
        display: flex;
        flex-direction: column;
        gap: 9px;
    }
    .vc-checklist li {
        display: flex;
        align-items: flex-start;
        gap: 9px;
        font-size: .82rem;
        color: var(--dash-muted, #94a3b8);
        line-height: 1.45;
    }
    .vc-checklist li i { color: #10b981; margin-top: 3px; flex-shrink: 0; }
    .vc-checklist li.warn i { color: #f59e0b; }

    /* Attendees Section */
    .vc-att-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
        padding: 12px 18px;
        border-bottom: 1px solid var(--dash-border, rgba(148,163,184,.16));
    }
    .vc-att-filters {
        display: flex;
        align-items: center;
        gap: 6px;
        flex-wrap: wrap;
    }
    .vc-filter-pill {
        border: 1px solid var(--dash-border, rgba(148,163,184,.24));
        background: transparent;
        color: var(--dash-muted, #94a3b8);
        border-radius: 999px;
        padding: 4px 11px;
        font-size: .75rem;
        font-weight: 700;
        cursor: pointer;
        transition: all .15s ease;
    }
    .vc-filter-pill:hover { color: var(--dash-text, #eef4ff); border-color: rgba(59,130,246,.45); }
    .vc-filter-pill.active {
        background: rgba(59, 130, 246, .16);
        border-color: rgba(59, 130, 246, .45);
        color: #60a5fa;
    }
    :root[data-theme="light"] .vc-filter-pill.active { color: #1d4ed8; }

    .vc-att-search {
        min-width: 210px;
        padding: 7px 12px;
        border-radius: 9px;
        font-size: .82rem;
        background: var(--dash-surface-2, rgba(148,163,184,.08));
        border: 1px solid var(--dash-border, rgba(148,163,184,.24));
        color: var(--dash-text, #eef4ff);
    }

    .vc-att-student {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
    }
    .vc-att-avatar {
        width: 34px;
        height: 34px;
        border-radius: 50%;
        background: linear-gradient(135deg, #2563eb, #0891b2);
        color: #fff;
        font-weight: 800;
        font-size: .78rem;
        display: grid;
        place-items: center;
        flex-shrink: 0;
    }
    .vc-att-name { font-weight: 700; color: var(--dash-text, #eef4ff); font-size: .86rem; }
    .vc-att-email { font-size: .76rem; color: var(--dash-muted, #94a3b8); }

    .vc-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 3px 10px;
        border-radius: 999px;
        font-size: .73rem;
        font-weight: 700;
    }
    .vc-status-pill.present { background: rgba(16,185,129,.15); color: #10b981; border: 1px solid rgba(16,185,129,.34); }
    .vc-status-pill.late { background: rgba(245,158,11,.15); color: #f59e0b; border: 1px solid rgba(245,158,11,.34); }
    .vc-status-pill.absent { background: rgba(239,68,68,.15); color: #f87171; border: 1px solid rgba(239,68,68,.34); }
    .vc-status-pill.excused { background: rgba(59,130,246,.15); color: #60a5fa; border: 1px solid rgba(59,130,246,.34); }
    .vc-status-pill.unknown { background: rgba(148,163,184,.16); color: var(--dash-muted, #94a3b8); border: 1px solid rgba(148,163,184,.3); }
    :root[data-theme="light"] .vc-status-pill.present { color: #047857; }
    :root[data-theme="light"] .vc-status-pill.late { color: #b45309; }
    :root[data-theme="light"] .vc-status-pill.absent { color: #b91c1c; }
    :root[data-theme="light"] .vc-status-pill.excused { color: #1d4ed8; }

    .vc-empty-att {
        text-align: center;
        padding: 34px 20px;
        color: var(--dash-muted, #94a3b8);
    }
    .vc-empty-att i { font-size: 1.9rem; opacity: .55; margin-bottom: 8px; display: block; }

    @media (max-width: 1024px) {
        .vc-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .vc-show-grid { grid-template-columns: 1fr; }
    }
    @media (max-width: 600px) {
        .vc-kpi-grid { grid-template-columns: 1fr; }
        .vc-meta-grid { grid-template-columns: 1fr; }
        .vc-hero { padding: 18px; }
    }
</style>
@endpush

@section('content')
<div class="user-page vc-show-wrap">
    {{-- A broken video setup is visible before the Start / Join buttons below. --}}
    @if($livekitProblem)
        @include('partials.livekit-config-warning', ['problem' => $livekitProblem])
    @endif

    @if(session('success'))
        <div class="alert alert-success" role="status" style="margin:0;">
            <i class="fa-solid fa-circle-check"></i> {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger" role="alert" style="margin:0;">
            <i class="fa-solid fa-triangle-exclamation"></i> {{ session('error') }}
        </div>
    @endif

    {{-- ═══ HERO HEADER ═══ --}}
    <section class="vc-hero status-{{ $virtualClass->status }}">
        <div class="vc-hero-top">
            <div style="min-width:0;flex:1;">
                <div class="vc-hero-badges">
                    @if($virtualClass->status === 'ongoing')
                        <span class="vc-chip vc-chip-live"><span class="vc-dot-pulse"></span> Live Now</span>
                    @elseif($virtualClass->status === 'scheduled')
                        <span class="vc-chip vc-chip-scheduled"><i class="fa-solid fa-calendar-day"></i> Scheduled</span>
                    @elseif($virtualClass->status === 'completed')
                        <span class="vc-chip vc-chip-completed"><i class="fa-solid fa-circle-check"></i> Completed</span>
                    @else
                        <span class="vc-chip vc-chip-cancelled"><i class="fa-solid fa-ban"></i> {{ ucfirst($virtualClass->status) }}</span>
                    @endif

                    <span class="vc-chip"><i class="fa-solid fa-chalkboard"></i> {{ $class->code }}</span>
                    @if($virtualClass->course?->code)
                        <span class="vc-chip"><i class="fa-solid fa-book"></i> {{ $virtualClass->course->code }}</span>
                    @endif
                    <span class="vc-chip vc-chip-provider"><i class="fa-solid fa-video"></i> {{ $virtualClass->providerLabel() }}</span>
                    @if($roomUsageCount > 1)
                        <span class="vc-chip"><i class="fa-solid fa-rotate"></i> Reusable Room · {{ $roomUsageCount }} sessions</span>
                    @endif
                </div>

                <h1 class="vc-hero-title">{{ $virtualClass->title }}</h1>

                <div class="vc-hero-sub">
                    <span><i class="fa-regular fa-calendar"></i> {{ $virtualClass->meeting_date?->format('l, F j, Y') ?? 'TBD' }}</span>
                    <span><i class="fa-regular fa-clock"></i> {{ $startFormatted }} &ndash; {{ $endFormatted }} ({{ $virtualClass->durationLabel() }})</span>
                    <span><i class="fa-solid fa-user-tie"></i> {{ $virtualClass->instructor?->full_name ?? '—' }}</span>
                </div>
            </div>

            <a href="{{ route('instructor.classes.virtual_classes.index', $class) }}" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-arrow-left"></i> Back to Virtual Classes
            </a>
        </div>

        <div class="vc-hero-actions">
            <div class="vc-action-group">
                @if($virtualClass->canStart())
                    @if($isLiveKit)
                        <form method="POST" action="{{ route('instructor.classes.virtual_classes.start', [$class, $virtualClass]) }}">
                            @csrf
                            <input type="hidden" name="join" value="1">
                            <button type="submit" class="btn btn-primary">
                                <i class="fa-solid fa-video"></i> Start &amp; Join Classroom
                            </button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('instructor.classes.virtual_classes.start', [$class, $virtualClass]) }}" onsubmit="return confirm('Start this virtual class now? This will change status to Ongoing.');">
                        @csrf
                        <button type="submit" class="btn btn-secondary">
                            <i class="fa-solid fa-play"></i> Start Class
                        </button>
                    </form>
                @endif

                {{-- Built-in Virtual Classroom: once ongoing, the instructor enters the room directly from the LMS. --}}
                @if($isLiveKit && $virtualClass->status === 'ongoing' && ! $virtualClass->hasEnded())
                    <a href="{{ route('instructor.classes.virtual_classes.room', [$class, $virtualClass]) }}" class="btn btn-primary">
                        <i class="fa-solid fa-video"></i> Join Virtual Classroom
                    </a>
                @endif

                @if($virtualClass->meeting_url && ! $isLiveKit && ! $virtualClass->hasEnded())
                    <a href="{{ $virtualClass->meeting_url }}" target="_blank" rel="noopener" class="btn btn-primary">
                        <i class="fa-solid fa-arrow-up-right-from-square"></i> Open Meeting
                    </a>
                @endif

                @if($virtualClass->status === \App\Models\VirtualClass::STATUS_SCHEDULED)
                    <a href="{{ route('instructor.classes.virtual_classes.edit', [$class, $virtualClass]) }}" class="btn btn-secondary">
                        <i class="fa-solid fa-pen"></i> Edit / Reschedule
                    </a>
                @endif

                @if($virtualClass->canReopen())
                    <button type="button" id="vcReopenToggleBtn" class="btn btn-primary" aria-expanded="{{ $errors->any() ? 'true' : 'false' }}" aria-controls="vcReopenPanel">
                        <i class="fa-solid fa-rotate-right"></i> Reopen Same Link
                    </button>
                    <a href="{{ route('instructor.classes.virtual_classes.create', [$class, 'reuse' => $virtualClass->id]) }}" class="btn btn-secondary">
                        <i class="fa-solid fa-copy"></i> New Session (Same Room)
                    </a>
                @elseif($isLiveKit)
                    <a href="{{ route('instructor.classes.virtual_classes.create', [$class, 'reuse' => $virtualClass->id]) }}" class="btn btn-secondary">
                        <i class="fa-solid fa-copy"></i> Reuse Room
                    </a>
                @endif
            </div>

            <div class="vc-action-group">
                @if($virtualClass->canEnd())
                    <form method="POST" action="{{ route('instructor.classes.virtual_classes.end', [$class, $virtualClass]) }}" onsubmit="return confirm('Close this virtual class now? Students will no longer be able to join.');">
                        @csrf
                        <button type="submit" class="btn vc-btn-danger">
                            <i class="fa-solid fa-stop"></i> End Class Now
                        </button>
                    </form>
                @endif

                @if($virtualClass->canCancel())
                    <form method="POST" action="{{ route('instructor.classes.virtual_classes.cancel', [$class, $virtualClass]) }}" onsubmit="return confirm('Cancel this virtual class? Students will no longer see it as upcoming.');">
                        @csrf
                        <button type="submit" class="btn btn-secondary" style="color:#f87171;border-color:rgba(239,68,68,.4);">
                            <i class="fa-solid fa-ban"></i> Cancel Class
                        </button>
                    </form>
                @endif

                @if(! $virtualClass->isLiveNow())
                    <form method="POST" action="{{ route('instructor.classes.virtual_classes.destroy', [$class, $virtualClass]) }}" onsubmit="return confirm('Delete this virtual class? It will be removed from the list.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-secondary" style="color:#f87171;border-color:rgba(239,68,68,.4);">
                            <i class="fa-solid fa-trash-can"></i> Delete
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </section>

    {{-- ═══ INLINE REOPEN / REUSE SAME LINK PANEL ═══ --}}
    @if($virtualClass->canReopen())
        <section class="vc-panel" id="vcReopenPanel" @if(! $errors->any()) hidden @endif>
            <div class="vc-panel-head">
                <h3><i class="fa-solid fa-rotate-right"></i> Reopen &amp; Reuse Exact Same Room Link</h3>
                <button type="button" id="vcReopenCloseBtn" class="btn btn-secondary btn-sm">
                    <i class="fa-solid fa-xmark"></i> Close
                </button>
            </div>
            <div class="vc-panel-body">
                @if($errors->any())
                    <div class="alert alert-danger" role="alert" style="margin-bottom:14px;">
                        <i class="fa-solid fa-triangle-exclamation"></i> {{ $errors->first() }}
                    </div>
                @endif
                <p style="margin:0 0 14px;font-size:.84rem;color:var(--dash-muted,#94a3b8);line-height:1.5;">
                    Reopening keeps the <strong>exact same Student Portal Link and built-in classroom room</strong> — any link you already shared with students will work again immediately.
                </p>
                <form method="POST" action="{{ route('instructor.classes.virtual_classes.reuse', [$class, $virtualClass]) }}">
                    @csrf
                    <div class="form-grid" style="margin-bottom:14px;">
                        <div class="form-field full">
                            <label for="vc_reopen_title">Session Title</label>
                            <input type="text" id="vc_reopen_title" name="title" value="{{ old('title', $virtualClass->title) }}" maxlength="255" placeholder="Keep existing title or update">
                        </div>
                        <div class="form-field">
                            <label for="vc_reopen_date">New Date <span class="req">*</span></label>
                            <input type="date" id="vc_reopen_date" name="meeting_date" required value="{{ old('meeting_date', now()->toDateString()) }}">
                        </div>
                        <div class="form-field">
                            <label for="vc_reopen_start">Start Time <span class="req">*</span></label>
                            <input type="time" id="vc_reopen_start" name="start_time" required value="{{ $reopenDefaultStart }}">
                        </div>
                        <div class="form-field">
                            <label for="vc_reopen_end">End Time <span class="req">*</span></label>
                            <input type="time" id="vc_reopen_end" name="end_time" required value="{{ $reopenDefaultEnd }}">
                        </div>
                        <div class="form-field full" style="display:flex;align-items:center;gap:8px;flex-direction:row;">
                            <input type="checkbox" id="vc_reopen_start_now" name="start_now" value="1" @checked(old('start_now')) style="width:auto;margin:0;">
                            <label for="vc_reopen_start_now" style="margin:0;font-weight:600;cursor:pointer;">Start &amp; Join Classroom immediately after reopening</label>
                        </div>
                    </div>
                    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-rotate-right"></i> Confirm Reopen Same Link
                        </button>
                        <a href="{{ route('instructor.classes.virtual_classes.create', [$class, 'reuse' => $virtualClass->id]) }}" class="btn btn-secondary">
                            <i class="fa-solid fa-copy"></i> Or Create Separate Session Instead
                        </a>
                    </div>
                </form>
            </div>
        </section>
    @endif

    {{-- ═══ 4-CARD KPI STRIP ═══ --}}
    <section class="vc-kpi-grid">
        <div class="vc-kpi-card">
            <div class="vc-kpi-head">
                <span>Session Status</span>
                <span class="vc-kpi-icon {{ $virtualClass->status === 'ongoing' ? 'green' : ($virtualClass->status === 'cancelled' ? 'red' : '') }}">
                    <i class="fa-solid {{ $virtualClass->status === 'ongoing' ? 'fa-tower-broadcast' : ($virtualClass->status === 'completed' ? 'fa-circle-check' : ($virtualClass->status === 'cancelled' ? 'fa-ban' : 'fa-calendar-clock')) }}"></i>
                </span>
            </div>
            <div class="vc-kpi-value">{{ ucfirst($virtualClass->status) }}</div>
            <div class="vc-kpi-foot">
                @if($virtualClass->status === 'completed')
                    Session closed
                @elseif($virtualClass->status === 'cancelled')
                    Cancelled by instructor
                @elseif($endsAt)
                    Auto-closes {{ $endsAt->format('g:i A') }} ({{ $endsAt->diffForHumans() }})
                @else
                    Schedule pending
                @endif
            </div>
        </div>

        <div class="vc-kpi-card">
            <div class="vc-kpi-head">
                <span>Duration &amp; Window</span>
                <span class="vc-kpi-icon"><i class="fa-regular fa-clock"></i></span>
            </div>
            <div class="vc-kpi-value">{{ $virtualClass->durationLabel() }}</div>
            <div class="vc-kpi-foot">{{ $startFormatted }} &ndash; {{ $endFormatted }}</div>
        </div>

        <div class="vc-kpi-card">
            <div class="vc-kpi-head">
                <span>Attendance</span>
                <span class="vc-kpi-icon green"><i class="fa-solid fa-users"></i></span>
            </div>
            <div class="vc-kpi-value">
                {{ $attendeesCount }}@if($enrolledTotal > 0)<span style="font-size:.86rem;font-weight:600;color:var(--dash-muted,#94a3b8);"> / {{ $enrolledTotal }}</span>@endif
            </div>
            <div class="vc-kpi-foot">
                @if($enrolledTotal > 0)
                    {{ $attendanceRate }}% of active class joined
                    <div class="vc-progress-bar"><div class="vc-progress-fill" style="width:{{ $attendanceRate }}%;"></div></div>
                @else
                    {{ $attendeesCount === 1 ? '1 student recorded' : $attendeesCount . ' students recorded' }}
                @endif
            </div>
        </div>

        <div class="vc-kpi-card">
            <div class="vc-kpi-head">
                <span>Video Engine</span>
                <span class="vc-kpi-icon {{ $livekitProblem ? 'red' : 'green' }}">
                    <i class="fa-solid {{ $livekitProblem ? 'fa-triangle-exclamation' : 'fa-shield-check' }}"></i>
                </span>
            </div>
            <div class="vc-kpi-value">{{ $livekitProblem ? 'Setup Needed' : 'Ready' }}</div>
            <div class="vc-kpi-foot">
                @if($livekitProblem)
                    Needs LiveKit config in Super Admin Settings
                @elseif($isLiveKit)
                    Built-in LiveKit · No 3rd-party link needed
                @else
                    {{ $virtualClass->providerLabel() }}
                @endif
            </div>
        </div>
    </section>

    {{-- ═══ 2-COLUMN WORKSPACE ═══ --}}
    <div class="vc-show-grid">
        <div class="vc-stack">
            {{-- Session Details Card --}}
            <div class="vc-panel">
                <div class="vc-panel-head">
                    <h3><i class="fa-solid fa-circle-info"></i> Session Information</h3>
                    <span class="vc-chip">{{ $class->name }}</span>
                </div>
                <div class="vc-panel-body">
                    <div class="vc-meta-grid">
                        <div class="vc-meta-item">
                            <div class="vc-meta-label">Class</div>
                            <div class="vc-meta-val">{{ $class->code }} &mdash; {{ $class->name }}</div>
                        </div>
                        <div class="vc-meta-item">
                            <div class="vc-meta-label">Course</div>
                            <div class="vc-meta-val">{{ $virtualClass->course?->code ?? '—' }} &mdash; {{ $virtualClass->course?->title ?? $virtualClass->course?->name ?? '—' }}</div>
                        </div>
                        <div class="vc-meta-item">
                            <div class="vc-meta-label">Instructor</div>
                            <div class="vc-meta-val">{{ $virtualClass->instructor?->full_name ?? '—' }}</div>
                        </div>
                        <div class="vc-meta-item">
                            <div class="vc-meta-label">Meeting Platform</div>
                            <div class="vc-meta-val">
                                <i class="fa-solid fa-video" style="color:#0ea5e9;margin-right:4px;"></i>
                                {{ $virtualClass->providerLabel() }}
                            </div>
                        </div>
                        <div class="vc-meta-item">
                            <div class="vc-meta-label">Meeting Date</div>
                            <div class="vc-meta-val">{{ $virtualClass->meeting_date?->format('l, F j, Y') ?? 'TBD' }}</div>
                        </div>
                        <div class="vc-meta-item">
                            <div class="vc-meta-label">Time Window</div>
                            <div class="vc-meta-val">{{ $startFormatted }} &ndash; {{ $endFormatted }}</div>
                        </div>
                        <div class="vc-meta-item full">
                            <div class="vc-meta-label">Auto-Close Policy</div>
                            <div class="vc-meta-val">
                                @if($virtualClass->status === 'completed')
                                    Closed automatically at the end of the session.
                                @elseif($endsAt)
                                    Closes automatically at {{ $endsAt->format('g:i A') }} ({{ $endsAt->diffForHumans() }}).
                                @else
                                    No end time set.
                                @endif
                            </div>
                        </div>

                        @if($virtualClass->meeting_url)
                            <div class="vc-meta-item full">
                                <div class="vc-meta-label">External Meeting URL</div>
                                <div class="vc-meta-val">
                                    <a href="{{ $virtualClass->meeting_url }}" target="_blank" rel="noopener" style="color:#38bdf8;">{{ $virtualClass->meeting_url }}</a>
                                </div>
                            </div>
                        @endif
                        @if($virtualClass->meeting_id)
                            <div class="vc-meta-item">
                                <div class="vc-meta-label">Meeting ID</div>
                                <div class="vc-meta-val"><code>{{ $virtualClass->meeting_id }}</code></div>
                            </div>
                        @endif
                        @if($virtualClass->meeting_password)
                            <div class="vc-meta-item">
                                <div class="vc-meta-label">Meeting Password</div>
                                <div class="vc-meta-val"><code>{{ $virtualClass->meeting_password }}</code></div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Agenda / Description Card --}}
            <div class="vc-panel">
                <div class="vc-panel-head">
                    <h3><i class="fa-solid fa-align-left"></i> Session Agenda &amp; Notes</h3>
                    @if($virtualClass->status === \App\Models\VirtualClass::STATUS_SCHEDULED)
                        <a href="{{ route('instructor.classes.virtual_classes.edit', [$class, $virtualClass]) }}" class="btn btn-secondary btn-sm">
                            <i class="fa-solid fa-pen"></i> Edit
                        </a>
                    @endif
                </div>
                <div class="vc-panel-body">
                    @if($virtualClass->description)
                        <div class="vc-agenda-box">{{ $virtualClass->description }}</div>
                    @else
                        <div class="vc-agenda-empty">
                            <span>No agenda or session notes have been added yet.</span>
                            @if($virtualClass->status === \App\Models\VirtualClass::STATUS_SCHEDULED)
                                <a href="{{ route('instructor.classes.virtual_classes.edit', [$class, $virtualClass]) }}" class="btn btn-secondary btn-sm">
                                    <i class="fa-solid fa-plus"></i> Add agenda
                                </a>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Right Column: Live Room Monitor & Host Controls --}}
        <div class="vc-stack">
            <div class="vc-panel">
                <div class="vc-panel-head">
                    <h3><i class="fa-solid fa-sliders"></i> Host Controls &amp; Access</h3>
                </div>
                <div class="vc-panel-body">
                    @if($isLiveNow && $isLiveKit)
                        <div class="vc-live-monitor" id="vcLiveMonitor" data-live-url="{{ route('instructor.classes.virtual_classes.live-count', [$class, $virtualClass]) }}">
                            <div class="vc-live-monitor-head">
                                <span><i class="fa-solid fa-tower-broadcast"></i> Live Room Monitor</span>
                                <span id="vcLiveHeadcount">Checking…</span>
                            </div>
                            <div style="font-size:.78rem;color:var(--dash-muted,#94a3b8);" id="vcLiveSub">
                                Polling active participants in the classroom…
                            </div>
                            <div class="vc-live-roster" id="vcLiveRoster"></div>
                        </div>
                    @endif

                    <div class="vc-meta-label">Permanent Class Classroom Link (Reusable)</div>
                    <div class="vc-share-box">
                        <input type="text" id="permanentClassLink" class="vc-share-input" value="{{ $permanentClassLink }}" readonly>
                        <button type="button" id="copyPermanentLinkBtn" class="btn btn-primary btn-sm">
                            <i class="fa-regular fa-copy"></i> Copy
                        </button>
                    </div>
                    <div id="copyPermanentHint" style="font-size:.75rem;color:#10b981;margin-top:5px;min-height:16px;"></div>
                    <p style="margin:0 0 14px;font-size:.76rem;color:var(--dash-muted,#94a3b8);line-height:1.45;">
                        Share this once in your class GC — it always sends enrolled students directly to whichever virtual class is live for <strong>{{ $class->code }}</strong>.
                    </p>

                    <div class="vc-meta-label">This Session's Direct Portal Link</div>
                    <div class="vc-share-box">
                        <input type="text" id="studentPortalLink" class="vc-share-input" value="{{ $studentJoinUrl ?? route('student.classes.virtual_classes.show', [$class, $virtualClass]) }}" readonly>
                        <button type="button" id="copyStudentLinkBtn" class="btn btn-secondary btn-sm">
                            <i class="fa-regular fa-copy"></i> Copy
                        </button>
                    </div>
                    <div id="copyLinkHint" style="font-size:.75rem;color:#10b981;margin-top:6px;min-height:16px;"></div>

                    @if($relatedSessions->isNotEmpty())
                        <div style="margin-top:14px;padding-top:14px;border-top:1px solid var(--dash-border, rgba(148,163,184,.18));">
                            <div class="vc-meta-label" style="margin-bottom:8px;">Other Sessions Using This Room ({{ $relatedSessions->count() }})</div>
                            <div style="display:flex;flex-direction:column;gap:6px;">
                                @foreach($relatedSessions as $rel)
                                    <a href="{{ route('instructor.classes.virtual_classes.show', [$class, $rel]) }}" style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 10px;border-radius:9px;background:var(--dash-surface-2, rgba(148,163,184,.08));border:1px solid var(--dash-border, rgba(148,163,184,.16));text-decoration:none;color:var(--dash-text,#eef4ff);font-size:.8rem;">
                                        <span style="font-weight:600;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">{{ $rel->title }}</span>
                                        <span style="font-size:.72rem;color:var(--dash-muted,#94a3b8);white-space:nowrap;">{{ $rel->meeting_date?->format('M j, Y') }} · {{ ucfirst($rel->status) }}</span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <ul class="vc-checklist">
                        <li>
                            <i class="fa-solid fa-circle-check"></i>
                            <span>Enrolled students join directly from their course page once you click <strong>Start &amp; Join Classroom</strong>.</span>
                        </li>
                        <li>
                            <i class="fa-solid fa-circle-check"></i>
                            <span>Attendance and session duration are recorded automatically when students enter and leave.</span>
                        </li>
                        <li>
                            <i class="fa-solid fa-circle-check"></i>
                            <span>Built-in HD audio, camera, screen sharing, raised hands, and class chat — no external links required.</span>
                        </li>
                        @if($livekitProblem)
                            <li class="warn">
                                <i class="fa-solid fa-triangle-exclamation"></i>
                                <span>Video server setup needs attention by Super Admin in <strong>Settings → Virtual Classroom (LiveKit)</strong>.</span>
                            </li>
                        @endif
                    </ul>
                </div>
            </div>
        </div>
    </div>

    {{-- ═══ ATTENDEES PANEL ═══ --}}
    <section class="vc-panel">
        <div class="vc-panel-head">
            <h3><i class="fa-solid fa-user-check"></i> Attendees ({{ $attendeesCount }})</h3>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <span class="vc-status-pill present">Present: {{ $presentCount }}</span>
                @if($lateCount > 0)
                    <span class="vc-status-pill late">Late: {{ $lateCount }}</span>
                @endif
                @if($absentCount > 0)
                    <span class="vc-status-pill absent">Absent: {{ $absentCount }}</span>
                @endif
                @if($excusedCount > 0)
                    <span class="vc-status-pill excused">Excused: {{ $excusedCount }}</span>
                @endif
                <form method="POST" action="{{ route('instructor.classes.virtual_classes.attendance.bulk', [$class, $virtualClass]) }}" style="display:inline;">
                    @csrf
                    <input type="hidden" name="action" value="mark_unjoined_absent">
                    <button type="submit" class="btn btn-secondary btn-sm" style="font-size:.74rem;">
                        <i class="fa-solid fa-user-minus"></i> Mark Unjoined Absent
                    </button>
                </form>
                <a href="{{ route('instructor.classes.gradebook.matrix', $class) }}" class="btn btn-primary btn-sm" style="font-size:.74rem;">
                    <i class="fa-solid fa-table-cells"></i> Grade Matrix →
                </a>
            </div>
        </div>

        @if($attendeesCount > 0)
            <div class="vc-att-toolbar">
                <div class="vc-att-filters" role="group" aria-label="Filter attendees by status">
                    <button type="button" class="vc-filter-pill active" data-filter="all">All ({{ $attendeesCount }})</button>
                    <button type="button" class="vc-filter-pill" data-filter="present">Present ({{ $presentCount }})</button>
                    <button type="button" class="vc-filter-pill" data-filter="late">Late ({{ $lateCount }})</button>
                    <button type="button" class="vc-filter-pill" data-filter="absent">Absent ({{ $absentCount }})</button>
                    <button type="button" class="vc-filter-pill" data-filter="excused">Excused ({{ $excusedCount }})</button>
                </div>
                <input type="search" id="vcAttendeeSearch" class="vc-att-search" placeholder="Search student name or email…" aria-label="Search attendees">
            </div>

            <div class="table-responsive">
                <table class="table" id="vcAttendeeTable" style="margin:0;">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Joined At</th>
                            <th>Left At</th>
                            <th>Duration</th>
                            <th>Attendance</th>
                            <th style="min-width:290px;">Check / Edit Attendance</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($attendees as $attendee)
                            @php
                                $studentName = $attendee->student?->full_name ?? ('User #' . $attendee->user_id);
                                $studentEmail = $attendee->student?->email ?? '—';
                                $initials = collect(explode(' ', trim($studentName)))->filter()->take(2)->map(fn($w) => strtoupper(substr($w, 0, 1)))->implode('') ?: '?';
                                $attStatus = strtolower((string) ($attendee->attendance_status ?? 'unknown'));
                                $pillClass = in_array($attStatus, ['present', 'late', 'absent', 'excused'], true) ? $attStatus : 'unknown';
                                $rec = ($attendanceRecords ?? collect())->get($attendee->user_id);
                                $isManual = $rec && str_starts_with((string) $rec->notes, 'Manual:');
                                $displayNote = $isManual ? trim(substr((string) $rec->notes, 7)) : '';
                                $leftEarly = $attendee->left_at && ($isLiveNow || ($virtualClass->end_time && $attendee->left_at->lt($virtualClass->end_time->copy()->subMinutes(10))));
                            @endphp
                            <tr data-status="{{ $attStatus }}" data-search="{{ strtolower($studentName . ' ' . $studentEmail) }}">
                                <td>
                                    <div class="vc-att-student">
                                        <span class="vc-att-avatar">{{ $initials }}</span>
                                        <div style="min-width:0;">
                                            <div class="vc-att-name">{{ $studentName }}</div>
                                            <div class="vc-att-email">{{ $studentEmail }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td>{{ $attendee->joined_at ? $attendee->joined_at->format('M d, Y g:i A') : '—' }}</td>
                                <td>
                                    @if($attendee->left_at)
                                        <div>{{ $attendee->left_at->format('M d, Y g:i A') }}</div>
                                        @if($leftEarly)
                                            <span class="vc-status-pill late" style="margin-top:4px;font-size:.68rem;">
                                                <i class="fa-solid fa-person-walking-arrow-right"></i> Left early
                                            </span>
                                        @endif
                                    @elseif($attendee->joined_at && $isLiveNow)
                                        <span class="vc-status-pill present"><i class="fa-solid fa-circle" style="font-size:.45rem;"></i> In session</span>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td>
                                    @if($attendee->duration_minutes !== null && $attendee->duration_minutes > 0)
                                        {{ $attendee->duration_minutes }} min
                                    @elseif($attendee->joined_at && ! $attendee->left_at && $isLiveNow)
                                        Active
                                    @else
                                        —
                                    @endif
                                </td>
                                <td>
                                    <span class="vc-status-pill {{ $pillClass }}">
                                        {{ ucfirst($attendee->attendance_status ?? 'Unknown') }}
                                    </span>
                                    @if($isManual)
                                        <div style="font-size:.68rem;color:#94a3b8;margin-top:3px;">Edited manually</div>
                                    @endif
                                </td>
                                <td>
                                    <form method="POST"
                                          action="{{ route('instructor.classes.virtual_classes.attendance.update', [$class, $virtualClass, $attendee->user_id]) }}"
                                          style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;">
                                        @csrf
                                        <select name="attendance_status"
                                                aria-label="Attendance status for {{ $studentName }}"
                                                style="padding:5px 8px;border-radius:6px;background:var(--dash-surface-2);color:var(--dash-text);border:1px solid var(--dash-line);font-size:.78rem;">
                                            <option value="present" @selected($attStatus === 'present')>Present</option>
                                            <option value="late" @selected($attStatus === 'late')>Late</option>
                                            <option value="absent" @selected($attStatus === 'absent')>Absent</option>
                                            <option value="excused" @selected($attStatus === 'excused')>Excused</option>
                                        </select>
                                        <input type="text"
                                               name="notes"
                                               value="{{ $displayNote }}"
                                               placeholder="Note (e.g. left early)"
                                               style="flex:1;min-width:115px;padding:5px 8px;border-radius:6px;background:var(--dash-surface-2);color:var(--dash-text);border:1px solid var(--dash-line);font-size:.76rem;">
                                        <button type="submit" class="btn btn-primary btn-sm" style="padding:5px 10px;font-size:.75rem;">
                                            Save
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="vc-empty-att">
                <i class="fa-solid fa-users-slash"></i>
                <div style="font-weight:700;color:var(--dash-text,#eef4ff);margin-bottom:4px;">No attendees have joined this virtual class yet.</div>
                <div style="font-size:.82rem;">Students will appear here automatically once they join the live classroom.</div>
            </div>
        @endif
    </section>
</div>
@endsection

@push('scripts')
<script>
(function () {
    // Copy Student Session Link
    const copyBtn = document.getElementById('copyStudentLinkBtn');
    const linkInput = document.getElementById('studentPortalLink');
    const copyHint = document.getElementById('copyLinkHint');
    if (copyBtn && linkInput) {
        copyBtn.addEventListener('click', async function () {
            try {
                await navigator.clipboard.writeText(linkInput.value);
                if (copyHint) copyHint.textContent = 'Student link copied to clipboard.';
                setTimeout(() => { if (copyHint) copyHint.textContent = ''; }, 2600);
            } catch (_) {
                linkInput.select();
                if (copyHint) copyHint.textContent = 'Link selected — press Ctrl+C to copy.';
            }
        });
    }

    // Attendee Search & Status Filter
    const searchInput = document.getElementById('vcAttendeeSearch');
    const table = document.getElementById('vcAttendeeTable');
    const pills = document.querySelectorAll('.vc-filter-pill');
    if (table) {
        let activeFilter = 'all';
        const rows = Array.from(table.querySelectorAll('tbody tr'));
        const applyFilter = () => {
            const q = (searchInput?.value || '').trim().toLowerCase();
            rows.forEach((tr) => {
                const status = tr.dataset.status || '';
                const text = tr.dataset.search || '';
                const statusOk = activeFilter === 'all' || status === activeFilter;
                const searchOk = !q || text.includes(q);
                tr.style.display = (statusOk && searchOk) ? '' : 'none';
            });
        };
        pills.forEach((pill) => {
            pill.addEventListener('click', () => {
                pills.forEach((p) => p.classList.remove('active'));
                pill.classList.add('active');
                activeFilter = pill.dataset.filter || 'all';
                applyFilter();
            });
        });
        if (searchInput) searchInput.addEventListener('input', applyFilter);
    }

    // Live Room Monitor Polling (when ongoing)
    const monitor = document.getElementById('vcLiveMonitor');
    if (monitor && monitor.dataset.liveUrl) {
        const countEl = document.getElementById('vcLiveHeadcount');
        const subEl = document.getElementById('vcLiveSub');
        const rosterEl = document.getElementById('vcLiveRoster');

        const pollLive = async () => {
            try {
                const res = await fetch(monitor.dataset.liveUrl, {
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin',
                });
                if (!res.ok) return;
                const data = await res.json();
                if (!data.live) {
                    if (countEl) countEl.textContent = 'Ended';
                    if (subEl) subEl.textContent = 'This live session has ended.';
                    return;
                }
                const n = Number(data.count || 0);
                const peak = Number(data.peak || n);
                if (countEl) countEl.textContent = n + ' online';
                if (subEl) subEl.textContent = (data.exact ? 'Live from video server' : 'Estimated from attendance') + ' · Peak: ' + peak;
                if (rosterEl) {
                    rosterEl.innerHTML = '';
                    (data.participants || []).slice(0, 12).forEach((p) => {
                        const span = document.createElement('span');
                        span.className = 'vc-live-pill';
                        span.textContent = p.name || p.identity || 'Participant';
                        rosterEl.appendChild(span);
                    });
                }
            } catch (_) {
                // Keep quiet on transient network drops
            }
        };

        pollLive();
        setInterval(pollLive, 15000);
    }

    // Copy Permanent Class Classroom Link
    const permBtn = document.getElementById('copyPermanentLinkBtn');
    const permInput = document.getElementById('permanentClassLink');
    const permHint = document.getElementById('copyPermanentHint');
    if (permBtn && permInput) {
        permBtn.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(permInput.value);
            } catch (_) {
                permInput.select();
                document.execCommand('copy');
            }
            if (permHint) {
                permHint.textContent = 'Permanent class link copied — share once with your class!';
                setTimeout(() => { permHint.textContent = ''; }, 3000);
            }
        });
    }

    // Toggle Reopen Same Link Panel
    const reopenToggle = document.getElementById('vcReopenToggleBtn');
    const reopenClose = document.getElementById('vcReopenCloseBtn');
    const reopenPanel = document.getElementById('vcReopenPanel');
    if (reopenToggle && reopenPanel) {
        const setOpen = (open) => {
            reopenPanel.hidden = !open;
            reopenToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) {
                reopenPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        };
        reopenToggle.addEventListener('click', () => setOpen(reopenPanel.hidden));
        if (reopenClose) reopenClose.addEventListener('click', () => setOpen(false));
    }
})();
</script>
@endpush
