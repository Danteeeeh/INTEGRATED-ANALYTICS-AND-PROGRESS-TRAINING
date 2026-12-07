<?php

namespace App\Providers;

use App\Models\AaSyncLog;
use App\Models\AcademicPeriod;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\CalendarEvent;
use App\Models\ClassModel;
use App\Models\Competency;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\Grade;
use App\Models\GradeHistory;
use App\Models\GradeSheet;
use App\Models\GradeSubmission;
use App\Models\GradingScale;
use App\Models\HomeBasedSubmission;
use App\Models\StudentGradeRecord;
use App\Models\LearningPlan;
use App\Models\LearningSession;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\MediaFile;
use App\Models\Module;
use App\Models\Notification;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Rubric;
use App\Models\StudentAiKnowledge;
use App\Models\StudentAiModel;
use App\Models\StudentAiTrainingSample;
use App\Models\User;
use App\Models\UserPreference;
use App\Models\VirtualClass;
use App\Observers\VirtualClassObserver;
use App\Policies\AcademicPeriodPolicy;
use App\Policies\AnnouncementPolicy;
use App\Policies\AssignmentPolicy;
use App\Policies\AssignmentSubmissionPolicy;
use App\Policies\AttendanceRecordPolicy;
use App\Policies\CalendarEventPolicy;
use App\Policies\ClassPolicy;
use App\Policies\CompetencyPolicy;
use App\Policies\CoursePolicy;
use App\Policies\EnrollmentPolicy;
use App\Policies\GradeHistoryPolicy;
use App\Policies\GradePolicy;
use App\Policies\GradeSheetPolicy;
use App\Policies\GradingScalePolicy;
use App\Policies\HomeBasedSubmissionPolicy;
use App\Policies\StudentGradeRecordPolicy;
use App\Policies\LearningPlanPolicy;
use App\Policies\LearningSessionPolicy;
use App\Policies\LessonPolicy;
use App\Policies\MediaFilePolicy;
use App\Policies\ModulePolicy;
use App\Policies\NotificationPolicy;
use App\Policies\QuestionBankPolicy;
use App\Policies\QuestionPolicy;
use App\Policies\QuizAttemptPolicy;
use App\Policies\QuizPolicy;
use App\Policies\RubricPolicy;
use App\Policies\UserPolicy;
use App\Policies\UserPreferencePolicy;
use App\Policies\VirtualClassPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /** @var array{0: \Illuminate\Support\Collection, 1: int}|null */
    private ?array $sharedUnread = null;

    public function register(): void
    {
        $sessionDriver = $this->app['config']->get('session.driver', 'file');
        $cacheDefault = $this->app['config']->get('cache.default', 'file');

        $dbDrivers = ['database', 'dynamodb', 'memcached', 'redis'];
        $sessionDbBacked = in_array($sessionDriver, $dbDrivers, true);
        $cacheDbBacked = in_array($cacheDefault, $dbDrivers, true);

        if (! $sessionDbBacked && ! $cacheDbBacked) {
            return;
        }

        $dbReachable = $this->isDatabaseReachable();

        if ($sessionDbBacked && ! $dbReachable) {
            $fallback = config('lms.session_fallback_driver', 'file');
            logger()->warning('Database is unreachable; falling back to the "'.$fallback.'" session driver.', [
                'configured_driver' => $sessionDriver,
            ]);
            $this->app['config']->set('session.driver', $fallback);
        }

        if ($cacheDbBacked && ! $dbReachable) {
            $fallback = config('lms.cache_fallback_store', 'file');
            logger()->warning('Database is unreachable; falling back to the "'.$fallback.'" cache store.', [
                'configured_store' => $cacheDefault,
            ]);
            $this->app['config']->set('cache.default', $fallback);
        }
    }

    private function isDatabaseReachable(): bool
    {
        // Read the resolved configuration, not env(). Once `config:cache` has
        // run (the production/HostForge release step) dotenv is no longer
        // loaded, so env() would return null here and this probe would test the
        // wrong connection, silently downgrading sessions/cache to "file".
        $defaultConn = $this->app['config']->get('database.default', 'mysql');
        $config = $this->app['config']->get("database.connections.$defaultConn");
        if (! is_array($config)) {
            return false;
        }

        $host = $config['host'] ?? '127.0.0.1';
        $port = (int) ($config['port'] ?? 3306);

        if ($host === '' || $host === null) {
            return false;
        }

        // The probe used to open a TCP connection on EVERY request. Cache the
        // verdict in the file store (never the DB-backed default, which is the
        // thing being probed) so it runs at most once a minute per host.
        $key = 'db_reachable:'.md5($host.'|'.$port);
        try {
            return (bool) $this->app['cache']->store('file')->remember(
                $key,
                60,
                fn () => $this->probeDatabaseConnection($host, $port)
            );
        } catch (\Throwable) {
            return $this->probeDatabaseConnection($host, $port);
        }
    }

    private function probeDatabaseConnection(string $host, int $port): bool
    {
        $timeoutS = (int) ini_get('default_socket_timeout') ?: 3;
        $timeoutUs = min($timeoutS, 2) * 1000000;

        if (str_contains($host, '/')) {
            $errno = 0;
            $errstr = '';
            $fp = @stream_socket_client(
                'unix://'.$host,
                $errno,
                $errstr,
                2
            );
            if (is_resource($fp)) {
                fclose($fp);
                return true;
            }

            return false;
        }

        $fp = @fsockopen($host, $port, $errno, $errstr, 0);
        if (! is_resource($fp)) {
            return false;
        }

        stream_set_timeout($fp, 0, $timeoutUs);
        $meta = stream_get_meta_data($fp);
        fclose($fp);

        return empty($meta['timed_out']);
    }

    public function boot(): void
    {
        if ($this->app->environment('production') || $this->app->environment('staging')) {
            URL::forceScheme('https');
        }

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Course::class, CoursePolicy::class);
        Gate::policy(ClassModel::class, ClassPolicy::class);
        Gate::policy(Enrollment::class, EnrollmentPolicy::class);
        Gate::policy(AcademicPeriod::class, AcademicPeriodPolicy::class);
        Gate::policy(Module::class, ModulePolicy::class);
        Gate::policy(Lesson::class, LessonPolicy::class);
        Gate::policy(Assignment::class, AssignmentPolicy::class);
        Gate::policy(AssignmentSubmission::class, AssignmentSubmissionPolicy::class);
        Gate::policy(Rubric::class, RubricPolicy::class);
        Gate::policy(Quiz::class, QuizPolicy::class);
        Gate::policy(QuizAttempt::class, QuizAttemptPolicy::class);
        Gate::policy(QuestionBank::class, QuestionBankPolicy::class);
        Gate::policy(Question::class, QuestionPolicy::class);
        Gate::policy(Announcement::class, AnnouncementPolicy::class);
        Gate::policy(CalendarEvent::class, CalendarEventPolicy::class);
        Gate::policy(VirtualClass::class, VirtualClassPolicy::class);
        Gate::policy(AttendanceRecord::class, AttendanceRecordPolicy::class);
        Gate::policy(Grade::class, GradePolicy::class);
        Gate::policy(GradeHistory::class, GradeHistoryPolicy::class);
        Gate::policy(GradingScale::class, GradingScalePolicy::class);
        Gate::policy(GradeSheet::class, GradeSheetPolicy::class);
        Gate::policy(StudentGradeRecord::class, StudentGradeRecordPolicy::class);
        Gate::policy(HomeBasedSubmission::class, HomeBasedSubmissionPolicy::class);
        Gate::policy(MediaFile::class, MediaFilePolicy::class);
        Gate::policy(Notification::class, NotificationPolicy::class);
        Gate::policy(Competency::class, CompetencyPolicy::class);
        Gate::policy(LearningPlan::class, LearningPlanPolicy::class);
        Gate::policy(LearningSession::class, LearningSessionPolicy::class);
        Gate::policy(UserPreference::class, UserPreferencePolicy::class);

        Gate::define('viewAuditLogs', function (User $user): bool {
            return $user->hasPermission('audit_logs.view');
        });

        Gate::define('exportAuditLogs', function (User $user): bool {
            return $user->hasPermission('audit_logs.export');
        });

        Gate::define('permission', function (User $user, string $permission): bool {
            return $user->hasPermission($permission);
        });

        // The student dashboard is cached per user; any new submission,
        // attempt, lesson progress or released grade must bust that key so
        // the student sees their own work immediately.
        foreach ([AssignmentSubmission::class, QuizAttempt::class, ExamAttempt::class, LessonProgress::class, Grade::class, StudentAiModel::class, StudentAiTrainingSample::class, StudentAiKnowledge::class] as $studentActivityModel) {
            $studentActivityModel::saved(function ($record) {
                if (! empty($record->student_id)) {
                    Cache::forget('student_dashboard_'.$record->student_id);
                }
            });
        }

        foreach ([StudentAiModel::class, StudentAiTrainingSample::class, StudentAiKnowledge::class] as $studentAiModel) {
            $studentAiModel::deleted(function ($record) {
                if (! empty($record->student_id)) {
                    Cache::forget('student_dashboard_'.$record->student_id);
                }
            });
        }

        // The admin dashboard is one shared cache key; a finished sync run or
        // a grade-submission workflow change must appear there immediately.
        foreach ([AaSyncLog::class, GradeSubmission::class] as $adminActivityModel) {
            $adminActivityModel::saved(fn () => Cache::forget('admin_dashboard'));
        }

        // The learning-session ledger is derived from both attendance entry
        // and virtual-class lifecycle changes. Observing the model keeps those
        // two paths from drifting apart.
        VirtualClass::observe(VirtualClassObserver::class);

        RateLimiter::for('login', function (Request $request) {
            $max = (int) config('lms.login_max_attempts', 5);

            return Limit::perMinute($max)->by($request->ip().'|'.strtolower((string) $request->input('email')));
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute((int) config('lms.api_rate_limit', 60))
                ->by($request->user()?->id ?: $request->ip());
        });

        // Custom Blade directive for file size formatting
        Blade::directive('formatFileSize', function ($bytes) {
            return "<?php echo \\App\\Helpers\\FileHelper::formatFileSize($bytes); ?>";
        });

        // Unified dark/light theme-aware pagination across all panels (Admin, AA, Faculty, Student).
        Paginator::defaultView('vendor.pagination.clean');
        Paginator::defaultSimpleView('vendor.pagination.clean');

        // Share unread notifications with every view (admin/instructor/student
        // shell). Memoized per request: composer('*') fires for every rendered
        // view AND component, which used to mean dozens of duplicate queries
        // per page.
        view()->composer('*', function ($view) {
            if ($this->sharedUnread === null) {
                $user = auth()->user();
                if (! $user) {
                    $this->sharedUnread = [collect(), 0];
                } else {
                    $unread = Notification::where('user_id', $user->id)
                        ->whereNull('read_at')
                        ->orderByDesc('created_at')
                        ->limit(10)
                        ->get();
                    $this->sharedUnread = [
                        $unread,
                        Notification::where('user_id', $user->id)->whereNull('read_at')->count(),
                    ];
                }
            }
            $view->with('sharedUnreadNotifications', $this->sharedUnread[0]);
            $view->with('sharedUnreadCount', $this->sharedUnread[1]);
        });
    }
}
