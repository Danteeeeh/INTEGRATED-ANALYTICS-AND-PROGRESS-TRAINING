@extends('layouts.admin')

@section('title', 'AI Usage Monitoring')

@php
    $activeNav = 'ai_monitoring';
@endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-microchip"></i> AI Monitoring</h2>
        <div class="page-actions">
            <span class="badge" style="background:rgba(98,201,245,.12);color:#62c9f5;border:1px solid rgba(98,201,245,.28);padding:6px 11px;border-radius:999px;font-size:.68rem;font-weight:800;">
                <i class="fa-solid fa-shield-halved"></i> Rule-based · no ML training
            </span>
        </div>
    </div>
@endsection

@section('content')
<div class="user-page">
    <x-user-page-header
        title="AI Usage Monitoring"
        subtitle="Every AI feature execution and every real external API call is logged. Rule-based features are deterministic; no model is trained in this system."
        icon="fa-microchip"
        kicker="System oversight"
    />

    @if(! $apiConfigured)
        <div class="ai-monitor-notice" role="status">
            <i class="fa-solid fa-plug-circle-xmark" aria-hidden="true"></i>
            <div>
                <strong>No AI API integration detected.</strong>
                This LMS runs deterministic, rule-based AI features and makes no external model calls, so there are no API requests to report. Only actual feature executions are logged below — no usage rows are created from configuration alone. Set <code>AI_API_PROVIDER</code> and <code>AI_API_KEY</code> only when a real provider is wired up; requests are then recorded with their status, token counts and estimated cost.
            </div>
        </div>
    @else
        <div class="ai-monitor-notice" role="status">
            <i class="fa-solid fa-plug-circle-check" aria-hidden="true"></i>
            <div>
                <strong>External AI integration is configured.</strong>
                API rows appear only when a feature actually performs a provider request. Token counts come from the provider response; costs are estimates from the configured rate card.
            </div>
        </div>
    @endif

    <div class="user-stat-grid">
        <x-user-stat-card label="AI-assisted requests" :value="$summary['total_events']" icon="fa-wave-square" trend="All recorded activity" />
        <x-user-stat-card label="AI API requests" :value="$summary['api_requests']" icon="fa-cloud" trend="External provider calls" />
        <x-user-stat-card label="Feature executions" :value="$summary['feature_executions']" icon="fa-gears" trend="Local deterministic runs" />
        <x-user-stat-card label="Failed requests" :value="$summary['failed']" icon="fa-triangle-exclamation" trend="API or feature errors" />
        <x-user-stat-card label="Tokens consumed" :value="number_format($summary['total_tokens'])" icon="fa-coins" trend="Reported by provider" />
        <x-user-stat-card label="Estimated API cost" :value="$summary['estimated_cost'] > 0 ? '$'.number_format($summary['estimated_cost'], 4) : '—'" icon="fa-dollar-sign" trend="From configured rates" />
    </div>

    <div class="ai-monitor-notice">
        <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
        <div>
            <strong>No model is trained here.</strong>
            Readiness is scored from a fixed rule book, and notes are matched with deterministic keyword rules. The audit trail below records what each feature did so the institution can review AI usage; it never edits grades or official records.
        </div>
    </div>

    <div class="user-stat-grid">
        <x-user-stat-card label="Active users" :value="$summary['active_users']" icon="fa-users" trend="With AI activity" />
        <x-user-stat-card label="Calibrated profiles" :value="$summary['calibrated_profiles']" icon="fa-gauge-high" trend="Rule snapshots" />
        <x-user-stat-card label="Custom study notes" :value="$summary['custom_notes']" icon="fa-book-bookmark" trend="Keyword-matched" />
        <x-user-stat-card label="Rule agreement" :value="number_format((float) $summary['avg_rule_agreement'], 1).'%'" icon="fa-bullseye" trend="Vs. check-ins" />
    </div>

    <div class="user-panel">
        <div class="user-panel-head">
            <h3><i class="fa-solid fa-filter"></i> Filters</h3>
        </div>
        <div class="user-panel-body">
            <form class="user-toolbar" method="GET" action="{{ route('admin.ai-monitoring.index') }}">
                <input class="form-control" name="search" value="{{ request('search') }}" placeholder="Search prompt, response, action, error or user..." aria-label="Search AI events">

                <select class="form-control" name="feature" aria-label="Filter feature">
                    <option value="">All features</option>
                    @foreach($featureLabels as $featureKey => $featureLabel)
                        <option value="{{ $featureKey }}" @selected(request('feature') === $featureKey)>{{ $featureLabel }}</option>
                    @endforeach
                    @foreach($byFeature as $featureKey => $count)
                        @continue(isset($featureLabels[$featureKey]))
                        <option value="{{ $featureKey }}" @selected(request('feature') === $featureKey)>{{ $featureKey }} ({{ $count }})</option>
                    @endforeach
                </select>

                <select class="form-control" name="source" aria-label="Filter source">
                    <option value="">All sources</option>
                    @foreach($sourceLabels as $sourceKey => $sourceLabel)
                        <option value="{{ $sourceKey }}" @selected(request('source') === $sourceKey)>{{ $sourceLabel }}</option>
                    @endforeach
                </select>

                <select class="form-control" name="status" aria-label="Filter status">
                    <option value="">All statuses</option>
                    @foreach($statusLabels as $statusKey => $statusLabel)
                        <option value="{{ $statusKey }}" @selected(request('status') === $statusKey)>{{ $statusLabel }}</option>
                    @endforeach
                </select>

                <select class="form-control" name="user_id" aria-label="Filter user">
                    <option value="">All users</option>
                    @foreach($users as $user)
                        <option value="{{ $user->id }}" @selected((string) request('user_id') === (string) $user->id)>
                            {{ trim(($user->first_name ?? '').' '.($user->last_name ?? '')) ?: $user->email }}
                        </option>
                    @endforeach
                </select>

                <input class="form-control" type="date" name="from" value="{{ request('from') }}" aria-label="From date">
                <input class="form-control" type="date" name="to" value="{{ request('to') }}" aria-label="To date">

                <button class="btn btn-primary" type="submit"><i class="fa-solid fa-filter"></i> Filter</button>
                <a class="btn btn-secondary" href="{{ route('admin.ai-monitoring.index') }}"><i class="fa-solid fa-xmark"></i> Clear</a>
            </form>
        </div>
    </div>

    <div class="user-panel">
        <div class="user-panel-head">
            <h3><i class="fa-solid fa-diagram-project"></i> Usage per module</h3>
        </div>
        <div class="user-panel-body">
            @if($byFeature !== [])
                <div class="ai-feature-strip" aria-label="Events per feature">
                    @foreach($byFeature as $featureKey => $count)
                        <a href="{{ route('admin.ai-monitoring.index', array_filter(array_merge(request()->query(), ['feature' => $featureKey]))) }}" class="ai-feature-chip">
                            <span>{{ \App\Models\AiUsageLog::featureLabel($featureKey) }}</span>
                            <strong>{{ $count }}</strong>
                        </a>
                    @endforeach
                </div>
            @else
                <x-user-empty-state icon="fa-diagram-project" title="No usage in this range" description="No AI feature execution matched the selected filters." />
            @endif

            <div class="ai-split">
                <div>
                    <h4 class="ai-split-title">Request status</h4>
                    @forelse($statusCounts as $statusName => $count)
                        <div class="ai-bar-row">
                            <span>{{ \App\Models\AiUsageLog::STATUSES[$statusName] ?? ucfirst((string) $statusName) }}</span>
                            <div class="ai-bar"><span style="width:{{ $summary['total_events'] > 0 ? max(2, round($count / $summary['total_events'] * 100)) : 0 }}%"></span></div>
                            <strong>{{ $count }}</strong>
                        </div>
                    @empty
                        <p class="ai-log-muted">No requests recorded.</p>
                    @endforelse
                </div>

                <div>
                    <h4 class="ai-split-title">Source</h4>
                    @forelse($sourceCounts as $sourceName => $count)
                        <div class="ai-bar-row">
                            <span>{{ \App\Models\AiUsageLog::SOURCES[$sourceName] ?? ucfirst((string) $sourceName) }}</span>
                            <div class="ai-bar"><span style="width:{{ $summary['total_events'] > 0 ? max(2, round($count / $summary['total_events'] * 100)) : 0 }}%"></span></div>
                            <strong>{{ $count }}</strong>
                        </div>
                    @empty
                        <p class="ai-log-muted">No requests recorded.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <div class="user-panel">
        <div class="user-panel-head">
            <h3><i class="fa-solid fa-calendar-days"></i> Usage per date</h3>
        </div>
        <div class="user-panel-body">
            @if($usageByDate->isNotEmpty())
                <div class="user-table-wrap">
                    <table class="user-table">
                        <thead>
                            <tr><th>Date</th><th>Total</th><th>API requests</th><th>Failed</th></tr>
                        </thead>
                        <tbody>
                            @foreach($usageByDate as $day)
                                <tr>
                                    <td>{{ \Illuminate\Support\Carbon::parse($day->day)->format('M j, Y') }}</td>
                                    <td>{{ $day->total }}</td>
                                    <td>{{ $day->api_total }}</td>
                                    <td>{{ $day->failed_total }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="ai-log-muted" style="padding:8px 0;">No activity in this date range.</p>
            @endif
        </div>
    </div>

    <div class="user-panel">
        <div class="user-panel-head">
            <h3><i class="fa-solid fa-user-group"></i> Usage per user <span class="user-status">Top 10</span></h3>
        </div>
        <div class="user-panel-body">
            @if($usageByUser->isNotEmpty())
                <div class="user-table-wrap">
                    <table class="user-table">
                        <thead>
                            <tr><th>User</th><th>Requests</th><th>Tokens</th></tr>
                        </thead>
                        <tbody>
                            @foreach($usageByUser as $row)
                                @php($u = $userNames[$row->user_id] ?? null)
                                <tr>
                                    <td>
                                        <div class="user-cell-primary">{{ $u?->name ?? $u?->email ?? 'Deleted user' }}</div>
                                        <div class="user-email">{{ $u?->email }}</div>
                                    </td>
                                    <td>{{ $row->total }}</td>
                                    <td>{{ number_format((int) $row->tokens) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="ai-log-muted" style="padding:8px 0;">No per-user activity in this range.</p>
            @endif
        </div>
    </div>

    <div class="user-panel">
        <div class="user-panel-head">
            <h3><i class="fa-solid fa-clock-rotate-left"></i> AI usage history</h3>
            <div style="display:flex;gap:6px;flex-wrap:wrap;">
                <a href="{{ route('admin.ai-monitoring.index') }}" class="ai-feature-chip">All</a>
                <a href="{{ route('admin.ai-monitoring.index', ['source' => \App\Models\AiUsageLog::SOURCE_EXTERNAL_API]) }}" class="ai-feature-chip">AI API usage logs</a>
                <a href="{{ route('admin.ai-monitoring.index', ['status' => \App\Models\AiUsageLog::STATUS_FAILED]) }}" class="ai-feature-chip">Failed requests</a>
            </div>
        </div>

        @if($logs->count() > 0)
            <div class="user-table-wrap">
                <table class="table ai-log-table">
                    <thead>
                        <tr>
                            <th>When</th>
                            <th>User</th>
                            <th>Module</th>
                            <th>Source / status</th>
                            <th>Action</th>
                            <th>Prompt / input</th>
                            <th>Response / result</th>
                            <th>Tokens</th>
                            <th>Cost</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($logs as $log)
                            <tr>
                                <td style="white-space:nowrap;">
                                    <div>{{ $log->created_at?->format('M j, Y') }}</div>
                                    <small class="ai-log-muted">{{ $log->created_at?->format('g:i A') }}</small>
                                </td>
                                <td>
                                    <div>{{ $log->user?->name ?? $log->user?->email ?? 'System' }}</div>
                                    <small class="ai-log-muted">{{ $log->role_slug ? ucfirst(str_replace('_', ' ', $log->role_slug)) : '—' }}</small>
                                </td>
                                <td>
                                    <span class="ai-log-feature">{{ \App\Models\AiUsageLog::featureLabel($log->feature) }}</span>
                                </td>
                                <td>
                                    <div class="ai-log-muted">{{ $log->sourceLabel() }}</div>
                                    <span class="ai-status ai-status-{{ $log->status }}">{{ $log->statusLabel() }}</span>
                                </td>
                                <td><code>{{ $log->action }}</code></td>
                                <td class="ai-log-copy">{{ $log->prompt_summary ?: '—' }}</td>
                                <td class="ai-log-copy">
                                    {{ $log->response_summary ?: ($log->error_message ?: '—') }}
                                </td>
                                <td>
                                    @if($log->total_tokens !== null)
                                        {{ number_format((int) $log->total_tokens) }}
                                    @else
                                        <span class="ai-log-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    @if($log->estimated_cost !== null)
                                        ${{ number_format((float) $log->estimated_cost, 6) }}
                                    @else
                                        <span class="ai-log-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    @if($log->metadata || $log->provider || $log->http_status || $log->duration_ms)
                                        <details class="ai-log-details">
                                            <summary>View</summary>
                                            <pre>{{ json_encode(array_filter([
                                                'provider' => $log->provider,
                                                'model' => $log->model,
                                                'http_status' => $log->http_status,
                                                'duration_ms' => $log->duration_ms,
                                                'error' => $log->error_message,
                                                'metadata' => $log->metadata,
                                            ]), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                                        </details>
                                    @else
                                        <span class="ai-log-muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($logs->hasPages())
                <div class="pagination">{{ $logs->appends(request()->query())->links() }}</div>
            @endif
        @else
            <x-user-empty-state icon="fa-microchip" title="No AI events found" description="AI activity will appear here as students and faculty use the rule-based features." />
        @endif
    </div>
</div>

<style>
    .ai-monitor-notice { display:flex; align-items:flex-start; gap:10px; padding:13px 16px; border:1px solid rgba(98,201,245,.28); border-radius:12px; background:rgba(77,143,240,.07); color:var(--dash-muted,#98a7c4); font-size:.76rem; line-height:1.55; margin-bottom:14px; }
    .ai-monitor-notice i { color:#62c9f5; margin-top:2px; }
    .ai-monitor-notice strong { color:var(--dash-text,#eef4ff); }
    .ai-monitor-notice code { color:#9ad8ff; }
    .ai-feature-strip { display:flex; flex-wrap:wrap; gap:7px; padding:0 0 14px; }
    .ai-feature-chip { display:inline-flex; align-items:center; gap:7px; padding:5px 10px; border:1px solid var(--dash-line,rgba(153,174,214,.18)); border-radius:999px; color:var(--dash-muted,#98a7c4); text-decoration:none; font-size:.63rem; font-weight:700; }
    .ai-feature-chip:hover { border-color:rgba(98,201,245,.35); color:#62c9f5; }
    .ai-feature-chip strong { display:inline-flex; align-items:center; justify-content:center; min-width:20px; height:18px; padding:0 5px; border-radius:999px; background:rgba(98,201,245,.14); color:#62c9f5; font-size:.6rem; }
    .ai-split { display:grid; grid-template-columns:repeat(auto-fit,minmax(260px,1fr)); gap:22px; border-top:1px solid var(--dash-line,rgba(153,174,214,.18)); padding-top:14px; }
    .ai-split-title { margin:0 0 10px; font-size:.72rem; text-transform:uppercase; letter-spacing:.06em; color:var(--dash-muted,#98a7c4); }
    .ai-bar-row { display:grid; grid-template-columns:minmax(90px,1fr) 2fr auto; align-items:center; gap:10px; font-size:.72rem; margin-bottom:8px; }
    .ai-bar { height:7px; border-radius:999px; background:rgba(148,163,184,.16); overflow:hidden; }
    .ai-bar span { display:block; height:100%; border-radius:999px; background:linear-gradient(90deg,#4d8ff0,#62c9f5); }
    .ai-log-table td { vertical-align:top; }
    .ai-log-muted { color:var(--dash-muted,#98a7c4); font-size:.62rem; }
    .ai-log-feature { display:inline-flex; padding:3px 8px; border-radius:999px; background:rgba(98,201,245,.1); border:1px solid rgba(98,201,245,.24); color:#62c9f5; font-size:.6rem; font-weight:750; white-space:nowrap; }
    .ai-log-copy { max-width:260px; color:var(--dash-muted,#98a7c4); font-size:.68rem; line-height:1.45; overflow-wrap:anywhere; }
    .ai-status { display:inline-flex; margin-top:4px; padding:2px 7px; border-radius:999px; font-size:.58rem; font-weight:800; border:1px solid transparent; }
    .ai-status-success { color:#34d399; background:rgba(52,211,153,.12); border-color:rgba(52,211,153,.3); }
    .ai-status-failed { color:#f87171; background:rgba(248,113,113,.12); border-color:rgba(248,113,113,.3); }
    .ai-status-skipped { color:#fbbf24; background:rgba(251,191,36,.12); border-color:rgba(251,191,36,.3); }
    .ai-log-details summary { cursor:pointer; color:#62c9f5; font-size:.64rem; }
    .ai-log-details pre { margin:7px 0 0; max-width:300px; max-height:180px; overflow:auto; padding:8px; border-radius:8px; background:rgba(9,13,24,.55); color:#dce6f8; font-size:.58rem; white-space:pre-wrap; overflow-wrap:anywhere; }
    body.light-mode .ai-log-details pre { background:#f1f5fb; color:#273b5c; }
</style>
@endsection
