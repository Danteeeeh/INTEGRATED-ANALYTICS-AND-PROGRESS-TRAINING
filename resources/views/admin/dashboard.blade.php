@extends('layouts.admin')

@section('title', 'Super Admin Dashboard')
@php
    $activeNav = 'dashboard';
    $pageTitle = 'Dashboard';
    $pageIcon = '<i class="fa-solid fa-gauge"></i>';
    $stats ??= [];
    $coursesByStatus = $stats['courses_by_status'] ?? ['published' => 0, 'draft' => 0, 'archived' => 0];
    $totalCoursesStat = max(array_sum($coursesByStatus), 1);
@endphp

@section('content')
<div class="user-page dash-polish">
    {{-- ═══ HERO ═══ --}}
    <x-user-page-header
        title="Good day, {{ auth()->user()->name ?? 'Admin User' }}"
        subtitle="Monitor the learning environment, people, and academic activity from one place."
        icon="fa-shield-halved"
        kicker="Administration center"
    >
        <x-slot name="meta">
            <span class="live-dot"></span>
            <span>{{ now()->format('l, F j, Y') }}</span>
            @if($stats['current_period'] ?? null)
                <span>·</span>
                <span>{{ $stats['current_period']->name }}</span>
            @endif
            <span>·</span>
            <span><i class="fa-solid fa-database"></i> {{ $stats['database_status'] ?? 'Connected' }}</span>
        </x-slot>
        <x-slot name="actions">
            {{-- Primary Super Admin action (Section 6): prominent Sync from AA. --}}
            <a href="{{ route('admin.aa-sync.index') }}" class="btn btn-primary"><i class="fa-solid fa-rotate"></i> Sync from AA</a>
        </x-slot>
    </x-user-page-header>

    {{-- ═══ INTEGRATION HEALTH STRIP (At-a-Glance Status Dots) ═══ --}}
    @php
        $ih = $integrationHealth ?? [];
        $healthItems = [
            [
                'label' => 'AA Sync',
                'ok' => (bool) ($ih['aa_sync'] ?? ($stats['aa_sync_connected'] ?? false)),
                'url' => route('admin.aa-sync.index'),
                'okText' => 'Connected',
                'warnText' => 'Check DB Config',
            ],
            [
                'label' => 'LiveKit Video',
                'ok' => (bool) ($ih['livekit'] ?? false),
                'url' => route('admin.settings.index'),
                'okText' => 'Configured',
                'warnText' => 'Needs Setup',
            ],
            [
                'label' => 'Registrar Export Token',
                'ok' => (bool) ($ih['registrar_token'] ?? false),
                'url' => route('admin.settings.index'),
                'okText' => 'Ready',
                'warnText' => 'Not Set',
            ],
            [
                'label' => 'Chatbot & AI API',
                'ok' => (bool) ($ih['ai_api'] ?? false),
                'url' => route('admin.ai-monitoring.index'),
                'okText' => 'Connected',
                'warnText' => 'Local Mode',
            ],
        ];
    @endphp
    <section aria-label="System status" style="display:flex;flex-direction:column;gap:8px;">
        <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--dash-muted);">
            <i class="fa-solid fa-server"></i> System status
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;">
            @foreach($healthItems as $h)
                <a href="{{ $h['url'] }}"
                   style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:12px 16px;border-radius:10px;background:var(--dash-surface);border:1px solid var(--dash-line);text-decoration:none;transition:border-color .15s ease;">
                    <span style="display:inline-flex;align-items:center;gap:8px;font-size:.8rem;font-weight:600;color:var(--dash-text);">
                        <span style="width:9px;height:9px;border-radius:999px;background:{{ $h['ok'] ? '#10b981' : '#f59e0b' }};flex-shrink:0;"></span>
                        {{ $h['label'] }}
                    </span>
                    <span style="font-size:.72rem;font-weight:700;color:{{ $h['ok'] ? 'var(--dash-status-active)' : 'var(--dash-status-pending)' }};">
                        {{ $h['ok'] ? $h['okText'] : $h['warnText'] }}
                    </span>
                </a>
            @endforeach
        </div>
    </section>

    {{-- ═══ STAT TILES ═══ --}}
    <div class="user-stat-grid">
        <x-user-stat-card
            label="Students"
            value="{{ $stats['total_students'] ?? 0 }}"
            valueId="admin-stat-students"
            icon="fa-user-graduate"
            trend="{{ $stats['total_students'] ?? 0 }} active students"
            footer="{{ $stats['pending_users'] ?? 0 }} pending accounts"
        />
        <x-user-stat-card
            label="Faculty"
            value="{{ $stats['total_instructors'] ?? 0 }}"
            valueId="admin-stat-instructors"
            icon="fa-chalkboard-user"
            trend="{{ $stats['total_admins'] ?? 0 }} admins"
            footer="{{ $stats['active_users'] ?? 0 }} active users total"
        />
        <x-user-stat-card
            label="Courses"
            value="{{ $stats['total_courses'] ?? 0 }}"
            icon="fa-book"
            trend="{{ $stats['published_courses'] ?? 0 }} published"
            footer="{{ $stats['total_classes'] ?? 0 }} classes"
        />
        <x-user-stat-card
            label="Active Enrollments"
            value="{{ $stats['active_enrollments'] ?? 0 }}"
            valueId="admin-stat-enrollments"
            icon="fa-user-plus"
            trend="{{ ($stats['pending_enrollments'] ?? 0) > 0 ? 'Pending review' : 'Healthy' }}"
            footer="{{ $stats['pending_enrollments'] ?? 0 }} pending"
        />
    </div>

    {{-- ═══ AA SYNC STATUS (main Super Admin action) ═══ --}}
    <div class="dash-section">
        <div>
            <h3><i class="fa-solid fa-rotate"></i> AA Synchronization</h3>
            <span class="dash-section-kicker">AA ang source of truth ng enrollment at official records</span>
        </div>
        <a href="{{ route('admin.aa-sync.index') }}" class="btn btn-secondary"><i class="fa-solid fa-clock-rotate-left"></i> Sync history & errors</a>
    </div>
    <section class="dash-panel">
        <div class="dash-status-band">
            <div class="dash-band-item">
                <span class="dash-band-icon"><i class="fa-solid fa-clock-rotate-left"></i></span>
                <div>
                    <span class="dash-band-label">Last sync</span>
                    <span class="dash-band-value">{{ $stats['aa_last_sync'] ? $stats['aa_last_sync']->diffForHumans() : 'Never' }}</span>
                </div>
            </div>
            <div class="dash-band-item">
                <span class="dash-band-icon"><i class="fa-solid fa-circle-check"></i></span>
                <div>
                    <span class="dash-band-label">Status</span>
                    <span class="dash-band-value">{{ $stats['aa_last_sync_status'] ? ucfirst($stats['aa_last_sync_status']) : 'No sync' }} · {{ $aaConnected ? 'AA reachable' : 'AA unreachable' }}</span>
                </div>
            </div>
            <div class="dash-band-item">
                <span class="dash-band-icon"><i class="fa-solid fa-database"></i></span>
                <div>
                    <span class="dash-band-label">Last changes</span>
                    <span class="dash-band-value">{{ $stats['aa_last_sync_created'] ?? 0 }} new · {{ $stats['aa_last_sync_updated'] ?? 0 }} updated · {{ $stats['aa_last_sync_skipped'] ?? 0 }} skipped</span>
                </div>
            </div>
            <div class="dash-band-item">
                <span class="dash-band-icon"><i class="fa-solid fa-triangle-exclamation"></i></span>
                <div>
                    <span class="dash-band-label">Failures</span>
                    <span class="dash-band-value">{{ $stats['aa_last_sync_failed'] ?? 0 }} failed records · {{ $stats['aa_sync_failed_count'] ?? 0 }} failed runs</span>
                </div>
            </div>
            <div class="dash-band-action">
                <a href="{{ route('admin.aa-sync.index') }}" class="btn btn-primary"><i class="fa-solid fa-rotate"></i> Sync from AA</a>
            </div>
        </div>
        <div class="dash-outcome-row">
            <span class="dash-outcome d-ok"><i class="fa-solid fa-circle-check"></i> {{ ($stats['aa_last_sync_created'] ?? 0) + ($stats['aa_last_sync_updated'] ?? 0) }} records applied</span>
            <span class="dash-outcome d-warn"><i class="fa-solid fa-triangle-exclamation"></i> {{ $stats['aa_last_sync_skipped'] ?? 0 }} skipped</span>
            <span class="dash-outcome d-err"><i class="fa-solid fa-circle-exclamation"></i> {{ $stats['aa_last_sync_failed'] ?? 0 }} failed this run</span>
            <span class="dash-outcome"><i class="fa-solid fa-user-gear"></i> by {{ $stats['aa_last_sync_by'] ?? '—' }}</span>
        </div>
    </section>

    {{-- ═══ RECENT SYNC ACTIVITY + QUICK ACCESS / SYSTEM STATUS ═══ --}}
    <div class="dash-split">
        <div class="dash-split-main">
    @if(($stats['aa_sync_recent'] ?? collect())->isNotEmpty())
        <section class="dash-panel" data-dash-paginate="5" data-paginate-items="tbody > tr">
            @php $syncTotal = $stats['aa_sync_total'] ?? count($stats['aa_sync_recent']); @endphp
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-clock-rotate-left"></i> Recent sync activity</h4>
                @include('partials.dashboard-panel-cap', [
                    'count' => $syncTotal,
                    'shown' => 5,
                    'total' => $syncTotal,
                    'href' => route('admin.aa-sync.index'),
                    'viewAllUrl' => route('admin.aa-sync.index'),
                    'viewAllLabel' => 'All sync logs',
                    'viewAllOnlyWhenCapped' => true,
                ])
            </div>
            <div class="table-responsive">
            <table class="crud-table">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>By</th>
                        <th style="text-align:center;">Status</th>
                        <th style="text-align:center;">New</th>
                        <th style="text-align:center;">Updated</th>
                        <th style="text-align:center;">Skipped</th>
                        <th style="text-align:center;">Failed</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach(collect($stats['aa_sync_recent']) as $log)
                        <tr>
                            <td>{{ $log->started_at?->format('M j, g:i A') ?? '—' }}</td>
                            <td>{{ $log->performedBy?->name ?? 'system' }}</td>
                            <td style="text-align:center;">
                                <span class="badge badge-{{ $log->status === 'success' ? 'active' : ($log->status === 'failed' ? 'dropped' : 'pending') }}">
                                    {{ ucfirst($log->status) }}
                                </span>
                            </td>
                            <td style="text-align:center;">{{ $log->records_created }}</td>
                            <td style="text-align:center;">{{ $log->records_updated }}</td>
                            <td style="text-align:center;">{{ $log->records_skipped }}</td>
                            <td style="text-align:center;">{{ $log->records_failed }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        </section>
        @else
            <section class="dash-panel">
                <div class="dash-panel-head">
                    <h4><i class="fa-solid fa-clock-rotate-left"></i> Recent sync activity</h4>
                </div>
                <ul class="dash-list">
                    <li class="dash-list-empty"><i class="fa-solid fa-rotate"></i> No sync runs recorded yet — run your first Sync from AA.</li>
                </ul>
            </section>
        @endif
        </div>

        <div class="dash-split-side">
            {{-- ═══ QUICK ACCESS ═══ --}}
            <section class="dash-panel">
                <div class="dash-panel-head">
                    <h4><i class="fa-solid fa-bolt"></i> Quick access</h4>
                </div>
                <ul class="dash-link-list">
                    <li><a href="{{ route('admin.courses.index') }}"><i class="fa-solid fa-book-open"></i> Course management <span class="dash-link-go">Open <i class="fa-solid fa-arrow-right"></i></span></a></li>
                    <li><a href="{{ route('admin.aa-sync.index') }}"><i class="fa-solid fa-rotate"></i> Sync logs &amp; errors <span class="dash-link-go">Open <i class="fa-solid fa-arrow-right"></i></span></a></li>
                    <li><a href="{{ route('admin.settings.index') }}"><i class="fa-solid fa-gear"></i> System settings <span class="dash-link-go">Open <i class="fa-solid fa-arrow-right"></i></span></a></li>
                    <li><a href="{{ route('admin.audit_logs.index') }}"><i class="fa-solid fa-file-shield"></i> Audit logs <span class="dash-link-go">Open <i class="fa-solid fa-arrow-right"></i></span></a></li>
                    <li><a href="{{ route('admin.backup.index') }}"><i class="fa-solid fa-floppy-disk"></i> Backup &amp; restore <span class="dash-link-go">Open <i class="fa-solid fa-arrow-right"></i></span></a></li>
                    <li><a href="{{ route('admin.users.index') }}"><i class="fa-solid fa-users"></i> User accounts <span class="dash-link-go">Open <i class="fa-solid fa-arrow-right"></i></span></a></li>
                    <li><a href="{{ route('admin.ai-monitoring.index') }}"><i class="fa-solid fa-microchip"></i> AI usage &amp; providers <span class="dash-link-go">Open <i class="fa-solid fa-arrow-right"></i></span></a></li>
                </ul>
            </section>

            {{-- Storage only (connection health is shown in the top Integration Health Bar) --}}
            @php $storage = $stats['storage_usage'] ?? null; @endphp
            @if($storage && ($storage['percentage'] ?? 0) > 0)
                <section class="dash-panel">
                    <div class="dash-panel-head">
                        <h4><i class="fa-solid fa-hard-drive"></i> Storage usage</h4>
                        <span class="dash-meta-chip m-amber">{{ round((float) ($storage['percentage'] ?? 0)) }}%</span>
                    </div>
                    <div style="padding:14px 18px;">
                        <p class="dash-list-sub" style="margin:0 0 8px;">{{ $storage['used'] }} of {{ $storage['total'] }} used</p>
                        <div class="perf-bar"><span style="width: {{ min((float) ($storage['percentage'] ?? 0), 100) }}%"></span></div>
                    </div>
                </section>
            @endif
        </div>
    </div>

    {{-- ═══ GRADE SUBMISSION MONITORING + VIRTUAL CLASSES / LIVEKIT (Section 2) ═══ --}}
    <div class="dash-section">
        <div>
            <h3><i class="fa-solid fa-file-export"></i> Teaching workflow monitoring</h3>
            <span class="dash-section-kicker">Grade batches extracted by faculty at ang virtual classroom health</span>
        </div>
    </div>
    <div class="dash-grid">
        <section class="dash-panel" data-dash-paginate="5" data-paginate-items="tbody > tr">
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-file-export"></i> Grade submission monitoring</h4>
                <a href="{{ route('admin.grade-submissions.index') }}" class="view-all">Review all</a>
            </div>
            <div class="dash-status-band">
                <div class="dash-band-item">
                    <span class="dash-band-icon"><i class="fa-solid fa-layer-group"></i></span>
                    <div>
                        <span class="dash-band-label">Batches extracted</span>
                        <span class="dash-band-value">{{ $stats['grade_submissions_total'] ?? 0 }}</span>
                    </div>
                </div>
                <div class="dash-band-item">
                    <span class="dash-band-icon"><i class="fa-solid fa-paper-plane"></i></span>
                    <div>
                        <span class="dash-band-label">Submitted</span>
                        <span class="dash-band-value">{{ $stats['grade_submissions_submitted'] ?? 0 }} submitted · {{ $stats['grade_submissions_previewed'] ?? 0 }} previewed</span>
                    </div>
                </div>
                <div class="dash-band-item">
                    <span class="dash-band-icon"><i class="fa-solid fa-triangle-exclamation"></i></span>
                    <div>
                        <span class="dash-band-label">Incomplete</span>
                        <span class="dash-band-value">{{ $stats['grade_submissions_incomplete'] ?? 0 }} batches · {{ $stats['grade_submissions_missing_students'] ?? 0 }} missing grades</span>
                    </div>
                </div>
            </div>
            <div class="dash-outcome-row">
                <span class="dash-outcome d-ok"><i class="fa-solid fa-circle-check"></i> LMS snapshots only</span>
                <span class="dash-outcome"><i class="fa-solid fa-building-columns"></i> Official final grades stay in AA</span>
            </div>
            <div class="table-responsive">
            <table class="crud-table">
                <thead>
                    <tr>
                        <th>Class</th>
                        <th>Instructor</th>
                        <th style="text-align:center;">Status</th>
                        <th style="text-align:center;">Graded</th>
                        <th style="text-align:center;">Missing</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse(($stats['grade_submissions_recent'] ?? []) as $submission)
                        <tr>
                            <td><a href="{{ route('admin.grade-submissions.show', $submission) }}">{{ $submission->class?->code ?? '—' }}</a></td>
                            <td>{{ $submission->instructor?->name ?? '—' }}</td>
                            <td style="text-align:center;">
                                <span class="badge badge-{{ $submission->status === 'submitted' ? 'active' : ($submission->status === 'failed' ? 'dropped' : 'pending') }}">
                                    {{ ucfirst($submission->status) }}
                                </span>
                            </td>
                            <td style="text-align:center;">{{ $submission->graded_count }}/{{ $submission->student_count }}</td>
                            <td style="text-align:center;">{{ $submission->missing_count }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" style="text-align:center;color:var(--bcp-muted);padding:20px">No grade batches submitted yet</td></tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </section>

        <section class="dash-panel">
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-video"></i> Virtual classes &amp; LiveKit</h4>
                <a href="{{ route('admin.virtual_classes.index') }}" class="view-all">Manage</a>
            </div>
            <div class="dash-status-band">
                <div class="dash-band-item">
                    <span class="dash-band-icon"><i class="fa-solid fa-video"></i></span>
                    <div>
                        <span class="dash-band-label">Virtual classes</span>
                        <span class="dash-band-value">{{ $stats['total_virtual_classes'] ?? 0 }} total · {{ $stats['upcoming_virtual_classes'] ?? 0 }} upcoming</span>
                    </div>
                </div>
                <div class="dash-band-action">
                    <a href="{{ route('admin.virtual_classes.index') }}" class="btn btn-secondary"><i class="fa-solid fa-sliders"></i> Open administration</a>
                </div>
            </div>
            <ul class="dash-list">
                <li class="dash-list-item">
                    <span class="dash-list-icon {{ ($stats['livekit_configured'] ?? false) ? 'i-green' : 'i-amber' }}"><i class="fa-solid fa-plug"></i></span>
                    <div class="dash-list-body">
                        <p class="dash-list-title">LiveKit integration</p>
                        <p class="dash-list-sub">{{ ($stats['livekit_configured'] ?? false) ? 'Credentials present — classroom video ready' : 'Incomplete — LiveKit classroom may fail to connect' }}</p>
                    </div>
                    <div class="dash-list-meta">
                        <span class="dash-meta-chip {{ ($stats['livekit_configured'] ?? false) ? 'm-green' : 'm-amber' }}">{{ ($stats['livekit_configured'] ?? false) ? 'Ready' : 'Incomplete' }}</span>
                    </div>
                </li>
                <li class="dash-list-item">
                    <span class="dash-list-icon"><i class="fa-solid fa-link"></i></span>
                    <div class="dash-list-body">
                        <p class="dash-list-title">Server URL</p>
                        <p class="dash-list-sub">LIVEKIT_URL</p>
                    </div>
                    <div class="dash-list-meta">
                        <span class="dash-meta-chip {{ ($stats['livekit_url_configured'] ?? false) ? 'm-green' : 'm-amber' }}">{{ ($stats['livekit_url_configured'] ?? false) ? 'Set' : 'Missing' }}</span>
                    </div>
                </li>
                <li class="dash-list-item">
                    <span class="dash-list-icon"><i class="fa-solid fa-key"></i></span>
                    <div class="dash-list-body">
                        <p class="dash-list-title">API key</p>
                        <p class="dash-list-sub">LIVEKIT_API_KEY</p>
                    </div>
                    <div class="dash-list-meta">
                        <span class="dash-meta-chip {{ ($stats['livekit_api_key_configured'] ?? false) ? 'm-green' : 'm-amber' }}">{{ ($stats['livekit_api_key_configured'] ?? false) ? 'Set' : 'Missing' }}</span>
                    </div>
                </li>
                <li class="dash-list-item">
                    <span class="dash-list-icon"><i class="fa-solid fa-lock"></i></span>
                    <div class="dash-list-body">
                        <p class="dash-list-title">API secret</p>
                        <p class="dash-list-sub">LIVEKIT_API_SECRET</p>
                    </div>
                    <div class="dash-list-meta">
                        <span class="dash-meta-chip {{ ($stats['livekit_api_secret_configured'] ?? false) ? 'm-green' : 'm-amber' }}">{{ ($stats['livekit_api_secret_configured'] ?? false) ? 'Set' : 'Missing' }}</span>
                    </div>
                </li>
            </ul>
            <p style="margin:0;padding:0 16px 16px;font-size:.72rem;color:var(--bcp-muted);">
                <i class="fa-solid fa-circle-info"></i> Only presence is shown — credential values never reach the page.
            </p>
        </section>
    </div>

    {{-- ═══ ACADEMIC HEALTH ═══ --}}
    <div class="dash-section">
        <div>
            <h3><i class="fa-solid fa-heart-pulse"></i> Academic health</h3>
            <span class="dash-section-kicker">Live performance indicators across the institution</span>
        </div>
    </div>
    <div class="user-stat-grid">
        <x-user-stat-card
            label="Course Completion"
            value="{{ round((float) ($stats['completion_rate'] ?? 0)) }}%"
            icon="fa-certificate"
            trend="Avg"
            footer="{{ $stats['total_completions'] ?? 0 }} completions"
        />
        <x-user-stat-card
            label="Attendance Rate"
            value="{{ round((float) ($stats['attendance_rate'] ?? 0)) }}%"
            icon="fa-calendar-check"
            trend="{{ $stats['present_count'] ?? 0 }} present"
            footer="{{ $stats['absent_count'] ?? 0 }} absent"
        />
        <x-user-stat-card
            label="Average Grade"
            value="{{ number_format($stats['average_grade'] ?? 0, 1) }}%"
            icon="fa-graduation-cap"
            trend="Avg"
            footer="{{ $stats['graded_submissions'] ?? 0 }} graded submissions"
        />
        <x-user-stat-card
            label="Avg Quiz Score"
            value="{{ number_format($stats['average_quiz_score'] ?? 0, 1) }}%"
            icon="fa-question-circle"
            trend="{{ $stats['quiz_attempts'] ?? 0 }} attempts"
            footer="{{ $stats['pending_submissions'] ?? 0 }} pending submissions"
        />
    </div>

    {{-- ═══ PIPELINE + COURSES BY STATUS ═══ --}}
    <div class="dash-grid">
        <section class="dash-panel">
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-diagram-project"></i> Enrollment pipeline</h4>
                <span class="panel-count">{{ ($stats['active_enrollments'] ?? 0) + ($stats['pending_enrollments'] ?? 0) + ($stats['completed_enrollments'] ?? 0) + ($stats['dropped_enrollments'] ?? 0) }}</span>
            </div>
            @php
                $pActive = $stats['active_enrollments'] ?? 0;
                $pPending = $stats['pending_enrollments'] ?? 0;
                $pCompleted = $stats['completed_enrollments'] ?? 0;
                $pTotal = max($pActive + $pPending + $pCompleted, 1);
            @endphp
            <div class="pipeline">
                <span class="pl-active" style="width: {{ ($pActive / $pTotal) * 100 }}%"></span>
                <span class="pl-pending" style="width: {{ ($pPending / $pTotal) * 100 }}%"></span>
                <span class="pl-completed" style="width: {{ ($pCompleted / $pTotal) * 100 }}%"></span>
            </div>
            <div class="pipeline-legend">
                <span><i class="pl-dot-active"></i> {{ $pActive }} Active</span>
                <span><i class="pl-dot-pending"></i> {{ $pPending }} Pending</span>
                <span><i class="pl-dot-completed"></i> {{ $pCompleted }} Completed</span>
            </div>
        </section>

        <section class="dash-panel">
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-book"></i> Courses by status</h4>
                <span class="panel-count">{{ $stats['total_courses'] ?? 0 }}</span>
            </div>
            <ul class="perf-list">
                <li class="perf-item">
                    <div class="perf-top">
                        <p class="perf-name">Published</p>
                        <span class="perf-score">{{ $coursesByStatus['published'] ?? 0 }}</span>
                    </div>
                    <div class="perf-bar"><span style="width: {{ (($coursesByStatus['published'] ?? 0) / $totalCoursesStat) * 100 }}%"></span></div>
                </li>
                <li class="perf-item">
                    <div class="perf-top">
                        <p class="perf-name">Draft</p>
                        <span class="perf-score">{{ $coursesByStatus['draft'] ?? 0 }}</span>
                    </div>
                    <div class="perf-bar"><span style="width: {{ (($coursesByStatus['draft'] ?? 0) / $totalCoursesStat) * 100 }}&percnt;;background:linear-gradient(90deg,#d97706,#fbbf24)"></span></div>
                </li>
                <li class="perf-item">
                    <div class="perf-top">
                        <p class="perf-name">Archived</p>
                        <span class="perf-score">{{ $coursesByStatus['archived'] ?? 0 }}</span>
                    </div>
                    <div class="perf-bar"><span style="width: {{ (($coursesByStatus['archived'] ?? 0) / $totalCoursesStat) * 100 }}&percnt;;background:linear-gradient(90deg,#64748b,#94a3b8)"></span></div>
                </li>
            </ul>
        </section>
    </div>

    {{-- ═══ RECENT USERS + UPCOMING ACTIVITIES + RECENT ACTIVITY (balanced 3-col row) ═══ --}}
    <div class="dash-grid-3">
        <section class="dash-panel" data-dash-paginate="5" data-paginate-items="tbody > tr">
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-users"></i> Recent users</h4>
                <a href="{{ route('admin.users.index') }}" class="view-all">View all</a>
            </div>
            <div class="table-responsive">
            <table class="dash-table">
                <thead><tr><th>Name</th><th>Role</th><th>Status</th></tr></thead>
                <tbody>
                @forelse(($stats['recent_users'] ?? []) as $user)
                    <tr>
                        <td>{{ $user->name }}</td>
                        <td>{{ $user->role?->name ?? '—' }}</td>
                        <td><span class="dash-meta-chip {{ $user->status === 'active' ? 'm-green' : ($user->status === 'pending' ? 'm-amber' : 'm-gray') }}">{{ ucfirst($user->status ?? 'active') }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="3" style="text-align:center;color:var(--bcp-muted);padding:20px">No users yet</td></tr>
                @endforelse
                </tbody>
            </table>
            </div>
        </section>

        <section class="dash-panel" data-dash-paginate="5" data-paginate-items=".activity-item">
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-calendar-days"></i> Upcoming activities</h4>
                <span class="panel-count">{{ count($stats['upcoming_activities'] ?? []) }}</span>
            </div>
            <div style="padding:14px">
                @if(isset($stats['upcoming_activities']) && !empty($stats['upcoming_activities']))
                    <div class="activity-list">
                        @foreach($stats['upcoming_activities'] as $activity)
                            <div class="activity-item">
                                <i class="fa-solid {{ $activity['type'] === 'Assignment' ? 'fa-file-pen' : ($activity['type'] === 'Quiz' ? 'fa-circle-question' : 'fa-video') }}" aria-hidden="true"></i>
                                <div class="activity-copy"><strong>{{ $activity['title'] }}</strong><small>{{ $activity['type'] }} · {{ $activity['date'] }}</small></div>
                                @if(!empty($activity['url']))<a href="{{ $activity['url'] }}">Open <i class="fa-solid fa-arrow-right"></i></a>@endif
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="empty-state"><i class="fa-solid fa-calendar-check"></i>No upcoming activities</div>
                @endif
            </div>
        </section>

        <section class="dash-panel" data-dash-paginate="5" data-paginate-items=".dash-list-item">
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-clock-rotate-left"></i> Recent activity</h4>
                <span class="panel-count">{{ ($stats['recent_audit_logs'] ?? collect())->count() }}</span>
            </div>
            <ul class="dash-list">
                @forelse(($stats['recent_audit_logs'] ?? []) as $log)
                    <li class="dash-list-item">
                        <span class="dash-list-icon"><i class="fa-solid fa-file-shield"></i></span>
                        <div class="dash-list-body">
                            <p class="dash-list-title">{{ $log->action ?? $log->event ?? 'Activity' }}</p>
                            <p class="dash-list-sub">{{ $log->description ?? '' }}</p>
                        </div>
                        <div class="dash-list-meta">
                            <span class="dash-list-date">{{ $log->created_at?->diffForHumans() }}</span>
                        </div>
                    </li>
                @empty
                    <li class="dash-list-empty"><i class="fa-solid fa-clock"></i> No recent activity</li>
                @endforelse
            </ul>
        </section>
    </div>

    {{-- ═══ RECENT ENROLLMENTS + RECENT COURSES ═══ --}}
    <div class="dash-grid">
        <section class="dash-panel" data-dash-paginate="5" data-paginate-items=".dash-list-item">
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-user-plus"></i> Recent enrollments</h4>
                <a href="{{ route('admin.enrollments.index') }}" class="view-all">View all</a>
            </div>
            <ul class="dash-list">
                @forelse(($stats['recent_enrollments'] ?? []) as $enrollment)
                    <li class="dash-list-item">
                        <span class="dash-list-icon i-green"><i class="fa-solid fa-user-graduate"></i></span>
                        <div class="dash-list-body">
                            <p class="dash-list-title">{{ $enrollment->student?->name }}</p>
                            <p class="dash-list-sub">{{ $enrollment->class?->course?->title ?? $enrollment->class?->code }}</p>
                        </div>
                        <div class="dash-list-meta">
                            <span class="dash-meta-chip {{ $enrollment->status === 'active' ? 'm-green' : ($enrollment->status === 'pending' ? 'm-amber' : 'm-gray') }}">{{ ucfirst($enrollment->status) }}</span>
                            <span class="dash-list-date">{{ $enrollment->created_at?->diffForHumans() }}</span>
                        </div>
                    </li>
                @empty
                    <li class="dash-list-empty"><i class="fa-solid fa-user-plus"></i> No recent enrollments</li>
                @endforelse
            </ul>
        </section>

        <section class="dash-panel" data-dash-paginate="5" data-paginate-items=".dash-list-item">
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-book-open"></i> Recent courses</h4>
                <a href="{{ route('admin.courses.index') }}" class="view-all">View all</a>
            </div>
            <ul class="dash-list">
                @forelse(($stats['recent_courses'] ?? []) as $course)
                    <li class="dash-list-item">
                        <span class="dash-list-icon i-violet"><i class="fa-solid fa-book"></i></span>
                        <div class="dash-list-body">
                            <p class="dash-list-title">{{ $course->title }}</p>
                            <p class="dash-list-sub">{{ $course->code ?? '' }} · {{ $course->program?->name ?? '' }}</p>
                        </div>
                        <div class="dash-list-meta">
                            <span class="dash-meta-chip {{ $course->status === 'published' ? 'm-green' : ($course->status === 'draft' ? 'm-amber' : 'm-gray') }}">{{ ucfirst($course->status ?? 'draft') }}</span>
                            <span class="dash-list-date">{{ $course->created_at?->diffForHumans() }}</span>
                        </div>
                    </li>
                @empty
                    <li class="dash-list-empty"><i class="fa-solid fa-book"></i> No courses yet</li>
                @endforelse
            </ul>
        </section>
    </div>

    {{-- ═══ ADMIN ANALYTICS OVERVIEW ═══ --}}
    <section class="dash-analytics">
        <div class="dash-panel-head">
            <h4><i class="fa-solid fa-chart-pie"></i> System Analytics</h4>
            <a href="{{ route('admin.analytics') }}" class="view-all"><i class="fa-solid fa-chart-simple"></i> Full analytics</a>
        </div>
        <div class="analytics-content">
            <div class="analytics-grid">
                <div class="analytics-card">
                    <div class="chart-card-head">
                        <div>
                            <h5><i class="fa-solid fa-user-plus"></i> Enrollment Status</h5>
                            <p class="chart-card-sub">Every enrollment record, grouped by status</p>
                        </div>
                    </div>

                    {{-- The doughnut alone cannot be checked: when every enrollment
                         is active it renders as one solid ring, and a legend listing
                         empty categories looks like a broken chart. The figures are
                         what the ring is built from, and they are rendered here
                         rather than only by script. --}}
                    @php
                        $enrollmentTotal = (int) ($enrollmentBreakdown['total'] ?? 0);
                        $enrollmentColours = [
                            'active' => '#34d399',
                            'pending' => '#fbbf24',
                            'completed' => '#62c9f5',
                            'dropped' => '#fb7185',
                        ];
                    @endphp

                    <p id="adminEnrollmentSummary" style="margin:0 0 10px;font-size:.78rem;color:var(--dash-muted,#9eafca);">
                        @if($enrollmentTotal === 0)
                            Nothing to chart until students are enrolled.
                        @else
                            {{ $enrollmentTotal }} {{ $enrollmentTotal === 1 ? 'enrollment' : 'enrollments' }}
                        @endif
                    </p>

                    <div id="adminEnrollmentChart" class="chart-container" data-chart-label="Enrollment status breakdown"
                         data-enrollment-total="{{ $enrollmentTotal }}"
                         @foreach(['active', 'pending', 'completed', 'dropped'] as $enrollmentStatus)
                             data-enrollment-{{ $enrollmentStatus }}="{{ (int) ($enrollmentBreakdown[$enrollmentStatus] ?? 0) }}"
                         @endforeach>
                        @if($enrollmentTotal === 0)
                            <div class="chart-placeholder">
                                <i class="fa-solid fa-user-plus"></i>
                                <p>No enrollments yet</p>
                            </div>
                        @else
                            <div class="chart-placeholder"><i class="fa-solid fa-chart-pie"></i><p>Loading…</p></div>
                        @endif
                    </div>

                    @if($enrollmentTotal > 0)
                        <ul id="adminEnrollmentLegend" class="chart-legend">
                            @foreach(['active' => 'Active', 'pending' => 'Pending', 'completed' => 'Completed', 'dropped' => 'Dropped'] as $enrollmentKey => $enrollmentLabel)
                                @php $enrollmentCount = (int) ($enrollmentBreakdown[$enrollmentKey] ?? 0); @endphp
                                <li class="chart-legend-item">
                                    <span class="chart-swatch" style="background:{{ $enrollmentColours[$enrollmentKey] }};"></span>
                                    <span>{{ $enrollmentLabel }}</span>
                                    <strong>{{ $enrollmentCount }}</strong>
                                    <span class="chart-legend-pct">{{ round($enrollmentCount / $enrollmentTotal * 100) }}%</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
                <div class="analytics-card">
                    <div class="chart-card-head">
                        <div>
                            <h5><i class="fa-solid fa-book"></i> Courses by Status</h5>
                            <p class="chart-card-sub">Published, draft and archived courses</p>
                        </div>
                    </div>
                    <div id="adminCoursesChart" class="chart-container" data-chart-label="Courses by status">
                        <div class="chart-placeholder"><i class="fa-solid fa-chart-bar"></i><p>Loading…</p></div>
                    </div>
                </div>
                <div class="analytics-card">
                    <div class="chart-card-head">
                        <div>
                            <h5><i class="fa-solid fa-users"></i> Users by Role</h5>
                            <p class="chart-card-sub">All four roles, including AA Staff</p>
                        </div>
                    </div>
                    <div id="adminUsersChart" class="chart-container" data-chart-label="Users by role">
                        <div class="chart-placeholder"><i class="fa-solid fa-chart-pie"></i><p>Loading…</p></div>
                    </div>
                </div>
                <div class="analytics-card">
                    <div class="chart-card-head">
                        <div>
                            <h5><i class="fa-solid fa-clipboard-check"></i> Attendance Overview</h5>
                            <p class="chart-card-sub">All attendance records, including excused</p>
                        </div>
                    </div>
                    <div id="adminAttendanceChart" class="chart-container" data-chart-label="Attendance overview">
                        <div class="chart-placeholder"><i class="fa-solid fa-chart-pie"></i><p>Loading…</p></div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    @vite('resources/js/charts.js')
    <script>
        // Auto-refresh admin stat tiles every 30s
        setInterval(async () => {
            try {
                const response = await fetch('{{ route('admin.dashboard.real-time-stats') }}');
                if (!response.ok) throw new Error('Bad status: ' + response.status);
                const data = await response.json();
                if (data.success && data.data) {
                    const tiles = {
                        'admin-stat-students': data.data.total_students,
                        'admin-stat-instructors': data.data.total_instructors,
                        'admin-stat-enrollments': data.data.active_enrollments,
                    };
                    for (const [id, value] of Object.entries(tiles)) {
                        const el = document.getElementById(id);
                        if (el && value !== undefined && value !== null) {
                            el.textContent = String(value);
                        }
                    }
                }
            } catch (error) {
                console.error('Error fetching admin real-time stats:', error);
            }
        }, 30000);

        // Admin analytics charts
        let adminCharts = {};
        function destroyAdminChart(id) {
            if (adminCharts[id]) { adminCharts[id].destroy(); delete adminCharts[id]; }
        }

        // Palette-safe chart text colours. These are the exact values the
        // --dash-* tokens already hold for each theme (dark default / light
        // mode), so charts stay readable after the theme flip without
        // introducing any new colour.
        const isLightTheme = document.body.classList.contains('light-mode');
        const CHART_TICK = isLightTheme ? '#5f708c' : '#98a7c4';
        const CHART_TEXT = isLightTheme ? '#16233c' : '#c7d4ec';
        const CHART_GRID = isLightTheme ? 'rgba(31,52,88,.12)' : 'rgba(153,174,214,.12)';
        const CHART_SLICE_BORDER = isLightTheme ? '#ffffff' : '#151c2c';
        function chartPalette() { return LMSCharts.palette(); }

        function adminChartOptions() {
            const options = {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '66%',
                plugins: {
                    legend: { position: 'bottom' },
                    tooltip: {
                        callbacks: {
                            label: (c) => {
                                const total = c.dataset.data.reduce((sum, value) => sum + Number(value || 0), 0);
                                const value = Number(c.parsed || 0);
                                const share = total > 0 ? Math.round((value / total) * 100) : 0;
                                return ` ${c.label}: ${value} (${share}%)`;
                            },
                        },
                    },
                },
            };

            return window.LMSCharts ? LMSCharts.baseOptions(options) : options;
        }

        document.addEventListener('DOMContentLoaded', function() {
            fetch('{{ route('admin.dashboard.analytics-json') }}')
                .then(r => r.json())
                .then(res => {
                    if (!res.success) throw new Error(res.error || 'Failed');
                    const d = res.data;
                    const palette = chartPalette();

                    // Enrollment doughnut
                    const ec = document.getElementById('adminEnrollmentChart');
                    const summary = document.getElementById('adminEnrollmentSummary');
                    const legend = document.getElementById('adminEnrollmentLegend');

                    const ENROLLMENT_COLOURS = {
                        active: palette.green, pending: palette.amber,
                        completed: palette.cyan, dropped: palette.rose
                    };

                    const statusCounts = [
                        { key: 'active', label: 'Active' },
                        { key: 'pending', label: 'Pending' },
                        { key: 'completed', label: 'Completed' },
                        { key: 'dropped', label: 'Dropped' }
                    ].map(function (s) {
                        return Object.assign({}, s, { count: Number(d.enrollment[s.key] || 0) });
                    });

                    const enrollmentTotal = Number(d.enrollment.total || 0);

                    // Publish the figures on the page itself so the rendered card
                    // states them, not just the chart.
                    ec.dataset.enrollmentTotal = enrollmentTotal;
                    statusCounts.forEach(function (s) {
                        ec.dataset['enrollment' + s.key.charAt(0).toUpperCase() + s.key.slice(1)] = s.count;
                    });

                    if (enrollmentTotal === 0) {
                        // An empty doughnut reads as a broken chart. Say what it means.
                        ec.innerHTML = '<div class="chart-placeholder">'
                            + '<i class="fa-solid fa-user-plus"></i><p>No enrollments yet</p></div>';
                        if (summary) summary.textContent = 'Nothing to chart until students are enrolled.';
                        if (legend) legend.innerHTML = '';
                        destroyAdminChart('adminEnrollmentChart');
                    } else {
                        if (summary) {
                            summary.textContent = enrollmentTotal
                                + (enrollmentTotal === 1 ? ' enrollment' : ' enrollments');
                        }

                        if (legend) {
                            legend.innerHTML = statusCounts.map(function (s) {
                                const pct = Math.round((s.count / enrollmentTotal) * 100);
                                return '<li class="chart-legend-item">'
                                    + '<span class="chart-swatch" style="background:' + ENROLLMENT_COLOURS[s.key] + ';"></span>'
                                    + '<span>' + s.label + '</span>'
                                    + '<strong>' + s.count + '</strong>'
                                    + '<span class="chart-legend-pct">' + pct + '%</span>'
                                    + '</li>';
                            }).join('');
                        }

                        ec.innerHTML = '<canvas id="adminEnrollCanvas"></canvas>';
                        destroyAdminChart('adminEnrollmentChart');
                        adminCharts['adminEnrollmentChart'] = new Chart(document.getElementById('adminEnrollCanvas'), {
                            type: 'doughnut',
                            data: {
                                labels: statusCounts.map(function (s) { return s.label; }),
                                datasets: [{
                                    data: statusCounts.map(function (s) { return s.count; }),
                                    backgroundColor: statusCounts.map(function (s) { return ENROLLMENT_COLOURS[s.key]; }),
                                    borderColor: CHART_SLICE_BORDER, borderWidth: 2
                                }]
                            },
                            options: adminChartOptions()
                        });
                    }

                    // Courses by status bar
                    const cc = document.getElementById('adminCoursesChart');
                    cc.innerHTML = '<canvas id="adminCoursesCanvas"></canvas>';
                    destroyAdminChart('adminCoursesChart');
                    adminCharts['adminCoursesChart'] = new Chart(document.getElementById('adminCoursesCanvas'), {
                        type: 'bar',
                        data: {
                            labels: ['Published', 'Draft', 'Archived'],
                            datasets: [{ label: 'Courses',
                                data: [d.courses_by_status.published, d.courses_by_status.draft, d.courses_by_status.archived],
                                backgroundColor: [LMSCharts.alpha(palette.green, .6), LMSCharts.alpha(palette.amber, .6), LMSCharts.alpha(palette.slate, .6)],
                                borderColor: [palette.green, palette.amber, palette.slate], borderWidth: 1, borderRadius: 6, maxBarThickness: 50 }]
                        },
                        options: {
                            responsive: true, maintainAspectRatio: false,
                            plugins: { legend: { display: false } },
                            scales: {
                                y: { beginAtZero: true, ticks: { precision: 0, color: CHART_TICK }, grid: { color: CHART_GRID } },
                                x: { grid: { display: false }, ticks: { color: CHART_TEXT } }
                            }
                        }
                    });

                    // Users by role doughnut — all four roles, AA Staff included.
                    const uc = document.getElementById('adminUsersChart');
                    uc.innerHTML = '<canvas id="adminUsersCanvas"></canvas>';
                    destroyAdminChart('adminUsersChart');
                    adminCharts['adminUsersChart'] = new Chart(document.getElementById('adminUsersCanvas'), {
                        type: 'doughnut',
                        data: {
                            labels: ['Admins', 'Faculty', 'Students', 'AA Staff'],
                            datasets: [{ data: [
                                d.users_by_role.admins,
                                d.users_by_role.instructors,
                                d.users_by_role.students,
                                d.users_by_role.aa_staff
                            ],
                                backgroundColor: [palette.cyan, palette.purple, palette.green, palette.amber], borderColor: CHART_SLICE_BORDER, borderWidth: 2 }]
                        },
                        options: adminChartOptions()
                    });

                    // Attendance doughnut
                    const ac = document.getElementById('adminAttendanceChart');
                    ac.innerHTML = '<canvas id="adminAttendCanvas"></canvas>';
                    destroyAdminChart('adminAttendanceChart');
                    adminCharts['adminAttendanceChart'] = new Chart(document.getElementById('adminAttendCanvas'), {
                        type: 'doughnut',
                        data: {
                            labels: ['Present', 'Late', 'Absent', 'Excused'],
                            datasets: [{ data: [
                                d.attendance.present,
                                d.attendance.late,
                                d.attendance.absent,
                                d.attendance.excused
                            ],
                                backgroundColor: [palette.green, palette.amber, palette.rose, palette.slate], borderColor: CHART_SLICE_BORDER, borderWidth: 2 }]
                        },
                        options: adminChartOptions()
                    });
                })
                .catch(err => console.error('Admin analytics error:', err));
        });
    </script>

</div>
@endsection
