@extends('layouts.admin')

@section('title', 'AI Rule Configuration History')

@php
    $activeNav = 'ai_rules';

    /*
     * A history row stores the rule snapshot before and after the change. The
     * diff below is presentation-only: field order follows the snapshot order,
     * so the same two snapshots always read the same way.
     */
    $fieldLabels = collect(\App\Services\RuleEngineService::FIELDS)
        ->map(fn ($meta) => $meta['label'])
        ->all();

    $formatValue = function ($value) use ($fieldLabels) {
        if ($value === null) {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_array($value)) {
            if (array_is_list($value)) {
                return collect($value)->map(function ($item) use ($fieldLabels) {
                    if (! is_array($item)) {
                        return (string) $item;
                    }

                    $field = $item['field'] ?? null;
                    $label = $fieldLabels[$field] ?? ($field !== null ? ucfirst(str_replace('_', ' ', $field)) : 'Condition');

                    return sprintf(
                        '%s %s %s%s',
                        $label,
                        $item['operator'] ?? '?',
                        $item['value'] ?? '?',
                        isset($item['value2']) && $item['value2'] !== null ? ' – '.$item['value2'] : ''
                    );
                })->implode(', ');
            }

            return json_encode($value);
        }

        return (string) $value;
    };

    $diffFor = function (array $changes) use ($formatValue): array {
        $before = is_array($changes['before'] ?? null) ? $changes['before'] : [];
        $after = is_array($changes['after'] ?? null) ? $changes['after'] : [];
        $keys = array_keys($before + $after);
        $diffs = [];

        foreach ($keys as $key) {
            $old = $before[$key] ?? null;
            $new = $after[$key] ?? null;

            if ($old !== $new) {
                $diffs[] = ['field' => $key, 'old' => $old, 'new' => $new];
            }
        }

        return $diffs;
    };
@endphp

@section('content')
<div class="user-page">
    <x-user-page-header
        title="Configuration History"
        subtitle="Every rule change keeps its before and after snapshot, who made it, and when. Rule edits never overwrite the audit trail."
        icon="fa-code-branch"
        kicker="Administrative audit trail"
    >
        <x-slot name="actions">
            <a href="{{ route('admin.ai-rules.index') }}" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> Back to rules</a>
            <a href="{{ route('admin.ai-rules.history') }}" class="btn btn-secondary"><i class="fa-solid fa-clock-rotate-left"></i> Execution history</a>
        </x-slot>
    </x-user-page-header>

    <div class="user-stat-grid">
        <x-user-stat-card label="Total changes" :value="number_format($stats['total'])" icon="fa-code-branch" trend="Preserved permanently" />
        <x-user-stat-card label="Rules created" :value="number_format($stats['created'])" icon="fa-plus" trend="Initial snapshots" />
        <x-user-stat-card label="Rules updated" :value="number_format($stats['updated'])" icon="fa-pen" trend="Thresholds, priority, conditions" />
        <x-user-stat-card label="Rules archived" :value="number_format($stats['archived'])" icon="fa-box-archive" trend="Soft-deleted, history kept" />
    </div>

    <div class="ai-rule-tabs" role="navigation" aria-label="Train Your AI sections">
        <a href="{{ route('admin.ai-rules.index') }}" class="ai-rule-tab"><i class="fa-solid fa-table-list"></i> Rule Management</a>
        <a href="{{ route('admin.ai-rules.test') }}" class="ai-rule-tab"><i class="fa-solid fa-flask"></i> Test Rules</a>
        <a href="{{ route('admin.ai-rules.history') }}" class="ai-rule-tab"><i class="fa-solid fa-clock-rotate-left"></i> Execution History</a>
        <a href="{{ route('admin.ai-rules.analytics') }}" class="ai-rule-tab"><i class="fa-solid fa-chart-line"></i> Performance Analytics</a>
        <a href="{{ route('admin.ai-rules.configuration-history') }}" class="ai-rule-tab active" aria-current="page"><i class="fa-solid fa-code-branch"></i> Configuration History</a>
    </div>

    <div class="user-panel">
        <div class="user-panel-head">
            <h3><i class="fa-solid fa-code-branch"></i> Recorded changes</h3>
            <span class="ai-rule-chip">{{ number_format($history->total()) }} entr{{ $history->total() === 1 ? 'y' : 'ies' }}</span>
        </div>

        <form class="user-toolbar" method="GET" action="{{ route('admin.ai-rules.configuration-history') }}">
            <input class="form-control" type="search" name="search" value="{{ request('search') }}" placeholder="Search rule name, code, or administrator..." aria-label="Search configuration history">
            <select class="form-control" name="action" aria-label="Filter action">
                <option value="">All actions</option>
                @foreach($actions as $action)
                    <option value="{{ $action }}" @selected(request('action') === $action)>{{ ucfirst($action) }}</option>
                @endforeach
            </select>
            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-filter"></i> Filter</button>
            <a class="btn btn-secondary" href="{{ route('admin.ai-rules.configuration-history') }}"><i class="fa-solid fa-xmark"></i> Clear</a>
        </form>

        <div class="user-panel-body">
            @if($history->count() > 0)
                <div class="user-table-wrap">
                    <table class="table ai-config-table">
                        <thead>
                            <tr>
                                <th>When</th>
                                <th>Rule</th>
                                <th>Action</th>
                                <th>Administrator</th>
                                <th>Changes</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($history as $entry)
                                @php $diffs = $diffFor($entry->changes ?? []); @endphp
                                <tr>
                                    <td>
                                        <div class="ai-rule-name">{{ $entry->created_at?->format('M d, Y') }}</div>
                                        <div class="ai-rule-meta">{{ $entry->created_at?->format('H:i:s') }} · {{ $entry->created_at?->diffForHumans() }}</div>
                                    </td>
                                    <td>
                                        @if($entry->rule)
                                            <div class="ai-rule-name">{{ $entry->rule->name }}</div>
                                            <div class="ai-rule-meta"><code>{{ $entry->rule->code }}</code></div>
                                        @else
                                            <div class="ai-rule-name">Deleted rule #{{ $entry->rule_id ?? '—' }}</div>
                                            <div class="ai-rule-meta">Snapshot preserved after archiving</div>
                                        @endif
                                    </td>
                                    <td><span class="ai-action-badge is-{{ $entry->action }}">{{ ucfirst($entry->action) }}</span></td>
                                    <td>
                                        <div class="ai-rule-name">{{ $entry->user?->full_name ?? 'System' }}</div>
                                        <div class="ai-rule-meta">{{ $entry->user?->email ?? '—' }}</div>
                                    </td>
                                    <td>
                                        @if($diffs === [])
                                            <span class="ai-rule-meta">No field changes recorded</span>
                                        @else
                                            <details class="ai-config-details" open>
                                                <summary>{{ count($diffs) }} field{{ count($diffs) === 1 ? '' : 's' }} changed</summary>
                                                <ul>
                                                    @foreach($diffs as $diff)
                                                        <li>
                                                            <strong>{{ $fieldLabels[$diff['field']] ?? ucfirst(str_replace('_', ' ', $diff['field'])) }}</strong>
                                                            <span class="ai-config-before">{{ $formatValue($diff['old']) }}</span>
                                                            <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                                                            <span class="ai-config-after">{{ $formatValue($diff['new']) }}</span>
                                                        </li>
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
                <div class="pagination">{{ $history->links() }}</div>
            @else
                <x-user-empty-state
                    icon="fa-code-branch"
                    title="No configuration changes match this filter"
                    description="Create or edit a rule to start the administrative audit trail, or clear the filters."
                >
                    <x-slot name="action">
                        <a href="{{ route('admin.ai-rules.index') }}" class="btn btn-primary"><i class="fa-solid fa-arrow-left"></i> Back to rules</a>
                    </x-slot>
                </x-user-empty-state>
            @endif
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
.ai-config-table td,.ai-config-table th{vertical-align:top}
.ai-rule-name{color:var(--dash-text,#eef4ff);font-size:.7rem;font-weight:800}
.ai-rule-meta{color:var(--dash-muted,#98a7c4);font-size:.56rem;line-height:1.5}
.ai-rule-meta code{color:#9dc8ff;font-size:.56rem}
.ai-action-badge{display:inline-block;padding:3px 8px;border-radius:999px;font-size:.58rem;font-weight:800;text-transform:uppercase;letter-spacing:.03em}
.ai-action-badge.is-created{color:#34d399;background:rgba(52,211,153,.09)}
.ai-action-badge.is-updated{color:#62c9f5;background:rgba(98,201,245,.1)}
.ai-action-badge.is-enabled{color:#34d399;background:rgba(52,211,153,.09)}
.ai-action-badge.is-disabled{color:#f59e0b;background:rgba(245,158,11,.09)}
.ai-action-badge.is-deleted{color:#f87171;background:rgba(248,113,113,.1)}
.ai-config-details summary{cursor:pointer;color:#9dc8ff;font-size:.58rem;font-weight:750}
.ai-config-details ul{margin:6px 0 0;padding-left:0;list-style:none;display:flex;flex-direction:column;gap:4px}
.ai-config-details li{display:flex;flex-wrap:wrap;align-items:center;gap:5px;color:var(--dash-muted,#98a7c4);font-size:.58rem;line-height:1.45}
.ai-config-details li strong{color:var(--dash-text,#eef4ff);font-weight:750}
.ai-config-before{padding:1px 5px;border-radius:5px;background:rgba(248,113,113,.1);color:#fca5a5;text-decoration:line-through}
.ai-config-after{padding:1px 5px;border-radius:5px;background:rgba(52,211,153,.1);color:#6ee7b7}
.ai-config-details li i{color:var(--dash-muted,#98a7c4);font-size:.5rem}
</style>
@endpush
