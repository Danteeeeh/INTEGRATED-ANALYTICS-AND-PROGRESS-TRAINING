@extends('layouts.admin')

@section('title', $scale->exists ? 'Edit Grading Scale' : 'New Grading Scale')

@section('content')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-scale-balanced"></i> {{ $scale->exists ? 'Edit Grading Scale' : 'New Grading Scale' }}</h2>
        <a href="{{ route('admin.grading-scales.index') }}" class="btn btn-secondary">Back</a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger">
            <ul style="margin:0;padding-left:18px">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="crud-card">
        <form method="POST" action="{{ $scale->exists ? route('admin.grading-scales.update', $scale) : route('admin.grading-scales.store') }}" style="padding:18px">
            @csrf
            @if($scale->exists) @method('PUT') @endif

            <div class="form-grid">
                <div class="form-field">
                    <label>Name</label>
                    <input name="name" value="{{ old('name', $scale->name) }}" required maxlength="120">
                </div>
                <div class="form-field">
                    <label>Code</label>
                    <input name="code" value="{{ old('code', $scale->code) }}" required maxlength="40" pattern="[A-Za-z0-9_-]+">
                </div>
                <div class="form-field">
                    <label>Passing grade</label>
                    <input type="number" step="0.01" min="0" max="100" name="passing_grade" value="{{ old('passing_grade', $scale->passing_grade ?? 75) }}" required>
                </div>
                <div class="form-field">
                    <label>Decimal places</label>
                    <select name="decimal_places">
                        @foreach([0,1,2] as $places)
                            <option value="{{ $places }}" @selected((int) old('decimal_places', $scale->decimal_places ?? 2) === $places)>{{ $places }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="form-field" style="margin-top:12px">
                <label>Description</label>
                <textarea name="description" rows="2">{{ old('description', $scale->description) }}</textarea>
            </div>

            <div class="form-field" style="margin-top:12px">
                <label>Transmutation table (optional JSON)</label>
                <textarea name="transmutation_text" rows="6" placeholder='[{"min":90,"max":100,"grade":1.0},{"min":80,"max":89.99,"grade":2.0}]'>{{ old('transmutation_text', $scale->transmutation ? json_encode($scale->transmutation, JSON_PRETTY_PRINT) : '') }}</textarea>
                <small>Leave blank to use the percentage as the final grade. Rows matching the base percentage replace it with the transmuted grade.</small>
            </div>

            <label style="display:flex;gap:8px;align-items:center;margin-top:12px">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $scale->is_active ?? true))>
                Active
            </label>

            <div style="margin-top:18px">
                <button class="btn btn-primary">{{ $scale->exists ? 'Save changes' : 'Create scale' }}</button>
            </div>
        </form>
    </div>
@endsection
