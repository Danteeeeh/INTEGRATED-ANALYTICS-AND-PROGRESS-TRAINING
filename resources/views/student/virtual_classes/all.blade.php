@extends('layouts.student')

@section('title', 'All Virtual Classes')
@php
    $activeNav = 'virtual_classes';
@endphp

@push('styles')
<style>
    .svca-page { display: flex; flex-direction: column; gap: 18px; }
    .svca-panel {
        background: var(--dash-surface, #101d35);
        border: 1px solid var(--dash-border, rgba(148,163,184,.22));
        border-radius: 16px;
        overflow: hidden;
    }
    .svca-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
        padding: 13px 20px;
        border-bottom: 1px solid var(--dash-border, rgba(148,163,184,.16));
        background: var(--dash-surface-2, rgba(148,163,184,.04));
    }
    .svca-filters { display: flex; gap: 6px; flex-wrap: wrap; }
    .svca-pill {
        border: 1px solid var(--dash-border, rgba(148,163,184,.24));
        background: transparent;
        color: var(--dash-muted, #94a3b8);
        border-radius: 999px;
        padding: 5px 12px;
        font-size: .76rem;
        font-weight: 700;
        cursor: pointer;
    }
    .svca-pill.active {
        background: rgba(59,130,246,.16);
        border-color: rgba(59,130,246,.45);
        color: #60a5fa;
    }
    :root[data-theme="light"] .svca-pill.active { color: #1d4ed8; }
    .svca-search {
        min-width: 220px;
        padding: 7px 12px;
        border-radius: 9px;
        font-size: .82rem;
        background: var(--dash-surface-2, rgba(148,163,184,.08));
        border: 1px solid var(--dash-border, rgba(148,163,184,.24));
        color: var(--dash-text, #eef4ff);
    }
    .svca-join-btn {
        background: #10b981 !important;
        border-color: #10b981 !important;
        color: #fff !important;
    }
    .svca-join-btn:hover { background: #059669 !important; border-color: #059669 !important; }
    .svca-att-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 3px 10px;
        border-radius: 999px;
        font-size: .73rem;
        font-weight: 700;
    }
    .svca-att-badge.present { background: rgba(16,185,129,.15); color: #10b981; border: 1px solid rgba(16,185,129,.34); }
    .svca-att-badge.late { background: rgba(245,158,11,.15); color: #f59e0b; border: 1px solid rgba(245,158,11,.34); }
    .svca-att-badge.absent { background: rgba(239,68,68,.15); color: #f87171; border: 1px solid rgba(239,68,68,.34); }
    :root[data-theme="light"] .svca-att-badge.present { color: #047857; }
    :root[data-theme="light"] .svca-att-badge.late { color: #b45309; }
    :root[data-theme="light"] .svca-att-badge.absent { color: #b91c1c; }
</style>
@endpush

@section('content')
<div class="user-page svca-page">
    <x-user-page-header
        title="All Virtual Classes"
        subtitle="Every scheduled and live online session across your enrolled classes."
        icon="fa-video"
    >
        <x-slot name="actions">
            <a href="{{ route('student.dashboard') }}" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-arrow-left"></i> Back to dashboard
            </a>
        </x-slot>
    </x-user-page-header>

    @if($livekitProblem)
        @include('partials.livekit-config-warning', ['problem' => $livekitProblem])
    @endif

    <section class="svca-panel">
        <div class="svca-toolbar">
            <div class="svca-filters" role="group" aria-label="Filter sessions">
                <button type="button" class="svca-pill active" data-filter="all">All ({{ $virtualClasses->total() }})</button>
                <button type="button" class="svca-pill" data-filter="ongoing">Live</button>
                <button type="button" class="svca-pill" data-filter="scheduled">Scheduled</button>
                <button type="button" class="svca-pill" data-filter="completed">Completed</button>
            </div>
            <input type="search" id="svcaSearch" class="svca-search" placeholder="Search class or session title…">
        </div>

        <div class="table-responsive">
            <table class="table" id="svcaTable" style="margin:0;">
                <thead>
                    <tr>
                        <th>Class</th>
                        <th>Session</th>
                        <th>Date &amp; Time</th>
                        <th>Status</th>
                        <th>My Attendance</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($virtualClasses as $vc)
                        @php
                            $myAtt = $vc->attendees->first();
                            $canJoin = $vc->studentCanJoin();
                        @endphp
                        <tr data-status="{{ $vc->status }}" data-search="{{ strtolower(($vc->class?->code ?? '') . ' ' . $vc->title . ' ' . ($vc->class?->course?->title ?? '')) }}">
                            <td><span style="font-weight:700;">{{ $vc->class?->code ?? '—' }}</span></td>
                            <td>
                                <div style="font-weight:700;color:var(--dash-text,#eef4ff);">{{ $vc->title }}</div>
                                @if($vc->class?->course?->title)
                                    <div style="font-size:.76rem;color:var(--dash-muted,#94a3b8);">{{ $vc->class->course->title }}</div>
                                @endif
                            </td>
                            <td style="white-space:nowrap;">
                                <div>{{ $vc->meeting_date?->format('M d, Y') ?? 'TBD' }}</div>
                                <div style="font-size:.76rem;color:var(--dash-muted,#94a3b8);">
                                    {{ \Carbon\Carbon::parse($vc->start_time)->format('g:i A') }}
                                    &ndash;
                                    {{ \Carbon\Carbon::parse($vc->end_time)->format('g:i A') }}
                                </div>
                            </td>
                            <td><x-user-status-badge :status="$vc->status" /></td>
                            <td>
                                @if($myAtt)
                                    @php
                                        $cls = in_array($myAtt->attendance_status, ['present', 'late', 'absent'], true) ? $myAtt->attendance_status : 'present';
                                    @endphp
                                    <span class="svca-att-badge {{ $cls }}">{{ ucfirst($myAtt->attendance_status) }}</span>
                                @else
                                    <span style="color:var(--dash-muted,#94a3b8);">—</span>
                                @endif
                            </td>
                            <td style="white-space:nowrap;">
                                @if($vc->class)
                                    <div style="display:inline-flex;gap:6px;align-items:center;">
                                        @if($canJoin)
                                            <form action="{{ route('student.classes.virtual_classes.join', [$vc->class, $vc]) }}" method="POST" style="display:inline;margin:0;" onsubmit="return confirm('Join this virtual class? Your attendance will be recorded.');">
                                                @csrf
                                                <button type="submit" class="btn btn-sm svca-join-btn">
                                                    <i class="fa-solid fa-right-to-bracket"></i> Join now
                                                </button>
                                            </form>
                                        @endif
                                        <a href="{{ route('student.classes.virtual_classes.show', [$vc->class, $vc]) }}" class="btn btn-secondary btn-sm">
                                            <i class="fa-solid fa-eye"></i> View
                                        </a>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" style="text-align:center;padding:34px 20px;color:var(--dash-muted,#94a3b8);">
                                <i class="fa-solid fa-video-slash" style="font-size:1.8rem;opacity:.5;display:block;margin-bottom:8px;"></i>
                                No virtual classes scheduled across your enrolled classes.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($virtualClasses->hasPages())
            <div style="padding:14px 20px;border-top:1px solid var(--dash-border,rgba(148,163,184,.14));">{{ $virtualClasses->links() }}</div>
        @endif
    </section>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const table = document.getElementById('svcaTable');
    const search = document.getElementById('svcaSearch');
    const pills = document.querySelectorAll('.svca-pill');
    if (!table) return;

    let activeFilter = 'all';
    const rows = Array.from(table.querySelectorAll('tbody tr[data-status]'));
    const apply = () => {
        const q = (search?.value || '').trim().toLowerCase();
        rows.forEach((tr) => {
            const okS = activeFilter === 'all' || tr.dataset.status === activeFilter;
            const okQ = !q || (tr.dataset.search || '').includes(q);
            tr.style.display = (okS && okQ) ? '' : 'none';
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
