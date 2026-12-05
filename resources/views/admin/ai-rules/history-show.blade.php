@extends('layouts.admin')

@section('title', 'Rule Execution #'.$execution->id)

@php
    $activeNav = 'ai_rules';
    $applied = $execution->results->where('applied', true);
    $matched = $execution->results->where('matched', true);
@endphp

@section('content')
<div class="user-page">
    <x-user-page-header
        title="Execution #{{ $execution->id }}"
        subtitle="Decision log produced {{ $execution->created_at?->format('M d, Y H:i') }}. Each row shows the rule, the values it read, and the exact conditions that passed or failed."
        icon="fa-scale-balanced"
        kicker="Decision explanations"
    >
        <x-slot name="actions">
            <a href="{{ route('admin.ai-rules.history') }}" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> Back to history</a>
            <a href="{{ route('admin.ai-rules.test', ['rule_ids' => $matched->pluck('rule_id')->filter()->all()]) }}" class="btn btn-secondary"><i class="fa-solid fa-flask"></i> Re-test matched rules</a>
        </x-slot>
    </x-user-page-header>

    <div class="user-stat-grid">
        <x-user-stat-card label="Status" :value="ucfirst($execution->status)" icon="fa-circle-check" trend="{{ $execution->duration_ms }} ms" />
        <x-user-stat-card label="Students" :value="number_format($execution->students_evaluated)" icon="fa-user-graduate" trend="{{ $execution->scope === 'single_student' ? 'Single student' : 'All active students' }}" />
        <x-user-stat-card label="Rules evaluated" :value="number_format($execution->rules_evaluated)" icon="fa-list-check" trend="Enabled rules" />
        <x-user-stat-card label="Matched / applied" :value="number_format($matched->count()).' / '.number_format($applied->count())" icon="fa-flag-checkered" trend="After conflict handling" />
    </div>

    @if($execution->status === 'failed')
        <div class="ai-rule-error">
            <strong><i class="fa-solid fa-triangle-exclamation"></i> Run failed.</strong>
            {{ $execution->error_message ?: 'No error message was recorded.' }}
        </div>
    @endif

    <div class="ai-rule-tabs" role="navigation" aria-label="Train Your AI sections">
        <a href="{{ route('admin.ai-rules.index') }}" class="ai-rule-tab"><i class="fa-solid fa-table-list"></i> Rule Management</a>
        <a href="{{ route('admin.ai-rules.test') }}" class="ai-rule-tab"><i class="fa-solid fa-flask"></i> Test Rules</a>
        <a href="{{ route('admin.ai-rules.history') }}" class="ai-rule-tab active" aria-current="page"><i class="fa-solid fa-clock-rotate-left"></i> Execution History</a>
        <a href="{{ route('admin.ai-rules.analytics') }}" class="ai-rule-tab"><i class="fa-solid fa-chart-line"></i> Performance Analytics</a>
        <a href="{{ route('admin.ai-rules.configuration-history') }}" class="ai-rule-tab"><i class="fa-solid fa-code-branch"></i> Configuration History</a>
    </div>

    <div class="ai-history-meta">
        <span><i class="fa-solid fa-user"></i> {{ $execution->triggeredBy?->full_name ?? 'System' }}</span>
        <span><i class="fa-solid fa-calendar"></i> {{ $execution->created_at?->format('M d, Y H:i:s') }}</span>
        <span><i class="fa-solid fa-stopwatch"></i> {{ number_format($execution->duration_ms) }} ms</span>
        <span><i class="fa-solid fa-arrows-split-up-and-left"></i> {{ $matched->count() }} matched / {{ $applied->count() }} applied</span>
        @if($execution->student)<span><i class="fa-solid fa-user-graduate"></i> {{ $execution->student->full_name }}</span>@endif
    </div>

    @if($execution->summary['outcomes'] ?? [])
        <div class="ai-test-outcomes">
            @foreach($execution->summary['outcomes'] as $outcome => $count)
                <span class="ai-test-outcome"><i class="fa-solid fa-flag"></i> {{ $outcome }} · {{ $count }}</span>
            @endforeach
        </div>
    @endif

    <div class="user-panel">
        <div class="user-panel-head">
            <h3><i class="fa-solid fa-scale-balanced"></i> Rule decisions</h3>
            <span class="ai-rule-chip">{{ $execution->results->count() }} decision{{ $execution->results->count() === 1 ? '' : 's' }}</span>
        </div>
        <div class="user-panel-body">
            @if($execution->results->isNotEmpty())
                <div class="user-table-wrap">
                    <table class="table ai-history-table">
                        <thead>
                            <tr>
                                <th>Rule</th>
                                <th>Priority</th>
                                <th>Student</th>
                                <th>Matched</th>
                                <th>Applied</th>
                                <th>Outcome</th>
                                <th>Explanation</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($execution->results as $result)
                                <tr>
                                    <td>
                                        <div class="ai-rule-name">{{ $result->rule?->name ?? 'Archived rule #'.$result->rule_id }}</div>
                                        <div class="ai-rule-meta"><code>{{ $result->rule?->code ?? '—' }}</code> · {{ $result->rule?->categoryLabel() ?? 'Unknown category' }}</div>
                                    </td>
                                    <td><span class="ai-priority-badge">{{ $result->rule?->priority ?? '—' }}</span></td>
                                    <td>
                                        <div class="ai-rule-name">{{ $result->student?->full_name ?? '—' }}</div>
                                        <div class="ai-rule-meta">{{ $result->student?->email ?? '' }}</div>
                                    </td>
                                    <td>
                                        <span class="ai-decision {{ $result->matched ? 'is-match' : 'is-no-match' }}">
                                            <i class="fa-solid {{ $result->matched ? 'fa-check' : 'fa-xmark' }}"></i>
                                            {{ $result->matched ? 'Matched' : 'No match' }}
                                        </span>
                                    </td>
                                    <td>
                                        <span class="ai-decision {{ $result->applied ? 'is-applied' : 'is-not-applied' }}">
                                            <i class="fa-solid {{ $result->applied ? 'fa-flag' : 'fa-minus' }}"></i>
                                            {{ $result->applied ? 'Applied' : 'Not applied' }}
                                        </span>
                                    </td>
                                    <td>
                                        @if($result->outcome_label)
                                            <div class="ai-rule-outcome"><i class="fa-solid fa-flag"></i> {{ $result->outcome_label }}</div>
                                        @else
                                            <span class="ai-rule-meta">—</span>
                                        @endif
                                        @if($result->rule?->recommendation)
                                            <div class="ai-rule-meta">{{ $result->rule->recommendation }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="ai-explanation">{{ $result->explanation }}</div>
                                        @if(is_array($result->condition_results))
                                            <details class="ai-condition-details">
                                                <summary>Condition details</summary>
                                                <ul>
                                                    @foreach($result->condition_results as $condition)
                                                        <li class="{{ ($condition['passed'] ?? false) ? 'is-met' : 'is-unmet' }}">
                                                            <i class="fa-solid {{ ($condition['passed'] ?? false) ? 'fa-check' : 'fa-xmark' }}"></i>
                                                            {{ $condition['text'] ?? (($condition['label'] ?? 'Condition').' evaluated') }}
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            </details>
                                        @endif
                                        @if(is_array($result->context) && $result->context !== [])
                                            <details class="ai-condition-details">
                                                <summary>Values read</summary>
                                                <ul>
                                                    @foreach($result->context as $field => $value)
                                                        <li>{{ str_replace('_', ' ', ucfirst($field)) }}: <strong>{{ is_numeric($value) ? number_format((float) $value, 2).'' : (string) $value }}</strong></li>
                                                    @endforeach
                                                </ul>
                                            </details>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="ai-rule-muted">This run produced no per-rule decisions. Check that at least one rule was enabled before the run.</p>
            @endif
        </div>
    </div>

    @if(is_array($execution->summary['rules'] ?? null) && $execution->summary['rules'] !== [])
        <div class="user-panel">
            <div class="user-panel-head">
                <h3><i class="fa-solid fa-chart-simple"></i> Per-rule totals</h3>
            </div>
            <div class="user-panel-body">
                <div class="user-table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Rule</th>
                                <th>Code</th>
                                <th>Matched</th>
                                <th>Applied</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($execution->summary['rules'] as $ruleSummary)
                                <tr>
                                    <td>{{ $ruleSummary['name'] ?? '—' }}</td>
                                    <td><code>{{ $ruleSummary['code'] ?? '—' }}</code></td>
                                    <td>{{ number_format((int) ($ruleSummary['matched'] ?? 0)) }}</td>
                                    <td>{{ number_format((int) ($ruleSummary['applied'] ?? 0)) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection

@push('styles')
<style>
.ai-rule-tabs{display:flex;flex-wrap:wrap;gap:6px;padding:5px;border:1px solid var(--dash-line,rgba(153,174,214,.18));border-radius:12px;background:rgba(16,22,37,.55)}
.ai-rule-tab{display:inline-flex;align-items:center;gap:6px;padding:7px 11px;border-radius:8px;color:var(--dash-muted,#98a7c4);font-size:.68rem;font-weight:750;text-decoration:none}
.ai-rule-tab:hover{color:var(--dash-text,#eef4ff);background:rgba(77,143,240,.08)}
.ai-rule-tab.active{color:#fff;background:linear-gradient(135deg,#2449c6,#173aa8);box-shadow:0 6px 16px rgba(23,58,168,.28)}
.ai-rule-chip{display:inline-flex;padding:4px 9px;border:1px solid rgba(98,201,245,.24);border-radius:999px;background:rgba(98,201,245,.08);color:#62c9f5;font-size:.6rem;font-weight:750}
.ai-rule-error{padding:13px 15px;border:1px solid rgba(248,113,113,.35);border-radius:12px;background:rgba(248,113,113,.08);color:#fecaca;font-size:.72rem;line-height:1.55}
.ai-rule-error strong{display:block;margin-bottom:4px;color:#f87171}
.ai-history-meta{display:flex;flex-wrap:wrap;gap:8px 16px;padding:10px 13px;border:1px solid var(--dash-line,rgba(153,174,214,.18));border-radius:10px;background:rgba(77,143,240,.025);color:var(--dash-muted,#98a7c4);font-size:.62rem}
.ai-history-meta span{display:inline-flex;align-items:center;gap:5px}
.ai-history-meta i{color:#9dc8ff}
.ai-history-table td,.ai-history-table th{vertical-align:top}
.ai-rule-name{color:var(--dash-text,#eef4ff);font-size:.7rem;font-weight:800}
.ai-rule-meta{color:var(--dash-muted,#98a7c4);font-size:.56rem;line-height:1.5}
.ai-rule-meta code{color:#9dc8ff;font-size:.56rem}
.ai-rule-outcome{margin-top:3px;color:#34d399;font-size:.6rem}
.ai-priority-badge{display:inline-grid;place-items:center;min-width:34px;padding:4px 7px;border:1px solid rgba(98,201,245,.24);border-radius:8px;background:rgba(98,201,245,.08);color:#62c9f5;font-size:.68rem;font-weight:850}
.ai-decision{display:inline-flex;align-items:center;gap:4px;padding:3px 7px;border-radius:999px;font-size:.58rem;font-weight:800;white-space:nowrap}
.ai-decision.is-match{color:#34d399;background:rgba(52,211,153,.09)}
.ai-decision.is-no-match{color:#f59e0b;background:rgba(245,158,11,.09)}
.ai-decision.is-applied{color:#62c9f5;background:rgba(98,201,245,.1)}
.ai-decision.is-not-applied{color:var(--dash-muted,#98a7c4);background:rgba(148,163,184,.08)}
.ai-explanation{color:var(--dash-text,#eef4ff);font-size:.62rem;line-height:1.5;margin-bottom:4px}
.ai-condition-details summary{cursor:pointer;color:#9dc8ff;font-size:.58rem;font-weight:750}
.ai-condition-details ul{margin:6px 0 0;padding-left:0;list-style:none;display:flex;flex-direction:column;gap:4px}
.ai-condition-details li{font-size:.58rem;line-height:1.45;color:var(--dash-muted,#98a7c4)}
.ai-condition-details li.is-met{color:#34d399}
.ai-condition-details li.is-unmet{color:#f59e0b}
.ai-test-outcomes{display:flex;flex-wrap:wrap;gap:6px}
.ai-test-outcome{display:inline-flex;align-items:center;gap:5px;padding:5px 9px;border:1px solid rgba(52,211,153,.26);border-radius:999px;background:rgba(52,211,153,.08);color:#34d399;font-size:.62rem;font-weight:750}
.ai-rule-muted{margin:0;color:var(--dash-muted,#98a7c4);font-size:.68rem;line-height:1.55}
</style>
@endpush
