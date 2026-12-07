<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\AssignmentSubmission;
use App\Models\ClassModel;
use App\Models\Course;
use App\Models\ExamAttempt;
use App\Models\Grade;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\QuizAttempt;
use App\Models\VirtualClass;
use App\Services\ContentProgressService;
use App\Services\CourseService;
use App\Services\NotificationService;
use Illuminate\View\View;

class CourseController extends Controller
{
    public function __construct(
        private CourseService $courses,
        private ContentProgressService $contentProgress,
    ) {}

    public function index(): View
    {
        $this->authorize('viewAny', Course::class);

        $enrollments = request()->user()->enrollments()->with('class.course', 'class.instructor')->active()->paginate(10);
        $courseIds = $enrollments->getCollection()
            ->map(fn ($enrollment) => $enrollment->class?->course_id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $unreadByCourse = app(NotificationService::class)->unreadCountsByCourse(request()->user()->id, $courseIds);

        return view('student.courses.index', compact('enrollments', 'unreadByCourse'));
    }

    public function show(Course $course): View
    {
        $this->authorize('view', $course);

        $student = request()->user();

        // Every count on this page starts from the student's own-section
        // classes for the course, through the same helpers the dashboard uses.
        // Reading the raw enrolment list let another block's class of the same
        // course inflate the assignment/quiz/exam counts and fill the
        // incomplete lists with work the student could never open.
        $classIds = $this->contentProgress->sectionScopedClassIdsForCourse($student->id, $course->id);
        $courseIds = collect([$course->id]);

        $modulesCount = $course->modules()->published()->count();

        $assignments = $this->contentProgress->sectionScopedAssignmentsQuery($classIds, $courseIds);
        $assignmentsCount = (clone $assignments)->count();

        $quizzes = $this->contentProgress->sectionScopedQuizzesQuery($classIds, $courseIds);
        $quizzesCount = (clone $quizzes)->count();

        $exams = $this->contentProgress->sectionScopedExamsQuery($classIds, $courseIds);
        $examsCount = (clone $exams)->count();

        $announcementsCount = $course->announcements()->count();

        $publishedModuleIds = $course->modules()->published()->pluck('id');
        $lessonIds = Lesson::whereIn('module_id', $publishedModuleIds)->published()->pluck('id');
        $lessonsTotal = $lessonIds->count();
        $lessonsDone = $lessonsTotal > 0
            ? LessonProgress::whereIn('lesson_id', $lessonIds)
                ->where('student_id', $student->id)
                ->where('status', LessonProgress::STATUS_COMPLETED)
                ->count()
            : 0;
        $modulesProgress = $lessonsTotal > 0 ? (int) round($lessonsDone / $lessonsTotal * 100) : 0;

        // Progress: assignments submitted (submitted or later).
        $assignmentsDone = $assignmentsCount > 0
            ? AssignmentSubmission::whereIn('assignment_id', (clone $assignments)->pluck('assignments.id'))
                ->where('student_id', $student->id)
                ->whereIn('status', [
                    AssignmentSubmission::STATUS_SUBMITTED,
                    AssignmentSubmission::STATUS_GRADED,
                    AssignmentSubmission::STATUS_RETURNED,
                    AssignmentSubmission::STATUS_RESUBMITTED,
                ])
                ->count()
            : 0;
        $assignmentsProgress = $assignmentsCount > 0 ? (int) round($assignmentsDone / $assignmentsCount * 100) : 0;

        // Progress: quizzes attempted to completion (submitted / graded).
        $quizzesDone = $quizzesCount > 0
            ? QuizAttempt::whereIn('quiz_id', (clone $quizzes)->pluck('quizzes.id'))
                ->where('student_id', $student->id)
                ->whereIn('status', [
                    QuizAttempt::STATUS_SUBMITTED,
                    QuizAttempt::STATUS_AUTO_SUBMITTED,
                    QuizAttempt::STATUS_GRADED,
                ])
                ->distinct('quiz_id')
                ->count('quiz_id')
            : 0;
        $quizzesProgress = $quizzesCount > 0 ? (int) round($quizzesDone / $quizzesCount * 100) : 0;

        // Progress: exams attempted to completion (submitted / graded).
        $examsDone = $examsCount > 0
            ? ExamAttempt::whereIn('exam_id', (clone $exams)->pluck('exams.id'))
                ->where('student_id', $student->id)
                ->whereIn('status', [
                    ExamAttempt::STATUS_SUBMITTED,
                    ExamAttempt::STATUS_AUTO_SUBMITTED,
                    ExamAttempt::STATUS_GRADED,
                ])
                ->distinct('exam_id')
                ->count('exam_id')
            : 0;
        $examsProgress = $examsCount > 0 ? (int) round($examsDone / $examsCount * 100) : 0;

        $recentAnnouncements = $course->announcements()
            ->latest('publish_at')
            ->latest('created_at')
            ->limit(5)
            ->get();

        // Incomplete assignments (not submitted yet)
        $incompleteAssignments = (clone $assignments)
            ->whereDoesntHave('submissions', function ($q) use ($student) {
                $q->where('student_id', $student->id);
            })
            ->where('due_date', '>=', now())
            ->orderBy('due_date')
            ->limit(5)
            ->get();

        // Incomplete quizzes (not attempted yet)
        $incompleteQuizzes = (clone $quizzes)
            ->whereDoesntHave('attempts', function ($q) use ($student) {
                $q->where('student_id', $student->id);
            })
            ->where('availability_from', '<=', now())
            ->where(function ($q) {
                $q->whereNull('availability_until')
                    ->orWhere('availability_until', '>=', now());
            })
            ->orderBy('availability_from')
            ->limit(5)
            ->get();

        $courseClass = $classIds->isNotEmpty()
            ? ClassModel::whereIn('id', $classIds)
                ->with(['instructor', 'academicPeriod', 'section'])
                ->orderBy('code')
                ->first()
            : null;

        $releasedGrades = $courseClass
            ? Grade::where('student_id', $student->id)
                ->whereHas('item', function ($q) use ($courseClass) {
                    $q->where('class_id', $courseClass->id)
                        ->where('is_released', true);
                })
                ->get()
            : collect();
        $releasedGradesCount = $releasedGrades->count();
        $currentLmsGrade = $releasedGradesCount > 0 ? round((float) $releasedGrades->avg('score_percent'), 1) : null;

        $courseVirtualClasses = $classIds->isNotEmpty()
            ? VirtualClass::whereIn('class_id', $classIds)
                ->orderBy('meeting_date', 'asc')
                ->orderBy('start_time', 'asc')
                ->get()
            : collect();
        $courseVirtualClasses->each->syncStatus();

        $virtualClassesCount = $courseVirtualClasses->count();
        $upcomingVirtualClassesCount = $courseVirtualClasses
            ->whereIn('status', [VirtualClass::STATUS_SCHEDULED, VirtualClass::STATUS_ONGOING])
            ->count();
        $liveVirtualClass = $courseVirtualClasses->first(
            fn (VirtualClass $vc) => $vc->studentCanJoin()
        );

        $contentAlerts = app(NotificationService::class)->unreadCourseContentSummary($student->id, $course->id);

        return view('student.courses.show', compact(
            'course',
            'courseClass',
            'releasedGradesCount',
            'currentLmsGrade',
            'virtualClassesCount',
            'upcomingVirtualClassesCount',
            'liveVirtualClass',
            'contentAlerts',
            'modulesCount',
            'assignmentsCount',
            'quizzesCount',
            'examsCount',
            'announcementsCount',
            'modulesProgress',
            'assignmentsProgress',
            'quizzesProgress',
            'examsProgress',
            'recentAnnouncements',
            'incompleteAssignments',
            'incompleteQuizzes'
        ));
    }
}
