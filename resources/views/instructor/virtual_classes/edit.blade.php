@extends('layouts.instructor')

@section('title', 'Edit Virtual Class - ' . ($class->name ?? $class->code))
@php
    $activeNav = 'virtual_classes';
    $pageTitle = 'Edit Virtual Class';
    $pageIcon = '<i class="fa-solid fa-video"></i>';
    $modules = $modules ?? collect();
@endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title">
            <i class="fa-solid fa-video"></i>
            Edit Virtual Class &mdash; {{ $class->code }}
        </h2>
    </div>
@endsection

@section('content')
    <div class="form-card">
        <h3>Reschedule / Edit Virtual Class</h3>
        <form method="POST" action="{{ route('instructor.classes.virtual_classes.update', [$class, $virtualClass]) }}">
            @csrf
            @method('PUT')
            <div class="form-grid">
                @if($modules->isNotEmpty())
                    <div class="form-field full">
                        <label for="vc_module_picker">
                            <i class="fa-solid fa-layer-group"></i> Select Module Topic <span style="font-weight:400;color:var(--dash-muted);">(optional — auto-fills Title)</span>
                        </label>
                        <select id="vc_module_picker" class="form-control">
                            <option value="">— Choose a course module or keep custom title —</option>
                            @foreach($modules as $idx => $module)
                                <option value="{{ $module->id }}"
                                        data-title="{{ $module->title }}"
                                        data-description="{{ trim(strip_tags((string) ($module->description ?? ''))) }}"
                                        @selected(old('title', $virtualClass->title) === $module->title)>
                                    Module {{ $module->position ?: ($idx + 1) }}: {{ $module->title }}{{ $module->status && $module->status !== 'published' ? ' ('.ucfirst($module->status).')' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="form-field full">
                    <label for="vc_title">Title <span class="req">*</span></label>
                    <input type="text" id="vc_title" name="title" required placeholder="e.g. Week 3 - Introduction to Algorithms" value="{{ old('title', $virtualClass->title) }}">
                    <span class="field-error"></span>
                </div>

                <div class="form-field full">
                    <label for="vc_description">Description</label>
                    <textarea id="vc_description" name="description" rows="3" placeholder="Agenda, topics, materials to prepare...">{{ old('description', $virtualClass->description) }}</textarea>
                </div>

                <div class="form-field">
                    <label>Date <span class="req">*</span></label>
                    <input type="date" name="meeting_date" required value="{{ old('meeting_date', $virtualClass->meeting_date?->format('Y-m-d')) }}">
                    <span class="field-error"></span>
                </div>

                <div class="form-field">
                    <label>Start Time <span class="req">*</span></label>
                    <input type="time" name="start_time" required value="{{ old('start_time', $virtualClass->start_time ? \Carbon\Carbon::parse($virtualClass->start_time)->format('H:i') : '') }}">
                    <span class="field-error"></span>
                </div>

                <div class="form-field">
                    <label>End Time <span class="req">*</span></label>
                    <input type="time" name="end_time" required value="{{ old('end_time', $virtualClass->end_time ? \Carbon\Carbon::parse($virtualClass->end_time)->format('H:i') : '') }}">
                    <span class="field-error"></span>
                </div>

                <div class="form-field full">
                    <div style="padding:12px 14px;background:rgba(14,165,233,.10);border:1px solid rgba(14,165,233,.32);border-radius:10px;font-size:.84rem;color:var(--dash-text);display:flex;align-items:center;gap:10px;line-height:1.5;">
                        <i class="fa-solid fa-video" style="color:var(--dash-cyan, #62c9f5);flex:0 0 auto;"></i>
                        <span><strong>Built-in Virtual Classroom.</strong> Ang meeting ay gaganap sa loob ng LMS — ang students ay sumasali mula sa course page nila. Hindi na kailangan ng Zoom/Meet/Teams link.</span>
                    </div>
                    <span class="field-error"></span>
                </div>
            </div>
            <div class="form-submit">
                <button type="submit" class="btn-submit">Save Changes</button>
                <a href="{{ route('instructor.classes.virtual_classes.show', [$class, $virtualClass]) }}" class="btn-cancel">Cancel</a>
            </div>
        </form>

        <hr style="margin: 20px 0; border: none; border-top: 1px solid var(--dash-line);">

        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <form method="POST" action="{{ route('instructor.classes.virtual_classes.cancel', [$class, $virtualClass]) }}" onsubmit="return confirm('Cancel this virtual class? Students will no longer see it as upcoming.');">
                @csrf
                <button type="submit" class="btn-submit" style="background:#dc2626; border-color:#dc2626;">
                    <i class="fa-solid fa-ban"></i> Cancel this Class
                </button>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    const picker = document.getElementById('vc_module_picker');
    const titleInput = document.getElementById('vc_title');
    const descInput = document.getElementById('vc_description');
    if (!picker || !titleInput) return;

    let lastAutoDesc = '';

    picker.addEventListener('change', function () {
        const option = picker.options[picker.selectedIndex];
        if (!option || !option.value) return;

        const modTitle = option.dataset.title || '';
        const modDesc = option.dataset.description || '';

        if (modTitle) {
            titleInput.value = modTitle;
            titleInput.focus();
        }
        if (descInput && modDesc && (descInput.value.trim() === '' || descInput.value.trim() === lastAutoDesc)) {
            descInput.value = modDesc;
            lastAutoDesc = modDesc;
        }
    });
})();
</script>
@endpush
