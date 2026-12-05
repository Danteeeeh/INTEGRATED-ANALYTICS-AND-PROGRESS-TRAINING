@extends('layouts.admin')

@section('title', 'AI Rule History')

@php
    $activeNav = 'ai_rules';
@endphp

@section('content')
<div class="user-page">
    <x-user-page-header
        title="Rule Execution History"
        subtitle="Every run keeps its header and per-rule decision, so an outcome can always be traced back to the exact conditions and thresholds that produced it."
        icon="fa-clock-rotate-left"
        kicker="Audit trail"
    >
        <x-slot name="actions">
            <a href="{{ route('admin.ai-rules.index') }}" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> Back to rules</a>
            <form action="{{ route('admin.ai-rules.run') }}" method="POST" onsubmit="return confirm('Run every active rule against all active students now?')">
                @csrf
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-play"></i> Run all students</button>
            </form>
        </x-slot>
    </x-user-page-header>

    <div class="ai-rule-tabs" role="navigation" aria-label="Train Your AI sections">
        <a href="{{ route('admin.ai-rules.index') }}" class="ai-rule-tab"><i class="fa-solid fa-table-list"></i> Rule Management</a>
        <a href="{{ route('admin.ai-rules.test') }}" class="ai-rule-tab"><i class="fa-solid fa-flask"></i> Test Rules</a>
        <a href="{{ route('admin.ai-rules.history') }}" class="ai-rule-tab active" aria-current="page"><i class="fa-solid fa-clock-rotate-left"></i> Execution History</a>
        <a href="{{ route('admin.ai-rules.analytics') }}" class="ai-rule-tab"><i class="fa-solid fa-chart-line"></i> Performance Analytics</a>
        <a href="{{ route('admin.ai-rules.configuration-history') }}" class="ai-rule-tab"><i class="fa-solid fa-code-branch"></i> Configuration History</a>
    </div>

    <div class="user-panel">
        <div class="user-panel-head">
            <h3><i class="fa-solid fa-list"></i> Runs</h3>
            <span class="ai-rule-chip">{{ number_format($executions->total()) }} run{{ $executions->total() === 1 ? '' : 's' }}</span>
        </div>

        <form class="user-toolbar" method="GET" action="{{ route('admin.ai-rules.history') }}">
            <input class="form-control" type="search" name="search" value="{{ request('search') }}" placeholder="Search student or administrator..." aria-label="Search runs">
            <select class="form-control" name="scope" aria-label="Filter scope">
                <option value="">All scopes</option>
                <option value="all_students" @selected(request('scope') === 'all_students')>All students</option>
                <option value="single_student" @selected(request('scope') === 'single_student')>Single student</option>
            </select>
            <select class="form-control" name="status" aria-label="Filter status">
                <option value="">All statuses</option>
                <option value="completed" @selected(request('status') === 'completed')>Completed</option>
                <option value="running" @selected(request('status') === 'running')>Running</option>
                <option value="failed" @selected(request('status') === 'failed')>Failed</option>
            </select>
            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-filter"></i> Filter</button>
            <a class="btn btn-secondary" href="{{ route('admin.ai-rules.history') }}"><i class="fa-solid fa-xmark"></i> Clear</a>
        </form>

        <div class="user-panel-body">
            @if($executions->count() > 0)
                <div class="user-table-wrap">
                    <table class="table ai-history-table">
                        <thead>
                            <tr>
                                <th>Run</th>
                                <th>Scope</th>
                                <th>Triggered by</th>
                                <th>Status</th>
                                <th>Students</th>
                                <th>Rules</th>
                                <th>Matched</th>
                                <th>Applied</th>
                                <th>Duration</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($executions as $execution)
                                <tr>
                                    <td>
                                        <div class="ai-rule-name">#{{ $execution->id }}</div>
                                        <div class="ai-rule-meta">{{ $execution->created_at?->format('M d, Y H:i') }}</div>
                                    </td>
                                    <td><span class="ai-rule-category">{{ $execution->scope === 'single_student' ? 'Single student' : 'All students' }}</span></td>
                                    <td>
                                        <div class="ai-rule-name">{{ $execution->triggeredBy?->full_name ?? 'System' }}</div>
                                        <div class="ai-rule-meta">{{ $execution->triggeredBy?->email ?? '—' }}</div>
                                    </td>
                                    <td>
                                        <span class="ai-execution-status is-{{ $execution->status }}">{{ ucfirst($execution->status) }}</span>
                                    </td>
                                    <td>{{ number_format($execution->students_evaluated) }}</td>
                                    <td>{{ number_format($execution->rules_evaluated) }}</td>
                                    <td>{{ number_format($execution->matched_results_count) }}</td>
                                    <td>{{ number_format($execution->applied_results_count) }}</td>
                                    <td>{{ number_format($execution->duration_ms) }} ms</td>
                                    <td>
                                        <a href="{{ route('admin.ai-rules.history.show', $execution) }}" class="btn btn-icon" title="View decisions"><i class="fa-solid fa-eye"></i></a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="pagination">{{ $executions->links() }}</div>
            @else
                <x-user-empty-state
                    icon="fa-clock-rotate-left"
                    title="No rule runs yet"
                    description="Run the rule book to create the first decision log. Every run is preserved here."
                >
                    <x-slot name="action">
                        <form action="{{ route('admin.ai-rules.run') }}" method="POST">
                            @csrf
                            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-play"></i> Run all students</button>
                        </form>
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
.ai-history-table td,.ai-history-table th{vertical-align:middle}
.ai-rule-name{color:var(--dash-text,#eef4ff);font-size:.7rem;font-weight:800}
.ai-rule-meta{color:var(--dash-muted,#98a7c4);font-size:.56rem;line-height:1.5}
.ai-rule-category{display:inline-block;padding:3px 7px;border-radius:999px;background:rgba(77,143,240,.1);color:#9dc8ff;font-size:.58rem;font-weight:750}
.ai-execution-status{display:inline-block;padding:3px 8px;border-radius:999px;font-size:.58rem;font-weight:800}
.ai-execution-status.is-completed{color:#34d399;background:rgba(52,211,153,.09)}
.ai-execution-status.is-running{color:#62c9f5;background:rgba(98,201,245,.1)}
.ai-execution-status.is-failed{color:#f87171;background:rgba(248,113,113,.1)}
</style>
@endpush
