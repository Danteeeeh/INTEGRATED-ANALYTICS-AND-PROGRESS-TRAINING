@extends('layouts.instructor')

@section('title', 'Create Virtual Class - ' . ($class->name ?? $class->code))
@php
    $activeNav = 'virtual_classes';
    $pageTitle = 'Create Virtual Class';
    $pageIcon = '<i class="fa-solid fa-video"></i>';
    $modules = $modules ?? collect();
@endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title">
            <i class="fa-solid fa-video"></i>
            Create Virtual Class &mdash; {{ $class->code }}
        </h2>
    </div>
@endsection

@section('content')
    <div class="form-card">
        <h3>New Virtual Class</h3>
        <form method="POST" action="{{ route('instructor.classes.virtual_classes.store', $class) }}">
            @csrf
            <div class="form-grid">
                @if($modules->isNotEmpty())
                    <div class="form-field full">
                        <label for="vc_module_picker">
                            <i class="fa-solid fa-layer-group"></i> Select Module Topic <span style="font-weight:400;color:var(--dash-muted);">(optional — auto-fills Title)</span>
                        </label>
                        <select id="vc_module_picker" class="form-control">
                            <option value="">— Choose a course module or type a custom title below —</option>
                            @foreach($modules as $idx => $module)
                                <option value="{{ $module->id }}"
                                        data-title="{{ $module->title }}"
                                        data-description="{{ trim(strip_tags((string) ($module->description ?? ''))) }}"
                                        @selected(old('title') === $module->title)>
                                    Module {{ $module->position ?: ($idx + 1) }}: {{ $module->title }}{{ $module->status && $module->status !== 'published' ? ' ('.ucfirst($module->status).')' : '' }}
                                </option>
                            @endforeach
                        </select>
                        <small style="color:var(--dash-muted);font-size:.74rem;margin-top:4px;display:block;">
                            Picking a module copies its title into the Title field below — you can still edit it before saving.
                        </small>
                    </div>
                @endif

                <div class="form-field full">
                    <label for="vc_title">Title <span class="req">*</span></label>
                    <input type="text" id="vc_title" name="title" required placeholder="e.g. Week 3 - Introduction to Algorithms" value="{{ old('title') }}">
                    <span class="field-error"></span>
                </div>

                <div class="form-field full">
                    <label for="vc_description">Description</label>
                    <textarea id="vc_description" name="description" rows="3" placeholder="Agenda, topics, materials to prepare...">{{ old('description') }}</textarea>
                </div>

                <div class="form-field">
                    <label>Date <span class="req">*</span></label>
                    <input type="date" name="meeting_date" required value="{{ old('meeting_date', now()->toDateString()) }}">
                    <span class="field-error"></span>
                </div>

                <div class="form-field">
                    <label>Start Time <span class="req">*</span></label>
                    <input type="time" name="start_time" required value="{{ old('start_time') }}">
                    <span class="field-error"></span>
                </div>

                <div class="form-field">
                    <label>End Time <span class="req">*</span></label>
                    <input type="time" name="end_time" required value="{{ old('end_time') }}">
                    <span class="field-error"></span>
                </div>

                {{-- Built-in Virtual Classroom (LiveKit) is the only workflow:
                     students join from inside the LMS, no external links. --}}
                <input type="hidden" name="meeting_provider" value="livekit">
                <div class="form-field full">
                    <div style="padding:12px 14px;background:rgba(14,165,233,.10);border:1px solid rgba(14,165,233,.32);border-radius:10px;font-size:.84rem;color:var(--dash-text);display:flex;align-items:center;gap:10px;line-height:1.5;">
                        <i class="fa-solid fa-video" style="color:var(--dash-cyan, #62c9f5);flex:0 0 auto;"></i>
                        <span><strong>Built-in Virtual Classroom.</strong> Ang meeting ay gaganap sa loob ng LMS — ang students ay sumasali mula sa course page nila. Hindi na kailangan ng Zoom/Meet/Teams link.</span>
                    </div>
                    <span class="field-error"></span>
                </div>

                <div class="form-field full">
                    <div style="padding:12px 14px;background:rgba(52,211,153,.10);border:1px solid rgba(52,211,153,.32);border-radius:10px;font-size:.84rem;color:var(--dash-text);display:flex;align-items:center;gap:10px;line-height:1.5;">
                        <i class="fa-solid fa-circle-info" style="color:var(--dash-status-active, #6ee7b7);flex:0 0 auto;"></i>
                        <span>Pagkatapos i-save, pindutin ang <strong>Start &amp; Join Classroom</strong> sa oras ng klase — awtomatiko kang makakapasok sa virtual classroom, at ang enrolled students ay may <strong>Join</strong> button sa kanilang page.</span>
                    </div>
                </div>
            </div>
            <div class="form-submit">
                <button type="submit" class="btn-submit">Create Virtual Class</button>
                <a href="{{ route('instructor.classes.virtual_classes.index', $class) }}" class="btn-cancel">Cancel</a>
            </div>
        </form>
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
