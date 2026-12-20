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
                Active provider: <strong>{{ $llmConfig['provider_label'] ?? 'Configured' }}</strong>
                @if(! empty($llmConfig['model']))
                    (<code>{{ $llmConfig['model'] }}</code>)
                @endif
                — API rows appear only when a feature actually performs a provider request. Token counts come from the provider response; costs are estimates from the configured rate card.
            </div>
        </div>
    @endif

    @if(session('success'))
        <div class="alert alert-success" role="status" style="margin-bottom:14px;">
            <i class="fa-solid fa-circle-check"></i> {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:14px;">
            <ul style="margin:0 0 0 18px;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Free AI API Quick-Setup & Connection Panel --}}
    <div class="user-panel" id="free-ai-apis" style="margin-bottom:16px;">
        <div class="user-panel-head" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
            <h3><i class="fa-solid fa-plug"></i> Free AI API Providers (Student AI Tutor)</h3>
            <button type="button" id="aiMonitorTestBtn" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-bolt"></i> Test Connection
            </button>
        </div>
        <div class="user-panel-body">
            <p style="margin:0 0 12px;font-size:.82rem;color:var(--dash-muted,#98a7c4);">
                Click any <strong>Free-Tier AI API</strong> below to pre-fill its endpoint and recommended free model, paste your free API key (stored encrypted), and save — takes effect immediately without redeploying.
            </p>

            <div class="ai-free-grid">
                @foreach($providers as $pKey => $pMeta)
                    @continue(empty($pMeta['free_tier']))
                    <button type="button"
                            class="ai-free-card {{ ($llmConfig['provider'] ?? '') === $pKey ? 'is-selected' : '' }}"
                            data-preset-provider="{{ $pKey }}"
                            data-preset-model="{{ $pMeta['default_model'] ?? '' }}"
                            data-preset-url="{{ $pMeta['default_base_url'] ?? '' }}"
                            data-preset-requires-key="{{ ! empty($pMeta['requires_key']) ? '1' : '0' }}">
                        <div class="ai-free-card-top">
                            <strong>{{ $pMeta['label'] }}</strong>
                            <span class="ai-free-badge">FREE</span>
                        </div>
                        <div class="ai-free-card-model"><code>{{ $pMeta['default_model'] ?? '' }}</code></div>
                        <p class="ai-free-card-note">{{ $pMeta['free_note'] ?? '' }}</p>
                        @if(! empty($pMeta['key_url']))
                            <a href="{{ $pMeta['key_url'] }}" target="_blank" rel="noopener noreferrer" class="ai-free-key-link" onclick="event.stopPropagation();">
                                {{ empty($pMeta['requires_key']) ? 'Download / Setup' : 'Get Free API Key' }} <i class="fa-solid fa-arrow-up-right-from-square"></i>
                            </a>
                        @endif
                    </button>
                @endforeach
            </div>

            <div id="aiMonitorTestOut" style="display:none;margin:12px 0;padding:10px 14px;border-radius:10px;font-size:.82rem;"></div>

            <form method="POST" action="{{ route('admin.ai-monitoring.provider.update') }}" style="margin-top:14px;">
                @csrf
                @method('PUT')

                <div class="ai-free-form-grid">
                    <div class="form-group">
                        <label for="ai_provider_select">AI Provider</label>
                        <select id="ai_provider_select" name="provider" class="form-control">
                            <option value="">Use .env default ({{ config('ai_usage.integration.provider') ?: 'none' }})</option>
                            @foreach($providers as $pKey => $pMeta)
                                <option value="{{ $pKey }}"
                                        data-model="{{ $pMeta['default_model'] ?? '' }}"
                                        data-url="{{ $pMeta['default_base_url'] ?? '' }}"
                                        @selected(old('provider', $chatbotSetting->provider) === $pKey)>
                                    {{ $pMeta['label'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="ai_model_input">Model</label>
                        <input id="ai_model_input" name="model" type="text" class="form-control" maxlength="120"
                               value="{{ old('model', $chatbotSetting->model) }}"
                               placeholder="e.g. gemini-2.5-flash, llama-3.3-70b-versatile">
                    </div>

                    <div class="form-group">
                        <label for="ai_base_url_input">Base URL (optional)</label>
                        <input id="ai_base_url_input" name="base_url" type="url" class="form-control" maxlength="255"
                               value="{{ old('base_url', $chatbotSetting->base_url) }}"
                               placeholder="Auto-filled per provider">
                    </div>

                    <div class="form-group">
                        <label for="ai_api_key_input">
                            API Key (encrypted)
                            @if(! empty($llmConfig['key_decryption_failed']))
                                <span style="color:#f87171;font-weight:700;font-size:.72rem;margin-left:5px;">
                                    <i class="fa-solid fa-triangle-exclamation"></i> Re-enter key (APP_KEY changed)
                                </span>
                            @elseif($chatbotSetting->hasStoredApiKey())
                                <span style="color:#10b981;font-weight:700;font-size:.72rem;margin-left:5px;">
                                    <i class="fa-solid fa-lock"></i> Saved
                                </span>
                            @endif
                        </label>
                        <input id="ai_api_key_input" name="api_key" type="password" autocomplete="new-password" class="form-control"
                               placeholder="{{ $chatbotSetting->hasStoredApiKey() ? '•••••••••••• (leave blank to keep)' : 'Paste your free API key (optional for Ollama)' }}">
                    </div>
                </div>

                <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-top:12px;">
                    <div>
                        @if($chatbotSetting->provider || $chatbotSetting->hasStoredApiKey())
                            <label style="display:inline-flex;align-items:center;gap:6px;font-size:.78rem;cursor:pointer;color:#f59e0b;">
                                <input type="checkbox" name="clear_provider_override" value="1">
                                Disconnect / clear saved DB API key
                            </label>
                        @endif
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-plug-circle-check"></i> Save &amp; Connect AI API
                    </button>
                </div>
            </form>
        </div>
    </div>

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

    .ai-free-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(220px, 1fr)); gap:10px; }
    .ai-free-card {
        display:flex; flex-direction:column; align-items:flex-start; gap:5px; text-align:left;
        padding:12px 13px; border-radius:12px; cursor:pointer;
        border:1px solid var(--dash-line, rgba(153,174,214,.2));
        background:var(--dash-surface-raised, rgba(15,23,42,.35));
        color:var(--dash-text, #eef4ff);
        transition:border-color .16s ease, transform .14s ease, background .16s ease;
    }
    .ai-free-card:hover { border-color:#3b82f6; transform:translateY(-1px); }
    .ai-free-card.is-selected { border-color:#10b981; background:rgba(16,185,129,.10); }
    body.light-mode .ai-free-card { background:#f8fafc; color:#0f172a; border-color:#e2e8f0; }
    body.light-mode .ai-free-card.is-selected { background:#ecfdf5; border-color:#10b981; }
    .ai-free-card-top { width:100%; display:flex; align-items:center; justify-content:space-between; gap:8px; font-size:.8rem; }
    .ai-free-badge { padding:2px 7px; border-radius:999px; font-size:.62rem; font-weight:800; background:rgba(16,185,129,.16); color:#10b981; }
    .ai-free-card-model { font-size:.7rem; opacity:.85; }
    .ai-free-card-note { margin:0; font-size:.72rem; line-height:1.4; color:var(--dash-muted, #98a7c4); }
    .ai-free-key-link { margin-top:auto; padding-top:4px; font-size:.72rem; font-weight:600; color:#60a5fa; text-decoration:none; }
    .ai-free-key-link:hover { text-decoration:underline; }
    body.light-mode .ai-free-key-link { color:#2563eb; }
    .ai-free-form-grid { display:grid; grid-template-columns:repeat(4, minmax(0, 1fr)); gap:10px; }
    @media (max-width: 1000px) { .ai-free-form-grid { grid-template-columns:repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 600px) { .ai-free-form-grid { grid-template-columns:1fr; } }
</style>

<script>
(function () {
    const select = document.getElementById('ai_provider_select');
    const modelInput = document.getElementById('ai_model_input');
    const urlInput = document.getElementById('ai_base_url_input');
    const keyInput = document.getElementById('ai_api_key_input');
    const testBtn = document.getElementById('aiMonitorTestBtn');
    const testOut = document.getElementById('aiMonitorTestOut');

    function csrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    document.querySelectorAll('.ai-free-card[data-preset-provider]').forEach(function (card) {
        card.addEventListener('click', function () {
            document.querySelectorAll('.ai-free-card').forEach(function (c) { c.classList.remove('is-selected'); });
            card.classList.add('is-selected');
            if (select) select.value = card.dataset.presetProvider || '';
            if (modelInput) modelInput.value = card.dataset.presetModel || '';
            if (urlInput) urlInput.value = card.dataset.presetUrl || '';
            if (keyInput) {
                keyInput.placeholder = card.dataset.presetRequiresKey === '0'
                    ? 'Not required for Ollama (leave blank)'
                    : 'Paste your free ' + (card.dataset.presetProvider || '') + ' API key';
                if (card.dataset.presetRequiresKey === '1') keyInput.focus();
            }
        });
    });

    if (select) {
        select.addEventListener('change', function () {
            const opt = select.options[select.selectedIndex];
            if (!opt) return;
            if (opt.dataset.model && modelInput) modelInput.value = opt.dataset.model;
            if (opt.dataset.url && urlInput) urlInput.value = opt.dataset.url;
        });
    }

    if (testBtn && testOut) {
        testBtn.addEventListener('click', function () {
            testBtn.disabled = true;
            testOut.style.display = 'block';
            testOut.style.background = 'rgba(59,130,246,.12)';
            testOut.style.color = '#60a5fa';
            testOut.textContent = 'Testing connection to configured AI API...';

            const draftPayload = {
                provider: select ? select.value : '',
                model: modelInput ? modelInput.value : '',
                base_url: urlInput ? urlInput.value : '',
                api_key: keyInput ? keyInput.value : '',
            };

            fetch('{{ route('admin.ai-monitoring.provider.test') }}', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': csrfToken(),
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(draftPayload),
            })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
            .then(function (res) {
                if (res.ok && res.data.ok) {
                    testOut.style.background = 'rgba(16,185,129,.14)';
                    testOut.style.color = '#10b981';
                    testOut.textContent = 'Connected to ' + res.data.provider + ' (' + res.data.model + ') in ' + res.data.duration_ms + 'ms. Reply: "' + res.data.reply + '"';
                } else {
                    testOut.style.background = 'rgba(239,68,68,.14)';
                    testOut.style.color = '#f87171';
                    testOut.textContent = 'Connection failed: ' + ((res.data && res.data.error) || 'No AI API configured yet.');
                }
            })
            .catch(function (err) {
                testOut.style.background = 'rgba(239,68,68,.14)';
                testOut.style.color = '#f87171';
                testOut.textContent = 'Request failed: ' + err.message;
            })
            .finally(function () {
                testBtn.disabled = false;
            });
        });
    }
})();
</script>
@endsection
