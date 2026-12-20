<?php

use App\Http\Controllers\Admin\AcademicPeriodController;
use App\Http\Controllers\Admin\AcademicRecordController;
use App\Http\Controllers\Admin\AiRuleController;
use App\Http\Controllers\Admin\ChatbotTrainingController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\Admin\AnnouncementController as AdminAnnouncementController;
use App\Http\Controllers\Admin\AssignmentController as AdminAssignmentController;
use App\Http\Controllers\Admin\AttendanceController as AdminAttendanceController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\CalendarController as AdminCalendarController;
use App\Http\Controllers\Admin\ClassController as AdminClassController;
use App\Http\Controllers\Admin\CompetencyController as AdminCompetencyController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\FeedbackController as AdminFeedbackController;
use App\Http\Controllers\Admin\ProgramController;
use App\Http\Controllers\Admin\SectionController;
use App\Http\Controllers\Admin\CourseController as AdminCourseController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboard;
use App\Http\Controllers\Admin\EnrollmentController as AdminEnrollmentController;
use App\Http\Controllers\Admin\GradebookController as AdminGradebookController;
use App\Http\Controllers\Admin\GradingScaleController as AdminGradingScaleController;
use App\Http\Controllers\Admin\GradingSchemeController as AdminGradingSchemeController;
use App\Http\Controllers\Admin\InstructorController;
use App\Http\Controllers\Admin\LearningModalityController as AdminLearningModalityController;
use App\Http\Controllers\Admin\LessonController as AdminLessonController;
use App\Http\Controllers\Admin\ModuleController as AdminModuleController;
use App\Http\Controllers\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Admin\QuestionBankController as AdminQuestionBankController;
use App\Http\Controllers\Admin\QuestionController as AdminQuestionController;
use App\Http\Controllers\Admin\QuizController as AdminQuizController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RubricController as AdminRubricController;
use App\Http\Controllers\Admin\SearchController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Admin\TermsOfServiceController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VirtualClassController as AdminVirtualClassController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\DiagnosticController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\MiscController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;

// Shared notification bell endpoints (all roles)
Route::middleware('auth')->group(function () {
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
});

Route::get('/files/{mediaFile}/serve', [FileController::class, 'serve'])->name('files.serve')->middleware(['auth', 'activity']);
use App\Http\Controllers\Admin\ExamController as AdminExamController;
use App\Http\Controllers\Instructor\AnnouncementController as InstructorAnnouncementController;
use App\Http\Controllers\Instructor\AssignmentController as InstructorAssignmentController;
use App\Http\Controllers\Instructor\AttendanceController as InstructorAttendanceController;
use App\Http\Controllers\Instructor\CalendarController as InstructorCalendarController;
use App\Http\Controllers\Instructor\ClassController as InstructorClassController;
use App\Http\Controllers\Instructor\CourseController as InstructorCourseController;
use App\Http\Controllers\Instructor\DashboardController as InstructorDashboard;
use App\Http\Controllers\Instructor\EnrollmentController as InstructorEnrollmentController;
use App\Http\Controllers\Instructor\F2fGradingController as InstructorF2fGradingController;
use App\Http\Controllers\Instructor\GradebookController as InstructorGradebookController;
use App\Http\Controllers\Instructor\HybridGradebookController as InstructorHybridGradebookController;
use App\Http\Controllers\Instructor\GradingConfigurationController as InstructorGradingConfigController;
use App\Http\Controllers\Instructor\GradingSchemeController as InstructorGradingSchemeController;
use App\Http\Controllers\Instructor\GradeSheetController as InstructorGradeSheetController;
use App\Http\Controllers\Instructor\HomeAssessmentController as InstructorHomeAssessmentController;
use App\Http\Controllers\Instructor\LessonController as InstructorLessonController;
use App\Http\Controllers\Instructor\ModuleController as InstructorModuleController;
use App\Http\Controllers\Instructor\QuizController as InstructorQuizController;
use App\Http\Controllers\Instructor\ExamController as InstructorExamController;
use App\Http\Controllers\Instructor\RubricController as InstructorRubricController;
use App\Http\Controllers\Instructor\VirtualClassController as InstructorVirtualClassController;
use App\Http\Controllers\Instructor\LearningModalityController as InstructorLearningModalityController;
use App\Http\Controllers\Instructor\LearningPlanController as InstructorLearningPlanController;
use App\Http\Controllers\Instructor\QuestionBankController as InstructorQuestionBankController;
use App\Http\Controllers\Instructor\QuestionCategoryController as InstructorQuestionCategoryController;
use App\Http\Controllers\Instructor\QuestionLibraryController as InstructorQuestionLibraryController;
use App\Http\Controllers\Instructor\QuestionStatisticsController as InstructorQuestionStatisticsController;
use App\Http\Controllers\Instructor\StudentModuleAssignmentController;
use App\Http\Controllers\Instructor\SectionModuleAssignmentController;
use App\Http\Controllers\Student\AnnouncementController as StudentAnnouncementController;
use App\Http\Controllers\Student\AssignmentController as StudentAssignmentController;
use App\Http\Controllers\Student\AssistantController as StudentAssistantController;
use App\Http\Controllers\Student\ClassController as StudentClassController;
use App\Http\Controllers\Student\CourseController as StudentCourseController;
use App\Http\Controllers\Student\DashboardController as StudentDashboard;
use App\Http\Controllers\Student\EnrollmentController as StudentEnrollmentController;
use App\Http\Controllers\Student\GradebookController as StudentGradebookController;
use App\Http\Controllers\Student\OfficialGradeController as StudentOfficialGradeController;
use App\Http\Controllers\Student\HomeAssessmentController as StudentHomeAssessmentController;
use App\Http\Controllers\Student\LearningModalityController as StudentLearningModalityController;
use App\Http\Controllers\Student\LearningPlanController as StudentLearningPlanController;
use App\Http\Controllers\Student\LessonController as StudentLessonController;
use App\Http\Controllers\Student\ModuleController as StudentModuleController;
use App\Http\Controllers\Student\ProgressController;
use App\Http\Controllers\Student\QuizController as StudentQuizController;
use App\Http\Controllers\Student\ExamController as StudentExamController;
use App\Http\Controllers\Student\VirtualClassController as StudentVirtualClassController;
use App\Http\Controllers\VirtualClassRoomController;
use App\Http\Controllers\Aa\DashboardController as AaDashboardController;
use App\Http\Controllers\Aa\CourseController as AaCourseController;
use App\Http\Controllers\Aa\StudentController as AaStudentController;
use App\Http\Controllers\Aa\EnrollmentController as AaEnrollmentController;
use App\Http\Controllers\Aa\ProgressController as AaProgressController;
use App\Http\Controllers\Aa\ReportController as AaReportController;
use App\Http\Controllers\Admin\AaSyncController;
use App\Http\Controllers\Admin\AiMonitoringController;
use App\Http\Controllers\Admin\ExamIntegrityController as AdminExamIntegrityController;
use App\Http\Controllers\Instructor\ReportController as InstructorReportController;
use App\Http\Controllers\Instructor\GradeSubmissionController as InstructorGradeSubmissionController;
use App\Http\Controllers\Instructor\ExamIntegrityController as InstructorExamIntegrityController;
use App\Http\Controllers\Admin\GradeSubmissionController as AdminGradeSubmissionController;
use App\Http\Controllers\Aa\GradeSubmissionController as AaGradeSubmissionController;
use App\Http\Controllers\Aa\GradingController as AaGradingController;
use App\Models\Role;
use Illuminate\Support\Facades\Route;

Route::get('/', [MiscController::class, 'home']);

Route::get('/refresh-csrf', [MiscController::class, 'refreshCsrf'])->middleware('auth')->name('refresh-csrf');

// Operational diagnostic page. It is not public: only an authenticated
// administrator may open it, and the token-in-the-query-string scheme was
// removed so APP_KEY never appears in a URL, proxy log or browser history.
Route::middleware(['auth', 'role:'.Role::ADMIN, 'throttle:10,1'])
    ->get('/diagnostic', [DiagnosticController::class, 'index'])
    ->name('diagnostic');

Route::get('/files/{mediaFile}', [FileController::class, 'download'])
    ->name('files.download')
    ->middleware(['auth', 'activity']);

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:5,1'); // 5 attempts per minute
    Route::get('/login/verify', [LoginController::class, 'showOtpForm'])->name('login.verify');
    Route::post('/login/verify', [LoginController::class, 'verifyOtp'])->name('login.verify.submit')->middleware('throttle:10,1');
    Route::post('/login/resend', [LoginController::class, 'resendOtp'])->name('login.resend')->middleware('throttle:3,1');

    // Self-service password setup/reset — also the activation path for new
    // AA-synced accounts, which no longer receive a shared default password.
    Route::get('/forgot-password', [PasswordResetController::class, 'requestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');

    Route::get('/register', [LoginController::class, 'showRegistrationForm'])->name('register');
    Route::post('/register', [LoginController::class, 'register'])->middleware('throttle:10,1'); // 10 attempts per minute
});

Route::middleware(['auth', 'activity'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
    Route::put('/profile/preferences', [ProfileController::class, 'updatePreferences'])->name('profile.preferences.update');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::post('/session/keep-alive', [LoginController::class, 'keepAlive'])->name('session.keep-alive');

    Route::middleware('role:'.Role::ADMIN)->prefix('admin')->name('admin.')->group(function () {
        Route::get('/dashboard', AdminDashboard::class)->name('dashboard');
        Route::post('/dashboard/clear-cache', [AdminDashboard::class, 'clearCache'])->name('dashboard.clear-cache');
        Route::get('/dashboard/real-time-stats', [AdminDashboard::class, 'getRealTimeStats'])->name('dashboard.real-time-stats');
        Route::get('/dashboard/analytics-json', [AdminDashboard::class, 'getAnalyticsJson'])->name('dashboard.analytics-json');
        Route::get('/analytics', [AdminDashboard::class, 'analytics'])->name('analytics');

        // Sync from AA — the only enrollment source in the Canvas-style model.
        Route::prefix('aa-sync')->name('aa-sync.')->group(function () {
            Route::get('/', [AaSyncController::class, 'index'])->name('index');
            Route::post('/run', [AaSyncController::class, 'run'])->middleware('throttle:3,1')->name('run');
        });

        Route::get('search', [SearchController::class, 'index'])->name('search');
        Route::get('search/suggest', [SearchController::class, 'suggest'])->name('search.suggest');

        Route::prefix('settings')->name('settings.')->group(function () {
            Route::get('/', [SettingController::class, 'index'])->name('index');
            Route::put('/', [SettingController::class, 'update'])->name('update');
            Route::put('/livekit', [SettingController::class, 'updateLiveKit'])->name('livekit.update');
            Route::post('/livekit/test', [SettingController::class, 'testLiveKit'])
                ->name('livekit.test')->middleware('throttle:10,1');
        });

        Route::prefix('permissions')->name('permissions.')->group(function () {
            Route::get('/', [PermissionController::class, 'index'])->name('index');
            Route::get('/roles/{role}/edit', [PermissionController::class, 'edit'])->name('edit');
            Route::put('/roles/{role}', [PermissionController::class, 'update'])->name('update');
        });

        Route::prefix('backup')->name('backup.')->group(function () {
            Route::get('/', [BackupController::class, 'index'])->name('index');
            Route::post('/', [BackupController::class, 'create'])->name('create');
            Route::get('/download/{file}', [BackupController::class, 'download'])->name('download');
            Route::post('/restore', [BackupController::class, 'restore'])->name('restore');
        });


        Route::get('users/export', [UserController::class, 'export'])->name('users.export');
        Route::post('users/import', [UserController::class, 'import'])->name('users.import');
        Route::post('users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
        Route::post('users/{user}/reactivate', [UserController::class, 'reactivate'])->name('users.reactivate');
        Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
        Route::resource('users', UserController::class);

        Route::get('students/export', [StudentController::class, 'export'])->name('students.export');
        Route::post('students/import', [StudentController::class, 'import'])->name('students.import');
        // Section/class assignment is owned by the AA sync — no manual routes.
        Route::resource('students', StudentController::class);

        Route::get('instructors/export', [InstructorController::class, 'export'])->name('instructors.export');
        Route::post('instructors/import', [InstructorController::class, 'import'])->name('instructors.import');
        // Class/section assignment is owned by the AA sync — no manual routes.
        Route::resource('instructors', InstructorController::class);

        Route::prefix('academic-periods')->name('academic_periods.')->group(function () {
            Route::get('/', [AcademicPeriodController::class, 'index'])->name('index');
            Route::get('/create', [AcademicPeriodController::class, 'create'])->name('create');
            Route::post('/', [AcademicPeriodController::class, 'store'])->name('store');
            Route::get('/{academicPeriod}', [AcademicPeriodController::class, 'show'])->name('show');
            Route::get('/{academicPeriod}/edit', [AcademicPeriodController::class, 'edit'])->name('edit');
            Route::put('/{academicPeriod}', [AcademicPeriodController::class, 'update'])->name('update');
            Route::delete('/{academicPeriod}', [AcademicPeriodController::class, 'destroy'])->name('destroy');
            Route::post('/{academicPeriod}/set-current', [AcademicPeriodController::class, 'setCurrent'])->name('set-current');
        });


        Route::resource('departments', DepartmentController::class);
        Route::resource('programs', ProgramController::class);
        Route::resource('sections', SectionController::class);

        // Registered before Route::resource('courses', ...) below: the resource
        // defines courses/{course}, which would otherwise swallow
        // "courses/export" and 404 on model binding.
        Route::get('courses/export', [AdminCourseController::class, 'export'])->name('courses.export');

        Route::resource('courses', AdminCourseController::class);
        Route::post('courses/{course}/publish', [AdminCourseController::class, 'publish'])->name('courses.publish');
        Route::post('courses/{course}/unpublish', [AdminCourseController::class, 'unpublish'])->name('courses.unpublish');
        Route::post('courses/{course}/archive', [AdminCourseController::class, 'archive'])->name('courses.archive');
        Route::post('courses/{course}/duplicate', [AdminCourseController::class, 'duplicate'])->name('courses.duplicate');
        Route::get('courses/{course}/stats', [AdminCourseController::class, 'quickStats'])->name('courses.stats');
        Route::post('courses/bulk-action', [AdminCourseController::class, 'bulkAction'])->name('courses.bulk-action');

        Route::get('modules', [AdminModuleController::class, 'index'])->name('modules.index');
        Route::get('lessons', [AdminLessonController::class, 'index'])->name('lessons.index');

        Route::prefix('courses/{course}')->name('courses.')->group(function () {
            // Literal segments are registered BEFORE the resource below: the
            // resource defines modules/{module}, which would otherwise swallow
            // "modules/create" and blow up on route-model binding.
            Route::get('modules', [AdminModuleController::class, 'index'])->name('modules.index');
            Route::get('modules/create', [AdminModuleController::class, 'create'])->name('modules.create');
            Route::post('modules', [AdminModuleController::class, 'store'])->name('modules.store');
            Route::post('modules/reorder', [AdminModuleController::class, 'reorder'])->name('modules.reorder');
            Route::resource('modules', AdminModuleController::class)->except(['index', 'create', 'store']);
            Route::post('modules/{module}/publish', [AdminModuleController::class, 'publish'])->name('modules.publish');
            Route::post('modules/{module}/unpublish', [AdminModuleController::class, 'unpublish'])->name('modules.unpublish');

            Route::prefix('modules/{module}')->name('modules.')->group(function () {
                // Same ordering rule as above, for lessons/create.
                Route::get('lessons', [AdminLessonController::class, 'index'])->name('lessons.index');
                Route::get('lessons/create', [AdminLessonController::class, 'create'])->name('lessons.create');
                Route::post('lessons', [AdminLessonController::class, 'store'])->name('lessons.store');
                Route::post('lessons/reorder', [AdminLessonController::class, 'reorder'])->name('lessons.reorder');
                Route::resource('lessons', AdminLessonController::class)->except(['index', 'create', 'store']);
            });
        });

        Route::resource('classes', AdminClassController::class)->parameters(['classes' => 'class']);
        Route::get('classes-schedules', [AdminClassController::class, 'schedules'])->name('classes.schedules.index');
        Route::post('classes/{class}/archive', [AdminClassController::class, 'archive'])->name('classes.archive');

        // Enrollment records are VIEW-ONLY: they arrive via "Sync from AA"
        // (AA = source of truth). Manual enrollment, bulk enrollment, status
        // changes, and grade encoding were removed — see the AA-sync
        // architecture notes in AGENTS.md.
        Route::get('enrollments', [AdminEnrollmentController::class, 'index'])->name('enrollments.index');
        Route::get('enrollments/{enrollment}', [AdminEnrollmentController::class, 'show'])->name('enrollments.show');

        Route::resource('assignments', AdminAssignmentController::class);
        Route::post('assignments/{assignment}/publish', [AdminAssignmentController::class, 'publish'])->name('assignments.publish');
        Route::post('assignments/{assignment}/close', [AdminAssignmentController::class, 'close'])->name('assignments.close');

        Route::resource('rubrics', AdminRubricController::class);
        Route::post('rubrics/{rubric}/attach', [AdminRubricController::class, 'attach'])->name('rubrics.attach');

        Route::resource('quizzes', AdminQuizController::class);
        Route::post('quizzes/{quiz}/publish', [AdminQuizController::class, 'publish'])->name('quizzes.publish');
        Route::post('quizzes/{quiz}/close', [AdminQuizController::class, 'close'])->name('quizzes.close');
        Route::post('quizzes/{quiz}/import', [AdminQuizController::class, 'importQuestions'])->name('quizzes.import');
        Route::get('quizzes/{quiz}/export/text', [AdminQuizController::class, 'exportText'])->name('quizzes.export.text');
        Route::get('quizzes/{quiz}/export/csv', [AdminQuizController::class, 'exportCsv'])->name('quizzes.export.csv');

        Route::resource('exams', AdminExamController::class);
        Route::post('exams/{exam}/publish', [AdminExamController::class, 'publish'])->name('exams.publish');
        Route::post('exams/{exam}/close', [AdminExamController::class, 'close'])->name('exams.close');

        Route::resource('question_banks', AdminQuestionBankController::class);
        Route::resource('questions', AdminQuestionController::class);

        // Test Bank. Same controllers and same views as the instructor side —
        // the views pick their layout from the authenticated role, so there is
        // one copy of the markup rather than two (§1, §16: admin manages all).
        Route::prefix('test-bank')->name('test_bank.')->group(function () {
            Route::get('/', [InstructorQuestionLibraryController::class, 'index'])->name('index');
            // Create a question (and its answer key) without first walking into a
            // bank's long edit page. The question still lands in a chosen bank.
            Route::post('/questions', [InstructorQuestionLibraryController::class, 'store'])->name('questions.store');
            Route::get('/questions/{question}/preview', [InstructorQuestionLibraryController::class, 'preview'])->name('questions.preview');
        });

        Route::prefix('question-banks')->name('question_banks.')->group(function () {
            Route::get('categories', [InstructorQuestionCategoryController::class, 'index'])->name('categories.index');
            Route::post('categories', [InstructorQuestionCategoryController::class, 'store'])->name('categories.store');
            Route::put('categories/{questionCategory}', [InstructorQuestionCategoryController::class, 'update'])->name('categories.update');
            Route::delete('categories/{questionCategory}', [InstructorQuestionCategoryController::class, 'destroy'])->name('categories.destroy');
            Route::get('statistics', [InstructorQuestionStatisticsController::class, 'index'])->name('statistics.index');
        });

        Route::prefix('terms_of_service')->name('terms_of_service.')->group(function () {
            Route::get('/', [TermsOfServiceController::class, 'index'])->name('index');
            Route::get('/create', [TermsOfServiceController::class, 'create'])->name('create');
            Route::post('/', [TermsOfServiceController::class, 'store'])->name('store');
            Route::get('/{termsOfService}', [TermsOfServiceController::class, 'show'])->name('show');
            Route::get('/{termsOfService}/edit', [TermsOfServiceController::class, 'edit'])->name('edit');
            Route::put('/{termsOfService}', [TermsOfServiceController::class, 'update'])->name('update');
            Route::delete('/{termsOfService}', [TermsOfServiceController::class, 'destroy'])->name('destroy');
            Route::post('/{termsOfService}/activate', [TermsOfServiceController::class, 'activate'])->name('activate');
            Route::post('/{termsOfService}/deactivate', [TermsOfServiceController::class, 'deactivate'])->name('deactivate');
        });

        Route::resource('announcements', AdminAnnouncementController::class);
        Route::post('announcements/{announcement}/pin', [AdminAnnouncementController::class, 'pin'])->name('announcements.pin');
        Route::post('announcements/{announcement}/publish', [AdminAnnouncementController::class, 'publish'])->name('announcements.publish');

        Route::prefix('calendar')->name('calendar.')->group(function () {
            Route::get('/', [AdminCalendarController::class, 'index'])->name('index');
            Route::get('/create', [AdminCalendarController::class, 'create'])->name('create');
            Route::post('/', [AdminCalendarController::class, 'store'])->name('store');
            // Named {calendarEvent}, not {event}: implicit binding matches the
            // placeholder to the controller argument *by name*, so {event} never
            // bound and each page handed its view an empty CalendarEvent — which
            // then failed the moment it built its own links.
            Route::get('/{calendarEvent}', [AdminCalendarController::class, 'show'])->name('show');
            Route::get('/{calendarEvent}/edit', [AdminCalendarController::class, 'edit'])->name('edit');
            Route::put('/{calendarEvent}', [AdminCalendarController::class, 'update'])->name('update');
            Route::delete('/{calendarEvent}', [AdminCalendarController::class, 'destroy'])->name('destroy');
        });

        Route::resource('virtual_classes', AdminVirtualClassController::class)->parameters(['virtual_classes' => 'virtualClass']);

        Route::prefix('attendance')->name('attendance.')->group(function () {
            Route::get('/', [AdminAttendanceController::class, 'index'])->name('index');
            Route::get('/create', [AdminAttendanceController::class, 'create'])->name('create');
            Route::post('/', [AdminAttendanceController::class, 'store'])->name('store');
            // Literal segments must precede the {record} wildcard, otherwise
            // "attendance/export" is swallowed by attendance/{attendanceRecord}.
            Route::get('/export', [AdminAttendanceController::class, 'export'])->name('export');
            Route::get('/classes/{class}/report', [AdminAttendanceController::class, 'report'])->name('report');
            Route::get('/{attendanceRecord}', [AdminAttendanceController::class, 'show'])->name('show');
            Route::get('/{attendanceRecord}/edit', [AdminAttendanceController::class, 'edit'])->name('edit');
            Route::put('/{attendanceRecord}', [AdminAttendanceController::class, 'update'])->name('update');
            Route::delete('/{attendanceRecord}', [AdminAttendanceController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('gradebook')->name('gradebook.')->group(function () {
            Route::get('/', [AdminGradebookController::class, 'index'])->name('index');
            Route::get('/programs', [AdminGradebookController::class, 'programView'])->name('programs');
            Route::get('/sections/{section}', [AdminGradebookController::class, 'sectionView'])->name('sections');
            Route::get('/classes/{class}', [AdminGradebookController::class, 'classView'])->name('class');
            Route::post('/grades/release', [AdminGradebookController::class, 'releaseGrades'])->name('grades.release');
            Route::get('/grades/history', [AdminGradebookController::class, 'gradeHistory'])->name('grades.history');
            Route::get('/grades/status', [AdminGradebookController::class, 'gradeStatus'])->name('grades.status');
            Route::get('/grades/status/classes/{class}', [AdminGradebookController::class, 'classGrades'])->name('grades.status.class');
            Route::post('/grades/status/classes/{class}/return-for-correction', [AdminGradebookController::class, 'returnForCorrection'])->name('grades.status.return');
        });

        // Administrator-configurable grading scales and transmutation tables.
        Route::resource('grading-scales', AdminGradingScaleController::class)
            ->except(['show'])
            ->parameters(['grading-scales' => 'gradingScale']);

        Route::get('grading-schemes', [AdminGradingSchemeController::class, 'index'])->name('grading-schemes.index');
        Route::get('grading-schemes/{class}', [AdminGradingSchemeController::class, 'edit'])->name('grading-schemes.edit');
        Route::post('grading-schemes/{class}', [AdminGradingSchemeController::class, 'update'])->name('grading-schemes.update');

        Route::prefix('competencies')->name('competencies.')->group(function () {
            Route::get('/', [AdminCompetencyController::class, 'index'])->name('index');
            Route::get('/create', [AdminCompetencyController::class, 'create'])->name('create');
            Route::post('/', [AdminCompetencyController::class, 'store'])->name('store');
            Route::get('/{competency}', [AdminCompetencyController::class, 'show'])->name('show');
            Route::get('/{competency}/edit', [AdminCompetencyController::class, 'edit'])->name('edit');
            Route::put('/{competency}', [AdminCompetencyController::class, 'update'])->name('update');
            Route::delete('/{competency}', [AdminCompetencyController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('notifications')->name('notifications.')->group(function () {
            Route::get('/', [AdminNotificationController::class, 'index'])->name('index');
            Route::post('/mark-read', [AdminNotificationController::class, 'markRead'])->name('mark-read');
            Route::post('/mark-all-read', [AdminNotificationController::class, 'markAllRead'])->name('mark-all-read');
            Route::get('/preferences', [AdminNotificationController::class, 'preferences'])->name('preferences');
            Route::put('/preferences', [AdminNotificationController::class, 'updatePreferences'])->name('preferences.update');
        });

        // ── Subjects (shared controller, per-role scope) ───────────────
        Route::get('subjects', [SubjectController::class, 'index'])->name('subjects.index');
        Route::get('subjects/{class}/scores', [SubjectController::class, 'scores'])->name('subjects.scores');
        Route::post('subjects/{class}/verify', [SubjectController::class, 'verify'])->name('subjects.verify');
        Route::post('subjects/{class}/unverify', [SubjectController::class, 'unverify'])->name('subjects.unverify');

        // Academic record handed to Academic Affairs (AA).
        Route::prefix('academic-records')->name('academic-records.')->group(function () {
            Route::get('/', [AcademicRecordController::class, 'index'])->name('index');
            // export must be declared before the {student} wildcard, otherwise
            // "5/export" is swallowed by the show route.
            Route::get('/{student}/export', [AcademicRecordController::class, 'export'])->name('export');
            Route::get('/{student}', [AcademicRecordController::class, 'show'])->name('show');
        });

        Route::prefix('reports')->name('reports.')->group(function () {
            Route::get('/', [ReportController::class, 'index'])->name('index');
            Route::get('/enrollment', [ReportController::class, 'enrollment'])->name('enrollment');
            Route::get('/course-completion', [ReportController::class, 'courseCompletion'])->name('course-completion');
            Route::get('/student-performance', [ReportController::class, 'studentPerformance'])->name('student-performance');
            Route::get('/instructor-performance', [ReportController::class, 'instructorPerformance'])->name('instructor-performance');
            Route::get('/attendance', [ReportController::class, 'attendance'])->name('attendance');
            Route::get('/grade-distribution', [ReportController::class, 'gradeDistribution'])->name('grade-distribution');
            Route::post('/enrollment/import', [ReportController::class, 'importStudents'])->name('enrollment.import');
            Route::post('/course-completion/import', [ReportController::class, 'importCompletions'])->name('course-completion.import');
            Route::post('/attendance/import', [ReportController::class, 'importAttendance'])->name('attendance.import');
            Route::post('/grade-distribution/import', [ReportController::class, 'importGrades'])->name('grade-distribution.import');

            Route::any('/{type?}/export', [ReportController::class, 'export'])->name('export');
        });

        // Feedback routes
        Route::prefix('feedback')->name('feedback.')->group(function () {
            Route::post('/', [AdminFeedbackController::class, 'store'])->name('store');
            Route::delete('/{feedback}', [AdminFeedbackController::class, 'destroy'])->name('destroy');
            Route::post('/{feedback}/mark-read', [AdminFeedbackController::class, 'markRead'])->name('mark-read');
        });

        Route::prefix('audit-logs')->name('audit_logs.')->group(function () {
            Route::get('/', [AuditLogController::class, 'index'])->name('index');
            // Before the {auditLog} wildcard so "audit-logs/export" is not
            // treated as an audit log id.
            Route::get('/export', [AuditLogController::class, 'export'])->name('export');
            Route::get('/{auditLog}', [AuditLogController::class, 'show'])->name('show');
        });

        Route::get('/ai-monitoring', [AiMonitoringController::class, 'index'])->name('ai-monitoring.index');
        Route::put('/ai-monitoring/provider', [AiMonitoringController::class, 'updateProvider'])->name('ai-monitoring.provider.update');
        Route::post('/ai-monitoring/provider/test', [AiMonitoringController::class, 'testProvider'])
            ->name('ai-monitoring.provider.test')->middleware('throttle:10,1');

        Route::prefix('chatbot-training')->name('chatbot-training.')->group(function () {
            Route::get('/', [ChatbotTrainingController::class, 'index'])->name('index');
            Route::put('/settings', [ChatbotTrainingController::class, 'updateSettings'])->name('settings.update');
            Route::post('/test-connection', [ChatbotTrainingController::class, 'testConnection'])
                ->name('test-connection')->middleware('throttle:10,1');
            Route::post('/sandbox', [ChatbotTrainingController::class, 'sandbox'])
                ->name('sandbox')->middleware('throttle:20,1');
            Route::post('/knowledge', [ChatbotTrainingController::class, 'storeKnowledge'])->name('knowledge.store');
            Route::put('/knowledge/{knowledge}', [ChatbotTrainingController::class, 'updateKnowledge'])
                ->whereNumber('knowledge')->name('knowledge.update');
            Route::post('/knowledge/{knowledge}/toggle', [ChatbotTrainingController::class, 'toggleKnowledge'])
                ->whereNumber('knowledge')->name('knowledge.toggle');
            Route::delete('/knowledge/{knowledge}', [ChatbotTrainingController::class, 'destroyKnowledge'])
                ->whereNumber('knowledge')->name('knowledge.destroy');
        });

        // Completed F2F vs Online session analytics (institution-wide).
        Route::get('modality', [AdminLearningModalityController::class, 'index'])->name('modality.index');
        Route::get('modality/export', [AdminLearningModalityController::class, 'export'])->name('modality.export');

        /*
         * Exam integrity monitoring. Read-oriented, plus two audited writes:
         * a human review decision and the rule configuration. Events are
         * written only by the student beacon and the exam service, never from
         * these admin pages.
         */
        Route::prefix('exam-integrity')->name('exam-integrity.')->group(function () {
            Route::get('/', [AdminExamIntegrityController::class, 'index'])->name('index');
            Route::get('/activity', [AdminExamIntegrityController::class, 'activity'])->name('activity');
            Route::get('/alerts', [AdminExamIntegrityController::class, 'alerts'])->name('alerts');
            Route::get('/sessions', [AdminExamIntegrityController::class, 'sessions'])->name('sessions');
            Route::get('/sessions/{session}', [AdminExamIntegrityController::class, 'showSession'])
                ->whereNumber('session')->name('sessions.show');
            Route::post('/sessions/{session}/review', [AdminExamIntegrityController::class, 'updateReview'])
                ->whereNumber('session')->name('sessions.review');
            Route::get('/rules', [AdminExamIntegrityController::class, 'rules'])->name('rules');
            Route::put('/rules/{rule}', [AdminExamIntegrityController::class, 'updateRule'])
                ->whereNumber('rule')->name('rules.update');
            Route::post('/rules/{rule}/toggle', [AdminExamIntegrityController::class, 'toggleRule'])
                ->whereNumber('rule')->name('rules.toggle');
            Route::get('/investigations', [AdminExamIntegrityController::class, 'investigations'])->name('investigations');
        });

        /*
         * Deterministic school-rule console. Admin-only, and every write is
         * recorded in ai_rule_configuration_history plus the audit log.
         */
        Route::prefix('ai-rules')->name('ai-rules.')->group(function () {
            Route::get('/', [AiRuleController::class, 'index'])->name('index');
            Route::get('/create', [AiRuleController::class, 'create'])->name('create');
            Route::post('/', [AiRuleController::class, 'store'])->name('store');
            Route::get('/test', [AiRuleController::class, 'testForm'])->name('test');
            Route::post('/test', [AiRuleController::class, 'runTest'])->name('test.run');
            Route::get('/history', [AiRuleController::class, 'history'])->name('history');
            Route::get('/history/{execution}', [AiRuleController::class, 'showHistory'])
                ->whereNumber('execution')->name('history.show');
            Route::get('/configuration-history', [AiRuleController::class, 'configurationHistory'])
                ->name('configuration-history');
            Route::get('/analytics', [AiRuleController::class, 'analytics'])->name('analytics');
            Route::post('/run', [AiRuleController::class, 'run'])->name('run');
            Route::get('/{aiRule}/edit', [AiRuleController::class, 'edit'])->whereNumber('aiRule')->name('edit');
            Route::put('/{aiRule}', [AiRuleController::class, 'update'])->whereNumber('aiRule')->name('update');
            Route::delete('/{aiRule}', [AiRuleController::class, 'destroy'])->whereNumber('aiRule')->name('destroy');
            Route::post('/{aiRule}/toggle', [AiRuleController::class, 'toggle'])->whereNumber('aiRule')->name('toggle');
        });

        // Grade submission monitoring (master prompt §2): oversight of the LMS
        // grades faculty have extracted and submitted. Read-only — no official
        // record is edited here, and AA stays the source of truth.
        Route::prefix('grade-submissions')->name('grade-submissions.')->group(function () {
            Route::get('/', [AdminGradeSubmissionController::class, 'index'])->name('index');
            Route::get('/{gradeSubmission}', [AdminGradeSubmissionController::class, 'show'])
                ->whereNumber('gradeSubmission')->name('show');
        });
    });

    Route::middleware('role:'.Role::INSTRUCTOR)->prefix('instructor')->name('instructor.')->group(function () {
        Route::get('/dashboard', InstructorDashboard::class)->name('dashboard');
        // Same controller as admin, scoped to this instructor's own subjects.
        Route::get('subjects', [SubjectController::class, 'index'])->name('subjects.index');
        Route::get('subjects/{class}/scores', [SubjectController::class, 'scores'])->name('subjects.scores');
        Route::post('subjects/{class}/verify', [SubjectController::class, 'verify'])->name('subjects.verify');
        Route::post('/dashboard/clear-cache', [InstructorDashboard::class, 'clearCache'])->name('dashboard.clear-cache');
        Route::get('/dashboard/export', [InstructorDashboard::class, 'exportData'])->name('dashboard.export');
        Route::get('/dashboard/real-time-stats', [InstructorDashboard::class, 'getRealTimeStats'])->name('dashboard.real-time-stats');
        Route::get('/dashboard/search', [InstructorDashboard::class, 'search'])->name('dashboard.search');
        Route::get('/dashboard/analytics', [InstructorDashboard::class, 'getAnalytics'])->name('dashboard.analytics');
        Route::get('/dashboard/at-risk', [InstructorDashboard::class, 'atRisk'])->name('dashboard.at-risk');
        Route::get('/dashboard/to-check', [InstructorDashboard::class, 'toCheck'])->name('dashboard.to-check');
        Route::get('/dashboard/activities', [InstructorDashboard::class, 'activities'])->name('dashboard.activities');
        Route::get('/dashboard/performance', [InstructorDashboard::class, 'performance'])->name('dashboard.performance');

        // Aggregate list pages behind the dashboard cap hints. The class-scoped
        // indexes stay available for opening one class, but these show every
        // announcement/virtual class across the instructor's classes.
        Route::get('/virtual-classes', [InstructorVirtualClassController::class, 'all'])->name('virtual-classes.index');
        Route::get('/announcements', [InstructorAnnouncementController::class, 'all'])->name('announcements.index');

        // WW/PT/QA grade sheets and the teacher → AA review workflow.
        Route::get('/grading', [InstructorGradeSheetController::class, 'index'])->name('grading.index');

        // LMS Reports — exportable assessment/grade-reference reports (Section 5).
        Route::get('/reports', [InstructorReportController::class, 'index'])->name('reports.index');

        // F2F vs Online analytics, scoped to this instructor's own classes.
        Route::get('/modality', [InstructorLearningModalityController::class, 'index'])->name('modality.index');
        Route::get('/modality/export', [InstructorLearningModalityController::class, 'export'])->name('modality.export');

        // Exam integrity reviews for this instructor's own examinations only.
        Route::prefix('exam-integrity')->name('exam-integrity.')->group(function () {
            Route::get('/', [InstructorExamIntegrityController::class, 'index'])->name('index');
            Route::get('/sessions/{session}', [InstructorExamIntegrityController::class, 'show'])
                ->whereNumber('session')->name('show');
            Route::post('/sessions/{session}/review', [InstructorExamIntegrityController::class, 'updateReview'])
                ->whereNumber('session')->name('review');
            Route::post('/sessions/{session}/notes', [InstructorExamIntegrityController::class, 'storeNote'])
                ->whereNumber('session')->name('notes.store');
        });

        // Grade extraction & submission (master prompt §4): extract → preview →
        // export → submit, with submission history. Submitting records an LMS
        // snapshot only — AA keeps the official final grades.
        Route::prefix('grade-submissions')->name('grade-submissions.')->group(function () {
            Route::get('/', [InstructorGradeSubmissionController::class, 'index'])->name('index');
            Route::get('/classes/{class}/preview', [InstructorGradeSubmissionController::class, 'preview'])->name('preview');
            Route::get('/classes/{class}/export', [InstructorGradeSubmissionController::class, 'export'])->name('export');
            Route::post('/classes/{class}', [InstructorGradeSubmissionController::class, 'store'])->name('store');

            // Integer-constrained so literal segments are never mistaken for a
            // submission id.
            Route::get('/{gradeSubmission}', [InstructorGradeSubmissionController::class, 'show'])
                ->whereNumber('gradeSubmission')->name('show');
        });

        // Course-agnostic exam listing/creation. ExamController@index and @create
        // do not depend on a course, so these avoid a dummy course segment.
        Route::prefix('exams')->name('exams.')->group(function () {
            Route::get('/', [InstructorExamController::class, 'index'])->name('index');
            Route::get('/create', [InstructorExamController::class, 'create'])->name('create');
            Route::post('/', [InstructorExamController::class, 'store'])->name('store');
        });

        Route::prefix('courses')->name('courses.')->group(function () {
            Route::get('/', [InstructorCourseController::class, 'index'])->name('index');
            Route::get('/{course}', [InstructorCourseController::class, 'show'])->name('show');
            Route::get('/{course}/edit', [InstructorCourseController::class, 'edit'])->name('edit');
            Route::put('/{course}', [InstructorCourseController::class, 'update'])->name('update');

            Route::get('/{course}/modules', [InstructorModuleController::class, 'index'])->name('modules.index');
            Route::get('/{course}/lessons', [InstructorLessonController::class, 'index'])->name('lessons.index');

            Route::prefix('{course}')->group(function () {
                Route::prefix('modules')->name('modules.')->group(function () {
                    Route::get('/', [InstructorModuleController::class, 'index'])->name('index');
                    Route::get('/create', [InstructorModuleController::class, 'create'])->name('create');
                    Route::post('/', [InstructorModuleController::class, 'store'])->name('store');
                    Route::get('/{module}', [InstructorModuleController::class, 'show'])->name('show');
                    Route::get('/{module}/edit', [InstructorModuleController::class, 'edit'])->name('edit');
                    Route::put('/{module}', [InstructorModuleController::class, 'update'])->name('update');
                    Route::delete('/{module}', [InstructorModuleController::class, 'destroy'])->name('destroy');
                    Route::post('/reorder', [InstructorModuleController::class, 'reorder'])->name('reorder');
                    Route::post('/{module}/publish', [InstructorModuleController::class, 'publish'])->name('publish');
                    Route::post('/{module}/unpublish', [InstructorModuleController::class, 'unpublish'])->name('unpublish');

                    // Module attachments
                    Route::post('/{module}/attachments', [InstructorModuleController::class, 'uploadAttachment'])->name('attachments.upload');
                    Route::delete('/{module}/attachments/{attachment}', [InstructorModuleController::class, 'deleteAttachment'])->name('attachments.delete');
                    Route::post('/{module}/attachments/reorder', [InstructorModuleController::class, 'reorderAttachments'])->name('attachments.reorder');

                    Route::prefix('{module}/lessons')->name('lessons.')->group(function () {
                        // Bind lesson to this module so route model binding scopes correctly
                        Route::bind('lesson', function ($value, $route) {
                            return \App\Models\Lesson::where('id', $value)
                                ->where('module_id', $route->parameter('module'))
                                ->firstOrFail();
                        });

                        Route::get('/', [InstructorLessonController::class, 'index'])->name('index');
                        Route::get('/create', [InstructorLessonController::class, 'create'])->name('create');
                        Route::post('/', [InstructorLessonController::class, 'store'])->name('store');
                        Route::get('/{lesson}', [InstructorLessonController::class, 'show'])->name('show');
                        Route::get('/{lesson}/edit', [InstructorLessonController::class, 'edit'])->name('edit');
                        Route::put('/{lesson}', [InstructorLessonController::class, 'update'])->name('update');
                        Route::delete('/{lesson}', [InstructorLessonController::class, 'destroy'])->name('destroy');
                        Route::post('/reorder', [InstructorLessonController::class, 'reorder'])->name('reorder');

                        // Lesson Materials Management
                        Route::get('/{lesson}/materials', [InstructorLessonController::class, 'materials'])->name('materials');
                        Route::post('/{lesson}/materials/upload', [InstructorLessonController::class, 'uploadMaterialFile'])->name('materials.upload');
                        Route::post('/{lesson}/materials', [InstructorLessonController::class, 'addMaterial'])->name('materials.add');
                        Route::put('/{lesson}/materials/{material}', [InstructorLessonController::class, 'updateMaterial'])->name('materials.update');
                        Route::delete('/{lesson}/materials/{material}', [InstructorLessonController::class, 'deleteMaterial'])->name('materials.delete');
                        Route::post('/{lesson}/materials/set-all-required', [InstructorLessonController::class, 'setAllMaterialsRequired'])->name('materials.set-all-required');
                        Route::post('/{lesson}/materials/set-all-optional', [InstructorLessonController::class, 'setAllMaterialsOptional'])->name('materials.set-all-optional');
                    });
                });

                Route::prefix('assignments')->name('assignments.')->group(function () {
                    Route::get('/', [InstructorAssignmentController::class, 'index'])->name('index');
                    Route::get('/create', [InstructorAssignmentController::class, 'create'])->name('create');
                    Route::post('/', [InstructorAssignmentController::class, 'store'])->name('store');
                    Route::get('/{assignment}', [InstructorAssignmentController::class, 'show'])->name('show');
                    Route::get('/{assignment}/edit', [InstructorAssignmentController::class, 'edit'])->name('edit');
                    Route::put('/{assignment}', [InstructorAssignmentController::class, 'update'])->name('update');
                    Route::delete('/{assignment}', [InstructorAssignmentController::class, 'destroy'])->name('destroy');
                    Route::post('/{assignment}/publish', [InstructorAssignmentController::class, 'publish'])->name('publish');
                    Route::post('/{assignment}/close', [InstructorAssignmentController::class, 'close'])->name('close');
                    Route::get('/{assignment}/submissions', [InstructorAssignmentController::class, 'submissions'])->name('submissions');
                    Route::get('/{assignment}/submissions/{submission}', [InstructorAssignmentController::class, 'showSubmission'])->name('submissions.show');
                    Route::post('/{assignment}/submissions/{submission}/grade', [InstructorAssignmentController::class, 'gradeSubmission'])->name('submissions.grade');
                    Route::post('/{assignment}/extensions', [InstructorAssignmentController::class, 'grantExtension'])->name('extensions.grant');
                    Route::delete('/{assignment}/extensions/{student_id}', [InstructorAssignmentController::class, 'revokeExtension'])->name('extensions.revoke');
                });

                Route::prefix('quizzes')->name('quizzes.')->group(function () {
                    Route::get('/', [InstructorQuizController::class, 'index'])->name('index');
                    Route::get('/create', [InstructorQuizController::class, 'create'])->name('create');
                    Route::post('/', [InstructorQuizController::class, 'store'])->name('store');
                    Route::get('/{quiz}', [InstructorQuizController::class, 'show'])->name('show');
                    Route::get('/{quiz}/edit', [InstructorQuizController::class, 'edit'])->name('edit');
                    Route::put('/{quiz}', [InstructorQuizController::class, 'update'])->name('update');
                    Route::delete('/{quiz}', [InstructorQuizController::class, 'destroy'])->name('destroy');
                    Route::post('/{quiz}/publish', [InstructorQuizController::class, 'publish'])->name('publish');
                    Route::post('/{quiz}/close', [InstructorQuizController::class, 'close'])->name('close');
                    Route::post('/{quiz}/import', [InstructorQuizController::class, 'importQuestions'])->name('import');
                    Route::get('/{quiz}/export/text', [InstructorQuizController::class, 'exportText'])->name('export.text');
                    Route::get('/{quiz}/export/csv', [InstructorQuizController::class, 'exportCsv'])->name('export.csv');
                    Route::get('/{quiz}/export/answers/{student_id}', [InstructorQuizController::class, 'exportWithAnswers'])->name('export.answers');
                    Route::get('/{quiz}/attempts', [InstructorQuizController::class, 'attempts'])->name('attempts');
                    Route::get('/{quiz}/attempts/{attempt}', [InstructorQuizController::class, 'showAttempt'])->name('attempts.show');
                    Route::post('/{quiz}/attempts/{attempt}/grade', [InstructorQuizController::class, 'gradeAttempt'])->name('attempts.grade');
                    Route::post('/{quiz}/extensions', [InstructorQuizController::class, 'grantExtension'])->name('extensions.grant');
                    Route::delete('/{quiz}/extensions/{student_id}', [InstructorQuizController::class, 'revokeExtension'])->name('extensions.revoke');
                });

                Route::prefix('exams')->name('exams.')->group(function () {
                    Route::get('/', [InstructorExamController::class, 'index'])->name('index');
                    Route::get('/create', [InstructorExamController::class, 'create'])->name('create');
                    Route::post('/', [InstructorExamController::class, 'store'])->name('store');
                    Route::get('/{exam}', [InstructorExamController::class, 'show'])->name('show');
                    Route::get('/{exam}/edit', [InstructorExamController::class, 'edit'])->name('edit');
                    Route::put('/{exam}', [InstructorExamController::class, 'update'])->name('update');
                    Route::delete('/{exam}', [InstructorExamController::class, 'destroy'])->name('destroy');
                    Route::post('/{exam}/publish', [InstructorExamController::class, 'publish'])->name('publish');
                    Route::post('/{exam}/close', [InstructorExamController::class, 'close'])->name('close');
                    Route::post('/{exam}/extensions', [InstructorExamController::class, 'grantExtension'])->name('extensions.grant');
                    Route::delete('/{exam}/extensions/{student_id}', [InstructorExamController::class, 'revokeExtension'])->name('extensions.revoke');

                    // Questions — the exam could be created but held nothing.
                    Route::get('/{exam}/questions', [InstructorExamController::class, 'questions'])->name('questions.index');
                    Route::post('/{exam}/questions', [InstructorExamController::class, 'storeQuestion'])->name('questions.store');
                    Route::post('/{exam}/questions/attach', [InstructorExamController::class, 'attachQuestions'])->name('questions.attach');
                    Route::post('/{exam}/questions/import', [InstructorExamController::class, 'importQuestions'])->name('questions.import');
                    Route::post('/{exam}/questions/reorder', [InstructorExamController::class, 'reorderQuestions'])->name('questions.reorder');
                    Route::put('/{exam}/questions/{question}', [InstructorExamController::class, 'updateQuestion'])->whereNumber('question')->name('questions.update');
                    Route::delete('/{exam}/questions/{question}', [InstructorExamController::class, 'destroyQuestion'])->whereNumber('question')->name('questions.destroy');
                });

                Route::prefix('rubrics')->name('rubrics.')->group(function () {
                    Route::get('/', [InstructorRubricController::class, 'index'])->name('index');
                    Route::get('/create', [InstructorRubricController::class, 'create'])->name('create');
                    Route::post('/', [InstructorRubricController::class, 'store'])->name('store');
                    Route::get('/{rubric}', [InstructorRubricController::class, 'show'])->name('show');
                    Route::get('/{rubric}/edit', [InstructorRubricController::class, 'edit'])->name('edit');
                    Route::put('/{rubric}', [InstructorRubricController::class, 'update'])->name('update');
                    Route::delete('/{rubric}', [InstructorRubricController::class, 'destroy'])->name('destroy');
                });

                Route::prefix('announcements')->name('announcements.')->group(function () {
                    Route::get('/', [InstructorAnnouncementController::class, 'index'])->name('index');
                    Route::get('/create', [InstructorAnnouncementController::class, 'create'])->name('create');
                    Route::post('/', [InstructorAnnouncementController::class, 'store'])->name('store');
                    Route::get('/{announcement}', [InstructorAnnouncementController::class, 'show'])->name('show');
                    Route::get('/{announcement}/edit', [InstructorAnnouncementController::class, 'edit'])->name('edit');
                    Route::put('/{announcement}', [InstructorAnnouncementController::class, 'update'])->name('update');
                    Route::delete('/{announcement}', [InstructorAnnouncementController::class, 'destroy'])->name('destroy');
                    Route::post('/{announcement}/pin', [InstructorAnnouncementController::class, 'pin'])->name('pin');
                });
            });
        });

        Route::prefix('classes')->name('classes.')->group(function () {
            Route::get('/', [InstructorClassController::class, 'index'])->name('index');
            Route::get('/{class}', [InstructorClassController::class, 'show'])->name('show');
            Route::get('/{class}/roster', [InstructorClassController::class, 'roster'])->name('roster');

            Route::prefix('{class}/attendance')->name('attendance.')->group(function () {
                Route::get('/', [InstructorAttendanceController::class, 'index'])->name('index');
                Route::get('/create', [InstructorAttendanceController::class, 'create'])->name('create');
                Route::post('/', [InstructorAttendanceController::class, 'store'])->name('store');
                Route::get('/{attendance}', [InstructorAttendanceController::class, 'show'])->name('show');
                Route::get('/{attendance}/edit', [InstructorAttendanceController::class, 'edit'])->name('edit');
                Route::put('/{attendance}', [InstructorAttendanceController::class, 'update'])->name('update');
            });

            Route::post('{class}/semester-meeting', [InstructorHybridGradebookController::class, 'updateSemesterMeeting'])
                ->name('semester-meeting.update');

            Route::prefix('{class}/gradebook')->name('gradebook.')->group(function () {
                Route::get('/', [InstructorGradebookController::class, 'index'])->name('index');
                Route::post('/grades', [InstructorGradebookController::class, 'storeGrade'])->name('grades.store');
                Route::post('/grades/bulk', [InstructorGradebookController::class, 'storeBulkGrades'])->name('grades.bulk');
                Route::put('/grades/{grade}', [InstructorGradebookController::class, 'updateGrade'])->name('grades.update');
                Route::post('/grades/release', [InstructorGradebookController::class, 'releaseGrades'])->name('grades.release');
                Route::get('/export', [InstructorGradebookController::class, 'export'])->name('export');
                Route::get('/matrix', [InstructorHybridGradebookController::class, 'index'])->name('matrix');
                Route::post('/matrix', [InstructorHybridGradebookController::class, 'store'])->name('matrix.store');
                Route::get('/matrix/export/excel', [InstructorHybridGradebookController::class, 'exportExcel'])->name('matrix.export.excel');
                Route::get('/matrix/export/pdf', [InstructorHybridGradebookController::class, 'exportPdf'])->name('matrix.export.pdf');
                Route::get('/students/{student}', [InstructorGradebookController::class, 'studentGrades'])->name('student');

                // Instructor-defined grading configuration (weights must total 100%).
                Route::get('/grading-config', [InstructorGradingConfigController::class, 'edit'])->name('grading-config.edit');
                Route::post('/grading-config', [InstructorGradingConfigController::class, 'update'])->name('grading-config.update');
                Route::delete('/grading-config', [InstructorGradingConfigController::class, 'destroy'])->name('grading-config.destroy');

                // Versioned WW/PT/QA scheme and the teacher → AA workflow.
                Route::get('/scheme', [InstructorGradingSchemeController::class, 'edit'])->name('scheme.edit');
                Route::post('/scheme', [InstructorGradingSchemeController::class, 'update'])->name('scheme.update');
                Route::get('/sheet', [InstructorGradeSheetController::class, 'show'])->name('sheet.show');
                Route::post('/sheet/start', [InstructorGradeSheetController::class, 'startAssessment'])->name('sheet.start');
                Route::post('/sheet/compute', [InstructorGradeSheetController::class, 'compute'])->name('sheet.compute');
                Route::post('/sheet/submit', [InstructorGradeSheetController::class, 'submit'])->name('sheet.submit');
            });

            Route::prefix('{class}/grading')->name('grading.')->group(function () {
                Route::get('/home', [InstructorHomeAssessmentController::class, 'index'])->name('home.index');
                Route::post('/home-items', [InstructorHomeAssessmentController::class, 'store'])->name('home.store');
                Route::get('/home-items/{gradeItem}', [InstructorHomeAssessmentController::class, 'show'])->name('home.show');
                Route::post('/home-submissions/{submission}/evaluate', [InstructorHomeAssessmentController::class, 'evaluate'])->name('home.evaluate');

                // Manual Face-to-Face (F2F) assessment items & spreadsheet score encoding
                Route::prefix('f2f')->name('f2f.')->group(function () {
                    Route::get('/', [InstructorF2fGradingController::class, 'index'])->name('index');
                    Route::post('/items', [InstructorF2fGradingController::class, 'storeItem'])->name('items.store');
                    Route::put('/items/{gradeItem}', [InstructorF2fGradingController::class, 'updateItem'])
                        ->whereNumber('gradeItem')->name('items.update');
                    Route::delete('/items/{gradeItem}', [InstructorF2fGradingController::class, 'destroyItem'])
                        ->whereNumber('gradeItem')->name('items.destroy');
                    Route::post('/scores', [InstructorF2fGradingController::class, 'saveScores'])->name('scores.save');
                    Route::get('/export', [InstructorF2fGradingController::class, 'exportCsv'])->name('export');
                });
            });

            Route::prefix('{class}/calendar')->name('calendar.')->group(function () {
                Route::get('/', [InstructorCalendarController::class, 'index'])->name('index');
                Route::get('/create', [InstructorCalendarController::class, 'create'])->name('create');
                Route::post('/', [InstructorCalendarController::class, 'store'])->name('store');
            });

            Route::prefix('{class}/virtual_classes')->name('virtual_classes.')->group(function () {
                Route::get('/', [InstructorVirtualClassController::class, 'index'])->name('index');
                Route::get('/create', [InstructorVirtualClassController::class, 'create'])->name('create');
                Route::post('/', [InstructorVirtualClassController::class, 'store'])->name('store');
                Route::get('/{virtualClass}', [InstructorVirtualClassController::class, 'show'])->name('show');
                // Edit / reschedule / cancel (master prompt §3).
                Route::get('/{virtualClass}/edit', [InstructorVirtualClassController::class, 'edit'])->name('edit');
                Route::put('/{virtualClass}', [InstructorVirtualClassController::class, 'update'])->name('update');
                Route::post('/{virtualClass}/cancel', [InstructorVirtualClassController::class, 'cancel'])->name('cancel');

                // Built-in Virtual Classroom (LiveKit): room, token, leave.
                // Token generation is the expensive, abuse-prone action — rate
                // limit it (master prompt §12).
                Route::get('/{virtualClass}/room', [VirtualClassRoomController::class, 'instructorRoom'])->name('room');
                Route::post('/{virtualClass}/token', [VirtualClassRoomController::class, 'instructorToken'])->name('token')->middleware('throttle:20,1');
                Route::post('/{virtualClass}/leave', [VirtualClassRoomController::class, 'instructorLeave'])->name('leave');

                // Dashboard poll: live headcount, roster and session trend.
                Route::get('/{virtualClass}/live-count', [InstructorVirtualClassController::class, 'liveCount'])->name('live-count');

                Route::post('/{virtualClass}/start', [InstructorVirtualClassController::class, 'start'])->name('start');
                Route::post('/{virtualClass}/end', [InstructorVirtualClassController::class, 'end'])->name('end');
                Route::post('/{virtualClass}/reuse', [InstructorVirtualClassController::class, 'reuse'])->name('reuse');
                Route::delete('/{virtualClass}', [InstructorVirtualClassController::class, 'destroy'])->name('destroy');
                Route::post('/{virtualClass}/mute-all', [InstructorVirtualClassController::class, 'muteAll'])->name('mute-all');
                Route::post('/{virtualClass}/attendance/{student}', [InstructorVirtualClassController::class, 'updateAttendance'])->name('attendance.update');
                Route::post('/{virtualClass}/attendance-bulk', [InstructorVirtualClassController::class, 'bulkUpdateAttendance'])->name('attendance.bulk');
            });

            Route::prefix('{class}/learning-plans')->name('learning-plans.')->group(function () {
                Route::get('/', [InstructorLearningPlanController::class, 'index'])->name('index');
                Route::post('/{student}', [InstructorLearningPlanController::class, 'store'])->name('store');
            });

            Route::prefix('{class}/student_module_assignments')->name('student_module_assignments.')->group(function () {
                Route::get('/', [StudentModuleAssignmentController::class, 'index'])->name('index');
                Route::get('/create', [StudentModuleAssignmentController::class, 'create'])->name('create');
                Route::post('/', [StudentModuleAssignmentController::class, 'store'])->name('store');
                Route::delete('/{assignment}', [StudentModuleAssignmentController::class, 'destroy'])->name('destroy');
            });

            Route::prefix('{class}/section_module_assignments')->name('section_module_assignments.')->group(function () {
                Route::get('/', [SectionModuleAssignmentController::class, 'index'])->name('index');
                Route::get('/create', [SectionModuleAssignmentController::class, 'create'])->name('create');
                Route::post('/', [SectionModuleAssignmentController::class, 'store'])->name('store');
                Route::delete('/{assignment}', [SectionModuleAssignmentController::class, 'destroy'])->name('destroy');
            });
        });

        Route::prefix('learning-plans')->name('learning-plans.')->group(function () {
            Route::patch('/{learningPlan}', [InstructorLearningPlanController::class, 'update'])->name('update');
        });

        Route::prefix('question-banks')->name('question_banks.')->group(function () {
            Route::get('/', [InstructorQuestionBankController::class, 'index'])->name('index');
            Route::get('/create', [InstructorQuestionBankController::class, 'create'])->name('create');
            Route::post('/', [InstructorQuestionBankController::class, 'store'])->name('store');

            // Declared ahead of /{questionBank}: otherwise the wildcard swallows
            // "categories" and the segment never reaches the controller.
            Route::prefix('categories')->name('categories.')->group(function () {
                Route::get('/', [InstructorQuestionCategoryController::class, 'index'])->name('index');
                Route::post('/', [InstructorQuestionCategoryController::class, 'store'])->name('store');
                Route::put('/{questionCategory}', [InstructorQuestionCategoryController::class, 'update'])->name('update');
                Route::delete('/{questionCategory}', [InstructorQuestionCategoryController::class, 'destroy'])->name('destroy');
            });

            Route::prefix('statistics')->name('statistics.')->group(function () {
                Route::get('/', [InstructorQuestionStatisticsController::class, 'index'])->name('index');
            });

            Route::get('/{questionBank}', [InstructorQuestionBankController::class, 'show'])->name('show');
            Route::get('/{questionBank}/edit', [InstructorQuestionBankController::class, 'edit'])->name('edit');
            Route::put('/{questionBank}', [InstructorQuestionBankController::class, 'update'])->name('update');
            Route::delete('/{questionBank}', [InstructorQuestionBankController::class, 'destroy'])->name('destroy');

            // Questions inside a bank.
            Route::post('/{questionBank}/questions', [InstructorQuestionBankController::class, 'storeQuestion'])->name('questions.store');
            Route::put('/{questionBank}/questions/{question}', [InstructorQuestionBankController::class, 'updateQuestion'])->name('questions.update');
            Route::delete('/{questionBank}/questions/{question}', [InstructorQuestionBankController::class, 'destroyQuestion'])->name('questions.destroy');
        });

        // Test Bank — every question the instructor may use, across their own
        // and admin-shared banks (§1, §6).
        Route::prefix('test-bank')->name('test_bank.')->group(function () {
            Route::get('/', [InstructorQuestionLibraryController::class, 'index'])->name('index');
            // Create a question (and its answer key) without first walking into a
            // bank's long edit page. The question still lands in a chosen bank.
            Route::post('/questions', [InstructorQuestionLibraryController::class, 'store'])->name('questions.store');
            Route::get('/questions/{question}/preview', [InstructorQuestionLibraryController::class, 'preview'])->name('questions.preview');
        });

        Route::prefix('submissions')->name('submissions.')->group(function () {
            Route::post('/{submission}/suggest-feedback', [InstructorGradebookController::class, 'suggestFeedback'])->name('suggest-feedback');
        });

        // Enrollment records are VIEW-ONLY for faculty: enrollment arrives
        // via the Super Admin's "Sync from AA" (AA = source of truth).
        Route::prefix('enrollments')->name('enrollments.')->group(function () {
            Route::get('/', [InstructorEnrollmentController::class, 'index'])->name('index');
            Route::get('/{enrollment}', [InstructorEnrollmentController::class, 'show'])->name('show');
        });
    });

    Route::middleware('role:'.Role::STUDENT)->prefix('student')->name('student.')->group(function () {
        Route::get('/dashboard', StudentDashboard::class)->name('dashboard');
        Route::post('/dashboard/clear-cache', [StudentDashboard::class, 'clearCache'])->name('dashboard.clear-cache');
        Route::get('/dashboard/real-time-stats', [StudentDashboard::class, 'getRealTimeStats'])->name('dashboard.real-time-stats');
        Route::get('/dashboard/search', [StudentDashboard::class, 'search'])->name('dashboard.search');
        Route::get('/dashboard/analytics', [StudentDashboard::class, 'getAnalytics'])->name('dashboard.analytics');
        Route::get('/incomplete', [StudentDashboard::class, 'incomplete'])->name('incomplete');
        Route::get('courses', [StudentCourseController::class, 'index'])->name('courses.index');
        // Read-only: shows the subjects this student is actually enrolled in.
        Route::get('subjects', [SubjectController::class, 'index'])->name('subjects.index');
        Route::get('subjects/{class}/scores', [SubjectController::class, 'scores'])->name('subjects.scores');
        Route::get('lessons', [StudentLessonController::class, 'indexAll'])->name('lessons.index');
        Route::get('enrollments', [StudentEnrollmentController::class, 'index'])->name('enrollments.index');
        Route::get('enrollments/{enrollment}', [StudentEnrollmentController::class, 'show'])->name('enrollments.show');

        Route::prefix('learning-plans')->name('learning-plans.')->group(function () {
            Route::get('/', [StudentLearningPlanController::class, 'index'])->name('index');
            Route::post('/generate', [StudentLearningPlanController::class, 'generate'])->name('generate');
            Route::get('/{learningPlan}', [StudentLearningPlanController::class, 'show'])->name('show');
            Route::patch('/{learningPlan}/items/{item}', [StudentLearningPlanController::class, 'updateItem'])->name('items.update');
        });

        Route::prefix('assistant')->name('assistant.')->group(function () {
            Route::get('/', [StudentAssistantController::class, 'index'])->name('index');
            Route::post('/', [StudentAssistantController::class, 'store'])->name('store')->middleware('throttle:20,1');
            Route::get('/conversations/{conversation}', [StudentAssistantController::class, 'show'])
                ->whereNumber('conversation')->name('conversations.show');
            Route::patch('/conversations/{conversation}', [StudentAssistantController::class, 'rename'])
                ->whereNumber('conversation')->name('conversations.rename');
            Route::delete('/conversations/{conversation}', [StudentAssistantController::class, 'destroy'])
                ->whereNumber('conversation')->name('conversations.destroy');
        });


        Route::get('/progress', ProgressController::class)->name('progress');
        Route::get('/grades', [StudentOfficialGradeController::class, 'index'])->name('grades.index');
        Route::get('/modality', [StudentLearningModalityController::class, 'index'])->name('modality.index');
        Route::get('/calendar', [StudentClassController::class, 'calendar'])->name('calendar');

        Route::prefix('courses')->name('courses.')->group(function () {
            Route::get('/', [StudentCourseController::class, 'index'])->name('index');
            Route::get('/{course}', [StudentCourseController::class, 'show'])->name('show');
            Route::get('/lessons/all', [StudentLessonController::class, 'indexAll'])->name('lessons.all');

            Route::prefix('{course}')->group(function () {
                // Scoped to the course so the "Lessons" picker does not drop
                // the student onto the cross-course indexAll() list.
                Route::get('/lessons', [StudentLessonController::class, 'index'])->name('lessons.index');

                Route::prefix('modules')->name('modules.')->group(function () {
                    Route::get('/', [StudentModuleController::class, 'index'])->name('index');
                    Route::get('/{module}', [StudentModuleController::class, 'show'])->name('show');

                    Route::prefix('{module}/lessons')->name('lessons.')->group(function () {
                        Route::get('/{lesson}', [StudentLessonController::class, 'show'])->name('show');
                        Route::get('/{lesson}/checklist', [StudentLessonController::class, 'checklist'])->name('checklist');
                        Route::post('/{lesson}/complete', [StudentLessonController::class, 'complete'])->name('complete');
                        Route::post('/{lesson}/materials/{material}/accessed', [StudentLessonController::class, 'markMaterial'])->name('materials.accessed');
                    });
                });

                Route::prefix('assignments')->name('assignments.')->group(function () {
                    Route::get('/', [StudentAssignmentController::class, 'index'])->name('index');
                    Route::get('/{assignment}', [StudentAssignmentController::class, 'show'])->name('show');
                    Route::get('/{assignment}/submit', [StudentAssignmentController::class, 'submitForm'])->name('submit');
                    Route::post('/{assignment}/submit', [StudentAssignmentController::class, 'submit'])->name('submit.store');
                    Route::get('/{assignment}/submissions/{submission}', [StudentAssignmentController::class, 'showSubmission'])->name('submissions.show');
                });

                Route::prefix('quizzes')->name('quizzes.')->group(function () {
                    Route::get('/', [StudentQuizController::class, 'index'])->name('index');
                    Route::get('/{quiz}', [StudentQuizController::class, 'show'])->name('show');
                    Route::get('/{quiz}/attempt', [StudentQuizController::class, 'startAttempt'])->name('attempt.start');
                    // Start buttons POST here (CSRF-protected); it creates the
                    // attempt and redirects to the GET route, which only resumes.
                    Route::post('/{quiz}/attempt/begin', [StudentQuizController::class, 'beginAttempt'])->name('attempt.begin');
                    Route::post('/{quiz}/attempt', [StudentQuizController::class, 'storeAttempt'])->name('attempt.store');
                    Route::get('/{quiz}/attempts/{attempt}', [StudentQuizController::class, 'showAttempt'])->name('attempts.show');
                });

                Route::prefix('exams')->name('exams.')->group(function () {
                    Route::get('/', [StudentExamController::class, 'index'])->name('index');
                    Route::get('/{exam}', [StudentExamController::class, 'show'])->name('show');
                    Route::get('/{exam}/confirm', [StudentExamController::class, 'confirmStart'])->name('confirm');
                    Route::get('/{exam}/attempt', [StudentExamController::class, 'startAttempt'])->name('attempt.start');
                    // The confirm screen's Start Exam button is a form; this is
                    // what it posts to. It creates the attempt, then redirects
                    // to the GET route above.
                    Route::post('/{exam}/attempt/begin', [StudentExamController::class, 'beginAttempt'])->name('attempt.begin');
                    Route::post('/{exam}/attempt/proctor', [StudentExamController::class, 'recordProctoringEvent'])->name('attempt.proctor');
                    Route::post('/{exam}/attempt', [StudentExamController::class, 'storeAttempt'])->name('attempt.store');
                    Route::get('/{exam}/attempts/{attempt}', [StudentExamController::class, 'showAttempt'])->name('attempts.show');
                });

                Route::prefix('announcements')->name('announcements.')->group(function () {
                    Route::get('/', [StudentAnnouncementController::class, 'index'])->name('index');
                    Route::get('/{announcement}', [StudentAnnouncementController::class, 'show'])->name('show');
                });
            });
        });

        // Aggregate list pages behind the dashboard cap hints.
        Route::get('/virtual-classes', [StudentVirtualClassController::class, 'all'])->name('virtual-classes.index');
        Route::get('/announcements', [StudentAnnouncementController::class, 'all'])->name('announcements.index');

        Route::prefix('classes')->name('classes.')->group(function () {
            Route::get('/', [StudentClassController::class, 'index'])->name('index');
            Route::get('/{class}', [StudentClassController::class, 'show'])->name('show');
            // Self-enrollment removed: enrollment arrives via the AA sync only.

            Route::prefix('{class}/gradebook')->name('gradebook.')->group(function () {
                Route::get('/', [StudentGradebookController::class, 'index'])->name('index');
            });

            Route::prefix('{class}/grading')->name('grading.')->group(function () {
                Route::get('/home', [StudentHomeAssessmentController::class, 'index'])->name('home.index');
                Route::post('/home/{gradeItem}', [StudentHomeAssessmentController::class, 'submit'])->name('home.submit');
            });

            Route::prefix('{class}/virtual_classes')->name('virtual_classes.')->group(function () {
                Route::get('/', [StudentVirtualClassController::class, 'index'])->name('index');
                Route::get('/live', [StudentVirtualClassController::class, 'live'])->name('live');
                Route::get('/{virtualClass}', [StudentVirtualClassController::class, 'show'])->name('show');

                // Kept cheap: the details page polls it while it waits for the
                // instructor to open the room.
                Route::get('/{virtualClass}/status', [StudentVirtualClassController::class, 'status'])->name('status');

                // Built-in Virtual Classroom (LiveKit): room, token, leave.
                // Token generation is the expensive, abuse-prone action — rate
                // limit it (master prompt §12).
                Route::get('/{virtualClass}/room', [VirtualClassRoomController::class, 'studentRoom'])->name('room');
                Route::post('/{virtualClass}/token', [VirtualClassRoomController::class, 'studentToken'])->name('token')->middleware('throttle:20,1');
                Route::post('/{virtualClass}/leave', [VirtualClassRoomController::class, 'studentLeave'])->name('leave');

                Route::post('/{virtualClass}/join', [StudentVirtualClassController::class, 'join'])->name('join');
            });
        });
    });

    // AA Staff / Academic Officer — VIEW-ONLY panel. GET routes only:
    // the official records and final grades stay in the AA system, so this
    // panel deliberately exposes no create/update/delete actions.
    Route::middleware('role:'.Role::AA_STAFF)->prefix('aa')->name('aa.')->group(function () {
        Route::get('/dashboard', AaDashboardController::class)->name('dashboard');

        Route::get('/courses', [AaCourseController::class, 'index'])->name('courses.index');
        Route::get('/courses/{course}', [AaCourseController::class, 'show'])->name('courses.show');

        Route::get('/students', [AaStudentController::class, 'index'])->name('students.index');

        Route::get('/enrollments', [AaEnrollmentController::class, 'index'])->name('enrollments.index');

        // LMS assessment reports (grade reference — hindi official grades).
        // export must precede {course}: otherwise "export" is swallowed by the
        // course wildcard and route-model binding 404s.
        Route::get('/reports/export', [AaReportController::class, 'export'])->name('reports.export');
        Route::get('/reports', [AaReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/{course}', [AaReportController::class, 'show'])->name('reports.show');

        Route::get('/progress', [AaProgressController::class, 'index'])->name('progress.index');

        // LMS grade-submission statuses — read-only (master prompt §3).
        Route::get('/grade-submissions', [AaGradeSubmissionController::class, 'index'])->name('grade-submissions.index');

        // Academic Affairs grading workflow: review, approve, publish, lock,
        // and authorize corrections. Teachers cannot reach these routes.
        Route::prefix('grading')->name('grading.')->group(function () {
            Route::get('/', [AaGradingController::class, 'index'])->name('index');
            Route::get('/export', [AaGradingController::class, 'export'])->name('export');
            Route::get('/{gradeSheet}', [AaGradingController::class, 'show'])->whereNumber('gradeSheet')->name('show');
            Route::post('/{gradeSheet}/start-review', [AaGradingController::class, 'startReview'])->whereNumber('gradeSheet')->name('start-review');
            Route::post('/{gradeSheet}/approve', [AaGradingController::class, 'approve'])->whereNumber('gradeSheet')->name('approve');
            Route::post('/{gradeSheet}/return', [AaGradingController::class, 'returnForCorrection'])->whereNumber('gradeSheet')->name('return');
            Route::post('/{gradeSheet}/publish', [AaGradingController::class, 'publish'])->whereNumber('gradeSheet')->name('publish');
            Route::post('/{gradeSheet}/lock', [AaGradingController::class, 'lock'])->whereNumber('gradeSheet')->name('lock');
            Route::post('/records/{record}/adjust', [AaGradingController::class, 'adjust'])->whereNumber('record')->name('adjust');
        });
    });
});
