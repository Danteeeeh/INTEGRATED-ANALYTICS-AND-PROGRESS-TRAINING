@extends('layouts.instructor')

@php $activeNav = 'gradebook'; @endphp

@section('title', 'Grading Scheme')

@section('content')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-sliders"></i> Grading Scheme — {{ $class->code }}</h2>
        <a href="{{ route('instructor.classes.gradebook.sheet.show', $class) }}" class="btn btn-secondary">Grade Sheet</a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger"><ul style="margin:0;padding-left:18px">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="crud-card" style="margin-bottom:18px">
        <div class="crud-header"><h3>Weights must total exactly 100%</h3></div>
        <form method="POST" action="{{ route('instructor.classes.gradebook.scheme.update', $class) }}" style="padding:18px">
            @csrf
            <div class="form-grid">
                <div class="form-field"><label>Written Works (WW) %</label><input type="number" step="0.01" min="0" max="100" name="ww_weight" value="{{ old('ww_weight', $scheme->ww_weight ?? 30) }}" required></div>
                <div class="form-field"><label>Performance Tasks (PT) %</label><input type="number" step="0.01" min="0" max="100" name="pt_weight" value="{{ old('pt_weight', $scheme->pt_weight ?? 50) }}" required></div>
                <div class="form-field"><label>Quarterly Assessment (QA) %</label><input type="number" step="0.01" min="0" max="100" name="qa_weight" value="{{ old('qa_weight', $scheme->qa_weight ?? 20) }}" required></div>
                <div class="form-field">
                    <label>Grading scale</label>
                    <select name="grading_scale_id">
                        <option value="">Percentage (75 passing)</option>
                        @foreach($scales as $scale)
                            <option value="{{ $scale->id }}" @selected((string) old('grading_scale_id', $scheme->grading_scale_id) === (string) $scale->id)>{{ $scale->name }} ({{ $scale->code }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label>Missing score policy</label>
                    <select name="missing_score_policy">
                        <option value="incomplete" @selected(old('missing_score_policy', $scheme->missing_score_policy) === 'incomplete')>Incomplete — never auto-zero</option>
                        <option value="exclude" @selected(old('missing_score_policy', $scheme->missing_score_policy) === 'exclude')>Exclude missing component and renormalize</option>
                        <option value="zero" @selected(old('missing_score_policy', $scheme->missing_score_policy) === 'zero')>Count missing as zero</option>
                    </select>
                </div>
                <div class="form-field">
                    <label>Decimal places</label>
                    <select name="decimal_places">@foreach([0,1,2] as $places)<option value="{{ $places }}" @selected((int) old('decimal_places', $scheme->decimal_places ?? 2) === $places)>{{ $places }}</option>@endforeach</select>
                </div>
            </div>
            <div class="form-field" style="margin-top:12px"><label>Notes</label><textarea name="notes" rows="2">{{ old('notes', $scheme->notes) }}</textarea></div>
            <p style="color:#94a3b8;font-size:.8rem;margin:12px 0">Saving creates a new version. Submitted and published sheets keep the version they were computed with.</p>
            <button class="btn btn-primary">Save new version</button>
        </form>
    </div>

    <div class="crud-card">
        <div class="crud-header"><h3>Version history</h3></div>
        <table class="crud-table">
            <thead><tr><th>Version</th><th>WW</th><th>PT</th><th>QA</th><th>Policy</th><th>Status</th><th>Effective</th></tr></thead>
            <tbody>
                @forelse($versions as $version)
                    <tr>
                        <td>v{{ $version->version }}</td>
                        <td>{{ $version->ww_weight }}%</td>
                        <td>{{ $version->pt_weight }}%</td>
                        <td>{{ $version->qa_weight }}%</td>
                        <td>{{ $version->missing_score_policy }}</td>
                        <td>{{ ucfirst($version->status) }}</td>
                        <td>{{ $version->effective_at?->format('M d, Y g:i A') ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" style="text-align:center;padding:18px">No version yet. Saving the form above creates v1.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
