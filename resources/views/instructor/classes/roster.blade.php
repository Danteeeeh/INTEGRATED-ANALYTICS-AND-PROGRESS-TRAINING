@extends('layouts.instructor')

@section('title', 'Roster — '.$class->code)
@php $activeNav = 'classes'; @endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title">
            <i class="fa-solid fa-users"></i>
            Class Roster — {{ $class->code }}
        </h2>
        <div class="page-actions">
            <a href="{{ route('instructor.classes.gradebook.matrix', $class) }}" class="btn btn-primary">
                <i class="fa-solid fa-table-cells"></i> Grade Matrix
            </a>
            <a href="{{ route('instructor.classes.show', $class) }}" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Back to Class
            </a>
        </div>
    </div>
@endsection

@section('content')
    <x-class-command-bar :class="$class" active="overview" />

    <div class="user-stat-grid">
        <x-user-stat-card label="Total Enrolled" value="{{ $stats['total'] ?? 0 }}" icon="fa-users" footer="Synced from AA" />
        <x-user-stat-card label="Active" value="{{ $stats['active'] ?? 0 }}" icon="fa-user-check" footer="Currently taking class" />
        <x-user-stat-card label="Completed" value="{{ $stats['completed'] ?? 0 }}" icon="fa-circle-check" footer="Finished term" />
        <x-user-stat-card label="Pending" value="{{ $stats['pending'] ?? 0 }}" icon="fa-clock" footer="Awaiting AA update" />
    </div>

    <div class="crud-card">
        <div class="crud-header" style="flex-wrap:wrap;gap:12px;">
            <div>
                <h3 style="margin:0;">Class Roster</h3>
                <p style="margin:4px 0 0;font-size:.8rem;color:var(--dash-muted);">
                    Enrollment is authoritative from Academic Affairs (AA) sync — view-only roster.
                </p>
            </div>
            <input type="search" id="rosterQuickSearch" class="form-control" placeholder="Filter visible students..." style="max-width:240px;">
        </div>

        <div class="table-responsive">
            <table class="crud-table" id="rosterTable">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Email</th>
                        <th>Status</th>
                        <th>Enrolled</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($enrollments as $e)
                        @php
                            $fullName = $e->student->full_name ?? '—';
                            $initials = collect(explode(' ', trim($fullName)))->filter()->take(2)->map(fn ($w) => strtoupper(substr($w, 0, 1)))->implode('') ?: '?';
                            $st = strtolower((string) $e->status);
                            $badgeClass = match ($st) {
                                'active', 'completed' => 'badge-active',
                                'pending' => 'badge-warning',
                                'dropped' => 'badge-danger',
                                default => 'badge-secondary',
                            };
                        @endphp
                        <tr data-search="{{ strtolower($fullName.' '.($e->student->email ?? '')) }}">
                            <td>
                                <div style="display:flex;align-items:center;gap:10px;">
                                    <span style="display:inline-flex;align-items:center;justify-content:center;width:30px;height:30px;border-radius:999px;background:rgba(59,130,246,.16);color:var(--dash-accent);font-size:.72rem;font-weight:700;flex-shrink:0;">
                                        {{ $initials }}
                                    </span>
                                    <div>
                                        <div style="font-weight:600;">{{ $fullName }}</div>
                                        @if($e->student?->identifier)
                                            <div style="font-size:.74rem;color:var(--dash-muted);">{{ $e->student->identifier }}</div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td style="color:var(--dash-muted);">{{ $e->student->email ?? '—' }}</td>
                            <td><span class="badge {{ $badgeClass }}">{{ ucfirst($e->status) }}</span></td>
                            <td>{{ $e->enrolled_at?->format('M d, Y') ?? '—' }}</td>
                            <td style="text-align:right;">
                                <a href="{{ route('instructor.enrollments.show', $e) }}" class="btn btn-secondary btn-sm">
                                    <i class="fa-solid fa-eye"></i> View
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" style="text-align:center;padding:36px 20px;color:var(--dash-muted);">
                                No students enrolled yet (synced from AA).
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="crud-pagination">{{ $enrollments->links() }}</div>
    </div>
@endsection

@push('scripts')
<script>
document.getElementById('rosterQuickSearch')?.addEventListener('input', function () {
    const q = this.value.trim().toLowerCase();
    document.querySelectorAll('#rosterTable tbody tr[data-search]').forEach((tr) => {
        tr.style.display = (!q || (tr.dataset.search || '').includes(q)) ? '' : 'none';
    });
});
</script>
@endpush
