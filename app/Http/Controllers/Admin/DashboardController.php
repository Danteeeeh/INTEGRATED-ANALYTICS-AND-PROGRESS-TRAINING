<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AaSyncLog;
use App\Models\AcademicPeriod;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\ClassModel;
use App\Models\Course;
use App\Models\CourseCompletion;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeSubmission;
use App\Models\LessonProgress;
use App\Models\Notification;
use App\Models\Program;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Role;
use App\Models\User;
use App\Models\VirtualClass;
use App\Models\VirtualClassAttendee;
use App\Services\AaSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(AaSyncService $sync): View
    {
        // System-wide figures change slowly; rebuild at most every 5 minutes.
        // clearCache() and the AaSyncLog/GradeSubmission saved hooks in
        // AppServiceProvider forget this key when something relevant changes.
        $payload = Cache::remember('admin_dashboard', now()->addMinutes(5), function () use ($sync) {
            return $this->buildDashboardPayload($sync);
        });

        // Compute live integration health outside the 5-min cache so status dots stay accurate.
        $livekitReady = false;
        try {
            $livekitReady = app(\App\Services\LiveKitTokenService::class)->isConfigured();
        } catch (\Throwable) {
        }

        $aiReady = false;
        try {
            $aiCfg = app(\App\Services\AiLlmClient::class)->resolveConfig();
            $aiReady = (bool) ($aiCfg['configured'] ?? false);
        } catch (\Throwable) {
        }

        $payload['integrationHealth'] = [
            'aa_sync' => (bool) ($payload['stats']['aa_sync_connected'] ?? false),
            'livekit' => $livekitReady,
            'registrar_token' => filled(config('curriculum_sync.registrar_export_token')),
            'ai_api' => $aiReady,
        ];

        return view('admin.dashboard', $payload);
    }

    protected function buildDashboardPayload(AaSyncService $sync): array
    {
        $currentPeriod = AcademicPeriod::where('is_current', true)->first();

        $enrollment = $this->enrollmentStatusBreakdown();

        // ── AA sync status (Section 6: Super Admin dashboard) ──────────
        $lastSync = AaSyncLog::with('performedBy')->latest('id')->first();

        $stats = [
            // User Statistics
            'total_students' => User::whereHas('role', fn ($q) => $q->where('slug', Role::STUDENT))->count(),
            'total_instructors' => User::whereHas('role', fn ($q) => $q->where('slug', Role::INSTRUCTOR))->count(),
            'total_admins' => User::whereHas('role', fn ($q) => $q->where('slug', Role::ADMIN))->count(),
            'active_users' => User::where('users.status', 'active')->count(),
            'inactive_users' => User::where('users.status', 'inactive')->count(),
            'pending_users' => User::where('users.status', 'pending')->count(),

            // Academic Statistics
            'total_courses' => Course::count(),
            'published_courses' => Course::where('courses.status', 'published')->count(),
            'draft_courses' => Course::where('courses.status', 'draft')->count(),
            'archived_courses' => Course::where('courses.status', 'archived')->count(),
            'total_classes' => ClassModel::count(),
            'active_classes' => ClassModel::where('classes.status', 'active')->count(),

            // Enrollment Statistics - one grouped query, with an explicit total
            // so the figures can be checked against each other.
            'active_enrollments' => $enrollment['active'],
            'pending_enrollments' => $enrollment['pending'],
            'completed_enrollments' => $enrollment['completed'],
            'dropped_enrollments' => $enrollment['dropped'],
            'total_enrollments' => $enrollment['total'],

            // Assignment Activity
            'total_assignments' => Assignment::count(),
            'published_assignments' => Assignment::where('assignments.status', 'published')->count(),
            'pending_submissions' => AssignmentSubmission::where('assignment_submissions.status', 'submitted')->count(),
            'graded_submissions' => AssignmentSubmission::where('assignment_submissions.status', 'graded')->count(),
            'assignment_completion_rate' => $this->calculateAssignmentCompletionRate(),

            // Quiz Activity
            'total_quizzes' => Quiz::count(),
            'published_quizzes' => Quiz::where('quizzes.status', 'published')->count(),
            'quiz_attempts' => QuizAttempt::count(),
            'quiz_completion_rate' => $this->calculateQuizCompletionRate(),
            'average_quiz_score' => QuizAttempt::whereNotNull('score_percent')->avg('score_percent') ?? 0,

            // Course Completion
            'total_completions' => CourseCompletion::count(),
            'completion_rate' => $this->calculateCourseCompletionRate(),
            'average_completion_percentage' => CourseCompletion::avg('completion_percent') ?? 0,

            // Grades
            'total_grades' => Grade::count(),
            'average_grade' => Grade::whereNotNull('score_percent')->avg('score_percent') ?? 0,

            // Attendance
            'total_attendance_records' => AttendanceRecord::count(),
            'present_count' => AttendanceRecord::where('attendance_records.status', 'present')->count(),
            'absent_count' => AttendanceRecord::where('attendance_records.status', 'absent')->count(),
            'late_count' => AttendanceRecord::where('attendance_records.status', 'late')->count(),
            'attendance_rate' => $this->calculateAttendanceRate(),

            // Academic Period
            'current_period' => $currentPeriod,
            'total_periods' => AcademicPeriod::count(),

            // Notifications
            'total_notifications' => Notification::count(),
            'unread_notifications' => Notification::whereNull('read_at')->count(),

            // Recent Activity (paginated 5 per page in the dashboard panels)
            'recent_users' => User::with('role')->orderBy('created_at', 'desc')->limit(20)->get(),
            'recent_courses' => Course::with('program')->orderBy('created_at', 'desc')->limit(20)->get(),
            'recent_enrollments' => Enrollment::with(['student', 'class.course'])->orderBy('created_at', 'desc')->limit(20)->get(),
            'recent_audit_logs' => AuditLog::orderBy('created_at', 'desc')->limit(20)->get(),
            'recent_assignments' => Assignment::orderBy('created_at', 'desc')->limit(15)->get(),
            'recent_quizzes' => Quiz::orderBy('created_at', 'desc')->limit(15)->get(),

            // Upcoming Activities (system-wide)
            'upcoming_activities' => $this->getUpcomingActivities(),

            // Course Statistics
            'courses_with_completion' => Course::withCount('enrollments')->get(),
            'courses_by_status' => [
                'published' => Course::where('courses.status', 'published')->count(),
                'draft' => Course::where('courses.status', 'draft')->count(),
                'archived' => Course::where('courses.status', 'archived')->count(),
            ],

            // System Health
            'database_status' => $this->checkDatabaseStatus(),
            'storage_usage' => $this->getStorageUsage(),

            // Advanced Analytics
            'learning_analytics' => $this->getLearningAnalytics(),
            'engagement_metrics' => $this->getEngagementMetrics(),
            'performance_trends' => $this->getPerformanceTrends(),

            // AA sync status (Super Admin dashboard, Section 6)
            'aa_last_sync' => $lastSync?->started_at,
            'aa_last_sync_status' => $lastSync?->status,
            'aa_last_sync_created' => $lastSync?->records_created ?? 0,
            'aa_last_sync_updated' => $lastSync?->records_updated ?? 0,
            'aa_last_sync_skipped' => $lastSync?->records_skipped ?? 0,
            'aa_last_sync_failed' => $lastSync?->records_failed ?? 0,
            'aa_last_sync_by' => $lastSync?->performedBy?->name,
            'aa_sync_recent' => AaSyncLog::with('performedBy')->latest('id')->limit(20)->get(),
            'aa_sync_total' => AaSyncLog::count(),
            'aa_sync_failed_count' => AaSyncLog::where('status', AaSyncLog::STATUS_FAILED)->count(),

            // Grade submission monitoring (Section 2: Super Admin dashboard).
            // Read-only: an extracted batch is an LMS snapshot, never an official
            // AA grade, so the admin only observes the workflow here.
            'grade_submissions_total' => GradeSubmission::count(),
            'grade_submissions_submitted' => GradeSubmission::submitted()->count(),
            'grade_submissions_previewed' => GradeSubmission::where('status', GradeSubmission::STATUS_PREVIEWED)->count(),
            'grade_submissions_incomplete' => GradeSubmission::incomplete()->count(),
            'grade_submissions_missing_students' => (int) GradeSubmission::sum('missing_count'),
            'grade_submissions_recent' => GradeSubmission::with(['class.course', 'instructor'])
                ->latest('id')->limit(20)->get(),

            // Virtual classes + LiveKit configuration health (Section 2).
            // Reads both DB settings and env via LiveKitTokenService; only
            // booleans ever reach the view — the secret stays server-side.
            'total_virtual_classes' => VirtualClass::count(),
            'upcoming_virtual_classes' => VirtualClass::whereIn('status', [VirtualClass::STATUS_SCHEDULED, VirtualClass::STATUS_ONGOING])
                ->where('meeting_date', '>=', now()->toDateString())->count(),
            ...($livekitSummary = app(\App\Services\LiveKitTokenService::class)->configSummary()) ? [
                'livekit_url_configured' => filled($livekitSummary['url'] ?? null),
                'livekit_api_key_configured' => (bool) ($livekitSummary['has_api_key'] ?? false),
                'livekit_api_secret_configured' => (bool) ($livekitSummary['has_api_secret'] ?? false),
                'livekit_configured' => (bool) ($livekitSummary['configured'] ?? false),
            ] : [],
        ];

        // Rendered server-side too, so the figures are in the HTML before any
        // script runs instead of appearing only after the chart loads.
        return [
            'stats' => $stats,
            'enrollmentBreakdown' => $enrollment,
            'lastSync' => $lastSync,
            'aaConnected' => $sync->available(),
        ];
    }

    /**
     * Clear admin dashboard cache
     */
    public function clearCache(): RedirectResponse
    {
        Cache::forget('admin_dashboard');

        return redirect()->route('admin.dashboard')
            ->with('success', 'Dashboard cache cleared successfully.');
    }

    /**
     * Real-time stats for the admin dashboard tiles
     */
    public function getRealTimeStats()
    {
        try {
            return response()->json([
                'success' => true,
                'data' => [
                    'total_students' => User::whereHas('role', fn ($q) => $q->where('slug', Role::STUDENT))->count(),
                    'total_instructors' => User::whereHas('role', fn ($q) => $q->where('slug', Role::INSTRUCTOR))->count(),
                    'total_classes' => ClassModel::count(),
                    'active_enrollments' => $this->enrollmentCount('active'),
                    'pending_enrollments' => $this->enrollmentCount('pending'),
                    'pending_submissions' => AssignmentSubmission::where('assignment_submissions.status', 'submitted')->count(),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to fetch real-time stats: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Number of enrollments in one status.
 *
 * Four separate call sites used to count the four statuses inline, which is
 * how the dashboard and the analytics page drift apart. All of them go through
 * here now.
 */
private function enrollmentCount(string $status): int
{
    return Enrollment::where('enrollments.status', $status)->count();
}

/**
 * Enrollment counts per status, with a total.
 *
 * Counted in one grouped query rather than four COUNTs, and the total is
 * stated explicitly: when every enrollment is active the doughnut renders as
 * a single solid ring, and without a figure beside it there is nothing on the
 * card a reader can check.
 *
 * @return array{active: int, pending: int, completed: int, dropped: int, total: int}
 */
private function enrollmentStatusBreakdown(): array
    {
        $statuses = ['active', 'pending', 'completed', 'dropped'];

        $counts = Enrollment::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $breakdown = ['total' => 0];

        foreach ($statuses as $status) {
            $count = (int) ($counts[$status] ?? 0);
            $breakdown[$status] = $count;
            $breakdown['total'] += $count;
        }

        return $breakdown;
    }

    /**
     * Analytics data (JSON) for dashboard charts
     */
    public function getAnalyticsJson()
    {
        try {
            return response()->json([
                'success' => true,
                'data' => [
                    'enrollment' => $this->enrollmentStatusBreakdown(),
                    'courses_by_status' => [
                        'published' => Course::where('courses.status', 'published')->count(),
                        'draft' => Course::where('courses.status', 'draft')->count(),
                        'archived' => Course::where('courses.status', 'archived')->count(),
                    ],
                    'users_by_role' => [
                        'admins' => User::whereHas('role', fn ($q) => $q->where('slug', Role::ADMIN))->count(),
                        'instructors' => User::whereHas('role', fn ($q) => $q->where('slug', Role::INSTRUCTOR))->count(),
                        'students' => User::whereHas('role', fn ($q) => $q->where('slug', Role::STUDENT))->count(),
                        // AA Staff is a real role now; leaving it out made the
                        // ring under-count the people who can sign in.
                        'aa_staff' => User::whereHas('role', fn ($q) => $q->where('slug', Role::AA_STAFF))->count(),
                    ],
                    'attendance' => [
                        'present' => AttendanceRecord::where('attendance_records.status', 'present')->count(),
                        'late' => AttendanceRecord::where('attendance_records.status', 'late')->count(),
                        'absent' => AttendanceRecord::where('attendance_records.status', 'absent')->count(),
                        'excused' => AttendanceRecord::where('attendance_records.status', 'excused')->count(),
                    ],
                    'activity' => AuditLog::selectRaw('DATE(created_at) as date, count(*) as total')
                        ->where('created_at', '>=', now()->subDays(14))
                        ->groupBy('date')->orderBy('date')
                        ->get()
                        ->map(fn ($l) => ['date' => $l->date, 'total' => $l->total])
                        ->toArray(),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to fetch analytics: '.$e->getMessage(),
            ], 500);
        }
    }

    public function analytics(): View
    {
        $currentPeriod = AcademicPeriod::where('is_current', true)->first();

        $enrollment = $this->enrollmentStatusBreakdown();

        $stats = [
            // User Statistics
            'total_students' => User::whereHas('role', fn ($q) => $q->where('slug', Role::STUDENT))->count(),
            'total_instructors' => User::whereHas('role', fn ($q) => $q->where('slug', Role::INSTRUCTOR))->count(),
            'total_admins' => User::whereHas('role', fn ($q) => $q->where('slug', Role::ADMIN))->count(),
            'active_users' => User::where('users.status', 'active')->count(),
            'inactive_users' => User::where('users.status', 'inactive')->count(),
            'pending_users' => User::where('users.status', 'pending')->count(),

            // Academic Statistics
            'total_courses' => Course::count(),
            'published_courses' => Course::where('courses.status', 'published')->count(),
            'draft_courses' => Course::where('courses.status', 'draft')->count(),
            'archived_courses' => Course::where('courses.status', 'archived')->count(),
            'total_classes' => ClassModel::count(),
            'active_classes' => ClassModel::where('classes.status', 'active')->count(),

            // Enrollment Statistics - one grouped query, with an explicit total
            // so the figures can be checked against each other.
            'active_enrollments' => $enrollment['active'],
            'pending_enrollments' => $enrollment['pending'],
            'completed_enrollments' => $enrollment['completed'],
            'dropped_enrollments' => $enrollment['dropped'],
            'total_enrollments' => $enrollment['total'],

            // Assignment Activity
            'total_assignments' => Assignment::count(),
            'published_assignments' => Assignment::where('assignments.status', 'published')->count(),
            'pending_submissions' => AssignmentSubmission::where('assignment_submissions.status', 'submitted')->count(),
            'graded_submissions' => AssignmentSubmission::where('assignment_submissions.status', 'graded')->count(),
            'assignment_completion_rate' => $this->calculateAssignmentCompletionRate(),

            // Quiz Activity
            'total_quizzes' => Quiz::count(),
            'published_quizzes' => Quiz::where('quizzes.status', 'published')->count(),
            'quiz_attempts' => QuizAttempt::count(),
            'quiz_completion_rate' => $this->calculateQuizCompletionRate(),
            'average_quiz_score' => QuizAttempt::whereNotNull('score_percent')->avg('score_percent') ?? 0,

            // Course Completion
            'total_completions' => CourseCompletion::count(),
            'completion_rate' => $this->calculateCourseCompletionRate(),
            'average_completion_percentage' => CourseCompletion::avg('completion_percent') ?? 0,

            // Grades
            'total_grades' => Grade::count(),
            'average_grade' => Grade::whereNotNull('score_percent')->avg('score_percent') ?? 0,

            // Attendance
            'total_attendance_records' => AttendanceRecord::count(),
            'present_count' => AttendanceRecord::where('attendance_records.status', 'present')->count(),
            'absent_count' => AttendanceRecord::where('attendance_records.status', 'absent')->count(),
            'late_count' => AttendanceRecord::where('attendance_records.status', 'late')->count(),
            'attendance_rate' => $this->calculateAttendanceRate(),

            // Academic Period
            'current_period' => $currentPeriod,
            'total_periods' => AcademicPeriod::count(),

            // Notifications
            'total_notifications' => Notification::count(),
            'unread_notifications' => Notification::whereNull('read_at')->count(),

            // System Health
            'database_status' => $this->checkDatabaseStatus(),
            'storage_usage' => $this->getStorageUsage(),

            // Advanced Analytics
            'learning_analytics' => $this->getLearningAnalytics(),
            'engagement_metrics' => $this->getEngagementMetrics(),
            'performance_trends' => $this->getPerformanceTrends(),
        ];

        return view('admin.analytics', compact('stats'));
    }

    protected function getLearningAnalytics(): array
    {
        return [
            'average_time_to_complete' => $this->calculateAverageCompletionTime(),
            'most_popular_courses' => $this->getMostPopularCourses(),
            'completion_by_program' => $this->getCompletionByProgram(),
            'student_retention_rate' => $this->calculateRetentionRate(),
        ];
    }

    protected function getEngagementMetrics(): array
    {
        return [
            'daily_active_users' => $this->getDailyActiveUsers(),
            'content_consumption' => $this->getContentConsumption(),
            'virtual_class_attendance' => $this->getVirtualClassAttendance(),
        ];
    }

    protected function getPerformanceTrends(): array
    {
        return [
            'grade_distribution' => $this->getGradeDistribution(),
            'improvement_rate' => $this->calculateImprovementRate(),
            'at_risk_students' => $this->getAtRiskStudents(),
            'top_performers' => $this->getTopPerformers(),
        ];
    }

    protected function calculateAverageCompletionTime(): float
    {
        $completions = CourseCompletion::with('class.enrollments')
            ->whereNotNull('completed_at')
            ->get();

        if ($completions->isEmpty()) {
            return 0;
        }

        $totalDays = $completions->sum(function ($completion) {
            $enrollment = $completion->class->enrollments
                ->where('student_id', $completion->student_id)
                ->where('enrollments.status', 'active')
                ->first();

            if (! $enrollment || ! $enrollment->enrolled_at) {
                return 0;
            }

            return $completion->completed_at->diffInDays($enrollment->enrolled_at);
        });

        return $totalDays / $completions->count();
    }

    protected function getMostPopularCourses(): array
    {
        return Course::withCount(['enrollments' => fn ($q) => $q->countable()])
            ->orderBy('enrollments_count', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($course) {
                $completedCount = $course->enrollments()->where('enrollments.status', Enrollment::STATUS_COMPLETED)->count();
                // Countable enrollments only, matching the completion_by_program
                // rate below so both numbers agree.
                $totalEnrollments = $course->enrollments_count;
                $completionRate = $totalEnrollments > 0 ? ($completedCount / $totalEnrollments) * 100 : 0;
                
                return [
                    'title' => $course->title,
                    'enrollments' => $totalEnrollments,
                    'completion_rate' => $completionRate,
                ];
            })
            ->toArray();
    }

    protected function getCompletionByProgram(): array
    {
        $countable = [Enrollment::STATUS_PENDING, Enrollment::STATUS_ACTIVE, Enrollment::STATUS_COMPLETED];

        // enrollments are eager-loaded above, so count in memory instead of
        // running two COUNT queries per course.
        return Program::with('courses.enrollments')->get()->map(function ($program) use ($countable) {
            // Dropped enrollments are not "completed" work, so they must stay
            // out of the total — otherwise a program's rate always reads low.
            $t = 0;
            $done = 0;
            foreach ($program->courses as $course) {
                $t += $course->enrollments->whereIn('status', $countable)->count();
                $done += $course->enrollments->where('status', Enrollment::STATUS_COMPLETED)->count();
            }

            return ['name' => $program->name, 'total' => $t, 'completed' => $done, 'rate' => $t > 0 ? ($done / $t) * 100 : 0];
        })->toArray();
    }

    protected function calculateRetentionRate(): float
    {
        // Calculate retention rate: (active + completed) / total enrollments * 100
        // This shows the percentage of students who are still engaged (active) or have successfully completed
        //
        // Dropped enrollments are excluded from BOTH sides. They used to sit in
        // the denominator only, so every past drop permanently depressed this
        // number even though those students had already left.
        $totalEnrollments = Enrollment::countable()->count();

        if ($totalEnrollments === 0) {
            return 0;
        }

        $activeEnrollments = $this->enrollmentCount('active');
        $completedEnrollments = $this->enrollmentCount('completed');
        $retainedEnrollments = $activeEnrollments + $completedEnrollments;

        return ($retainedEnrollments / $totalEnrollments) * 100;
    }

    protected function getDailyActiveUsers(): array
    {
        // One grouped query over a sargable range instead of 30 whereDate
        // COUNTs; days without logins are filled with zero below.
        $windowStart = now()->subDays(29)->startOfDay();

        $counts = User::where('last_login_at', '>=', $windowStart)
            ->selectRaw('DATE(last_login_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $last30Days = collect();
        for ($i = 29; $i >= 0; $i--) {
            $date = now()->subDays($i)->format('Y-m-d');
            $last30Days->put($date, (int) ($counts[$date] ?? 0));
        }

        return $last30Days->toArray();
    }

    protected function getContentConsumption(): array
    {
        return [
            'total_lessons_viewed' => LessonProgress::where('lesson_progress.status', LessonProgress::STATUS_COMPLETED)->count(),
            'total_videos_watched' => LessonProgress::whereHas('lesson', function ($q) {
                $q->where('lesson_type', 'video');
            })->where('lesson_progress.status', LessonProgress::STATUS_COMPLETED)->count(),
            'average_lesson_completion' => LessonProgress::avg('progress_percent') ?? 0,
        ];
    }

    protected function getVirtualClassAttendance(): array
    {
        $totalClasses = VirtualClass::count();
        
        if ($totalClasses === 0) {
            return [
                'total_classes' => 0,
                'average_attendance' => 0,
                'attendance_rate' => 0,
            ];
        }

        // Count attendees in SQL instead of loading every attendee row.
        $virtualClasses = VirtualClass::withCount([
            'attendees',
            'attendees as present_attendees_count' => fn ($q) => $q->where('attendance_status', 'present'),
        ])->get();

        $totalExpectedAttendees = (int) $virtualClasses->sum('attendees_count');
        $totalActualAttendees = (int) $virtualClasses->sum('present_attendees_count');

        $averageAttendance = $totalExpectedAttendees > 0 ? ($totalActualAttendees / $totalExpectedAttendees) * 100 : 0;

        // Calculate per-class attendance rate average
        $attendanceRates = [];
        foreach ($virtualClasses as $class) {
            $classExpected = (int) $class->attendees_count;
            $classActual = (int) $class->present_attendees_count;
            $attendanceRates[] = $classExpected > 0 ? ($classActual / $classExpected) * 100 : 0;
        }
        
        $averageAttendanceRate = count($attendanceRates) > 0 ? array_sum($attendanceRates) / count($attendanceRates) : 0;

        return [
            'total_classes' => $totalClasses,
            'average_attendance' => round($averageAttendance, 2),
            'attendance_rate' => round($averageAttendanceRate, 2),
        ];
    }

    protected function getGradeDistribution(): array
    {
        // One conditional aggregate instead of loading every graded row.
        $dist = Grade::whereNotNull('score_percent')
            ->selectRaw('SUM(CASE WHEN score_percent >= 90 THEN 1 ELSE 0 END) as a')
            ->selectRaw('SUM(CASE WHEN score_percent >= 80 AND score_percent < 90 THEN 1 ELSE 0 END) as b')
            ->selectRaw('SUM(CASE WHEN score_percent >= 70 AND score_percent < 80 THEN 1 ELSE 0 END) as c')
            ->selectRaw('SUM(CASE WHEN score_percent >= 60 AND score_percent < 70 THEN 1 ELSE 0 END) as d')
            ->selectRaw('SUM(CASE WHEN score_percent < 60 THEN 1 ELSE 0 END) as f')
            ->first();

        return [
            'a' => (int) ($dist->a ?? 0),
            'b' => (int) ($dist->b ?? 0),
            'c' => (int) ($dist->c ?? 0),
            'd' => (int) ($dist->d ?? 0),
            'f' => (int) ($dist->f ?? 0),
        ];
    }

    protected function calculateImprovementRate(): float
    {
        // Calculate improvement in grades over time
        $currentMonthGrades = Grade::whereMonth('created_at', now()->month)
            ->whereNotNull('score_percent')
            ->avg('score_percent') ?? 0;

        $previousMonthGrades = Grade::whereMonth('created_at', now()->subMonth()->month)
            ->whereNotNull('score_percent')
            ->avg('score_percent') ?? 0;

        if ($previousMonthGrades === 0) {
            return 0;
        }

        return (($currentMonthGrades - $previousMonthGrades) / $previousMonthGrades) * 100;
    }

    protected function getAtRiskStudents(): array
    {
        return Enrollment::where('enrollments.status', 'active')
            ->whereHas('student', function ($q) {
                $q->whereHas('grades', function ($q) {
                    $q->where('score_percent', '<', 60);
                });
            })
            ->with('student')
            ->limit(10)
            ->get()
            ->toArray();
    }

    protected function getTopPerformers(): array
    {
        return User::whereHas('role', function ($q) {
            $q->where('slug', Role::STUDENT);
        })
            ->whereHas('grades', function ($q) {
                $q->where('score_percent', '>=', 90);
            })
            ->with('grades')
            ->limit(10)
            ->get()
            ->map(function ($student) {
                return [
                    'name' => $student->name,
                    'average_grade' => $student->grades->avg('score_percent') ?? 0,
                    'total_grades' => $student->grades->count(),
                ];
            })
            ->toArray();
    }

    protected function getUpcomingActivities(): array
    {
        $upcomingActivities = collect();

        // Get upcoming assignments system-wide
        $upcomingAssignments = Assignment::where('status', 'published')
            ->where('due_date', '>', now())
            ->orderBy('due_date')
            ->limit(5)
            ->get();

        foreach ($upcomingAssignments as $assignment) {
            $upcomingActivities->push([
                'title' => $assignment->title,
                'type' => 'Assignment',
                'date' => $assignment->due_date->format('M d, Y g:i A'),
                'url' => route('admin.assignments.show', $assignment),
            ]);
        }

        // Get upcoming quizzes system-wide
        $upcomingQuizzes = Quiz::where('status', 'published')
            ->where('availability_from', '>', now())
            ->orderBy('availability_from')
            ->limit(5)
            ->get();

        foreach ($upcomingQuizzes as $quiz) {
            $upcomingActivities->push([
                'title' => $quiz->title,
                'type' => 'Quiz',
                'date' => $quiz->availability_from->format('M d, Y g:i A'),
                'url' => route('admin.quizzes.show', $quiz),
            ]);
        }

        // Get upcoming virtual classes system-wide
        $upcomingVirtualClasses = VirtualClass::where('meeting_date', '>=', now()->startOfDay())
            ->orderBy('meeting_date')
            ->limit(5)
            ->get();

        foreach ($upcomingVirtualClasses as $virtualClass) {
            $upcomingActivities->push([
                'title' => $virtualClass->title,
                'type' => 'Virtual Class',
                'date' => $virtualClass->meeting_date->format('M d, Y').' '.$virtualClass->start_time,
                'url' => route('admin.virtual_classes.show', $virtualClass),
            ]);
        }

        return $upcomingActivities->sortBy('date')->take(15)->values()->toArray();
    }

    protected function calculateAssignmentCompletionRate(): float
    {
        // (submitted assignments / total expected submissions) * 100, where
        // expected = active enrollments per assignment's class. Batched into
        // three queries instead of two COUNTs per published assignment.
        $publishedAssignments = Assignment::where('assignments.status', 'published')->get(['id', 'class_id']);

        if ($publishedAssignments->isEmpty()) {
            return 0;
        }

        $enrolledByClass = Enrollment::where('enrollments.status', 'active')
            ->whereIn('class_id', $publishedAssignments->pluck('class_id'))
            ->selectRaw('class_id, COUNT(*) as total')
            ->groupBy('class_id')
            ->pluck('total', 'class_id');

        $submittedByAssignment = AssignmentSubmission::whereIn('assignment_id', $publishedAssignments->pluck('id'))
            ->whereIn('status', ['submitted', 'graded', 'returned', 'resubmitted'])
            ->selectRaw('assignment_id, COUNT(*) as total')
            ->groupBy('assignment_id')
            ->pluck('total', 'assignment_id');

        $totalExpectedSubmissions = 0;
        $totalActualSubmissions = 0;

        foreach ($publishedAssignments as $assignment) {
            $totalExpectedSubmissions += (int) ($enrolledByClass[$assignment->class_id] ?? 0);
            $totalActualSubmissions += (int) ($submittedByAssignment[$assignment->id] ?? 0);
        }

        if ($totalExpectedSubmissions === 0) {
            return 0;
        }

        return ($totalActualSubmissions / $totalExpectedSubmissions) * 100;
    }

    protected function calculateQuizCompletionRate(): float
    {
        // (distinct students with a finished attempt / expected attempts) * 100.
        // Batched into three queries instead of two COUNTs per published quiz.
        $publishedQuizzes = Quiz::where('quizzes.status', 'published')->get(['id', 'class_id']);

        if ($publishedQuizzes->isEmpty()) {
            return 0;
        }

        $enrolledByClass = Enrollment::where('enrollments.status', 'active')
            ->whereIn('class_id', $publishedQuizzes->pluck('class_id'))
            ->selectRaw('class_id, COUNT(*) as total')
            ->groupBy('class_id')
            ->pluck('total', 'class_id');

        $attemptedByQuiz = QuizAttempt::whereIn('quiz_id', $publishedQuizzes->pluck('id'))
            ->whereIn('status', ['submitted', 'auto_submitted', 'graded'])
            ->selectRaw('quiz_id, COUNT(DISTINCT student_id) as total')
            ->groupBy('quiz_id')
            ->pluck('total', 'quiz_id');

        $totalExpectedAttempts = 0;
        $totalActualAttempts = 0;

        foreach ($publishedQuizzes as $quiz) {
            $totalExpectedAttempts += (int) ($enrolledByClass[$quiz->class_id] ?? 0);
            $totalActualAttempts += (int) ($attemptedByQuiz[$quiz->id] ?? 0);
        }

        if ($totalExpectedAttempts === 0) {
            return 0;
        }

        return ($totalActualAttempts / $totalExpectedAttempts) * 100;
    }

    protected function calculateCourseCompletionRate(): float
    {
        // Calculate actual course completion rate: (completed enrollments / total active enrollments) * 100
        $totalActiveEnrollments = $this->enrollmentCount('active');
        
        if ($totalActiveEnrollments === 0) {
            return 0;
        }

        // Count enrollments that have been completed
        $completedEnrollments = $this->enrollmentCount('completed');

        return ($completedEnrollments / $totalActiveEnrollments) * 100;
    }

    protected function calculateAttendanceRate(): float
    {
        // Calculate attendance rate: (present + late) / total records * 100
        // Counting both present and late as "attended"
        $totalRecords = AttendanceRecord::count();
        if ($totalRecords === 0) {
            return 0;
        }

        $attendedRecords = AttendanceRecord::whereIn('attendance_records.status', ['present', 'late'])->count();

        return ($attendedRecords / $totalRecords) * 100;
    }

    protected function checkDatabaseStatus(): string
    {
        try {
            \DB::connection()->getPdo();

            return 'connected';
        } catch (\Exception $e) {
            return 'disconnected';
        }
    }

    protected function getStorageUsage(): array
    {
        try {
            // Report the disk that actually holds uploads, not the release
            // directory. On HostForge the local disk root can be a mounted
            // persistent volume (LMS_STORAGE_PATH).
            $storageRoot = (string) config('filesystems.disks.local.root', storage_path('app'));
            $totalSpace = @disk_total_space($storageRoot);
            $freeSpace = @disk_free_space($storageRoot);

            if ($totalSpace === false || $freeSpace === false || $totalSpace <= 0) {
                throw new \RuntimeException('Storage size is not readable.');
            }

            $usedSpace = $totalSpace - $freeSpace;
            $usagePercentage = ($usedSpace / $totalSpace) * 100;

            return [
                'total' => $this->formatBytes($totalSpace),
                'used' => $this->formatBytes($usedSpace),
                'free' => $this->formatBytes($freeSpace),
                'percentage' => round($usagePercentage, 2),
            ];
        } catch (\Exception $e) {
            return [
                'total' => 'N/A',
                'used' => 'N/A',
                'free' => 'N/A',
                'percentage' => 0,
            ];
        }
    }

    protected function formatBytes($bytes, $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);

        return round($bytes, $precision).' '.$units[$pow];
    }
}
