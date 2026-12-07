@extends('layouts.admin-sms')

@section('title', 'LMS Analytics')
@php
    $activeNav = 'analytics';
    $pageTitle = 'LMS Analytics Dashboard';
    $pageIcon = '<i class="fa-solid fa-chart-line"></i>';
@endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title">
            <i class="fa-solid fa-chart-line"></i>
            LMS Analytics Dashboard
        </h2>
        <div style="display: flex; gap: 8px;">
            <select id="periodFilter" onchange="updateAnalytics()" style="padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px;">
                <option value="7">Last 7 Days</option>
                <option value="30" selected>Last 30 Days</option>
                <option value="90">Last 90 Days</option>
                <option value="365">Last Year</option>
            </select>
            <button type="button" onclick="exportAnalytics()" class="btn-add" style="display: inline-flex; align-items: center; padding: 8px 16px; border-radius: 6px; cursor: pointer;">
                <i class="fa-solid fa-download"></i> Export
            </button>
        </div>
    </div>
@endsection

@section('content')
    <!-- Overview Stats -->
    <div class="info-row">
        <x-sms-info-card
            label="Total Students"
            :amount="$stats['total_students']"
            icon="fa-solid fa-users"
        />
        <x-sms-info-card
            label="Published Courses"
            :amount="$stats['published_courses']"
            icon="fa-solid fa-book"
        />
        <x-sms-info-card
            label="Completion Rate"
            :name="number_format($stats['completion_rate'], 1) . '%'"
            icon="fa-solid fa-graduation-cap"
        />
        <x-sms-info-card
            label="Avg Grade"
            :name="number_format($stats['average_grade'], 1) . '%'"
            icon="fa-solid fa-chart-bar"
        />
    </div>

    <!-- Learning Analytics -->
    <div class="form-card">
        <h3><i class="fa-solid fa-chart-line"></i> Learning Analytics</h3>
        
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 14px; margin-top: 16px;">
            <div class="clean-kpi-card" style="border-left: 4px solid #3b82f6;">
                <div style="font-size: 0.78rem; color: var(--dash-muted, #94a3b8); font-weight: 700; text-transform: uppercase; letter-spacing: .05em; margin-bottom: 6px;">Avg. Completion Time</div>
                <div style="font-size: 1.65rem; font-weight: 800;">{{ number_format($stats['learning_analytics']['average_time_to_complete'], 1) }} days</div>
            </div>

            <div class="clean-kpi-card" style="border-left: 4px solid #ec4899;">
                <div style="font-size: 0.78rem; color: var(--dash-muted, #94a3b8); font-weight: 700; text-transform: uppercase; letter-spacing: .05em; margin-bottom: 6px;">Student Retention</div>
                <div style="font-size: 1.65rem; font-weight: 800;">{{ number_format($stats['learning_analytics']['student_retention_rate'], 1) }}%</div>
            </div>

            <div class="clean-kpi-card" style="border-left: 4px solid #0ea5e9;">
                <div style="font-size: 0.78rem; color: var(--dash-muted, #94a3b8); font-weight: 700; text-transform: uppercase; letter-spacing: .05em; margin-bottom: 6px;">Most Popular Course</div>
                <div style="font-size: 1.05rem; font-weight: 800;">{{ $stats['learning_analytics']['most_popular_courses'][0]['title'] ?? 'N/A' }}</div>
                <div style="font-size: 0.78rem; color: var(--dash-muted, #94a3b8); margin-top: 4px;">{{ $stats['learning_analytics']['most_popular_courses'][0]['enrollments'] ?? 0 }} enrollments</div>
            </div>

            <div class="clean-kpi-card" style="border-left: 4px solid #10b981;">
                <div style="font-size: 0.78rem; color: var(--dash-muted, #94a3b8); font-weight: 700; text-transform: uppercase; letter-spacing: .05em; margin-bottom: 6px;">Top Program</div>
                <div style="font-size: 1.05rem; font-weight: 800;">{{ collect($stats['learning_analytics']['completion_by_program'])->sortByDesc('rate')->first()['name'] ?? 'N/A' }}</div>
                <div style="font-size: 0.78rem; color: var(--dash-muted, #94a3b8); margin-top: 4px;">{{ number_format(collect($stats['learning_analytics']['completion_by_program'])->sortByDesc('rate')->first()['rate'] ?? 0, 1) }}&percnt; completion</div>
            </div>
        </div>
    </div>

    <!-- Engagement Metrics -->
    <div class="form-card">
        <h3><i class="fa-solid fa-users"></i> Engagement Metrics</h3>
        
        @php
            // Flatten the nested payload once with safe defaults. A missing key
            // here used to throw an ErrorException and 500 the whole dashboard.
            $engagement = array_merge([
                'daily_active_users' => [],
                'content_consumption' => [],
                'virtual_class_attendance' => [],
            ], $stats['engagement_metrics'] ?? []);

            $consumption = array_merge([
                'total_lessons_viewed' => 0,
                'total_videos_watched' => 0,
                'average_lesson_completion' => 0,
            ], $engagement['content_consumption']);

            $vClassAttendance = array_merge([
                'total_classes' => 0,
                'average_attendance' => 0,
                'attendance_rate' => 0,
            ], $engagement['virtual_class_attendance']);

            $dailyActive = $engagement['daily_active_users'] ?: [];
        @endphp

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-top: 16px;">
            <div class="clean-subcard" style="text-align: center; padding: 20px;">
                <div style="font-size: 1.9rem; font-weight: 800; color: #3b82f6;">{{ number_format($consumption['total_lessons_viewed']) }}</div>
                <div style="font-size: 0.84rem; color: var(--dash-muted, #94a3b8); margin-top: 4px;">Lessons Completed</div>
            </div>

            <div class="clean-subcard" style="text-align: center; padding: 20px;">
                <div style="font-size: 1.9rem; font-weight: 800; color: #10b981;">{{ number_format($consumption['total_videos_watched']) }}</div>
                <div style="font-size: 0.84rem; color: var(--dash-muted, #94a3b8); margin-top: 4px;">Videos Watched</div>
            </div>

            <div class="clean-subcard" style="text-align: center; padding: 20px;">
                <div style="font-size: 1.9rem; font-weight: 800; color: #f59e0b;">{{ number_format((float) $consumption['average_lesson_completion'], 1) }}%</div>
                <div style="font-size: 0.84rem; color: var(--dash-muted, #94a3b8); margin-top: 4px;">Avg. Lesson Progress</div>
            </div>

            <div class="clean-subcard" style="text-align: center; padding: 20px;">
                <div style="font-size: 1.9rem; font-weight: 800; color: #a78bfa;">{{ number_format((float) $vClassAttendance['attendance_rate'], 1) }}%</div>
                <div style="font-size: 0.84rem; color: var(--dash-muted, #94a3b8); margin-top: 4px;">Class Attendance</div>
                <div style="font-size: 0.74rem; color: var(--dash-muted, #94a3b8); margin-top: 2px;">
                    across {{ number_format($vClassAttendance['total_classes']) }} virtual class{{ (int) $vClassAttendance['total_classes'] === 1 ? '' : 'es' }}
                </div>
            </div>
        </div>

        <!-- Daily Active Users Chart -->
        <div style="margin-top: 24px;">
            <h4 style="margin-bottom: 12px;">Daily Active Users (Last 30 Days)</h4>
            @php
                // max() throws on an empty array, and the peak is the same for
                // every bar, so resolve it once instead of inside the loop.
                $dauMax = $dailyActive ? max(array_map('intval', array_values($dailyActive))) : 0;
            @endphp

            @if ($dailyActive)
                <div id="dailyActiveUsersChart" class="clean-subcard" style="height: 280px; display: flex; align-items: flex-end; padding: 24px 20px 38px; gap: 4px;">
                    @foreach ($dailyActive as $date => $count)
                        @php
                            $count = (int) $count;
                            $dauHeight = $dauMax > 0 ? max(round(($count / $dauMax) * 100, 1), 2) : 2;
                        @endphp
                        <div style="flex: 1; background: {{ $count > 0 ? '#3b82f6' : 'rgba(148,163,184,.25)' }}; border-radius: 4px 4px 0 0; transition: height 0.3s; position: relative; height: {{ $dauHeight }}&percnt;;"
                             title="{{ \Carbon\Carbon::parse($date)->format('M d, Y') }}: {{ $count }} user{{ $count === 1 ? '' : 's' }}">
                            <div style="position: absolute; bottom: -22px; left: 50%; transform: translateX(-50%); font-size: 0.65rem; color: var(--dash-muted, #94a3b8); white-space: nowrap;">
                                {{ \Carbon\Carbon::parse($date)->format('M d') }}
                            </div>
                            @if ($count > 0)
                                <div style="position: absolute; top: -20px; left: 50%; transform: translateX(-50%); font-size: 0.7rem; font-weight: 700; color: #60a5fa;">
                                    {{ $count }}
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @else
                <div class="clean-subcard" style="padding: 36px; text-align: center; color: var(--dash-muted, #94a3b8);">
                    <i class="fa-solid fa-chart-column" style="font-size: 1.8rem; margin-bottom: 8px; display: block;"></i>
                    No login activity recorded yet
                </div>
            @endif
        </div>
    </div>

    <!-- Performance Trends -->
    <div class="form-card">
        <h3><i class="fa-solid fa-chart-bar"></i> Performance Trends</h3>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 24px; margin-top: 16px;">
            <!-- Grade Distribution -->
            <div>
                <h4 style="margin-bottom: 12px;">Grade Distribution</h4>
                <div style="display: flex; flex-direction: column; gap: 8px;">
                    @foreach(['A' => '#10b981', 'B' => '#22c55e', 'C' => '#eab308', 'D' => '#f97316', 'F' => '#ef4444'] as $grade => $color)
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <span style="width: 30px; font-weight: 700;">{{ $grade }}</span>
                            <div style="flex: 1; height: 22px; background: rgba(148,163,184,.16); border-radius: 6px; overflow: hidden;">
                                <div style="height: 100%; background: {{ $color }}; width: {{ 
                                    ($stats['performance_trends']['grade_distribution'][strtolower($grade)] ?? 0) / max(array_sum($stats['performance_trends']['grade_distribution']), 1) * 100 
                                }}&percnt;; transition: width 0.5s ease;"></div>
                            </div>
                            <span style="width: 50px; text-align: right; font-size: 0.85rem; color: var(--dash-muted, #94a3b8);">{{ $stats['performance_trends']['grade_distribution'][strtolower($grade)] ?? 0 }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- Improvement Rate -->
            <div>
                <h4 style="margin-bottom: 12px;">Monthly Improvement</h4>
                <div class="clean-subcard" style="text-align: center; padding: 24px; border-color: {{ $stats['performance_trends']['improvement_rate'] >= 0 ? 'rgba(16,185,129,.35)' : 'rgba(239,68,68,.35)' }}; background: {{ $stats['performance_trends']['improvement_rate'] >= 0 ? 'rgba(16,185,129,.12)' : 'rgba(239,68,68,.12)' }};">
                    <div style="font-size: 2.6rem; font-weight: 800; color: {{ $stats['performance_trends']['improvement_rate'] >= 0 ? '#10b981' : '#ef4444' }};">
                        {{ $stats['performance_trends']['improvement_rate'] >= 0 ? '+' : '' }}{{ number_format($stats['performance_trends']['improvement_rate'], 1) }}%
                    </div>
                    <div style="font-size: 0.86rem; color: var(--dash-muted, #94a3b8); margin-top: 8px;">
                        {{ $stats['performance_trends']['improvement_rate'] >= 0 ? 'Improvement' : 'Decline' }} vs last month
                    </div>
                </div>
            </div>
        </div>

        <!-- At-Risk Students -->
        <div style="margin-top: 24px;">
            <h4 style="margin-bottom: 12px;">At-Risk Students ({{ count($stats['performance_trends']['at_risk_students']) }})</h4>
            @if(!empty($stats['performance_trends']['at_risk_students']))
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 12px;">
                    @foreach($stats['performance_trends']['at_risk_students'] as $student)
                        <div class="clean-subcard" style="padding: 12px 14px; background: rgba(239,68,68,.1); border-color: rgba(239,68,68,.3); border-left: 4px solid #ef4444;">
                            <div style="font-weight: 700;">{{ $student['student']['name'] }}</div>
                            <div style="font-size: 0.82rem; color: var(--dash-muted, #94a3b8); margin-top: 4px;">{{ $student['student']['email'] }}</div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="clean-subcard" style="padding: 20px; text-align: center; color: var(--dash-muted, #94a3b8);">
                    <i class="fa-solid fa-check-circle" style="font-size: 1.6rem; margin-bottom: 6px; color: #10b981; display: block;"></i>
                    No at-risk students
                </div>
            @endif
        </div>

        <!-- Top Performers -->
        <div style="margin-top: 24px;">
            <h4 style="margin-bottom: 12px;">Top Performers</h4>
            @if(!empty($stats['performance_trends']['top_performers']))
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 12px;">
                    @foreach($stats['performance_trends']['top_performers'] as $performer)
                        <div class="clean-subcard" style="padding: 12px 14px; background: rgba(16,185,129,.1); border-color: rgba(16,185,129,.3); border-left: 4px solid #10b981;">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <div style="font-weight: 700;">{{ $performer['name'] }}</div>
                                <div style="font-size: 1.1rem; font-weight: 800; color: #10b981;">{{ number_format($performer['average_grade'], 1) }}%</div>
                            </div>
                            <div style="font-size: 0.82rem; color: var(--dash-muted, #94a3b8); margin-top: 4px;">{{ $performer['total_grades'] }} graded items</div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="clean-subcard" style="padding: 20px; text-align: center; color: var(--dash-muted, #94a3b8);">
                    No performance data available
                </div>
            @endif
        </div>
    </div>

    <!-- Course Performance -->
    <div class="form-card">
        <h3><i class="fa-solid fa-book"></i> Course Performance</h3>
        
        <div style="margin-top: 16px;">
            <h4 style="margin-bottom: 12px;">Most Popular Courses</h4>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Course</th>
                            <th style="text-align: center;">Enrollments</th>
                            <th style="text-align: center;">Completion Rate</th>
                            <th style="text-align: center;">Trend</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($stats['learning_analytics']['most_popular_courses'] as $course)
                            <tr>
                                <td style="font-weight: 600;">{{ $course['title'] }}</td>
                                <td style="text-align: center;">{{ $course['enrollments'] }}</td>
                                <td style="text-align: center;">
                                    @php
                                        $cr = $course['completion_rate'];
                                        $crBg = ($cr >= 70 ? 'rgba(16,185,129,.16)' : ($cr >= 50 ? 'rgba(245,158,11,.16)' : 'rgba(239,68,68,.16)'));
                                        $crFg = ($cr >= 70 ? '#10b981' : ($cr >= 50 ? '#f59e0b' : '#ef4444'));
                                    @endphp
                                    <span style="background: {{ $crBg }}; color: {{ $crFg }}; padding: 4px 12px; border-radius: 20px; font-size: 0.8rem; font-weight: 700;">
                                        {{ number_format($course['completion_rate'], 1) }}%
                                    </span>
                                </td>
                                <td style="text-align: center;">
                                    <i class="fa-solid fa-arrow-up" style="color: #10b981;"></i>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div style="margin-top: 24px;">
            <h4 style="margin-bottom: 12px;">Completion by Program</h4>
            <div style="display: flex; flex-wrap: wrap; gap: 14px;">
                @foreach($stats['learning_analytics']['completion_by_program'] as $program)
                    <div class="clean-subcard" style="flex: 1; min-width: 200px;">
                        <div style="font-weight: 700; margin-bottom: 8px;">{{ $program['name'] }}</div>
                        <div style="margin-bottom: 8px;">
                            <div style="background: rgba(148,163,184,.2); border-radius: 999px; height: 8px; overflow: hidden;">
                                <div style="background: #3b82f6; height: 100%; width: {{ $program['rate'] }}&percnt;;"></div>
                            </div>
                        </div>
                        <div style="display: flex; justify-content: space-between; font-size: 0.82rem; color: var(--dash-muted, #94a3b8);">
                            <span>{{ $program['completed'] }}/{{ $program['total'] }}</span>
                            <span>{{ number_format($program['rate'], 1) }}%</span>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <!-- System Health -->
    <div class="form-card">
        <h3><i class="fa-solid fa-server"></i> System Health</h3>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-top: 16px;">
            <div class="clean-subcard" style="text-align: center; padding: 20px;">
                <div style="font-size: 1.9rem; font-weight: 800; color: {{ $stats['database_status'] === 'healthy' ? '#10b981' : '#ef4444' }};">
                    {{ $stats['database_status'] === 'healthy' ? '✓' : '✗' }}
                </div>
                <div style="font-size: 0.84rem; color: var(--dash-muted, #94a3b8); margin-top: 4px;">Database</div>
            </div>

            <div class="clean-subcard" style="text-align: center; padding: 20px;">
                <div style="font-size: 1.9rem; font-weight: 800; color: #3b82f6;">{{ $stats['storage_usage']['percentage'] }}%</div>
                <div style="font-size: 0.84rem; color: var(--dash-muted, #94a3b8); margin-top: 4px;">Storage Used</div>
            </div>

            <div class="clean-subcard" style="text-align: center; padding: 20px;">
                <div style="font-size: 1.9rem; font-weight: 800; color: #10b981;">{{ $stats['total_notifications'] }}</div>
                <div style="font-size: 0.84rem; color: var(--dash-muted, #94a3b8); margin-top: 4px;">Notifications</div>
            </div>

            <div class="clean-subcard" style="text-align: center; padding: 20px;">
                <div style="font-size: 1.9rem; font-weight: 800; color: #f59e0b;">{{ $stats['unread_notifications'] }}</div>
                <div style="font-size: 0.84rem; color: var(--dash-muted, #94a3b8); margin-top: 4px;">Unread</div>
            </div>
        </div>
    </div>

    <script>
        function updateAnalytics() {
            const period = document.getElementById('periodFilter').value;
            // Reload page with period parameter
            window.location.href = `/admin/analytics?period=${period}`;
        }

        function exportAnalytics() {
            // Export analytics data
            const data = {
                period: document.getElementById('periodFilter').value,
                stats: @json($stats)
            };
            
            const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `lms_analytics_${new Date().toISOString().split('T')[0]}.json`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
        }

        // Animate charts on load
        document.addEventListener('DOMContentLoaded', function() {
            // Animate grade distribution bars
            const gradeBars = document.querySelectorAll('[style*="background: #"]');
            gradeBars.forEach(bar => {
                const width = bar.style.width;
                bar.style.width = '0%';
                setTimeout(() => {
                    bar.style.width = width;
                }, 100);
            });
        });
    </script>
@endsection