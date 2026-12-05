@extends('layouts.admin')

@section('title', 'Test AI Rules')

@php
    $activeNav = 'ai_rules';
@endphp

@section('content')
<div class="user-page">
    <x-user-page-header
        title="Test Rules"
        subtitle="Paste sample signal values and see exactly which rules match, which outcome wins after priority and conflict handling, and why. Test runs are never saved."
        icon="fa-flask"
        kicker="Decision simulator"
    >
        <x-slot name="actions">
            <a href="{{ route('admin.ai-rules.index') }}" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> Back to rules</a>
            <a href="{{ route('admin.ai-rules.analytics') }}" class="btn btn-secondary"><i class="fa-solid fa-chart-line"></i> Analytics</a>
        </x-slot>
    </x-user-page-header>

    <div class="ai-rule-notice">
        <i class="fa-solid fa-flask" aria-hidden="true"></i>
        <div>
            <strong>Sandbox only.</strong>
            These values are not written to any student record. The same values always produce the same matches because rules are evaluated in priority order with fixed thresholds.
        </div>
    </div>

    <div class="ai-rule-tabs" role="navigation" aria-label="Train Your AI sections">
        <a href="{{ route('admin.ai-rules.index') }}" class="ai-rule-tab"><i class="fa-solid fa-table-list"></i> Rule Management</a>
        <a href="{{ route('admin.ai-rules.test') }}" class="ai-rule-tab active" aria-current="page"><i class="fa-solid fa-flask"></i> Test Rules</a>
        <a href="{{ route('admin.ai-rules.history') }}" class="ai-rule-tab"><i class="fa-solid fa-clock-rotate-left"></i> Execution History</a>
        <a href="{{ route('admin.ai-rules.analytics') }}" class="ai-rule-tab"><i class="fa-solid fa-chart-line"></i> Performance Analytics</a>
        <a href="{{ route('admin.ai-rules.configuration-history') }}" class="ai-rule-tab"><i class="fa-solid fa-code-branch"></i> Configuration History</a>
    </div>

    <div class="user-panel">
        <div class="user-panel-head">
            <h3><i class="fa-solid fa-sliders"></i> Sample signal values</h3>
            <span class="ai-rule-chip">No records are changed</span>
        </div>
        <div class="user-panel-body">
            <form method="POST" action="{{ route('admin.ai-rules.test.run') }}">
                @csrf
                <div class="ai-test-grid">
                    @foreach(collect($fields)->groupBy('group') as $group => $groupFields)
                        <fieldset class="ai-test-group">
                            <legend>{{ $group }}</legend>
                            @foreach($groupFields as $field => $meta)
                                <label class="ai-test-field" for="test-{{ $field }}">
                                    <span>{{ $meta['label'] }} <small>{{ $meta['unit'] ?: 'count' }}</small></span>
                                    <input id="test-{{ $field }}" type="number" name="values[{{ $field }}]" value="{{ old('values.'.$field, $defaults[$field] ?? $meta['min']) }}" min="{{ $meta['min'] }}" max="{{ $meta['max'] }}" step="{{ $meta['step'] }}">
                                    <small>{{ $meta['source'] }}</small>
                                </label>
                            @endforeach
                        </fieldset>
                    @endforeach
                </div>

                <div class="ai-test-rules">
                    <div class="ai-test-rules-head">
                        <h4><i class="fa-solid fa-filter"></i> Rules to evaluate</h4>
                        <span>Leave all unchecked to evaluate every rule (including disabled ones).</span>
                    </div>
                    <div class="ai-test-rule-list">
                        @foreach($rules as $rule)
                            <label class="ai-test-rule">
                                <input type="checkbox" name="rule_ids[]" value="{{ $rule->id }}" @checked(in_array($rule->id, $selectedRuleIds, true))>
                                <span>
                                    <strong>{{ $rule->name }}</strong>
                                    <small>Priority {{ $rule->priority }} · {{ $rule->categoryLabel() }} · {{ $rule->enabled ? 'Enabled' : 'Disabled' }}</small>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="ai-builder-actions">
                    <a href="{{ route('admin.ai-rules.test') }}" class="btn btn-secondary">Reset</a>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-play"></i> Evaluate rules</button>
                </div>
            </form>
        </div>
    </div>

    @if($results)
        <div class="user-stat-grid ai-test-stats">
            <x-user-stat-card label="Rules evaluated" :value="number_format($results['summary']['rules_evaluated'])" icon="fa-list-check" trend="In priority order" />
            <x-user-stat-card label="Matched" :value="number_format($results['summary']['rules_matched'])" icon="fa-circle-check" trend="Conditions satisfied" />
            <x-user-stat-card label="Applied" :value="number_format($results['summary']['rules_applied'])" icon="fa-flag-checkered" trend="After conflicts" />
            <x-user-stat-card label="Outcomes" :value="count($results['summary']['outcomes'])" icon="fa-tags" trend="Distinct decisions" />
        </div>

        @if($results['summary']['outcomes'] !== [])
            <div class="ai-test-outcomes">
                @foreach($results['summary']['outcomes'] as $outcome)
                    <span class="ai-test-outcome"><i class="fa-solid fa-flag"></i> {{ $outcome }}</span>
                @endforeach
            </div>
        @endif

        <div class="user-panel">
            <div class="user-panel-head">
                <h3><i class="fa-solid fa-scale-balanced"></i> Decision explanation</h3>
                <span class="ai-rule-chip">{{ $testedCount }} rule{{ $testedCount === 1 ? '' : 's' }} tested</span>
            </div>
            <div class="user-panel-body">
                @if($results['rules'] === [])
                    <p class="ai-rule-muted">No rules are selected or configured yet. Create a rule first.</p>
                @else
                    <div class="user-table-wrap">
                        <table class="table ai-test-table">
                            <thead>
                                <tr>
                                    <th>Rule</th>
                                    <th>Priority</th>
                                    <th>Conditions</th>
                                    <th>Matched</th>
                                    <th>Applied</th>
                                    <th>Explanation</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($results['rules'] as $result)
                                    <tr>
                                        <td>
                                            <div class="ai-rule-name">{{ $result['name'] }}</div>
                                            <div class="ai-rule-meta"><code>{{ $result['code'] }}</code> · {{ $result['category_label'] }}</div>
                                        </td>
                                        <td><span class="ai-priority-badge">{{ $result['priority'] }}</span></td>
                                        <td>
                                            <span class="ai-rule-logic">{{ $result['logic_operator'] }}</span>
                                            {{ $result['passed_conditions'] }}/{{ $result['condition_count'] }} passed
                                        </td>
                                        <td>
                                            <span class="ai-decision {{ $result['matched'] ? 'is-match' : 'is-no-match' }}">
                                                <i class="fa-solid {{ $result['matched'] ? 'fa-check' : 'fa-xmark' }}"></i>
                                                {{ $result['matched'] ? 'Matched' : 'No match' }}
                                            </span>
                                        </td>
                                        <td>
                                            <span class="ai-decision {{ $result['applied'] ? 'is-applied' : 'is-not-applied' }}">
                                                <i class="fa-solid {{ $result['applied'] ? 'fa-flag' : 'fa-minus' }}"></i>
                                                {{ $result['applied'] ? 'Applied' : 'Not applied' }}
                                            </span>
                                        </td>
                                        <td>
                                            <div class="ai-explanation">{{ $result['explanation'] }}</div>
                                            <details class="ai-condition-details">
                                                <summary>Condition details</summary>
                                                <ul>
                                                    @foreach($result['condition_results'] as $condition)
                                                        <li class="{{ $condition['passed'] ? 'is-met' : 'is-unmet' }}">
                                                            <i class="fa-solid {{ $condition['passed'] ? 'fa-check' : 'fa-xmark' }}"></i>
                                                            {{ $condition['text'] }}
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            </details>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    @endif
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
.ai-rule-chip{display:inline-flex;padding:4px 9px;border:1px solid rgba(98,201,245,.24);border-radius:999px;background:rgba(98,201,245,.08);color:#62c9f5;font-size:.6rem;font-weight:750}
.ai-test-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.ai-test-group{margin:0;padding:11px;border:1px solid var(--dash-line,rgba(153,174,214,.18));border-radius:10px;background:rgba(77,143,240,.025)}
.ai-test-group legend{padding:0 5px;color:#9dc8ff;font-size:.62rem;font-weight:850;text-transform:uppercase;letter-spacing:.04em}
.ai-test-field{display:grid;grid-template-columns:minmax(0,1fr) 96px;gap:3px 8px;align-items:center;margin-bottom:8px}
.ai-test-field span{color:var(--dash-text,#eef4ff);font-size:.68rem;font-weight:650}
.ai-test-field span small{color:var(--dash-muted,#98a7c4);font-weight:500}
.ai-test-field input{width:100%;padding:6px 8px;border:1px solid var(--dash-line,rgba(153,174,214,.22));border-radius:7px;background:rgba(9,13,24,.35);color:var(--dash-text,#eef4ff);font-size:.7rem}
.ai-test-field > small{grid-column:1/-1;color:var(--dash-muted,#98a7c4);font-size:.54rem;line-height:1.35}
.ai-test-rules{margin-top:14px;padding-top:13px;border-top:1px solid var(--dash-line,rgba(153,174,214,.18))}
.ai-test-rules-head{display:flex;align-items:baseline;justify-content:space-between;gap:8px;margin-bottom:8px}
.ai-test-rules-head h4{margin:0;color:var(--dash-text,#eef4ff);font-size:.7rem;font-weight:850}
.ai-test-rules-head span{color:var(--dash-muted,#98a7c4);font-size:.58rem}
.ai-test-rule-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px;max-height:240px;overflow:auto;padding-right:4px}
.ai-test-rule{display:flex;align-items:flex-start;gap:7px;padding:7px 8px;border:1px solid var(--dash-line,rgba(153,174,214,.18));border-radius:8px;cursor:pointer}
.ai-test-rule input{margin-top:2px;accent-color:#4d8ff0}
.ai-test-rule span{display:flex;flex-direction:column;gap:1px;min-width:0}
.ai-test-rule strong{color:var(--dash-text,#eef4ff);font-size:.64rem;font-weight:750}
.ai-test-rule small{color:var(--dash-muted,#98a7c4);font-size:.54rem}
.ai-builder-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:14px;padding-top:13px;border-top:1px solid var(--dash-line,rgba(153,174,214,.18))}
.ai-test-outcomes{display:flex;flex-wrap:wrap;gap:6px}
.ai-test-outcome{display:inline-flex;align-items:center;gap:5px;padding:5px 9px;border:1px solid rgba(52,211,153,.26);border-radius:999px;background:rgba(52,211,153,.08);color:#34d399;font-size:.62rem;font-weight:750}
.ai-test-table td,.ai-test-table th{vertical-align:top}
.ai-rule-name{color:var(--dash-text,#eef4ff);font-size:.72rem;font-weight:800}
.ai-rule-meta{color:var(--dash-muted,#98a7c4);font-size:.56rem;line-height:1.5}
.ai-rule-meta code{color:#9dc8ff;font-size:.56rem}
.ai-priority-badge{display:inline-grid;place-items:center;min-width:34px;padding:4px 7px;border:1px solid rgba(98,201,245,.24);border-radius:8px;background:rgba(98,201,245,.08);color:#62c9f5;font-size:.68rem;font-weight:850}
.ai-rule-logic{display:inline-block;margin-right:4px;color:var(--dash-text,#eef4ff);font-size:.62rem;font-weight:850}
.ai-decision{display:inline-flex;align-items:center;gap:4px;padding:3px 7px;border-radius:999px;font-size:.58rem;font-weight:800;white-space:nowrap}
.ai-decision.is-match{color:#34d399;background:rgba(52,211,153,.09)}
.ai-decision.is-no-match{color:#f59e0b;background:rgba(245,158,11,.09)}
.ai-decision.is-applied{color:#62c9f5;background:rgba(98,201,245,.1)}
.ai-decision.is-not-applied{color:var(--dash-muted,#98a7c4);background:rgba(148,163,184,.08)}
.ai-explanation{color:var(--dash-text,#eef4ff);font-size:.62rem;line-height:1.5;margin-bottom:4px}
.ai-condition-details summary{cursor:pointer;color:#9dc8ff;font-size:.58rem;font-weight:750}
.ai-condition-details ul{margin:6px 0 0;padding-left:0;list-style:none;display:flex;flex-direction:column;gap:4px}
.ai-condition-details li{font-size:.58rem;line-height:1.45}
.ai-condition-details li.is-met{color:#34d399}
.ai-condition-details li.is-unmet{color:#f59e0b}
.ai-rule-muted{margin:0;color:var(--dash-muted,#98a7c4);font-size:.68rem;line-height:1.55}
@media (max-width:900px){.ai-test-grid,.ai-test-rule-list{grid-template-columns:1fr}}
</style>
@endpush
