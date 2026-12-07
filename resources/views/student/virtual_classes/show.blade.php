@extends('layouts.student')

@section('title', $virtualClass->title . ' — Virtual Class')
@php
    $activeNav = 'virtual_classes';
    $pageTitle = 'Virtual Class';
    $pageIcon = '<i class="fa-solid fa-video"></i>';

    // Same rule as the listing row (VirtualClass::studentCanJoin), so this page
    // cannot offer a Join button that only bounces back. A built-in LiveKit
    // classroom stays shut until the instructor starts it, so a session whose
    // start time has arrived while it is still only "scheduled" gets a waiting
    // state instead of a button that cannot work.
    $canJoin = $virtualClass->studentCanJoin();
    $startsAt = $virtualClass->startsAt();
    $endsAt = $virtualClass->endsAt();
    $startsLater = $startsAt !== null && now()->lt($startsAt);
    $awaitingInstructor = ! $startsLater
        && ! $virtualClass->hasEnded()
        && in_array($virtualClass->status, [
            \App\Models\VirtualClass::STATUS_SCHEDULED,
            \App\Models\VirtualClass::STATUS_ONGOING,
        ], true);
    $startFormatted = $virtualClass->start_time ? \Carbon\Carbon::parse($virtualClass->start_time)->format('g:i A') : 'TBD';
    $endFormatted = $virtualClass->end_time ? \Carbon\Carbon::parse($virtualClass->end_time)->format('g:i A') : 'TBD';
@endphp

@push('styles')
<style>
    .svcs-page { display: flex; flex-direction: column; gap: 18px; }

    /* Hero Banner */
    .svcs-hero {
        border-radius: 16px;
        padding: 24px 26px;
        background: linear-gradient(135deg, rgba(16,43,103,.96) 0%, rgba(14,116,144,.92) 100%);
        border: 1px solid rgba(98,201,245,.28);
        color: #fff;
        box-shadow: 0 14px 32px rgba(2, 6, 23, .22);
    }
    .svcs-hero-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 18px;
    }
    .svcs-hero-kicker {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        margin-bottom: 10px;
    }
    .svcs-hero-tag {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 10px;
        border-radius: 999px;
        font-size: .74rem;
        font-weight: 700;
        background: rgba(255,255,255,.15);
        color: #f8fafc;
    }
    .svcs-hero-title {
        margin: 0 0 10px;
        font-size: 1.5rem;
        font-weight: 800;
        color: #fff;
        line-height: 1.25;
    }
    .svcs-countdown {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        margin-top: 8px;
        padding: 4px 12px;
        border-radius: 999px;
        background: rgba(2, 6, 23, .28);
        border: 1px solid rgba(255,255,255,.18);
        font-size: .78rem;
        font-weight: 700;
        color: #e0f2fe;
    }

    /* 2-Column Workspace */
    .svcs-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.45fr) minmax(0, 1fr);
        gap: 18px;
        align-items: start;
    }
    .svcs-stack { display: flex; flex-direction: column; gap: 18px; min-width: 0; }

    .svcs-panel {
        background: var(--dash-surface, #101d35);
        border: 1px solid var(--dash-border, rgba(148,163,184,.22));
        border-radius: 14px;
        overflow: hidden;
    }
    .svcs-panel-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 14px 18px;
        border-bottom: 1px solid var(--dash-border, rgba(148,163,184,.18));
        background: var(--dash-surface-2, rgba(148,163,184,.05));
    }
    .svcs-panel-head h3 {
        margin: 0;
        font-size: .95rem;
        font-weight: 750;
        color: var(--dash-text, #eef4ff);
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }
    .svcs-panel-body { padding: 18px; }

    .svcs-meta-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }
    .svcs-meta-tile {
        padding: 12px 14px;
        border-radius: 10px;
        background: var(--dash-surface-2, rgba(148,163,184,.07));
        border: 1px solid var(--dash-border, rgba(148,163,184,.14));
        min-width: 0;
    }
    .svcs-meta-tile.full { grid-column: 1 / -1; }
    .svcs-meta-label {
        font-size: .7rem;
        font-weight: 750;
        text-transform: uppercase;
        letter-spacing: .05em;
        color: var(--dash-muted, #94a3b8);
        margin-bottom: 4px;
    }
    .svcs-meta-val {
        font-size: .88rem;
        font-weight: 650;
        color: var(--dash-text, #eef4ff);
        overflow-wrap: anywhere;
    }

    .svcs-att-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 12px;
        border-radius: 999px;
        font-size: .78rem;
        font-weight: 750;
    }
    .svcs-att-pill.present { background: rgba(16,185,129,.16); color: #10b981; border: 1px solid rgba(16,185,129,.36); }
    .svcs-att-pill.late { background: rgba(245,158,11,.16); color: #f59e0b; border: 1px solid rgba(245,158,11,.36); }
    .svcs-att-pill.absent { background: rgba(239,68,68,.16); color: #f87171; border: 1px solid rgba(239,68,68,.36); }
    :root[data-theme="light"] .svcs-att-pill.present { color: #047857; }
    :root[data-theme="light"] .svcs-att-pill.late { color: #b45309; }
    :root[data-theme="light"] .svcs-att-pill.absent { color: #b91c1c; }

    .svcs-guide-list {
        list-style: none;
        padding: 0;
        margin: 0;
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .svcs-guide-list li {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        font-size: .83rem;
        color: var(--dash-muted, #94a3b8);
        line-height: 1.5;
    }
    .svcs-guide-list li i { color: #38bdf8; margin-top: 3px; flex-shrink: 0; }

    @media (max-width: 960px) {
        .svcs-grid { grid-template-columns: 1fr; }
    }
    @media (max-width: 600px) {
        .svcs-meta-grid { grid-template-columns: 1fr; }
        .svcs-hero { padding: 18px; }
    }
</style>
@endpush

@section('content')
<div class="user-page svcs-page">
    {{-- A broken video setup is visible before the Join button below. --}}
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

    {{-- ═══ HERO / MEETING STATUS CARD ═══ --}}
    <section class="svcs-hero">
        <div class="svcs-hero-row">
            <div style="min-width:0;flex:1;">
                <div class="svcs-hero-kicker">
                    <span class="svcs-hero-tag"><i class="fa-solid fa-chalkboard"></i> {{ $class->code }}</span>
                    <span class="svcs-hero-tag"><i class="fa-solid fa-video"></i> {{ $virtualClass->providerLabel() }}</span>
                    <a href="{{ route('student.classes.virtual_classes.index', $class) }}" class="svcs-hero-tag" style="text-decoration:none;background:rgba(255,255,255,.10);">
                        <i class="fa-solid fa-arrow-left"></i> Back to Classes
                    </a>
                </div>

                <h1 class="svcs-hero-title"><i class="fa-solid fa-video" style="opacity:.85;margin-right:6px;"></i> {{ $virtualClass->title }}</h1>

                {{-- The poll below rewrites this badge in place, so it has to say which state it is showing. --}}
                <div id="classStatusBadge" data-status="{{ $virtualClass->status }}" style="opacity: 0.95; font-size: 0.9rem;">
                    @if($virtualClass->status === 'scheduled')
                        <span style="background: rgba(255,255,255,0.2); padding: 4px 12px; border-radius: 20px; font-size: 0.85rem;">
                            <i class="fa-solid fa-calendar"></i> Scheduled
                        </span>
                    @elseif($virtualClass->status === 'ongoing')
                        <span style="background: rgba(34, 197, 94, 0.3); padding: 4px 12px; border-radius: 20px; font-size: 0.85rem;">
                            <i class="fa-solid fa-circle fa-spin" style="font-size: 0.6rem;"></i> Live Now
                        </span>
                    @elseif($virtualClass->status === 'completed')
                        <span style="background: rgba(148, 163, 184, 0.3); padding: 4px 12px; border-radius: 20px; font-size: 0.85rem;">
                            <i class="fa-solid fa-check-circle"></i> Completed
                        </span>
                    @else
                        <span style="background: rgba(239, 68, 68, 0.3); padding: 4px 12px; border-radius: 20px; font-size: 0.85rem;">
                            <i class="fa-solid fa-times-circle"></i> Cancelled
                        </span>
                    @endif
                </div>

                {{-- The schedule sits on the same card as the badge, above the Join button. --}}
                <p id="classScheduleLine" style="margin: 10px 0 0 0; opacity: 0.92; font-size: 0.88rem; color: #dbeafe;">
                    <i class="fa-solid fa-calendar-day"></i>
                    {{ $virtualClass->meeting_date?->format('l, M d, Y') ?? 'TBD' }}
                    &middot;
                    {{ $startFormatted }}
                    &ndash;
                    {{ $endFormatted }}
                </p>

                @if($virtualClass->status === 'scheduled' && $startsLater)
                    <div class="svcs-countdown">
                        <i class="fa-solid fa-hourglass-start"></i>
                        Starts in <span id="countdown">calculating…</span>
                    </div>
                @endif
            </div>

            <div>
                @if($canJoin)
                    <form action="{{ route('student.classes.virtual_classes.join', [$class, $virtualClass]) }}" method="POST" style="display: inline;">
                        @csrf
                        <button type="submit" class="btn-add" style="background: #22c55e; color: white; padding: 13px 26px; border-radius: 10px; cursor: pointer; font-size: 1rem; font-weight: 700; border: none; box-shadow: 0 8px 20px rgba(34,197,94,.32);">
                            <i class="fa-solid fa-sign-in-alt"></i> Join Classroom
                        </button>
                    </form>
                @elseif($startsLater || $awaitingInstructor)
                    {{-- Polls the class state and swaps into a real Join form once the instructor opens the room. --}}
                    <div id="joinWatch"
                         data-status-url="{{ route('student.classes.virtual_classes.status', [$class, $virtualClass]) }}"
                         data-token="{{ csrf_token() }}"
                         data-interval="{{ $startsLater ? 60000 : 20000 }}">
                        @if($startsLater)
                            <button disabled class="btn-modal-cancel" style="background: rgba(255,255,255,0.2); color: white; padding: 12px 24px; border-radius: 10px; cursor: not-allowed; font-size: 0.96rem; font-weight: 700; border: 1px solid rgba(255,255,255,.22);">
                                <i class="fa-solid fa-clock"></i> Not Started Yet
                            </button>
                        @else
                            <button disabled class="btn-modal-cancel" style="background: rgba(255,255,255,0.2); color: white; padding: 12px 24px; border-radius: 10px; cursor: not-allowed; font-size: 0.96rem; font-weight: 700; border: 1px solid rgba(255,255,255,.22);">
                                <i class="fa-solid fa-hourglass-half"></i> Waiting for Instructor
                            </button>
                        @endif
                    </div>
                @else
                    <button disabled class="btn-modal-cancel" style="background: rgba(255,255,255,0.2); color: white; padding: 12px 24px; border-radius: 10px; cursor: not-allowed; font-size: 0.96rem; font-weight: 700; border: 1px solid rgba(255,255,255,.22);">
                        <i class="fa-solid fa-check-circle"></i> Ended
                    </button>
                @endif
            </div>
        </div>
    </section>

    {{-- ═══ 2-COLUMN WORKSPACE ═══ --}}
    <div class="svcs-grid">
        <div class="svcs-stack">
            {{-- Meeting Details --}}
            <div class="svcs-panel">
                <div class="svcs-panel-head">
                    <h3><i class="fa-solid fa-circle-info"></i> Meeting Details</h3>
                    <span style="font-size:.78rem;color:var(--dash-muted,#94a3b8);">{{ $class->name }}</span>
                </div>
                <div class="svcs-panel-body">
                    <div class="svcs-meta-grid">
                        <div class="svcs-meta-tile full">
                            <div class="svcs-meta-label">Date</div>
                            <div class="svcs-meta-val">
                                {{ $virtualClass->meeting_date?->format('l, F d, Y') ?? 'TBD' }}
                                <span id="dateLiveChip" style="display: {{ $virtualClass->status === 'ongoing' ? 'inline-flex' : 'none' }}; align-items: center; gap: 5px; margin-left: 8px; background: rgba(16,185,129,.16); color: #10b981; border: 1px solid rgba(16,185,129,.35); padding: 2px 10px; border-radius: 20px; font-size: 0.75rem; font-weight: 700;">
                                    <i class="fa-solid fa-circle fa-spin" style="font-size: 0.5rem;"></i> Live now
                                </span>
                            </div>
                        </div>

                        <div class="svcs-meta-tile">
                            <div class="svcs-meta-label">Time</div>
                            <div class="svcs-meta-val">{{ $startFormatted }} &ndash; {{ $endFormatted }}</div>
                        </div>

                        <div class="svcs-meta-tile">
                            <div class="svcs-meta-label">Duration:</div>
                            <div class="svcs-meta-val">{{ $virtualClass->durationLabel() }}</div>
                        </div>

                        <div class="svcs-meta-tile">
                            <div class="svcs-meta-label">Instructor</div>
                            <div class="svcs-meta-val">{{ $virtualClass->instructor?->full_name ?? '—' }}</div>
                        </div>

                        <div class="svcs-meta-tile">
                            <div class="svcs-meta-label">Platform</div>
                            <div class="svcs-meta-val">
                                <i class="fa-solid fa-video" style="color:#0ea5e9;margin-right:4px;"></i> {{ $virtualClass->providerLabel() }}
                            </div>
                        </div>

                        @if($virtualClass->meeting_password)
                            <div class="svcs-meta-tile full">
                                <div class="svcs-meta-label">Password</div>
                                <div class="svcs-meta-val"><code>{{ $virtualClass->meeting_password }}</code></div>
                            </div>
                        @endif

                        @if($virtualClass->description)
                            <div class="svcs-meta-tile full">
                                <div class="svcs-meta-label"><i class="fa-solid fa-align-left"></i> Session Agenda / Description</div>
                                <div class="svcs-meta-val" style="font-weight:450;line-height:1.65;white-space:pre-wrap;margin-top:4px;">{{ $virtualClass->description }}</div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Legacy External Meeting Link --}}
            @if($virtualClass->meeting_url)
                <div class="svcs-panel">
                    <div class="svcs-panel-head">
                        <h3><i class="fa-solid fa-link"></i> Meeting Link</h3>
                    </div>
                    <div class="svcs-panel-body">
                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                            <input type="text" value="{{ $virtualClass->meeting_url }}" readonly class="form-control" style="flex: 1; min-width: 200px;">
                            <button type="button" onclick="copyMeetingLink()" class="btn btn-secondary">
                                <i class="fa-solid fa-copy"></i> Copy
                            </button>
                            <a href="{{ $virtualClass->meeting_url }}" target="_blank" rel="noopener" class="btn btn-primary">
                                <i class="fa-solid fa-external-link-alt"></i> Open
                            </a>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Recurring Information --}}
            @if($virtualClass->recurrence && is_array($virtualClass->recurrence))
                <div class="svcs-panel">
                    <div class="svcs-panel-head">
                        <h3><i class="fa-solid fa-redo"></i> Recurring Meeting</h3>
                    </div>
                    <div class="svcs-panel-body">
                        <div class="svcs-meta-grid">
                            <div class="svcs-meta-tile">
                                <div class="svcs-meta-label">Frequency</div>
                                <div class="svcs-meta-val">{{ ucfirst($virtualClass->recurrence['frequency'] ?? 'weekly') }}</div>
                            </div>
                            @if(isset($virtualClass->recurrence['end_date']))
                                <div class="svcs-meta-tile">
                                    <div class="svcs-meta-label">Until</div>
                                    <div class="svcs-meta-val">{{ \Carbon\Carbon::parse($virtualClass->recurrence['end_date'])->format('M d, Y') }}</div>
                                </div>
                            @endif
                            @if(isset($virtualClass->recurrence['days']))
                                <div class="svcs-meta-tile full">
                                    <div class="svcs-meta-label">Days</div>
                                    <div class="svcs-meta-val">{{ implode(', ', array_map('ucfirst', $virtualClass->recurrence['days'])) }}</div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @endif
        </div>

        <div class="svcs-stack">
            {{-- Your Attendance --}}
            <div class="svcs-panel">
                <div class="svcs-panel-head">
                    <h3><i class="fa-solid fa-user-check"></i> Your Attendance</h3>
                </div>
                <div class="svcs-panel-body">
                    @if($myAttendance)
                        @php
                            $myStatus = $myAttendance->attendance_status;
                            $attCls = in_array($myStatus, ['present', 'late', 'absent'], true) ? $myStatus : 'absent';
                        @endphp
                        <div style="margin-bottom:14px;">
                            <span class="svcs-att-pill {{ $attCls }}">
                                <i class="fa-solid {{ $attCls === 'present' ? 'fa-check-circle' : ($attCls === 'late' ? 'fa-clock' : 'fa-times-circle') }}"></i>
                                {{ ucfirst($myStatus) }}
                            </span>
                        </div>

                        <div class="svcs-meta-grid">
                            @if($myAttendance->joined_at)
                                <div class="svcs-meta-tile">
                                    <div class="svcs-meta-label">Joined At</div>
                                    <div class="svcs-meta-val">{{ $myAttendance->joined_at->format('M d, Y g:i A') }}</div>
                                </div>
                            @endif
                            @if($myAttendance->left_at)
                                <div class="svcs-meta-tile">
                                    <div class="svcs-meta-label">Left At</div>
                                    <div class="svcs-meta-val">{{ $myAttendance->left_at->format('M d, Y g:i A') }}</div>
                                </div>
                            @endif
                            @if($myAttendance->duration_minutes)
                                <div class="svcs-meta-tile full">
                                    <div class="svcs-meta-label">Time Attended</div>
                                    <div class="svcs-meta-val">{{ $myAttendance->duration_minutes }} minutes</div>
                                </div>
                            @endif
                        </div>
                    @else
                        <div style="padding: 18px 12px; text-align: center; color: var(--dash-muted, #94a3b8);">
                            <i class="fa-solid fa-user-clock" style="font-size: 1.9rem; margin-bottom: 8px; opacity: .7; display: block;"></i>
                            <div style="font-weight: 700; color: var(--dash-text, #eef4ff);">Attendance not yet recorded</div>
                            <div style="font-size: 0.82rem; margin-top: 4px;">Join the classroom once it starts to record your attendance automatically.</div>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Add to Calendar --}}
            <div class="svcs-panel">
                <div class="svcs-panel-head">
                    <h3><i class="fa-solid fa-calendar-plus"></i> Add to Calendar</h3>
                </div>
                <div class="svcs-panel-body">
                    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                        <button type="button" onclick="addToGoogleCalendar()" class="btn btn-primary" style="flex: 1; min-width: 140px;">
                            <i class="fa-brands fa-google"></i> Google Calendar
                        </button>
                        <button type="button" onclick="downloadICS()" class="btn btn-secondary" style="flex: 1; min-width: 140px;">
                            <i class="fa-solid fa-download"></i> Download ICS
                        </button>
                    </div>
                </div>
            </div>

            {{-- Meeting Guidelines --}}
            <div class="svcs-panel">
                <div class="svcs-panel-head">
                    <h3><i class="fa-solid fa-lightbulb"></i> Classroom Guidelines</h3>
                </div>
                <div class="svcs-panel-body">
                    <ul class="svcs-guide-list">
                        <li><i class="fa-solid fa-clock"></i><span>Join 5&ndash;10 minutes early — this page updates automatically when your instructor opens the room.</span></li>
                        <li><i class="fa-solid fa-microphone-slash"></i><span>Keep your microphone muted while others are speaking; camera and mic are optional to join.</span></li>
                        <li><i class="fa-solid fa-wifi"></i><span>Use a stable internet connection and a quiet environment with minimal background noise.</span></li>
                        <li><i class="fa-solid fa-book-open"></i><span>Prepare your course materials and take notes during the live session.</span></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function copyMeetingLink() {
        const link = @json($virtualClass->meeting_url ?? '');
        navigator.clipboard.writeText(link).then(() => {
            alert('Meeting link copied to clipboard!');
        }).catch(err => {
            console.error('Failed to copy: ', err);
        });
    }

    function addToGoogleCalendar() {
        const title = encodeURIComponent(@json($virtualClass->title));
        const start = encodeURIComponent('{{ $virtualClass->meeting_date->format('Ymd') }}T{{ str_replace(':', '', $virtualClass->start_time) }}');
        const end = encodeURIComponent('{{ $virtualClass->meeting_date->format('Ymd') }}T{{ str_replace(':', '', $virtualClass->end_time) }}');
        const description = encodeURIComponent(@json($virtualClass->description ?? 'Virtual class meeting'));
        const location = encodeURIComponent(@json($virtualClass->meeting_url ?? route('student.classes.virtual_classes.show', [$class, $virtualClass])));

        const url = `https://calendar.google.com/calendar/render?action=TEMPLATE&text=${title}&dates=${start}/${end}&details=${description}&location=${location}`;
        window.open(url, '_blank');
    }

    function downloadICS() {
        const title = @json($virtualClass->title);
        const start = '{{ $virtualClass->meeting_date->format('Ymd') }}T{{ str_replace(':', '', $virtualClass->start_time) }}';
        const end = '{{ $virtualClass->meeting_date->format('Ymd') }}T{{ str_replace(':', '', $virtualClass->end_time) }}';
        const description = @json($virtualClass->description ?? 'Virtual class meeting');
        const location = @json($virtualClass->meeting_url ?? route('student.classes.virtual_classes.show', [$class, $virtualClass]));

        const icsContent = `BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
DTSTART:${start}
DTEND:${end}
SUMMARY:${title}
DESCRIPTION:${description}
LOCATION:${location}
END:VEVENT
END:VCALENDAR`;

        const blob = new Blob([icsContent], { type: 'text/calendar' });
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `${title.replace(/\s+/g, '_')}.ics`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        window.URL.revokeObjectURL(url);
    }

    // Countdown timer for meeting start
    @if($virtualClass->status === 'scheduled' && $startsLater && $startsAt)
        const meetingStart = new Date('{{ $startsAt->toIso8601String() }}');

        function updateCountdown() {
            const now = new Date();
            const diff = meetingStart - now;
            const countdownElement = document.getElementById('countdown');
            if (!countdownElement) return;

            if (diff > 0) {
                const days = Math.floor(diff / (1000 * 60 * 60 * 24));
                const hours = Math.floor((diff % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
                const seconds = Math.floor((diff % (1000 * 60)) / 1000);

                let countdownText = '';
                if (days > 0) countdownText += days + 'd ';
                countdownText += hours + 'h ' + minutes + 'm ' + seconds + 's';
                countdownElement.textContent = countdownText;
            } else {
                countdownElement.textContent = 'Starting now';
            }
        }

        setInterval(updateCountdown, 1000);
        updateCountdown();
    @endif

    // Watch a closed class until the instructor opens it and swap in the Join form automatically.
    (function () {
        const watch = document.getElementById('joinWatch');
        if (!watch) return;

        let timer = null;
        const stop = () => {
            if (timer) clearInterval(timer);
            timer = null;
        };

        const markLive = () => {
            const badge = document.getElementById('classStatusBadge');
            if (badge && badge.dataset.status !== 'ongoing') {
                badge.dataset.status = 'ongoing';
                badge.innerHTML = '<span style="background:rgba(34,197,94,0.3);padding:4px 12px;border-radius:20px;font-size:0.85rem;">'
                    + '<i class="fa-solid fa-circle fa-spin" style="font-size:0.6rem;"></i> Live Now</span>';
            }

            const chip = document.getElementById('dateLiveChip');
            if (chip) {
                chip.style.display = 'inline-flex';
            }
        };

        const joinForm = (url) => {
            const form = document.createElement('form');
            form.action = url;
            form.method = 'POST';
            form.style.display = 'inline';

            const token = document.createElement('input');
            token.type = 'hidden';
            token.name = '_token';
            token.value = watch.dataset.token;
            form.appendChild(token);

            const button = document.createElement('button');
            button.type = 'submit';
            button.className = 'btn-add';
            button.style.cssText = 'background:#22c55e;color:white;padding:13px 26px;border-radius:10px;cursor:pointer;font-size:1rem;font-weight:700;border:none;box-shadow:0 8px 20px rgba(34,197,94,.32);';
            button.innerHTML = '<i class="fa-solid fa-sign-in-alt"></i> Join Classroom';
            form.appendChild(button);

            return form;
        };

        const check = async () => {
            try {
                const response = await fetch(watch.dataset.statusUrl, {
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin',
                });

                if (!response.ok || !(response.headers.get('content-type') || '').includes('application/json')) {
                    stop();
                    return;
                }

                const data = await response.json();

                if (data.status === 'ongoing') {
                    markLive();
                }

                if (data.can_join) {
                    stop();
                    watch.replaceWith(joinForm(data.join_url));
                    return;
                }

                if (data.ended || data.status === 'completed' || data.status === 'cancelled') {
                    stop();
                }
            } catch (error) {
                // Keep trying on transient drops
            }
        };

        timer = setInterval(check, parseInt(watch.dataset.interval, 10) || 20000);
    })();
</script>
@endpush
