@extends('layouts.admin')

@section('title', 'Exam Session Review')
@php $activeNav = 'exam_integrity'; @endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-magnifying-glass-chart"></i> Session Review</h2>
    </div>
@endsection

@section('content')
<div class="user-page">
    <x-user-page-header
        title="{{ $session->student?->name ?? 'Student' }} — {{ $session->exam?->title ?? 'Exam' }}"
        subtitle="Session #{{ $session->id }} · Attempt #{{ $session->attempt?->attempt_number ?? '—' }} · {{ $session->exam?->class?->code }}"
        icon="fa-magnifying-glass-chart"
        kicker="Investigation"
    >
        <x-slot name="actions">
            <a href="{{ route('admin.exam-integrity.sessions') }}" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> Back to sessions</a>
        </x-slot>
    </x-user-page-header>

    @include('admin.exam-integrity._nav')

    @if(session('success'))
        <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ session('success') }}</div>
    @endif

    <div class="user-stat-grid">
        <x-user-stat-card label="Risk score" :value="$session->risk_score.' / '.config('exam_monitoring.max_risk_score', 100)" icon="fa-gauge-high" trend="{{ $session->riskLevelLabel() }} risk" />
        <x-user-stat-card label="Events" :value="$session->event_count" icon="fa-bolt" trend="{{ $session->suspicious_event_count }} suspicious" />
        <x-user-stat-card label="Alerts" :value="$session->alerts->count()" icon="fa-flag" trend="Rule matches" />
        <x-user-stat-card label="Review status" :value="$session->reviewStatusLabel()" icon="fa-user-check" trend="{{ $session->reviewedBy?->name ?? 'Unreviewed' }}" />
    </div>

    <div style="display:grid;grid-template-columns:minmax(0,2fr) minmax(280px,1fr);gap:16px;align-items:start;">
        <div>
            <div class="user-panel">
                <div class="user-panel-head">
                    <h3><i class="fa-solid fa-timeline"></i> Event timeline</h3>
                    <span class="user-status">{{ $session->activityLogs->count() }} events</span>
                </div>
                <div class="user-panel-body">
                    @if($session->activityLogs->isEmpty())
                        <x-user-empty-state icon="fa-timeline" title="No events recorded" description="No browser events were reported for this attempt." />
                    @else
                        <ol style="list-style:none;margin:0;padding:0;">
                            @foreach($session->activityLogs as $log)
                                <li style="display:grid;grid-template-columns:130px 1fr;gap:12px;padding:9px 0;border-bottom:1px solid var(--dash-line,rgba(153,174,214,.12));">
                                    <div style="font-size:.7rem;color:var(--dash-muted);white-space:nowrap;">
                                        {{ $log->occurred_at?->format('M j, g:i:s A') }}
                                    </div>
                                    <div>
                                        <strong style="font-size:.8rem;">{{ $log->eventLabel() }}</strong>
                                        @if($log->is_suspicious)
                                            <span class="integrity-chip high" style="margin-left:6px;">Suspicious</span>
                                        @endif
                                        @if($log->metadata)
                                            <div style="font-size:.68rem;color:var(--dash-muted);margin-top:3px;">
                                                {{ collect($log->metadata)->map(fn ($v, $k) => $k.': '.(\is_bool($v) ? ($v ? 'yes' : 'no') : $v))->implode(' · ') }}
                                            </div>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>
            </div>

            <div class="user-panel">
                <div class="user-panel-head"><h3><i class="fa-solid fa-flag"></i> Rule alerts and explanations</h3></div>
                <div class="user-panel-body">
                    @forelse($session->alerts as $alert)
                        <div style="padding:11px 12px;border:1px solid var(--dash-line,rgba(153,174,214,.18));border-radius:10px;margin-bottom:9px;">
                            <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                                <strong style="font-size:.82rem;">{{ $alert->rule?->name ?? $alert->event_type }}</strong>
                                <span>
                                    <span class="integrity-chip {{ $alert->status }}">{{ $alert->statusLabel() }}</span>
                                    <span class="user-status">+{{ $alert->risk_points }} pts</span>
                                </span>
                            </div>
                            <p style="margin:6px 0 0;font-size:.76rem;color:var(--dash-muted);line-height:1.55;">{{ $alert->explanation }}</p>
                            <div class="user-email" style="margin-top:5px;">Action: {{ $alert->action }} · Score after match: {{ $alert->risk_score_after }}</div>
                        </div>
                    @empty
                        <p style="font-size:.78rem;color:var(--dash-muted);">No rule has matched for this session.</p>
                    @endforelse
                </div>
            </div>

            <div class="user-panel">
                <div class="user-panel-head"><h3><i class="fa-solid fa-comments"></i> Investigation notes</h3></div>
                <div class="user-panel-body">
                    @forelse($session->notes as $note)
                        <div style="padding:9px 0;border-bottom:1px solid var(--dash-line,rgba(153,174,214,.12));">
                            <div style="font-size:.72rem;color:var(--dash-muted);">
                                {{ $note->user?->name ?? 'System' }} · {{ $note->created_at?->format('M j, Y g:i A') }}
                            </div>
                            <div style="font-size:.8rem;margin-top:3px;white-space:pre-wrap;">{{ $note->note }}</div>
                        </div>
                    @empty
                        <p style="font-size:.78rem;color:var(--dash-muted);">No investigation notes yet.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div>
            <div class="user-panel">
                <div class="user-panel-head"><h3><i class="fa-solid fa-user-check"></i> Review decision</h3></div>
                <div class="user-panel-body">
                    <div style="font-size:.76rem;color:var(--dash-muted);margin-bottom:10px;">
                        Student: <strong>{{ $session->student?->name ?? '—' }}</strong><br>
                        Exam: <strong>{{ $session->exam?->title ?? '—' }}</strong><br>
                        Class: <strong>{{ $session->exam?->class?->code ?? '—' }}</strong>
                    </div>

                    <form method="POST" action="{{ route('admin.exam-integrity.sessions.review', $session) }}">
                        @csrf
                        <label for="review_status" style="display:block;font-size:.7rem;text-transform:uppercase;letter-spacing:.05em;color:var(--dash-muted);margin-bottom:5px;">Status</label>
                        <select id="review_status" name="review_status" style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid var(--dash-line,rgba(148,163,184,.35));background:var(--dash-input,#0f172a);color:inherit;font-size:.8rem;">
                            @foreach($reviewStatuses as $key => $label)
                                <option value="{{ $key }}" @selected($session->review_status === $key)>{{ $label }}</option>
                            @endforeach
                        </select>

                        <label for="note" style="display:block;font-size:.7rem;text-transform:uppercase;letter-spacing:.05em;color:var(--dash-muted);margin:10px 0 5px;">Note (optional)</label>
                        <textarea id="note" name="note" rows="4" maxlength="2000" placeholder="What did you check? A flag is not a finding of cheating."
                                  style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid var(--dash-line,rgba(148,163,184,.35));background:var(--dash-input,#0f172a);color:inherit;font-size:.8rem;"></textarea>

                        <button type="submit" class="btn btn-primary" style="margin-top:10px;width:100%;">
                            <i class="fa-solid fa-floppy-disk"></i> Save review
                        </button>
                    </form>

                    <p style="font-size:.68rem;color:var(--dash-muted);line-height:1.5;margin-top:10px;">
                        Saving a review records the decision and your notes in the audit log. It does not change the attempt, its score or any official record.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
