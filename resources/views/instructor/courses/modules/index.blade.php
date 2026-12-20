@extends('layouts.instructor')

@section('title', 'Modules — ' . $course->name)
@php
    $activeNav = 'modules';
    $pageTitle = 'Modules';
    $pageIcon = '<i class="fa-solid fa-layer-group"></i>';
@endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title">
            <i class="fa-solid fa-layer-group"></i>
            {{ $course->code }} — Modules
        </h2>
    </div>
@endsection

@section('content')
    <style>
        .breadcrumb-row { margin: 0 0 16px; display: flex; align-items: center; gap: 8px; font-size: 0.84rem; color: var(--dash-muted); }
        .breadcrumb-row a { color: var(--dash-accent); text-decoration: none; font-weight: 500; }
        .breadcrumb-row a:hover { text-decoration: underline; }
        .module-row { display: flex; align-items: center; gap: 10px; }
        .drag-handle { cursor: grab; color: var(--dash-muted); padding: 4px; }
        .drag-handle:hover { color: var(--dash-accent); }
        .publish-btn { padding: 4px 10px; border-radius: 999px; font-size: 0.72rem; font-weight: 600; border: 1px solid transparent; cursor: pointer; transition: all 0.2s; }
        .publish-btn.published { background: rgba(16,185,129,.14); color: var(--dash-status-active); border-color: rgba(16,185,129,.28); }
        .publish-btn.draft { background: rgba(239,68,68,.12); color: var(--dash-status-danger); border-color: rgba(239,68,68,.26); }
    </style>

    <div class="breadcrumb-row">
        <a href="{{ route('instructor.courses.index') }}">Courses</a>
        <i class="fa-solid fa-chevron-right" style="font-size: 0.65rem;"></i>
        <a href="{{ route('instructor.courses.show', $course) }}">{{ $course->code }}</a>
        <i class="fa-solid fa-chevron-right" style="font-size: 0.65rem;"></i>
        <span>Modules</span>
    </div>

    <form method="POST" action="{{ route('instructor.courses.modules.reorder', $course) }}" id="reorderForm">
        @csrf
        <input type="hidden" name="order" id="orderInput">
    </form>

    <div class="crud-card">
        <div class="crud-header" style="flex-wrap:wrap;gap:12px;">
            <div>
                <h3 style="margin:0;">Course Modules ({{ $modules->count() }})</h3>
                <p style="margin:4px 0 0;font-size:.8rem;color:var(--dash-muted);">
                    Faculty uploads lessons directly here — AA monitors inspection status without manual re-upload.
                </p>
            </div>
            <div style="display: flex; gap: 10px; flex-wrap:wrap;">
                <button type="button" onclick="saveOrder()" class="btn btn-secondary">
                    <i class="fa-solid fa-arrow-up-short-wide"></i>
                    Save Order
                </button>
                <a href="{{ route('instructor.courses.modules.create', $course) }}" class="btn btn-primary">
                    <i class="fa-solid fa-plus"></i>
                    Create Module
                </a>
            </div>
        </div>

        <div class="table-responsive">
        <table class="crud-table" id="modulesTable">
            <thead>
                <tr>
                    <th style="width: 40px;"></th>
                    <th style="width: 82px;">Week</th>
                    <th>Title</th>
                    <th style="text-align:center;">Lessons</th>
                    <th>Status</th>
                    <th>AA Inspection</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody id="modulesTbody">
                @forelse($modules as $module)
                    @php
                        $aaStatus = strtolower((string) ($module->aa_review_status ?? 'pending'));
                        $aaBadge = match ($aaStatus) {
                            'reviewed' => 'badge-active',
                            'flagged' => 'badge-danger',
                            default => 'badge-warning',
                        };
                    @endphp
                    <tr data-id="{{ $module->id }}">
                        <td><i class="fa-solid fa-grip-vertical drag-handle"></i></td>
                        <td class="order-num">
                            <span class="badge badge-instructor">W{{ $module->week_number ?: $loop->iteration }}</span>
                        </td>
                        <td>
                            <div class="module-row">
                                <i class="fa-solid fa-layer-group" style="color:var(--dash-accent);"></i>
                                <div>
                                    <div style="font-weight:600;">{{ $module->title }}</div>
                                    @if($module->description)
                                        <div style="font-size:0.78rem;color:var(--dash-muted);margin-top:2px;">{{ Str::limit($module->description, 80) }}</div>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td style="text-align:center;">{{ $module->lessons->count() ?? 0 }}</td>
                        <td>
                            <form method="POST" action="{{ route('instructor.courses.modules.' . ($module->is_published ? 'unpublish' : 'publish'), [$course, $module]) }}" style="display:inline;">
                                @csrf
                                <button type="submit" class="publish-btn {{ $module->is_published ? 'published' : 'draft' }}">
                                    {{ $module->is_published ? 'Published' : 'Draft' }}
                                </button>
                            </form>
                        </td>
                        <td>
                            <span class="badge {{ $aaBadge }}" title="{{ $module->aa_review_notes ?? 'AA inspection status' }}">
                                {{ ucfirst($aaStatus) }}
                            </span>
                        </td>
                        <td class="actions-cell" style="justify-content:flex-end;">
                            <a href="{{ route('instructor.courses.modules.show', [$course, $module]) }}" class="btn btn-secondary btn-sm" title="View">
                                <i class="fa-solid fa-eye"></i>
                            </a>
                            <a href="{{ route('instructor.courses.modules.edit', [$course, $module]) }}" class="btn btn-secondary btn-sm" title="Edit">
                                <i class="fa-solid fa-pen-to-square"></i>
                            </a>
                            <form action="{{ route('instructor.courses.modules.destroy', [$course, $module]) }}" method="POST" style="display:inline;">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger btn-sm" title="Delete" onclick="return confirm('Are you sure you want to delete this module?');">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align:center;padding:32px;color:var(--dash-muted);">
                            No modules yet. <a href="{{ route('instructor.courses.modules.create', $course) }}" style="color:var(--dash-accent);text-decoration:underline;">Create the first module</a>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>

    <div style="margin: 24px;">
        <a href="{{ route('instructor.courses.show', $course) }}" class="btn-modal-cancel" style="display: inline-flex; align-items: center; justify-content: center; padding: 11px 32px; border-radius: 8px; font-size: 0.88rem; font-weight: 600; cursor: pointer; transition: background 0.2s; text-decoration: none;">
            ← Back to Course
        </a>
    </div>
@endsection

@push('scripts')
<script>
function saveOrder() {
    const ids = Array.from(document.querySelectorAll('#modulesTbody tr')).map(tr => tr.dataset.id);
    document.getElementById('orderInput').value = ids.join(',');
    document.getElementById('reorderForm').submit();
}

document.querySelectorAll('.drag-handle').forEach(handle => {
    handle.addEventListener('dragstart', function(e) {
        const tr = this.closest('tr');
        tr.classList.add('dragging');
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', tr.dataset.id);
    });
    handle.addEventListener('dragend', function() {
        document.querySelectorAll('#modulesTbody tr').forEach(tr => tr.classList.remove('dragging'));
        updateOrderNums();
    });
    handle.setAttribute('draggable', 'true');
});

document.querySelectorAll('#modulesTbody tr').forEach(tr => {
    tr.addEventListener('dragover', function(e) { e.preventDefault(); });
    tr.addEventListener('drop', function(e) {
        e.preventDefault();
        const draggingId = e.dataTransfer.getData('text/plain');
        const dragging = document.querySelector(`tr[data-id="${draggingId}"]`);
        if (dragging && dragging !== this) {
            const tbody = document.getElementById('modulesTbody');
            const rect = this.getBoundingClientRect();
            const midpoint = rect.top + rect.height / 2;
            if (e.clientY < midpoint) {
                tbody.insertBefore(dragging, this);
            } else {
                tbody.insertBefore(dragging, this.nextSibling);
            }
            updateOrderNums();
        }
    });
});

function updateOrderNums() {
    document.querySelectorAll('#modulesTbody tr').forEach((tr, idx) => {
        const cell = tr.querySelector('.order-num');
        if (cell) cell.textContent = idx + 1;
    });
}
</script>
@endpush
