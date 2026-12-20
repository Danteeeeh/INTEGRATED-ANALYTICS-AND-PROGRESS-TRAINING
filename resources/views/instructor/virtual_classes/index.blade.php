@extends('layouts.instructor')

@section('title', 'Virtual Classes - ' . $class->name)
@php($activeNav = 'virtual_classes')

@section('content')
<div class="user-page">
    <x-class-command-bar :class="$class" active="virtual" />

    <x-user-page-header
        :title="'Virtual Classes — ' . $class->code"
        :subtitle="$class->name . ' — scheduled online meetings for this class.'"
        icon="fa-video"
    >
        <x-slot name="actions">
            <a href="{{ route('instructor.classes.virtual_classes.create', $class) }}" class="btn btn-primary">
                <i class="fa-solid fa-plus"></i> New Virtual Class
            </a>
        </x-slot>
    </x-user-page-header>

    {{-- A broken video setup shows up while scanning the list, not only after
         opening a class. --}}
    @if($livekitProblem)
        @include('partials.livekit-config-warning', ['problem' => $livekitProblem])
    @endif

    @php($permanentClassLink = $permanentClassLink ?? route('student.classes.virtual_classes.live', $class))
    <div class="user-panel" style="padding:14px 16px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
        <div style="min-width:0;flex:1 1 260px;">
            <div style="font-size:.72rem;font-weight:750;text-transform:uppercase;letter-spacing:.05em;color:var(--dash-muted,#94a3b8);margin-bottom:3px;">
                <i class="fa-solid fa-link"></i> Permanent Reusable Classroom Link ({{ $class->code }})
            </div>
            <div style="font-size:.8rem;color:var(--dash-text,#eef4ff);">
                Share this link once — students always jump straight into whichever session is live for this class.
            </div>
        </div>
        <div style="display:flex;align-items:center;gap:8px;flex:1 1 280px;max-width:460px;">
            <input type="text" id="indexPermanentClassLink" value="{{ $permanentClassLink }}" readonly class="form-control" style="font-size:.78rem;">
            <button type="button" id="copyIndexPermanentLinkBtn" class="btn btn-secondary btn-sm" style="white-space:nowrap;">
                <i class="fa-regular fa-copy"></i> Copy Link
            </button>
        </div>
    </div>

    <div class="user-panel">
        @if($virtualClasses->count() > 0)
            <div class="user-table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Date/Time</th>
                            <th>Provider</th>
                            <th>Status</th>
                            <th>Attendees</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($virtualClasses as $vc)
                            <tr>
                                <td>{{ $vc->title }}</td>
                                <td>
                                    {{ $vc->meeting_date?->format('M d, Y') ?? 'TBD' }}
                                    <div class="table-sub">{{ $vc->start_time ? \Carbon\Carbon::parse($vc->start_time)->format('g:i A') : 'TBD' }} &ndash; {{ $vc->end_time ? \Carbon\Carbon::parse($vc->end_time)->format('g:i A') : 'TBD' }}</div>
                                </td>
                                <td>
                                    @switch($vc->meeting_provider)
                                        @case('zoom')
                                            <i class="fa-solid fa-video" style="color:#2D8CFF;"></i> Zoom
                                            @break
                                        @case('google_meet')
                                            <i class="fa-solid fa-video" style="color:#EA4335;"></i> Google Meet
                                            @break
                                        @case('microsoft_teams')
                                            <i class="fa-solid fa-video" style="color:#6264A7;"></i> MS Teams
                                            @break
                                        @case(\App\Models\VirtualClass::PROVIDER_LIVEKIT)
                                            <i class="fa-solid fa-video" style="color:#0ea5e9;"></i> {{ $vc->providerLabel() }}
                                            @break
                                        @default
                                            <i class="fa-solid fa-video"></i> {{ $vc->providerLabel() }}
                                    @endswitch
                                </td>
                                <td>
                                    <x-user-status-badge :status="$vc->status" />
                                </td>
                                <td>
                                    {{ $vc->attendees->count() }}
                                    @if($class->enrollments && $class->enrollments->count() > 0)
                                        / {{ $class->enrollments->count() }}
                                    @endif
                                </td>
                                <td class="actions-cell">
                                    <div class="user-actions" style="display:inline-flex;align-items:center;gap:6px;flex-wrap:wrap;">
                                        @if($vc->canStart())
                                            @if($vc->isLiveKit())
                                                <form method="POST" action="{{ route('instructor.classes.virtual_classes.start', [$class, $vc]) }}" style="display:inline;">
                                                    @csrf
                                                    <input type="hidden" name="join" value="1">
                                                    <button type="submit" class="btn btn-primary btn-sm" title="Start and join virtual classroom">
                                                        <i class="fa-solid fa-video"></i> Start &amp; Join
                                                    </button>
                                                </form>
                                            @else
                                                <form method="POST" action="{{ route('instructor.classes.virtual_classes.start', [$class, $vc]) }}" style="display:inline;" onsubmit="return confirm('Start this virtual class?');">
                                                    @csrf
                                                    <button type="submit" class="btn btn-primary btn-sm" title="Start">
                                                        <i class="fa-solid fa-play"></i> Start
                                                    </button>
                                                </form>
                                            @endif
                                            <a href="{{ route('instructor.classes.virtual_classes.edit', [$class, $vc]) }}" class="btn-icon btn-edit" title="Edit / Reschedule">
                                                <i class="fa-solid fa-pen"></i>
                                            </a>
                                        @endif
                                        @if($vc->meeting_provider === \App\Models\VirtualClass::PROVIDER_LIVEKIT && $vc->status === 'ongoing' && ! $vc->hasEnded())
                                            <a href="{{ route('instructor.classes.virtual_classes.room', [$class, $vc]) }}" class="btn btn-primary btn-sm" title="Join the built-in virtual classroom">
                                                <i class="fa-solid fa-video"></i> Join Classroom
                                            </a>
                                        @endif
                                        @if($vc->canCancel())
                                            <form method="POST" action="{{ route('instructor.classes.virtual_classes.cancel', [$class, $vc]) }}" style="display:inline;" onsubmit="return confirm('Cancel this virtual class? Students will no longer see it as upcoming.');">
                                                @csrf
                                                <button type="submit" class="btn-icon btn-edit" title="Cancel Class" style="color:#dc2626;">
                                                    <i class="fa-solid fa-ban"></i>
                                                </button>
                                            </form>
                                        @endif
                                        @if($vc->isLiveKit())
                                            <a href="{{ route('instructor.classes.virtual_classes.create', [$class, 'reuse' => $vc->id]) }}" class="btn btn-secondary btn-sm" title="Schedule a new session reusing this room">
                                                <i class="fa-solid fa-rotate"></i> Reuse
                                            </a>
                                        @endif
                                        <a href="{{ route('instructor.classes.virtual_classes.show', [$class, $vc]) }}" class="btn btn-secondary btn-sm" title="View">
                                            <i class="fa-solid fa-eye"></i> View
                                        </a>
                                        @if(! $vc->isLiveNow())
                                            <form method="POST" action="{{ route('instructor.classes.virtual_classes.destroy', [$class, $vc]) }}" style="display:inline;" onsubmit="return confirm('Delete this virtual class? It will be removed from the list.');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn-icon" title="Delete Virtual Class" aria-label="Delete Virtual Class" style="color:#f87171;">
                                                    <i class="fa-solid fa-trash-can"></i>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-user-empty-state
                icon="fa-video"
                title="No virtual classes scheduled"
                description="Schedule an online meeting for this class to get started."
            />
        @endif

        @if($virtualClasses->hasPages())
            <div class="pagination">{{ $virtualClasses->links() }}</div>
        @endif
    </div>

    <div style="margin-top: 16px;">
        <a href="{{ route('instructor.classes.show', $class) }}" class="btn btn-secondary">
            <i class="fa-solid fa-arrow-left"></i> Back to Class
        </a>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const btn = document.getElementById('copyIndexPermanentLinkBtn');
    const input = document.getElementById('indexPermanentClassLink');
    if (!btn || !input) return;

    btn.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(input.value);
        } catch (_) {
            input.select();
            document.execCommand('copy');
        }
        const orig = btn.innerHTML;
        btn.innerHTML = '<i class="fa-solid fa-check"></i> Copied!';
        setTimeout(() => { btn.innerHTML = orig; }, 2200);
    });
})();
</script>
@endpush