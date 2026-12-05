@extends('layouts.admin')

@section('title', 'AI Rule Analytics')

@php
    $activeNav = 'ai_rules';
@endphp

@section('content')
<div class="user-page">
    <x-user-page-header
        title="Performance Analytics"
        subtitle="How often each rule matched, how often it survived priority and conflict handling, and which school outcomes the rule book produced."
        icon="fa-chart-line"
        kicker="Rule performance"
    >
        <x-slot name="actions">
            <a href="{{ route('admin.ai-rules.index') }}" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> Back to rules</a>
            <form action="{{ route('admin.ai-rules.run') }}" method="POST" onsubmit="return confirm('Run every active rule against all active students now?')">
                @csrf
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-play"></i> Run all students</button>
            </form>
        </x-slot>
    </x-user-page-header>

    <div class="user-stat-grid">
        <x-user-stat-card label="Rule decisions" :value="number_format($totalEvaluations)" icon="fa-scale-balanced" trend="All recorded runs" />
        <x-user-stat-card label="Match rate" :value="number_format((float) $matchRate, 1).'%'" icon="fa-bullseye" trend="{{ number_format($totalMatched) }} matched" />
        <x-user-stat-card label="Apply rate" :value="number_format((float) $applyRate, 1).'%'" icon="fa-flag-checkered" trend="{{ number_format($totalApplied) }} applied" />
        <x-user-stat-card label="Last run" :value="$lastExecution ? $lastExecution->created_at?->diffForHumans() : 'No runs'" icon="fa-clock" trend="{{ $lastExecution ? number_format($lastExecution->duration_ms).' ms' : 'Run the rule book' }}" />
    </div>

    <div class="ai-rule-tabs" role="navigation" aria-label="Train Your AI sections">
        <a href="{{ route('admin.ai-rules.index') }}" class="ai-rule-tab"><i class="fa-solid fa-table-list"></i> Rule Management</a>
        <a href="{{ route('admin.ai-rules.test') }}" class="ai-rule-tab"><i class="fa-solid fa-flask"></i> Test Rules</a>
        <a href="{{ route('admin.ai-rules.history') }}" class="ai-rule-tab"><i class="fa-solid fa-clock-rotate-left"></i> Execution History</a>
        <a href="{{ route('admin.ai-rules.analytics') }}" class="ai-rule-tab active" aria-current="page"><i class="fa-solid fa-chart-line"></i> Performance Analytics</a>
        <a href="{{ route('admin.ai-rules.configuration-history') }}" class="ai-rule-tab"><i class="fa-solid fa-code-branch"></i> Configuration History</a>
    </div>

    <div class="ai-analytics-split">
        <div class="user-panel">
            <div class="user-panel-head">
                <h3><i class="fa-solid fa-layer-group"></i> Rules by category</h3>
            </div>
            <div class="user-panel-body ai-analytics-bars">
                @forelse($byCategory as $category)
                    @php
                        $label = \App\Models\AiRule::CATEGORY_LABELS[$category->category] ?? ucfirst(str_replace('_', ' ', $category->category));
                        $max = max(1, (int) $byCategory->max('rules'));
                        $width = round(((int) $category->rules / $max) * 100, 1);
                    @endphp
                    <div class="ai-analytics-bar">
                        <div class="ai-analytics-bar-head"><span>{{ $label }}</span><strong>{{ $category->rules }}</strong></div>
                        <div class="ai-analytics-track"><span style="width: {{ $width }}%"></span></div>
                    </div>
                @empty
                    <p class="ai-rule-muted">No rules configured yet.</p>
                @endforelse
            </div>
        </div>

        <div class="user-panel">
            <div class="user-panel-head">
                <h3><i class="fa-solid fa-tags"></i> Applied outcomes</h3>
            </div>
            <div class="user-panel-body ai-analytics-bars">
                @forelse($outcomes as $outcome)
                    @php $maxOutcome = max(1, (int) $outcomes->max('total')); @endphp
                    <div class="ai-analytics-bar">
                        <div class="ai-analytics-bar-head"><span>{{ $outcome->outcome_label }}</span><strong>{{ $outcome->total }}</strong></div>
                        <div class="ai-analytics-track is-green"><span style="width: {{ round(((int) $outcome->total / $maxOutcome) * 100, 1) }}%"></span></div>
                    </div>
                @empty
                    <p class="ai-rule-muted">No outcomes applied yet. Run the rule book to collect performance data.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="user-panel">
        <div class="user-panel-head">
            <h3><i class="fa-solid fa-table-list"></i> Rule performance</h3>
            <span class="ai-rule-chip">{{ $rules->count() }} rule{{ $rules->count() === 1 ? '' : 's' }}</span>
        </div>
        <div class="user-panel-body">
            @if($rules->isNotEmpty())
                <div class="user-table-wrap">
                    <table class="table ai-analytics-table">
                        <thead>
                            <tr>
                                <th>Rule</th>
                                <th>Priority</th>
                                <th>Category</th>
                                <th>Evaluations</th>
                                <th>Matched</th>
                                <th>Applied</th>
                                <th>Match rate</th>
                                <th>Apply rate</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rules as $rule)
                                @php
                                    $ruleMatchRate = $rule->evaluations_count > 0 ? round(($rule->matched_count / $rule->evaluations_count) * 100, 1) : 0;
                                    $ruleApplyRate = $rule->matched_count > 0 ? round(($rule->applied_count / $rule->matched_count) * 100, 1) : 0;
                                @endphp
                                <tr>
                                    <td>
                                        <div class="ai-rule-name">{{ $rule->name }}</div>
                                        <div class="ai-rule-meta"><code>{{ $rule->code }}</code> @if(! $rule->enabled) · disabled @endif</div>
                                    </td>
                                    <td><span class="ai-priority-badge">{{ $rule->priority }}</span></td>
                                    <td><span class="ai-rule-category">{{ $rule->categoryLabel() }}</span></td>
                                    <td>{{ number_format($rule->evaluations_count) }}</td>
                                    <td>{{ number_format($rule->matched_count) }}</td>
                                    <td>{{ number_format($rule->applied_count) }}</td>
                                    <td>
                                        <div class="ai-rate-cell">
                                            <span>{{ number_format((float) $ruleMatchRate, 1) }}%</span>
                                            <div class="ai-rate-track"><span style="width: {{ min(100, $ruleMatchRate) }}%"></span></div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="ai-rate-cell is-green">
                                            <span>{{ number_format((float) $ruleApplyRate, 1) }}%</span>
                                            <div class="ai-rate-track"><span style="width: {{ min(100, $ruleApplyRate) }}%"></span></div>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="ai-rule-muted">No rules configured yet.</p>
            @endif
        </div>
    </div>

    <div class="user-panel">
        <div class="user-panel-head">
            <h3><i class="fa-solid fa-clock-rotate-left"></i> Recent runs</h3>
            <a href="{{ route('admin.ai-rules.history') }}" class="ai-rule-link">Full history <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="user-panel-body ai-rule-feed">
            @forelse($recentExecutions as $execution)
                <a href="{{ route('admin.ai-rules.history.show', $execution) }}" class="ai-rule-feed-item">
                    <span class="ai-rule-feed-icon {{ $execution->status === 'failed' ? 'is-failed' : '' }}"><i class="fa-solid {{ $execution->status === 'failed' ? 'fa-triangle-exclamation' : 'fa-play' }}"></i></span>
                    <span class="ai-rule-feed-copy">
                        <strong>Run #{{ $execution->id }} · {{ $execution->scope === 'single_student' ? 'single student' : 'all students' }}</strong>
                        <small>{{ $execution->students_evaluated }} students · {{ $execution->rules_matched }} matched · {{ $execution->created_at?->diffForHumans() }}</small>
                    </span>
                    <span class="ai-rule-feed-time">{{ $execution->duration_ms }} ms</span>
                </a>
            @empty
                <p class="ai-rule-muted">No runs recorded yet.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
.ai-rule-tabs{display:flex;flex-wrap:wrap;gap:6px;padding:5px;border:1px solid var(--dash-line,rgba(153,174,214,.18));border-radius:12px;background:rgba(16,22,37,.55)}
.ai-rule-tab{display:inline-flex;align-items:center;gap:6px;padding:7px 11px;border-radius:8px;color:var(--dash-muted,#98a7c4);font-size:.68rem;font-weight:750;text-decoration:none}
.ai-rule-tab:hover{color:var(--dash-text,#eef4ff);background:rgba(77,143,240,.08)}
.ai-rule-tab.active{color:#fff;background:linear-gradient(135deg,#2449c6,#173aa8);box-shadow:0 6px 16px rgba(23,58,168,.28)}
.ai-rule-chip{display:inline-flex;padding:4px 9px;border:1px solid rgba(98,201,245,.24);border-radius:999px;background:rgba(98,201,245,.08);color:#62c9f5;font-size:.6rem;font-weight:750}
.ai-analytics-split{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.ai-analytics-bars{display:flex;flex-direction:column;gap:9px}
.ai-analytics-bar-head{display:flex;justify-content:space-between;gap:8px;margin-bottom:3px;color:var(--dash-text,#eef4ff);font-size:.64rem}
.ai-analytics-bar-head strong{color:#9dc8ff}
.ai-analytics-track{height:7px;border-radius:999px;background:rgba(148,163,184,.12);overflow:hidden}
.ai-analytics-track span{display:block;height:100%;border-radius:999px;background:linear-gradient(90deg,#4d8ff0,#62c9f5)}
.ai-analytics-track.is-green span{background:linear-gradient(90deg,#34d399,#6ee7b7)}
.ai-analytics-table td,.ai-analytics-table th{vertical-align:middle}
.ai-rule-name{color:var(--dash-text,#eef4ff);font-size:.7rem;font-weight:800}
.ai-rule-meta{color:var(--dash-muted,#98a7c4);font-size:.56rem;line-height:1.5}
.ai-rule-meta code{color:#9dc8ff;font-size:.56rem}
.ai-rule-category{display:inline-block;padding:3px 7px;border-radius:999px;background:rgba(77,143,240,.1);color:#9dc8ff;font-size:.58rem;font-weight:750}
.ai-priority-badge{display:inline-grid;place-items:center;min-width:34px;padding:4px 7px;border:1px solid rgba(98,201,245,.24);border-radius:8px;background:rgba(98,201,245,.08);color:#62c9f5;font-size:.68rem;font-weight:850}
.ai-rate-cell{display:flex;flex-direction:column;gap:3px;min-width:74px;color:var(--dash-text,#eef4ff);font-size:.6rem}
.ai-rate-track{height:5px;border-radius:999px;background:rgba(148,163,184,.12);overflow:hidden}
.ai-rate-track span{display:block;height:100%;border-radius:999px;background:#4d8ff0}
.ai-rate-cell.is-green .ai-rate-track span{background:#34d399}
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
@media (max-width:900px){.ai-analytics-split{grid-template-columns:1fr}}
</style>
@endpush
