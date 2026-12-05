@extends('layouts.instructor')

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
        subtitle="Attempt #{{ $session->attempt?->attempt_number ?? '—' }} · {{ $session->exam?->class?->code }} · Risk {{ $session->risk_score }}/{{ config('exam_monitoring.max_risk_score', 100) }} ({{ $session->riskLevelLabel() }})"
        icon="fa-magnifying-glass-chart"
        kicker="Integrity review"
    >
        <x-slot name="actions">
            <a href="{{ route('instructor.exam-integrity.index') }}" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> Back</a>
        </x-slot>
    </x-user-page-header>

    @if(session('success'))
        <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ session('success') }}</div>
    @endif

    <div class="user-stat-grid">
        <x-user-stat-card label="Risk score" :value="$session->risk_score.' / '.config('exam_monitoring.max_risk_score', 100)" icon="fa-gauge-high" trend="{{ $session->riskLevelLabel() }} risk" />
        <x-user-stat-card label="Events" :value="$session->event_count" icon="fa-bolt" trend="{{ $session->suspicious_event_count }} suspicious" />
        <x-user-stat-card label="Alerts" :value="$session->alerts->count()" icon="fa-flag" trend="Rule matches" />
        <x-user-stat-card label="Review" :value="$session->reviewStatusLabel()" icon="fa-user-check" trend="{{ $session->reviewedBy?->name ?? 'Not reviewed' }}" />
    </div>

    <div style="display:grid;grid-template-columns:minmax(0,2fr) minmax(280px,1fr);gap:16px;align-items:start;">
        <div>
            <div class="user-panel">
                <div class="user-panel-head"><h3><i class="fa-solid fa-timeline"></i> Event timeline</h3></div>
                <div class="user-panel-body">
                    @forelse($session->activityLogs as $log)
                        <div style="display:grid;grid-template-columns:125px 1fr;gap:12px;padding:8px 0;border-bottom:1px solid var(--dash-line,rgba(153,174,214,.12));">
                            <div style="font-size:.68rem;color:var(--dash-muted);white-space:nowrap;">{{ $log->occurred_at?->format('M j, g:i:s A') }}</div>
                            <div>
                                <strong style="font-size:.8rem;">{{ $log->eventLabel() }}</strong>
                                @if($log->is_suspicious)<span class="user-status danger" style="margin-left:6px;">Suspicious</span>@endif
                                @if($log->metadata)
                                    <div style="font-size:.66rem;color:var(--dash-muted);margin-top:2px;">
                                        {{ collect($log->metadata)->map(fn ($v, $k) => $k.': '.(\is_bool($v) ? ($v ? 'yes' : 'no') : $v))->implode(' · ') }}
                                    </div>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p style="font-size:.78rem;color:var(--dash-muted);">No events were recorded for this attempt.</p>
                    @endforelse
                </div>
            </div>

            <div class="user-panel">
                <div class="user-panel-head"><h3><i class="fa-solid fa-flag"></i> Why this session was flagged</h3></div>
                <div class="user-panel-body">
                    @forelse($session->alerts as $alert)
                        <div style="padding:10px 12px;border:1px solid var(--dash-line);border-radius:10px;margin-bottom:8px;">
                            <div style="display:flex;justify-content:space-between;gap:10px;">
                                <strong style="font-size:.8rem;">{{ $alert->rule?->name ?? $alert->event_type }}</strong>
                                <span class="user-status">+{{ $alert->risk_points }} pts · {{ $alert->statusLabel() }}</span>
                            </div>
                            <p style="margin:5px 0 0;font-size:.75rem;color:var(--dash-muted);line-height:1.55;">{{ $alert->explanation }}</p>
                        </div>
                    @empty
                        <p style="font-size:.78rem;color:var(--dash-muted);">No rule matched for this session.</p>
                    @endforelse
                </div>
            </div>

            <div class="user-panel">
                <div class="user-panel-head"><h3><i class="fa-solid fa-comments"></i> Investigation notes</h3></div>
                <div class="user-panel-body">
                    @forelse($session->notes as $note)
                        <div style="padding:8px 0;border-bottom:1px solid var(--dash-line);">
                            <div style="font-size:.68rem;color:var(--dash-muted);">{{ $note->user?->name ?? 'System' }} · {{ $note->created_at?->format('M j, Y g:i A') }}</div>
                            <div style="font-size:.8rem;margin-top:2px;white-space:pre-wrap;">{{ $note->note }}</div>
                        </div>
                    @empty
                        <p style="font-size:.78rem;color:var(--dash-muted);">No notes yet.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div>
            <div class="user-panel">
                <div class="user-panel-head"><h3><i class="fa-solid fa-user-check"></i> Mark as reviewed</h3></div>
                <div class="user-panel-body">
                    <form method="POST" action="{{ route('instructor.exam-integrity.review', $session) }}">
                        @csrf
                        <label for="review_status" style="display:block;font-size:.68rem;text-transform:uppercase;color:var(--dash-muted);margin-bottom:5px;">Status</label>
                        <select id="review_status" name="review_status" style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid var(--dash-line);background:var(--dash-input,#0f172a);color:inherit;font-size:.8rem;">
                            @foreach($reviewStatuses as $key => $label)
                                <option value="{{ $key }}" @selected($session->review_status === $key)>{{ $label }}</option>
                            @endforeach
                        </select>

                        <label for="note" style="display:block;font-size:.68rem;text-transform:uppercase;color:var(--dash-muted);margin:10px 0 5px;">Note (optional)</label>
                        <textarea id="note" name="note" rows="4" maxlength="2000"
                                  style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid var(--dash-line);background:var(--dash-input,#0f172a);color:inherit;font-size:.8rem;"
                                  placeholder="What did you verify?"></textarea>

                        <button type="submit" class="btn btn-primary" style="margin-top:10px;width:100%;">
                            <i class="fa-solid fa-floppy-disk"></i> Save review
                        </button>
                    </form>

                    <hr style="border-color:var(--dash-line);margin:16px 0;">

                    <form method="POST" action="{{ route('instructor.exam-integrity.notes.store', $session) }}">
                        @csrf
                        <label for="note_only" style="display:block;font-size:.68rem;text-transform:uppercase;color:var(--dash-muted);margin-bottom:5px;">Add a note only</label>
                        <textarea id="note_only" name="note" rows="3" maxlength="2000" required
                                  style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid var(--dash-line);background:var(--dash-input,#0f172a);color:inherit;font-size:.8rem;"></textarea>
                        <button type="submit" class="btn btn-secondary" style="margin-top:8px;width:100%;">
                            <i class="fa-solid fa-plus"></i> Add note
                        </button>
                    </form>

                    <p style="font-size:.66rem;color:var(--dash-muted);line-height:1.5;margin-top:12px;">
                        Reviewing records your decision, not a finding of cheating. No score or official record changes here.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
