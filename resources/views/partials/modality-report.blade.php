@php
    $activeFilters = array_filter($filters, fn ($value) => $value !== null && $value !== '');
    $exportUrl = $exportRoute
        ? $exportRoute.(count($activeFilters) ? '?'.http_build_query($activeFilters) : '')
        : null;
    $pct = fn ($value) => number_format((float) $value, 1).'%';
@endphp

<style>
    .modality-page .modality-filters {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(175px, 1fr));
        gap: 12px;
        align-items: end;
    }
    .modality-page .modality-filters .form-field { margin: 0; min-width: 0; }
    .modality-page .modality-filters label {
        display: block;
        margin-bottom: 5px;
        color: var(--dash-muted, #98a7c4);
        font-size: .68rem;
        font-weight: 750;
        letter-spacing: .04em;
        text-transform: uppercase;
    }
    .modality-page .modality-filters select,
    .modality-page .modality-filters input {
        width: 100%;
        min-height: 38px;
        padding: 8px 10px;
        color: var(--dash-text, #e7eefc);
        background: var(--dash-bg, #0d1424);
        border: 1px solid var(--dash-line, rgba(153, 174, 214, .16));
        border-radius: 9px;
        font-size: .8rem;
    }
    .modality-page .modality-filter-actions {
        display: flex;
        gap: 8px;
        align-items: center;
        flex-wrap: wrap;
    }
    .modality-page .modality-filter-actions .btn { min-height: 38px; }
    .modality-page .modality-chart { height: 300px; position: relative; }
    .modality-page .modality-table-note {
        margin: 0;
        padding: 0 16px 14px;
        color: var(--dash-muted, #98a7c4);
        font-size: .7rem;
    }
    .modality-page .modality-formula {
        margin: 0;
        padding: 12px 16px;
        border-top: 1px solid var(--dash-line, rgba(153, 174, 214, .12));
        color: var(--dash-muted, #98a7c4);
        font-size: .72rem;
        line-height: 1.55;
    }
    .modality-page .modality-formula code {
        color: var(--dash-cyan, #62c9f5);
        font-size: .72rem;
    }
    @media print {
        .sidebar, .topbar, .sidebar-overlay, .page-actions,
        .modality-filters, .modality-print-hide, .user-hero-actions,
        .toast, .notification-bell { display: none !important; }
        .main { margin-left: 0 !important; }
        .content { padding: 0 !important; background: #fff !important; }
        .modality-page { color: #111 !important; }
        .modality-page .dash-panel,
        .modality-page .user-stat-card {
            break-inside: avoid;
            box-shadow: none !important;
            border: 1px solid #ccc !important;
            background: #fff !important;
        }
    }
</style>

<div class="user-page modality-page">
    <x-user-page-header
        title="F2F vs Online Learning Modality"
        subtitle="Completed session mix computed from the class session ledger — cancelled sessions are excluded."
        icon="fa-people-arrows"
        kicker="{{ $scopeLabel }}"
    >
        <x-slot name="meta">
            <span class="live-dot"></span>
            <span>{{ $summary['total'] }} completed {{ \Illuminate\Support\Str::plural('session', $summary['total']) }}</span>
            <span>·</span>
            <span>{{ $pct($summary['f2f_percentage']) }} F2F · {{ $pct($summary['online_percentage']) }} Online</span>
        </x-slot>
        <x-slot name="actions">
            @if($canExport && $exportUrl)
                <a href="{{ $exportUrl }}" class="btn btn-primary">
                    <i class="fa-solid fa-file-export"></i> Export CSV
                </a>
            @endif
            <button type="button" class="btn btn-secondary modality-print-hide" onclick="window.print()">
                <i class="fa-solid fa-print"></i> Print
            </button>
        </x-slot>
    </x-user-page-header>

    <div class="user-stat-grid">
        <x-user-stat-card
            label="Face-to-Face Share"
            value="{{ $pct($summary['f2f_percentage']) }}"
            icon="fa-building-columns"
            trend="{{ $summary['f2f'] }} of {{ $summary['total'] }} completed sessions"
            footer="Completed F2F sessions"
        />
        <x-user-stat-card
            label="Online Share"
            value="{{ $pct($summary['online_percentage']) }}"
            icon="fa-wifi"
            trend="{{ $summary['online'] }} of {{ $summary['total'] }} completed sessions"
            footer="Completed online sessions"
        />
        <x-user-stat-card
            label="Completed Sessions"
            value="{{ $summary['total'] }}"
            icon="fa-calendar-check"
            trend="Cancelled sessions excluded"
            footer="No double-counted meetings"
        />
        <x-user-stat-card
            label="F2F / Online"
            value="{{ $summary['f2f'] }} / {{ $summary['online'] }}"
            icon="fa-scale-balanced"
            trend="Session count split"
            footer="Derived from the session ledger"
        />
    </div>

    <section class="dash-panel" style="margin-bottom:18px">
        <div class="dash-panel-head">
            <h4><i class="fa-solid fa-filter"></i> Filters</h4>
            <span class="panel-count">{{ count($activeFilters) }} active</span>
        </div>
        <form method="GET" action="{{ $indexRoute }}" class="modality-filters" data-filter-form style="padding:16px">
            <div class="form-field">
                <label for="academic_year">Academic year</label>
                <select id="academic_year" name="academic_year">
                    <option value="">All years</option>
                    @foreach($options['academic_years'] as $year)
                        <option value="{{ $year }}" @selected(($filters['academic_year'] ?? '') === $year)>{{ $year }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-field">
                <label for="semester">Semester</label>
                <select id="semester" name="semester">
                    <option value="">All semesters</option>
                    @foreach($options['semesters'] as $semester)
                        <option value="{{ $semester }}" @selected(($filters['semester'] ?? '') === $semester)>{{ $semester }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-field">
                <label for="academic_period_id">Academic period</label>
                <select id="academic_period_id" name="academic_period_id">
                    <option value="">All periods</option>
                    @foreach($options['periods'] as $period)
                        <option value="{{ $period->id }}" @selected((string) ($filters['academic_period_id'] ?? '') === (string) $period->id)>{{ $period->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-field">
                <label for="department_id">Department</label>
                <select id="department_id" name="department_id">
                    <option value="">All departments</option>
                    @foreach($options['departments'] as $department)
                        <option value="{{ $department->id }}" @selected((string) ($filters['department_id'] ?? '') === (string) $department->id)>{{ $department->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-field">
                <label for="program_id">Program</label>
                <select id="program_id" name="program_id">
                    <option value="">All programs</option>
                    @foreach($options['programs'] as $program)
                        <option value="{{ $program->id }}" @selected((string) ($filters['program_id'] ?? '') === (string) $program->id)>{{ $program->code }} — {{ $program->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-field">
                <label for="year_level">Year level</label>
                <select id="year_level" name="year_level">
                    <option value="">All year levels</option>
                    @foreach($options['year_levels'] as $yearLevel)
                        <option value="{{ $yearLevel }}" @selected(($filters['year_level'] ?? '') === $yearLevel)>{{ $yearLevel }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-field">
                <label for="section_id">Section</label>
                <select id="section_id" name="section_id">
                    <option value="">All sections</option>
                    @foreach($options['sections'] as $section)
                        <option value="{{ $section->id }}" @selected((string) ($filters['section_id'] ?? '') === (string) $section->id)>{{ $section->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-field">
                <label for="course_id">Subject</label>
                <select id="course_id" name="course_id">
                    <option value="">All subjects</option>
                    @foreach($options['subjects'] as $subject)
                        <option value="{{ $subject->id }}" @selected((string) ($filters['course_id'] ?? '') === (string) $subject->id)>{{ $subject->code }} — {{ $subject->title }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-field">
                <label for="instructor_id">Teacher</label>
                <select id="instructor_id" name="instructor_id">
                    <option value="">All teachers</option>
                    @foreach($options['teachers'] as $teacher)
                        <option value="{{ $teacher->id }}" @selected((string) ($filters['instructor_id'] ?? '') === (string) $teacher->id)>{{ trim($teacher->first_name.' '.$teacher->last_name) }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-field">
                <label for="modality">Modality</label>
                <select id="modality" name="modality">
                    <option value="">F2F &amp; Online</option>
                    <option value="f2f" @selected(($filters['modality'] ?? '') === 'f2f')>Face-to-Face only</option>
                    <option value="online" @selected(($filters['modality'] ?? '') === 'online')>Online only</option>
                </select>
            </div>

            <div class="form-field">
                <label for="date_from">From date</label>
                <input id="date_from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}">
            </div>

            <div class="form-field">
                <label for="date_to">To date</label>
                <input id="date_to" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}">
            </div>

            <div class="modality-filter-actions">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>
                <a href="{{ $indexRoute }}" class="btn btn-secondary"><i class="fa-solid fa-rotate-left"></i> Reset</a>
            </div>
        </form>
    </section>

    <div class="dash-grid">
        <section class="dash-panel">
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-chart-pie"></i> Modality share</h4>
                <span class="panel-count">{{ $summary['total'] }}</span>
            </div>
            <div id="modalityDoughnut" class="modality-chart" data-chart-label="Face-to-face versus online completed sessions"></div>
            <p class="modality-formula">
                <code>F2F % = completed F2F ÷ (completed F2F + completed online) × 100</code><br>
                Cancelled sessions are excluded. A session is counted once through its unique ledger key.
            </p>
        </section>

        <section class="dash-panel">
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-chart-column"></i> Sessions by month</h4>
                <span class="panel-count">{{ count($summary['by_month']) }} months</span>
            </div>
            <div id="modalityTrend" class="modality-chart" data-chart-label="Completed sessions by month and modality"></div>
            <p class="modality-table-note">Stacked by modality. Months with no completed sessions are omitted.</p>
        </section>
    </div>

    <div class="dash-grid">
        <section class="dash-panel">
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-book"></i> By subject</h4>
                <span class="panel-count">{{ count($summary['by_subject']) }}</span>
            </div>
            <div class="table-responsive">
                <table class="crud-table">
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th style="text-align:center">F2F</th>
                            <th style="text-align:center">Online</th>
                            <th style="text-align:center">Total</th>
                            <th style="text-align:center">F2F %</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($summary['by_subject'] as $row)
                            <tr>
                                <td>{{ $row['label'] }}</td>
                                <td style="text-align:center">{{ $row['f2f'] }}</td>
                                <td style="text-align:center">{{ $row['online'] }}</td>
                                <td style="text-align:center">{{ $row['total'] }}</td>
                                <td style="text-align:center">{{ $pct($row['f2f_percentage']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" style="text-align:center;padding:24px">No completed sessions match the filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="dash-panel">
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-building"></i> By department</h4>
                <span class="panel-count">{{ count($summary['by_department']) }}</span>
            </div>
            <div class="table-responsive">
                <table class="crud-table">
                    <thead>
                        <tr>
                            <th>Department</th>
                            <th style="text-align:center">F2F</th>
                            <th style="text-align:center">Online</th>
                            <th style="text-align:center">Total</th>
                            <th style="text-align:center">Online %</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($summary['by_department'] as $row)
                            <tr>
                                <td>{{ $row['label'] }}</td>
                                <td style="text-align:center">{{ $row['f2f'] }}</td>
                                <td style="text-align:center">{{ $row['online'] }}</td>
                                <td style="text-align:center">{{ $row['total'] }}</td>
                                <td style="text-align:center">{{ $pct($row['online_percentage']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" style="text-align:center;padding:24px">No completed sessions match the filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <script type="application/json" id="modalityChartData">{!! json_encode($chartData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
</div>

@vite('resources/js/charts.js')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var payload = document.getElementById('modalityChartData');
    if (!payload || !window.LMSCharts) return;

    var data = JSON.parse(payload.textContent || '{}');
    var palette = LMSCharts.palette();
    var doughnut = document.getElementById('modalityDoughnut');
    var trend = document.getElementById('modalityTrend');

    if (!data.total) {
        LMSCharts.empty(doughnut, {
            message: 'No completed sessions yet',
            hint: 'Record attendance as F2F/Online, or complete a virtual class.',
            icon: 'fa-calendar-xmark'
        });
    } else {
        LMSCharts.mount(doughnut, {
            type: 'doughnut',
            data: {
                labels: ['Face-to-Face', 'Online'],
                datasets: [{
                    data: [data.f2f, data.online],
                    backgroundColor: [palette.green, palette.cyan],
                    borderWidth: 2
                }]
            },
            options: LMSCharts.baseOptions({
                cutout: '66%',
                plugins: {
                    legend: { position: 'bottom' },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                var share = data.total ? Math.round((ctx.parsed / data.total) * 100) : 0;
                                return ' ' + ctx.label + ': ' + ctx.parsed + ' (' + share + '%)';
                            }
                        }
                    }
                }
            })
        });
    }

    if (!data.months || !data.months.length) {
        LMSCharts.empty(trend, {
            message: 'No monthly sessions to chart',
            hint: 'Completed sessions will appear here once recorded.',
            icon: 'fa-chart-column'
        });
    } else {
        LMSCharts.mount(trend, {
            type: 'bar',
            data: {
                labels: data.months,
                datasets: [
                    {
                        label: 'Face-to-Face',
                        data: data.monthF2f,
                        backgroundColor: LMSCharts.alpha(palette.green, .68),
                        borderColor: palette.green,
                        borderWidth: 1,
                        borderRadius: 4,
                        maxBarThickness: 42
                    },
                    {
                        label: 'Online',
                        data: data.monthOnline,
                        backgroundColor: LMSCharts.alpha(palette.cyan, .68),
                        borderColor: palette.cyan,
                        borderWidth: 1,
                        borderRadius: 4,
                        maxBarThickness: 42
                    }
                ]
            },
            options: LMSCharts.baseOptions({
                scales: {
                    x: { stacked: true, grid: { display: false } },
                    y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } }
                },
                plugins: { legend: { position: 'bottom' } }
            })
        });
    }
});
</script>
