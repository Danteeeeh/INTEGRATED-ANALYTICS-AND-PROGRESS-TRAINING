@extends('layouts.admin')

@section('title', 'Integrity Rules')
@php $activeNav = 'exam_integrity'; @endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-sliders"></i> Exam Integrity Rules</h2>
    </div>
@endsection

@section('content')
<div class="user-page">
    <x-user-page-header
        title="Rule Configuration"
        subtitle="Thresholds are stored data, not code. Rules run in priority order; each match stores its explanation."
        icon="fa-sliders"
        kicker="Deterministic engine"
    />

    @include('admin.exam-integrity._nav')

    @if(session('success'))
        <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger">
            <i class="fa-solid fa-circle-exclamation"></i>
            {{ $errors->first() }}
        </div>
    @endif

    @forelse($rules as $rule)
        <div class="user-panel">
            <div class="user-panel-head">
                <h3>
                    <i class="fa-solid fa-rule"></i>
                    {{ $rule->name }}
                    <span class="user-status">{{ $rule->code }}</span>
                </h3>
                <div style="display:flex;align-items:center;gap:8px;">
                    <span class="user-status">Priority {{ $rule->priority }}</span>
                    <span class="integrity-chip {{ $rule->enabled ? 'resolved' : 'dismissed' }}">{{ $rule->enabled ? 'Enabled' : 'Disabled' }}</span>
                    <form method="POST" action="{{ route('admin.exam-integrity.rules.toggle', $rule) }}">
                        @csrf
                        <button type="submit" class="btn btn-secondary btn-sm">
                            <i class="fa-solid {{ $rule->enabled ? 'fa-toggle-off' : 'fa-toggle-on' }}"></i>
                            {{ $rule->enabled ? 'Disable' : 'Enable' }}
                        </button>
                    </form>
                </div>
            </div>
            <div class="user-panel-body">
                <p style="font-size:.78rem;color:var(--dash-muted);margin:0 0 4px;">{{ $rule->description }}</p>
                <p style="font-size:.72rem;color:var(--dash-muted);margin:0 0 12px;">
                    Metric: <strong>{{ $rule->eventTypeLabel() }}</strong> ·
                    Matches when {{ $rule->comparisonLabel() }}
                    @if($rule->window_minutes) within {{ $rule->window_minutes }} minutes @endif
                    · {{ $rule->actionLabel() }} · {{ $rule->risk_points }} risk points
                </p>

                <details>
                    <summary style="cursor:pointer;color:#62c9f5;font-size:.72rem;font-weight:700;">Edit this rule</summary>
                    <form method="POST" action="{{ route('admin.exam-integrity.rules.update', $rule) }}" style="margin-top:12px;">
                        @csrf
                        @method('PUT')
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;">
                            <div>
                                <label style="display:block;font-size:.68rem;color:var(--dash-muted);margin-bottom:5px;">Name</label>
                                <input name="name" value="{{ old('name', $rule->name) }}" required maxlength="120"
                                       style="width:100%;padding:7px 10px;border-radius:8px;border:1px solid var(--dash-line,rgba(148,163,184,.35));background:var(--dash-input,#0f172a);color:inherit;font-size:.78rem;">
                            </div>
                            <div>
                                <label style="display:block;font-size:.68rem;color:var(--dash-muted);margin-bottom:5px;">Comparison</label>
                                <select name="comparison" style="width:100%;padding:7px 10px;border-radius:8px;border:1px solid var(--dash-line,rgba(148,163,184,.35));background:var(--dash-input,#0f172a);color:inherit;font-size:.78rem;">
                                    @foreach($comparisons as $key => $label)
                                        <option value="{{ $key }}" @selected($rule->comparison === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label style="display:block;font-size:.68rem;color:var(--dash-muted);margin-bottom:5px;">Threshold</label>
                                <input type="number" name="threshold" value="{{ old('threshold', $rule->threshold) }}" min="0" max="100000" required
                                       style="width:100%;padding:7px 10px;border-radius:8px;border:1px solid var(--dash-line,rgba(148,163,184,.35));background:var(--dash-input,#0f172a);color:inherit;font-size:.78rem;">
                            </div>
                            <div>
                                <label style="display:block;font-size:.68rem;color:var(--dash-muted);margin-bottom:5px;">Window (minutes, blank = whole session)</label>
                                <input type="number" name="window_minutes" value="{{ old('window_minutes', $rule->window_minutes) }}" min="1" max="10080"
                                       style="width:100%;padding:7px 10px;border-radius:8px;border:1px solid var(--dash-line,rgba(148,163,184,.35));background:var(--dash-input,#0f172a);color:inherit;font-size:.78rem;">
                            </div>
                            <div>
                                <label style="display:block;font-size:.68rem;color:var(--dash-muted);margin-bottom:5px;">Risk points</label>
                                <input type="number" name="risk_points" value="{{ old('risk_points', $rule->risk_points) }}" min="0" max="100" required
                                       style="width:100%;padding:7px 10px;border-radius:8px;border:1px solid var(--dash-line,rgba(148,163,184,.35));background:var(--dash-input,#0f172a);color:inherit;font-size:.78rem;">
                            </div>
                            <div>
                                <label style="display:block;font-size:.68rem;color:var(--dash-muted);margin-bottom:5px;">Action</label>
                                <select name="action" style="width:100%;padding:7px 10px;border-radius:8px;border:1px solid var(--dash-line,rgba(148,163,184,.35));background:var(--dash-input,#0f172a);color:inherit;font-size:.78rem;">
                                    @foreach($actions as $key => $label)
                                        <option value="{{ $key }}" @selected($rule->action === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label style="display:block;font-size:.68rem;color:var(--dash-muted);margin-bottom:5px;">Priority (higher runs first)</label>
                                <input type="number" name="priority" value="{{ old('priority', $rule->priority) }}" min="1" max="1000" required
                                       style="width:100%;padding:7px 10px;border-radius:8px;border:1px solid var(--dash-line,rgba(148,163,184,.35));background:var(--dash-input,#0f172a);color:inherit;font-size:.78rem;">
                            </div>
                        </div>

                        <label style="display:block;font-size:.68rem;color:var(--dash-muted);margin:12px 0 5px;">Description</label>
                        <textarea name="description" rows="2" maxlength="1000"
                                  style="width:100%;padding:7px 10px;border-radius:8px;border:1px solid var(--dash-line,rgba(148,163,184,.35));background:var(--dash-input,#0f172a);color:inherit;font-size:.78rem;">{{ old('description', $rule->description) }}</textarea>

                        <label style="display:inline-flex;align-items:center;gap:7px;font-size:.76rem;margin:12px 0;">
                            <input type="checkbox" name="enabled" value="1" @checked($rule->enabled)>
                            Rule enabled
                        </label>

                        <div>
                            <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-floppy-disk"></i> Save rule</button>
                        </div>
                    </form>
                </details>
            </div>
        </div>
    @empty
        <div class="user-panel"><div class="user-panel-body">
            <x-user-empty-state icon="fa-sliders" title="No rules configured" description="Seed the default rule book with: php artisan db:seed --class=ExamIntegrityRuleSeeder" />
        </div></div>
    @endforelse

    <div class="user-panel">
        <div class="user-panel-head"><h3><i class="fa-solid fa-clock-rotate-left"></i> Recent configuration changes</h3></div>
        <div class="user-panel-body">
            @forelse($history as $entry)
                <div style="padding:8px 0;border-bottom:1px solid var(--dash-line,rgba(153,174,214,.12));font-size:.74rem;">
                    <strong>{{ $entry->user?->name ?? 'System' }}</strong>
                    <span style="color:var(--dash-muted);">{{ str_replace('_', ' ', $entry->action) }} · {{ $entry->created_at?->format('M j, Y g:i A') }}</span>
                    @if($entry->old_values || $entry->new_values)
                        <div style="color:var(--dash-muted);font-size:.68rem;margin-top:3px;">
                            {{ json_encode(['before' => $entry->old_values, 'after' => $entry->new_values], JSON_UNESCAPED_SLASHES) }}
                        </div>
                    @endif
                </div>
            @empty
                <p style="font-size:.76rem;color:var(--dash-muted);">No configuration changes recorded yet.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
