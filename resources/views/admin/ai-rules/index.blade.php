@extends('layouts.admin')

@section('title', 'Train Your AI')

@php
    $activeNav = 'ai_rules';
@endphp

@section('content')
<div class="user-page">
    <x-user-page-header
        title="Train Your AI"
        subtitle="Build deterministic school rules from live LMS records. Every condition, threshold, priority and decision is inspectable — no model is trained."
        icon="fa-diagram-project"
        kicker="Deterministic rule engine"
    >
        <x-slot name="actions">
            <a href="{{ route('admin.ai-rules.create') }}" class="btn btn-primary"><i class="fa-solid fa-plus"></i> New Rule</a>
            <a href="{{ route('admin.ai-rules.test') }}" class="btn btn-secondary"><i class="fa-solid fa-flask"></i> Test Rules</a>
            <form action="{{ route('admin.ai-rules.run') }}" method="POST" onsubmit="return confirm('Evaluate every active rule against all active students now? Existing decisions are preserved in history.')">
                @csrf
                <button type="submit" class="btn btn-secondary"><i class="fa-solid fa-play"></i> Run All Students</button>
            </form>
        </x-slot>
    </x-user-page-header>

    <div class="ai-rule-notice">
        <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
        <div>
            <strong>Rule-based by design.</strong>
            A rule compares recorded LMS values (quiz/exam average, assignments, attendance, progress, engagement) with the thresholds you publish. Priority and conflict groups make the result predictable; the execution history keeps the explanation for every decision.
        </div>
    </div>

    <div class="user-stat-grid">
        <x-user-stat-card label="Total rules" :value="number_format($stats['total_rules'])" icon="fa-diagram-project" trend="Configured" />
        <x-user-stat-card label="Enabled rules" :value="number_format($stats['enabled_rules'])" icon="fa-toggle-on" trend="Evaluated on each run" />
        <x-user-stat-card label="Conditions" :value="number_format($stats['conditions'])" icon="fa-list-check" trend="Fully explainable" />
        <x-user-stat-card label="Executions" :value="number_format($stats['executions'])" icon="fa-clock-rotate-left" trend="Preserved history" />
        <x-user-stat-card label="Rule decisions" :value="number_format($stats['decisions'])" icon="fa-scale-balanced" trend="Matched / not matched" />
        <x-user-stat-card label="Applied outcomes" :value="number_format($stats['applied_decisions'])" icon="fa-flag-checkered" trend="After conflict handling" />
    </div>

    <div class="ai-rule-tabs" role="navigation" aria-label="Train Your AI sections">
        <a href="{{ route('admin.ai-rules.index') }}" class="ai-rule-tab active" aria-current="page"><i class="fa-solid fa-table-list"></i> Rule Management</a>
        <a href="{{ route('admin.ai-rules.test') }}" class="ai-rule-tab"><i class="fa-solid fa-flask"></i> Test Rules</a>
        <a href="{{ route('admin.ai-rules.history') }}" class="ai-rule-tab"><i class="fa-solid fa-clock-rotate-left"></i> Execution History</a>
        <a href="{{ route('admin.ai-rules.analytics') }}" class="ai-rule-tab"><i class="fa-solid fa-chart-line"></i> Performance Analytics</a>
        <a href="{{ route('admin.ai-rules.configuration-history') }}" class="ai-rule-tab"><i class="fa-solid fa-code-branch"></i> Configuration History</a>
    </div>

    <div class="user-panel">
        <div class="user-panel-head">
            <h3><i class="fa-solid fa-sliders"></i> Rule Management</h3>
            <span class="ai-rule-chip">{{ $lastExecution ? 'Last run '.$lastExecution->created_at?->diffForHumans() : 'No runs yet' }}</span>
        </div>

        <form class="user-toolbar" method="GET" action="{{ route('admin.ai-rules.index') }}">
            <input class="form-control" type="search" name="search" value="{{ request('search') }}" placeholder="Search rule name, code or outcome..." aria-label="Search rules">
            <select class="form-control" name="category" aria-label="Filter category">
                <option value="">All categories</option>
                @foreach($categories as $key => $label)
                    <option value="{{ $key }}" @selected(request('category') === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <select class="form-control" name="status" aria-label="Filter status">
                <option value="">All statuses</option>
                <option value="enabled" @selected(request('status') === 'enabled')>Enabled</option>
                <option value="disabled" @selected(request('status') === 'disabled')>Disabled</option>
            </select>
            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-filter"></i> Filter</button>
            <a class="btn btn-secondary" href="{{ route('admin.ai-rules.index') }}"><i class="fa-solid fa-xmark"></i> Clear</a>
        </form>

        <div class="user-panel-body">
            @if($rules->count() > 0)
                <div class="user-table-wrap">
                    <table class="table ai-rule-table">
                        <thead>
                            <tr>
                                <th>Priority</th>
                                <th>Rule</th>
                                <th>Category</th>
                                <th>Conditions</th>
                                <th>Status</th>
                                <th>Decisions</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rules as $rule)
                                <tr>
                                    <td><span class="ai-priority-badge">{{ $rule->priority }}</span></td>
                                    <td>
                                        <div class="ai-rule-name">{{ $rule->name }}</div>
                                        <div class="ai-rule-meta"><code>{{ $rule->code }}</code> @if($rule->conflict_group) · group: {{ $rule->conflict_group }} @endif</div>
                                        @if($rule->outcome_label)<div class="ai-rule-outcome"><i class="fa-solid fa-flag"></i> {{ $rule->outcome_label }}</div>@endif
                                    </td>
                                    <td><span class="ai-rule-category">{{ $rule->categoryLabel() }}</span></td>
                                    <td>
                                        <span class="ai-rule-logic">{{ $rule->logic_operator }}</span>
                                        <span class="ai-rule-meta">{{ $rule->conditions_count }} condition{{ $rule->conditions_count === 1 ? '' : 's' }}</span>
                                    </td>
                                    <td>
                                        <form action="{{ route('admin.ai-rules.toggle', $rule) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="ai-status-toggle {{ $rule->enabled ? 'is-on' : 'is-off' }}" title="{{ $rule->enabled ? 'Disable this rule' : 'Enable this rule' }}">
                                                <i class="fa-solid {{ $rule->enabled ? 'fa-toggle-on' : 'fa-toggle-off' }}"></i>
                                                {{ $rule->enabled ? 'Enabled' : 'Disabled' }}
                                            </button>
                                        </form>
                                    </td>
                                    <td>
                                        <div class="ai-rule-counts">
                                            <span><strong>{{ number_format($rule->matched_results_count) }}</strong> matched</span>
                                            <span><strong>{{ number_format($rule->applied_results_count) }}</strong> applied</span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="user-actions">
                                            <a href="{{ route('admin.ai-rules.edit', $rule) }}" class="btn btn-icon" title="Edit rule"><i class="fa-solid fa-pen"></i></a>
                                            <a href="{{ route('admin.ai-rules.test', ['rule_ids' => [$rule->id]]) }}" class="btn btn-icon" title="Test this rule"><i class="fa-solid fa-flask"></i></a>
                                            <form action="{{ route('admin.ai-rules.destroy', $rule) }}" method="POST" onsubmit="return confirm('Archive this rule? Execution history is preserved.')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-icon btn-danger" title="Archive rule"><i class="fa-solid fa-box-archive"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="ai-rule-pagination">{{ $rules->links() }}</div>
            @else
                <x-user-empty-state
                    icon="fa-diagram-project"
                    title="No rules match this filter"
                    description="Create the first school rule, or clear the filters to see the published rule book."
                >
                    <x-slot name="action">
                        <a href="{{ route('admin.ai-rules.create') }}" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Create a rule</a>
                    </x-slot>
                </x-user-empty-state>
            @endif
        </div>
    </div>

    <div class="ai-rule-split">
        <div class="user-panel">
            <div class="user-panel-head">
                <h3><i class="fa-solid fa-clock-rotate-left"></i> Recent executions</h3>
                <a href="{{ route('admin.ai-rules.history') }}" class="ai-rule-link">View all <i class="fa-solid fa-arrow-right"></i></a>
            </div>
            <div class="user-panel-body ai-rule-feed">
                @forelse($recentExecutions as $execution)
                    <a href="{{ route('admin.ai-rules.history.show', $execution) }}" class="ai-rule-feed-item">
                        <span class="ai-rule-feed-icon {{ $execution->status === 'failed' ? 'is-failed' : '' }}"><i class="fa-solid {{ $execution->status === 'failed' ? 'fa-triangle-exclamation' : 'fa-play' }}"></i></span>
                        <span class="ai-rule-feed-copy">
                            <strong>{{ $execution->scope === 'single_student' ? 'Single student run' : 'All students run' }}</strong>
                            <small>{{ $execution->students_evaluated }} student(s) · {{ $execution->matched_results_count }} matched · {{ $execution->created_at?->diffForHumans() }}</small>
                        </span>
                        <span class="ai-rule-feed-time">{{ $execution->duration_ms }} ms</span>
                    </a>
                @empty
                    <p class="ai-rule-muted">No rule run yet. Use <strong>Run All Students</strong> to produce the first decision log.</p>
                @endforelse
            </div>
        </div>

        <div class="user-panel">
            <div class="user-panel-head">
                <h3><i class="fa-solid fa-pen-to-square"></i> Configuration history</h3>
                <a href="{{ route('admin.ai-rules.configuration-history') }}" class="ai-rule-link">View all <i class="fa-solid fa-arrow-right"></i></a>
            </div>
            <div class="user-panel-body ai-rule-feed">
                @forelse($recentHistory as $history)
                    <div class="ai-rule-feed-item">
                        <span class="ai-rule-feed-icon"><i class="fa-solid fa-code-branch"></i></span>
                        <span class="ai-rule-feed-copy">
                            <strong>{{ $history->rule?->name ?? 'Deleted rule' }} · {{ ucfirst($history->action) }}</strong>
                            <small>{{ $history->user?->full_name ?? 'System' }} · {{ $history->created_at?->diffForHumans() }}</small>
                        </span>
                    </div>
                @empty
                    <p class="ai-rule-muted">No configuration changes recorded yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
.ai-rule-notice{display:flex;align-items:flex-start;gap:10px;padding:13px 15px;border:1px solid rgba(98,201,245,.22);border-radius:12px;background:rgba(98,201,245,.06);color:var(--dash-muted,#98a7c4);font-size:.72rem;line-height:1.55}
.ai-rule-notice i{margin-top:2px;color:#62c9f5}
.ai-rule-notice strong{color:var(--dash-text,#eef4ff)}
.ai-rule-tabs{display:flex;flex-wrap:wrap;gap:6px;padding:5px;border:1px solid var(--dash-line,rgba(153,174,214,.18));border-radius:12px;background:rgba(16,22,37,.55)}
.ai-rule-tab{display:inline-flex;align-items:center;gap:6px;padding:7px 11px;border-radius:8px;color:var(--dash-muted,#98a7c4);font-size:.68rem;font-weight:750;text-decoration:none}
.ai-rule-tab:hover{color:var(--dash-text,#eef4ff);background:rgba(77,143,240,.08)}
.ai-rule-tab.active{color:#fff;background:linear-gradient(135deg,#2449c6,#173aa8);box-shadow:0 6px 16px rgba(23,58,168,.28)}
.ai-rule-table td,.ai-rule-table th{vertical-align:middle}
.ai-priority-badge{display:inline-grid;place-items:center;min-width:34px;padding:4px 7px;border:1px solid rgba(98,201,245,.24);border-radius:8px;background:rgba(98,201,245,.08);color:#62c9f5;font-size:.68rem;font-weight:850}
.ai-rule-name{color:var(--dash-text,#eef4ff);font-size:.74rem;font-weight:800}
.ai-rule-meta{color:var(--dash-muted,#98a7c4);font-size:.58rem;line-height:1.5}
.ai-rule-meta code{color:#9dc8ff;font-size:.58rem}
.ai-rule-outcome{margin-top:3px;color:#34d399;font-size:.6rem}
.ai-rule-category{display:inline-block;padding:3px 7px;border-radius:999px;background:rgba(77,143,240,.1);color:#9dc8ff;font-size:.58rem;font-weight:750}
.ai-rule-logic{display:inline-block;margin-right:4px;color:var(--dash-text,#eef4ff);font-size:.62rem;font-weight:850}
.ai-status-toggle{display:inline-flex;align-items:center;gap:5px;padding:4px 8px;border:1px solid transparent;border-radius:999px;font-size:.6rem;font-weight:800;cursor:pointer}
.ai-status-toggle.is-on{color:#34d399;border-color:rgba(52,211,153,.28);background:rgba(52,211,153,.08)}
.ai-status-toggle.is-off{color:#f59e0b;border-color:rgba(245,158,11,.28);background:rgba(245,158,11,.08)}
.ai-rule-counts{display:flex;flex-direction:column;gap:2px;color:var(--dash-muted,#98a7c4);font-size:.58rem}
.ai-rule-counts strong{color:var(--dash-text,#eef4ff);font-size:.66rem}
.ai-rule-chip{display:inline-flex;align-items:center;padding:4px 9px;border:1px solid rgba(98,201,245,.24);border-radius:999px;background:rgba(98,201,245,.08);color:#62c9f5;font-size:.6rem;font-weight:750}
.ai-rule-link{color:#9dc8ff;font-size:.64rem;font-weight:750;text-decoration:none}
.ai-rule-feed{display:flex;flex-direction:column;gap:8px}
.ai-rule-feed-item{display:flex;align-items:center;gap:9px;padding:8px 9px;border:1px solid var(--dash-line,rgba(153,174,214,.18));border-radius:9px;color:inherit;text-decoration:none;background:rgba(77,143,240,.025)}
.ai-rule-feed-item:hover{border-color:rgba(98,201,245,.32);background:rgba(98,201,245,.05)}
.ai-rule-feed-icon{display:grid;flex:0 0 auto;place-items:center;width:28px;height:28px;border-radius:8px;background:rgba(52,211,153,.1);color:#34d399;font-size:.66rem}
.ai-rule-feed-icon.is-failed{background:rgba(248,113,113,.1);color:#f87171}
.ai-rule-feed-copy{display:flex;flex:1;flex-direction:column;gap:2px;min-width:0}
.ai-rule-feed-copy strong{color:var(--dash-text,#eef4ff);font-size:.68rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.ai-rule-feed-copy small{color:var(--dash-muted,#98a7c4);font-size:.58rem}
.ai-rule-feed-time{color:var(--dash-muted,#98a7c4);font-size:.58rem;white-space:nowrap}
.ai-rule-muted{margin:0;color:var(--dash-muted,#98a7c4);font-size:.68rem;line-height:1.55}
.ai-rule-split{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.ai-rule-pagination{margin-top:12px}
@media (max-width:900px){.ai-rule-split{grid-template-columns:1fr}}
</style>
@endpush
