<?php

namespace App\Http\Controllers\Student;

use App\Services\ContentProgressService;
use App\Services\QuestionGrader;
use App\Services\QuestionSnapshotService;
use App\Services\QuizService;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class QuizController extends Controller
{
    /**
     * How long after the time limit a submission may still arrive and have
     * its posted answers counted. The page submits itself ~2 seconds after
     * the clock hits zero; this window covers that delay, network latency and
     * clock skew between the browser and the server without leaving the door
     * open for an hours-late submission.
     */
    private const TIMEOUT_GRACE_SECONDS = 120;

    public function __construct(
        private ContentProgressService $contentProgress,
        private QuizService $quizService,
    ) {}

    public function index(Course $course): View
    {
        $studentId = auth()->id();

        $enrollment = Enrollment::where('student_id', $studentId)
            ->whereHas('class', function ($q) use ($course) {
                $q->where('course_id', $course->id);
            })
            ->where('status', 'active')
            ->first();

        if (! $enrollment) {
            abort(403);
        }

        app(\App\Services\NotificationService::class)->markCourseCategoryNotificationsRead($studentId, $course->id, 'quizzes');

        // The shared section scope: class-level quizzes from another block's
        // class of this course stay out, and module/lesson quizzes only count
        // when they sit inside one of this section's assigned modules.
        $classIds = $this->contentProgress->sectionScopedClassIdsForCourse($studentId, $course->id);

        $quizzes = $this->contentProgress
            ->sectionScopedQuizzesQuery($classIds, collect([$course->id]))
            ->with(['attempts' => function ($q) use ($studentId) {
                $q->ofStudent($studentId)->latest();
            }])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return view('student.quizzes.index', compact('course', 'quizzes', 'enrollment'));
    }

    public function show(Course $course, Quiz $quiz): View
    {
        $studentId = auth()->id();

        $enrollment = Enrollment::where('student_id', $studentId)
            ->whereHas('class', function ($q) use ($course) {
                $q->where('course_id', $course->id);
            })
            ->where('status', 'active')
            ->first();

        if (! $enrollment) {
            abort(403);
        }

        $quiz->load('questions.choices');

        $myAttempts = QuizAttempt::ofQuiz($quiz->id)
            ->ofStudent($studentId)
            ->orderBy('attempt_number', 'desc')
            ->paginate(5);

        $inProgressAttempt = QuizAttempt::ofQuiz($quiz->id)
            ->ofStudent($studentId)
            ->inProgress()
            ->first();

        $isOverdue = $quiz->isOverdueForStudent($studentId);
        $effectiveDeadline = $quiz->getEffectiveDeadlineForStudent($studentId);

        return view('student.quizzes.show', compact('course', 'quiz', 'enrollment', 'myAttempts', 'inProgressAttempt', 'isOverdue', 'effectiveDeadline'));
    }

    public function startAttempt(Course $course, Quiz $quiz): View|RedirectResponse
    {
        // GET only resumes — creating an attempt is a state change and must
        // go through the CSRF-protected POST route (attempt.begin), so a link
        // prefetch or cross-site GET cannot start an attempt for the student.
        $resolved = $this->resolveAttempt($course, $quiz, false);

        if ($resolved instanceof RedirectResponse) {
            return $resolved;
        }

        [$enrollment, $attempt] = $resolved;

        return $this->attemptView($course, $quiz, $enrollment, $attempt->load('answers.question.choices'));
    }

    /**
     * POST counterpart of startAttempt: creates the attempt (or reuses the one
     * in progress), then redirects to the GET route so a refresh cannot restart
     * the clock. Mirrors the exam's beginAttempt.
     */
    public function beginAttempt(Course $course, Quiz $quiz): RedirectResponse
    {
        $resolved = $this->resolveAttempt($course, $quiz, true);

        if ($resolved instanceof RedirectResponse) {
            return $resolved;
        }

        return redirect()->route('student.courses.quizzes.attempt.start', [$course, $quiz]);
    }

    /**
     * Shared guards and attempt lookup for both verbs.
     *
     * @return array{0: Enrollment, 1: QuizAttempt}|RedirectResponse
     */
    private function resolveAttempt(Course $course, Quiz $quiz, bool $create): array|RedirectResponse
    {
        $studentId = auth()->id();

        \Log::info('Quiz attempt start', [
            'quiz_id' => $quiz->id,
            'quiz_title' => $quiz->title,
            'course_id' => $course->id,
            'student_id' => $studentId,
        ]);

        $enrollment = Enrollment::where('student_id', $studentId)
            ->whereHas('class', function ($q) use ($course) {
                $q->where('course_id', $course->id);
            })
            ->where('status', 'active')
            ->first();

        if (! $enrollment) {
            \Log::error('Quiz attempt: No enrollment found', [
                'student_id' => $studentId,
                'course_id' => $course->id,
            ]);
            abort(403);
        }

        if (! $quiz->available()) {
            \Log::error('Quiz attempt: Quiz not available', [
                'quiz_id' => $quiz->id,
                'status' => $quiz->status,
                'availability_from' => $quiz->availability_from,
                'availability_until' => $quiz->availability_until,
            ]);
            return redirect()->route('student.courses.quizzes.show', [$course, $quiz])
                ->with('error', 'This quiz is not currently available.');
        }

        if ($quiz->isOverdueForStudent($studentId)) {
            \Log::error('Quiz attempt: Quiz is overdue for student', [
                'quiz_id' => $quiz->id,
                'student_id' => $studentId,
                'availability_until' => $quiz->availability_until,
            ]);
            return redirect()->route('student.courses.quizzes.show', [$course, $quiz])
                ->with('error', 'This quiz is overdue and no longer available for attempts.');
        }

        $inProgress = QuizAttempt::ofQuiz($quiz->id)
            ->ofStudent($studentId)
            ->inProgress()
            ->first();

        if ($inProgress) {
            if ($quiz->time_limit_minutes && $quiz->auto_submit_on_timeout) {
                $deadline = $inProgress->started_at->addMinutes($quiz->time_limit_minutes);
                if (now()->gte($deadline)) {
                    return $this->autoSubmitAttempt($inProgress, $course, $quiz);
                }
            }

            // Check if the in-progress attempt has answers/questions
            $inProgress->load('answers.question', 'answers.selectedChoices');
            if ($inProgress->answers->isEmpty()) {
                \Log::error('Quiz attempt: In-progress attempt has no answers', [
                    'attempt_id' => $inProgress->id,
                    'quiz_id' => $quiz->id,
                ]);
                // Nothing was answered, so there is nothing worth keeping. A soft
                // delete would leave the row occupying the (quiz, student,
                // attempt_number) unique slot and make the next insert collide.
                $inProgress->forceDelete();
            } else {
                return [$enrollment, $inProgress];
            }
        }

        $attemptCount = QuizAttempt::ofQuiz($quiz->id)->ofStudent($studentId)->count();
        if ($quiz->attempt_limit && $attemptCount >= $quiz->attempt_limit) {
            return redirect()->route('student.courses.quizzes.show', [$course, $quiz])
                ->with('error', 'You have reached the maximum number of attempts.');
        }

        // Archived questions are retired from the bank: skip them for new
        // attempts while leaving existing attempts intact (§3).
        $questions = $quiz->questions()->with('choices')->availableForAttempts();
        if ($quiz->shuffle_questions) {
            $questions = $questions->inRandomOrder();
        }
        $questions = $questions->get();

        \Log::info('Quiz questions loaded', [
            'quiz_id' => $quiz->id,
            'questions_count' => $questions->count(),
        ]);

        if ($questions->isEmpty()) {
            \Log::error('Quiz attempt: No questions found', [
                'quiz_id' => $quiz->id,
            ]);
            return redirect()->route('student.courses.quizzes.show', [$course, $quiz])
                ->with('error', 'This quiz has no active questions yet. Please contact your instructor.');
        }

        if (! $create) {
            return redirect()->route('student.courses.quizzes.show', [$course, $quiz])
                ->with('status', 'Press "Start Attempt" to begin this quiz.');
        }

        return [$enrollment, $this->openAttempt($quiz, $studentId, $questions)];
    }

    /**
     * The one place the attempt page's data is assembled, so a resumed attempt
     * and a freshly-started one get the same server-computed clock value.
     */
    private function attemptView(Course $course, Quiz $quiz, Enrollment $enrollment, QuizAttempt $attempt): View
    {
        return view('student.quizzes.attempt', [
            'course' => $course,
            'quiz' => $quiz,
            'enrollment' => $enrollment,
            'inProgress' => $attempt,
            'remainingSeconds' => $this->remainingSeconds($quiz, $attempt),
        ]);
    }

    /**
     * Seconds left on the attempt, computed from started_at rather than from
     * the time limit alone: a reload or reconnect must resume the same clock,
     * not restart a fresh one.
     */
    private function remainingSeconds(Quiz $quiz, QuizAttempt $attempt): int
    {
        if (! $quiz->time_limit_minutes || ! $attempt->started_at) {
            return 0;
        }

        $elapsed = (int) $attempt->started_at->diffInSeconds(now());

        return max(0, ((int) $quiz->time_limit_minutes * 60) - $elapsed);
    }

    /**
     * Open the attempt, or hand back the one another request just opened.
     *
     * Two Start Attempt requests — a double click, or the same quiz open in two
     * tabs — both read "no attempt in progress", both picked attempt #1 and
     * raced for the same (quiz_id, student_id, attempt_number) slot. The loser
     * died with SQLSTATE[23000] "Duplicate entry ... for key
     * 'quiz_attempt_unique'".
     *
     * The insert therefore runs inside a transaction that re-checks the slot
     * under a row lock, and a duplicate key falls back to the attempt that won
     * the race instead of returning a 500.
     */
    protected function openAttempt(Quiz $quiz, int $studentId, Collection $questions): QuizAttempt
    {
        $lastDuplicate = null;

        for ($try = 0; $try < 3; $try++) {
            try {
                return DB::transaction(
                    fn () => $this->createAttempt($quiz, $studentId, $questions)
                );
            } catch (QueryException $e) {
                if (! $this->isDuplicateAttemptNumber($e)) {
                    throw $e;
                }

                $lastDuplicate = $e;
            }

            // Another request won the slot. Serve its attempt once the answer
            // rows are frozen; while it is still inserting them, wait briefly
            // and try again rather than render a paper with no questions.
            $existing = QuizAttempt::ofQuiz($quiz->id)
                ->ofStudent($studentId)
                ->inProgress()
                ->latest('id')
                ->first();

            if ($existing && $existing->answers()->exists()) {
                return $existing;
            }

            usleep(100_000);
        }

        throw $lastDuplicate ?? new \RuntimeException('Could not open a quiz attempt.');
    }

    /**
     * The insert half of openAttempt(): one transaction, one attempt number.
     */
    protected function createAttempt(Quiz $quiz, int $studentId, Collection $questions): QuizAttempt
    {
        // Re-check under a lock: this request may have passed the controller's
        // earlier look while another one was already inserting.
        $existing = QuizAttempt::ofQuiz($quiz->id)
            ->ofStudent($studentId)
            ->inProgress()
            ->lockForUpdate()
            ->first();

        if ($existing) {
            if ($existing->answers()->exists()) {
                return $existing;
            }

            // An in-progress row with no questions is a half-finished start,
            // not work worth keeping; free its (quiz, student, number) slot.
            $existing->forceDelete();
        }

        // Number from the highest attempt ever recorded, trashed rows included:
        // the unique index does not ignore soft-deleted attempts, so numbering
        // from the live count would reuse a slot and throw a duplicate-key 500.
        $nextAttemptNumber = (int) QuizAttempt::withTrashed()
            ->ofQuiz($quiz->id)
            ->ofStudent($studentId)
            ->max('attempt_number') + 1;

        $attempt = QuizAttempt::create([
            'quiz_id' => $quiz->id,
            'student_id' => $studentId,
            'attempt_number' => $nextAttemptNumber,
            'started_at' => now(),
            'status' => QuizAttempt::STATUS_IN_PROGRESS,
        ]);

        // Freeze each question as it is being sat (§14): later edits to the Test
        // Bank question must not alter this attempt.
        $snapshots = app(QuestionSnapshotService::class)->captureMany(
            $questions,
            $quiz->pointsByQuestionId()
        );

        foreach ($questions as $question) {
            QuizAnswer::create([
                'quiz_attempt_id' => $attempt->id,
                'question_id' => $question->id,
                'question_snapshot' => $snapshots[$question->id] ?? null,
            ]);
        }

        return $attempt;
    }

    /**
     * A duplicate on the quiz_attempt_unique slot — the race openAttempt()
     * recovers from — as opposed to any other integrity error.
     */
    protected function isDuplicateAttemptNumber(QueryException $e): bool
    {
        $message = $e->getMessage();

        return str_contains($message, 'quiz_attempt_unique')
            || str_contains($message, 'UNIQUE constraint failed: quiz_attempts');
    }

    public function storeAttempt(Request $request, Course $course, Quiz $quiz): RedirectResponse
    {
        $studentId = auth()->id();

        $enrollment = Enrollment::where('student_id', $studentId)
            ->whereHas('class', function ($q) use ($course) {
                $q->where('course_id', $course->id);
            })
            ->where('status', 'active')
            ->first();

        if (! $enrollment) {
            abort(403);
        }

        $attempt = QuizAttempt::ofQuiz($quiz->id)
            ->ofStudent($studentId)
            ->inProgress()
            ->with(['answers.question', 'answers.selectedChoices'])
            ->first();

        // A double click, a second tab, or a resubmit after the first request
        // already closed the attempt used to answer 404 — a dead end for the
        // student. Send them to the result they already have, or back to the
        // quiz when nothing was submitted at all.
        if (! $attempt) {
            $submitted = QuizAttempt::ofQuiz($quiz->id)
                ->ofStudent($studentId)
                ->latest('id')
                ->first();

            return $submitted
                ? redirect()->route('student.courses.quizzes.attempts.show', [$course, $quiz, $submitted])
                    ->with('status', 'This quiz has already been submitted.')
                : redirect()->route('student.courses.quizzes.show', [$course, $quiz])
                    ->with('error', 'Your attempt is no longer open. Please start it again.');
        }

        // The page posts the answers it still holds when the clock reaches
        // zero. Grading that request from the database scored every timed-out
        // attempt as 0: answers are mirrored to localStorage, not to the
        // server, so the rows are empty until this submission lands. Accept
        // the posted answers inside a short grace window and mark the attempt
        // auto-submitted; after that window fall back to the stored rows.
        $timedOut = false;
        $deadline = null;

        if ($quiz->time_limit_minutes && $quiz->auto_submit_on_timeout) {
            $deadline = $attempt->started_at->addMinutes($quiz->time_limit_minutes);
            if (now()->gte($deadline)) {
                if (now()->lessThanOrEqualTo($deadline->copy()->addSeconds(self::TIMEOUT_GRACE_SECONDS))) {
                    $timedOut = true;
                } else {
                    return $this->autoSubmitAttempt($attempt, $course, $quiz);
                }
            }
        }

        $answers = $request->input('answers', []);

        // Log for debugging
        \Log::info('Quiz submission attempt', [
            'quiz_id' => $quiz->id,
            'attempt_id' => $attempt->id,
            'student_id' => $studentId,
            'answers_received' => $answers,
            'answers_count' => count($answers),
        ]);
        $totalScore = 0;
        $totalPoints = 0;
        $grader = app(QuestionGrader::class);

        foreach ($attempt->answers as $quizAnswer) {
            $question = $quizAnswer->question;
            $snapshot = $quizAnswer->snapshotArray();

            $pivotPoints = $question?->quizzes->find($quiz->id)?->pivot->points
                ?? $snapshot['points']
                ?? $question?->default_points
                ?? 1;

            $answerData = $answers[$quizAnswer->question_id] ?? null;

            // Compares against the frozen question (§14), not today's Test Bank.
            $result = $grader->grade($answerData, $snapshot, $question, (float) $pivotPoints);

            // Keep the student's submission verbatim for the review screen.
            $quizAnswer->answer_text = is_array($answerData)
                ? json_encode(array_values($answerData))
                : $answerData;

            if ($result['manual']) {
                // Essay / no answer key: leave it for the instructor (§21).
                // It is also left out of the denominator so an unmarked essay
                // does not count as a wrong answer.
                $quizAnswer->is_correct = null;
                $quizAnswer->points_awarded = null;
                $quizAnswer->save();

                continue;
            }

            $quizAnswer->is_correct = $result['is_correct'];
            $quizAnswer->points_awarded = $result['points'];
            $quizAnswer->save();

            // Persist which choices the student selected for multiple-choice questions
            // so they are visible in the instructor's review screen (§14).
            $this->syncSelectedChoices($quizAnswer, $answerData, $question);

            $totalScore += $result['points'];
            $totalPoints += $pivotPoints;
        }

        $scorePercent = $totalPoints > 0 ? ($totalScore / $totalPoints) * 100 : 0;
        $hasPendingGrades = $this->hasPendingGrades($attempt);

        // Only a pass/fail verdict can be recorded once everything is marked;
        // otherwise the attempt stays undecided until the instructor grades.
        $isPassed = $totalPoints > 0 && ! $hasPendingGrades
            ? $scorePercent >= $quiz->passing_score_percent
            : null;
        $timeSpent = now()->diffInSeconds($attempt->started_at);

        // Ensure time_spent_seconds is never negative
        if ($timeSpent < 0) {
            $timeSpent = 0;
        }

        $attempt->update([
            'ended_at' => $timedOut && $deadline ? $deadline : now(),
            'submitted_at' => now(),
            'time_spent_seconds' => $timedOut ? $quiz->time_limit_minutes * 60 : $timeSpent,
            'score' => $totalScore,
            'score_percent' => round($scorePercent, 2),
            'is_passed' => $isPassed,
            'status' => $timedOut ? QuizAttempt::STATUS_AUTO_SUBMITTED : QuizAttempt::STATUS_SUBMITTED,
        ]);

        return redirect()->route('student.courses.quizzes.attempts.show', [$course, $quiz, $attempt])
            ->with('status', $timedOut
                ? 'Quiz time expired. Your answers were auto-submitted.'
                : 'Quiz submitted successfully!');
    }

    /**
     * Persist the student's chosen choices to the quiz_answer_choices pivot.
     *
     * @param  mixed  $answerData  Raw request value (array of choice IDs or single ID)
     */
    protected function syncSelectedChoices(QuizAnswer $quizAnswer, mixed $answerData, ?Question $question): void
    {
        // Use snapshot's question_type as fallback if question is null (trashed)
        $snapshot = $quizAnswer->snapshotArray();
        $qtype = $question?->question_type ?? $snapshot['question_type'] ?? null;

        if (! $qtype || ! in_array($qtype, [Question::TYPE_MULTIPLE_CHOICE, Question::TYPE_MULTIPLE_ANSWER, Question::TYPE_TRUE_FALSE], true)) {
            return;
        }

        $selected = [];

        if (is_array($answerData)) {
            foreach ($answerData as $choiceId) {
                $selected[] = (int) $choiceId;
            }
        } elseif (is_numeric($answerData)) {
            $selected[] = (int) $answerData;
        } elseif (is_string($answerData) && str_starts_with($answerData, '[')) {
            $decoded = json_decode($answerData, true);
            if (is_array($decoded)) {
                foreach ($decoded as $choiceId) {
                    $selected[] = (int) $choiceId;
                }
            }
        }

        if ($selected !== []) {
            $quizAnswer->selectedChoices()->sync($selected);
        }
    }

    /**
     * Has the instructor still got work to do on this attempt?
     *
     * A row counts as pending only when the student actually submitted something
     * and no verdict was recorded — an unanswered row is simply a zero, not an
     * open question.
     */
    protected function hasPendingGrades(QuizAttempt $attempt): bool
    {
        return $attempt->answers()
            ->whereNull('is_correct')
            ->whereNotNull('answer_text')
            ->where('answer_text', '!=', '')
            ->exists();
    }

    protected function autoSubmitAttempt(QuizAttempt $attempt, Course $course, Quiz $quiz): RedirectResponse
    {
        $this->quizService->autoSubmitAttempt($attempt);

        return redirect()->route('student.courses.quizzes.attempts.show', [$course, $quiz, $attempt])
            ->with('status', 'Quiz time expired. Answers were auto-submitted.');
    }

    public function showAttempt(Course $course, Quiz $quiz, QuizAttempt $attempt): View
    {
        $studentId = auth()->id();

        $enrollment = Enrollment::where('student_id', $studentId)
            ->whereHas('class', function ($q) use ($course) {
                $q->where('course_id', $course->id);
            })
            ->where('status', 'active')
            ->first();

        if (! $enrollment) {
            abort(403);
        }

        if ($attempt->student_id !== $studentId) {
            abort(403);
        }

        $attempt->load('answers.question.choices', 'answers.selectedChoices');

        return view('student.quizzes.attempt_show', compact('course', 'quiz', 'attempt', 'enrollment'));
    }
}
