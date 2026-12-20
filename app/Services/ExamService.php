<?php

namespace App\Services;

use App\Services\QuestionGrader;
use App\Services\QuestionSnapshotService;

use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamAnswer;
use App\Models\ExamAnswerChoice;
use App\Models\ExamQuestion;
use App\Models\Grade;
use App\Models\GradeItem;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionChoice;
use App\Models\GradeHistory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExamService
{
    public function __construct(
        private QuestionGrader $grader,
        private ExamIntegrityService $integrity,
    ) {}

    public function createExam(array $data): Exam
    {
        return DB::transaction(function () use ($data) {
            $exam = Exam::create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'instructions' => $data['instructions'] ?? null,
                'exam_type' => $data['exam_type'] ?? Exam::TYPE_PRELIM,
                'class_id' => $data['class_id'],
                'course_id' => $data['course_id'] ?? null,
                'module_id' => $data['module_id'] ?? null,
                'duration_minutes' => $data['duration_minutes'],
                'total_points' => $data['total_points'] ?? 0,
                'passing_score_percent' => $data['passing_score_percent'] ?? 60,
                'grade_weight' => $data['grade_weight'] ?? 0,
                'attempt_limit' => $data['attempt_limit'] ?? 1,
                'shuffle_questions' => $data['shuffle_questions'] ?? false,
                'shuffle_choices' => $data['shuffle_choices'] ?? false,
                'allow_navigation' => $data['allow_navigation'] ?? true,
                'auto_submit_on_timeout' => $data['auto_submit_on_timeout'] ?? true,
                'result_visibility' => $data['result_visibility'] ?? 'after_grading',
                'show_correct_answers' => $data['show_correct_answers'] ?? false,
                'show_score' => $data['show_score'] ?? true,
                'status' => $data['status'] ?? 'draft',
                'created_by' => auth()->id(),
                'slug' => \Illuminate\Support\Str::slug($data['title']) . '-' . \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(8)),
            ]);

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'create',
                'resource_type' => Exam::class,
                'resource_id' => $exam->id,
                // Read back off $exam rather than $data: the create above
                // applies defaults (exam_type => 'module', course_id => null,
                // …) and the instructor form does not always submit exam_type
                // at all. Indexing $data here raised
                // "Undefined array key \"exam_type\"" and aborted the whole
                // transaction, so the exam was never created at all.
                'new_values' => [
                    'title' => $exam->title,
                    'exam_type' => $exam->exam_type,
                    'class_id' => $exam->class_id,
                    'course_id' => $exam->course_id,
                ],
            ]);

            if ($exam->status === Exam::STATUS_PUBLISHED) {
                app(NotificationService::class)->sendExamPublishedNotification($exam);
            }

            return $exam;
        });
    }

    /**
     * Import questions from a CSV or plain-text file onto an exam.
     *
     * Parsing is shared with the quiz importer through QuestionFileParser, so
     * both accept the same formats and produce the same questions; only the
     * pivot they land in differs.
     *
     * Each question is written to the exam's own bank first, so it stays
     * reusable on another exam instead of being stranded here.
     *
     * @return array{created: int, errors: array<int, string>}
     */
    public function importQuestionsFromFile(
        Exam $exam,
        int $userId,
        string $filePath,
        ?string $extension = null
    ): array {
        $parsed = app(QuestionFileParser::class)->parse($filePath, $extension);

        $errors = $parsed['errors'];
        $created = 0;
        $order = (int) ExamQuestion::where('exam_id', $exam->id)->max('order');

        DB::transaction(function () use ($parsed, $exam, $userId, &$created, &$order, &$errors) {
            $bank = $this->resolveBank($exam, $userId);
            $now = now();

            foreach ($parsed['records'] as $record) {
                try {
                    $question = Question::create([
                        'question_bank_id' => $bank->id,
                        'question_type' => $record['question_type'],
                        'question_text' => $record['question_text'],
                        'explanation' => $record['explanation'],
                        'difficulty' => $record['difficulty'],
                        'default_points' => $record['points'],
                        'tags' => $record['tags'],
                        'created_by' => $userId,
                        'status' => Question::STATUS_ACTIVE,
                    ]);

                    if ($record['choices'] !== []) {
                        $rows = [];
                        $seenCorrect = false;

                        foreach ($record['choices'] as $index => $choice) {
                            $isCorrect = (bool) $choice['is_correct'];
                            $seenCorrect = $seenCorrect || $isCorrect;

                            $rows[] = [
                                'question_id' => $question->id,
                                'choice_text' => $choice['choice_text'],
                                'is_correct' => $isCorrect,
                                'position' => $index + 1,
                                'points' => 0,
                                'feedback' => null,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }

                        // A choice question with no answer cannot be graded, so
                        // it is reported rather than stored unusable.
                        if (! $seenCorrect) {
                            $errors[] = 'Skipped "'.$record['question_text'].'": no correct answer was marked.';

                            $question->delete();

                            continue;
                        }

                        QuestionChoice::insert($rows);
                    }

                    $order++;

                    ExamQuestion::create([
                        'exam_id' => $exam->id,
                        'question_id' => $question->id,
                        'order' => $order,
                        'points' => $record['points'],
                        'is_required' => true,
                    ]);

                    $created++;
                } catch (\Throwable $e) {
                    $errors[] = 'Could not import "'.$record['question_text'].'": '.$e->getMessage();
                }
            }
        });

        $exam->refresh();

        return compact('created', 'errors');
    }

    // ── Question management ───────────────────────────────────────
    //
    // An exam could be created but had no way to hold questions: the panel said
    // "attach from your question bank or add them manually" and neither was
    // wired up. These are the functions that make the exam usable.

    /**
     * Questions this instructor may put on an exam.
     *
     * Their own banks plus anything an admin has shared, mirroring what the
     * Test Bank library is allowed to show.
     *
     * @return \Illuminate\Support\Collection<int, Question>
     */
    public function availableQuestions(int $instructorId): Collection
    {
        return Question::query()
            ->where('status', '!=', Question::STATUS_ARCHIVED)
            ->whereHas('bank', fn ($q) => $q->where('created_by', $instructorId)
                ->orWhere('is_shared', true))
            ->with('choices', 'bank')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Link bank questions onto an exam.
     *
     * Questions already linked are skipped rather than duplicated, so clicking
     * "attach" twice cannot produce the same question twice.
     *
     * @param  array<int, int>  $questionIds
     * @param  array<int|string, float|int>  $points  Question id => points
     * @return int  Number actually attached
     */
    public function attachQuestions(Exam $exam, array $questionIds, array $points = [], ?int $instructorId = null): int
    {
        $questionIds = array_values(array_unique(array_filter(array_map('intval', $questionIds))));

        if ($questionIds === []) {
            return 0;
        }

        // Never trust posted ids: a question the instructor cannot see must not
        // be linkable just because its number was guessed.
        $permitted = $this->availableQuestions($instructorId ?? auth()->id())
            ->pluck('id')
            ->all();

        $attachable = array_values(array_intersect($questionIds, $permitted));

        if ($attachable === []) {
            return 0;
        }

        $existing = $exam->questions()->pluck('questions.id')->all();

        $nextOrder = (int) ExamQuestion::where('exam_id', $exam->id)->max('order');

        $attached = 0;

        foreach ($attachable as $questionId) {
            if (in_array($questionId, $existing, true)) {
                continue;
            }

            $nextOrder++;

            ExamQuestion::create([
                'exam_id' => $exam->id,
                'question_id' => $questionId,
                'order' => $nextOrder,
                // The exam's own weighting wins; the bank's default is only a
                // starting point.
                'points' => $points[$questionId] ?? Question::whereKey($questionId)->value('default_points') ?? 1,
                'is_required' => true,
            ]);

            $attached++;
        }

        $exam->refresh();

        return $attached;
    }

    /**
     * Create a question inline and link it to the exam in one step.
     *
     * The question is written to the instructor's bank for the exam's course so
     * it stays reusable rather than being stranded on one exam.
     *
     * @param  array<string, mixed>  $data
     */
    public function addManualQuestion(Exam $exam, int $userId, array $data): ExamQuestion
    {
        $question = DB::transaction(function () use ($exam, $userId, $data) {
            $bank = $this->resolveBank($exam, $userId);

            $question = Question::create([
                'question_bank_id' => $bank->id,
                'question_type' => $data['question_type'],
                'question_text' => $data['question_text'],
                'explanation' => $data['explanation'] ?? null,
                'difficulty' => $data['difficulty'] ?? Question::DIFFICULTY_MEDIUM,
                'default_points' => $data['points'] ?? 1,
                'tags' => $data['tags'] ?? [],
                'created_by' => $userId,
                'status' => Question::STATUS_ACTIVE,
            ]);

            foreach ($data['choices'] ?? [] as $index => $choice) {
                $text = is_array($choice) ? ($choice['choice_text'] ?? null) : $choice;

                if ($text === null || trim((string) $text) === '') {
                    continue;
                }

                QuestionChoice::create([
                    'question_id' => $question->id,
                    'choice_text' => trim((string) $text),
                    'is_correct' => (bool) (is_array($choice) ? ($choice['is_correct'] ?? false) : false),
                    'position' => $index + 1,
                    'points' => 0,
                    'feedback' => null,
                ]);
            }

            return $question;
        });

        $order = (int) ExamQuestion::where('exam_id', $exam->id)->max('order') + 1;

        $link = ExamQuestion::create([
            'exam_id' => $exam->id,
            'question_id' => $question->id,
            'order' => $order,
            'points' => $data['points'] ?? $question->default_points ?? 1,
            'is_required' => true,
        ]);

        $exam->refresh();

        return $link;
    }

    /**
     * Unlink a question from an exam, leaving the bank copy alone so it stays
     * reusable on other exams.
     */
    public function detachQuestion(Exam $exam, Question $question): bool
    {
        $removed = ExamQuestion::where('exam_id', $exam->id)
            ->where('question_id', $question->id)
            ->delete();

        // Close the gap the removal left so "order" stays 1..n.
        $this->renumber($exam);

        $exam->refresh();

        return $removed > 0;
    }

    /**
     * Set how many points one question is worth on this exam.
     */
    public function setQuestionPoints(Exam $exam, Question $question, float $points): bool
    {
        $updated = ExamQuestion::where('exam_id', $exam->id)
            ->where('question_id', $question->id)
            ->update(['points' => $points]);

        $exam->refresh();

        return $updated > 0;
    }

    /**
     * Reorder the exam's questions to match the given ids.
     *
     * Questions missing from the list keep their relative position at the end
     * rather than being dropped: reordering must never lose work.
     *
     * @param  array<int, int>  $orderedQuestionIds
     */
    public function reorderQuestions(Exam $exam, array $orderedQuestionIds): void
    {
        $ordered = array_values(array_unique(array_filter(array_map('intval', $orderedQuestionIds))));

        $current = ExamQuestion::where('exam_id', $exam->id)->orderBy('order')->get();

        $positions = [];

        $slot = 1;

        foreach ($ordered as $questionId) {
            $positions[$questionId] = $slot++;
        }

        foreach ($current as $link) {
            if (isset($positions[$link->question_id])) {
                continue;
            }

            $positions[$link->question_id] = $slot++;
        }

        foreach ($positions as $questionId => $position) {
            ExamQuestion::where('exam_id', $exam->id)
                ->where('question_id', $questionId)
                ->update(['order' => $position]);
        }

        $exam->refresh();
    }

    /** Rewrite order to a gapless 1..n sequence. */
    private function renumber(Exam $exam): void
    {
        $links = ExamQuestion::where('exam_id', $exam->id)->orderBy('order')->orderBy('id')->get();

        foreach ($links as $index => $link) {
            if ($link->order !== $index + 1) {
                $link->update(['order' => $index + 1]);
            }
        }
    }

    /**
     * The bank an exam's inline questions belong to: one per course, so repeated
     * adds collect in the same place instead of littering the bank list.
     */
    private function resolveBank(Exam $exam, int $userId): QuestionBank
    {
        $courseId = $exam->course_id ?? $exam->class?->course_id;

        return QuestionBank::firstOrCreate(
            [
                'course_id' => $courseId,
                'title' => ($exam->class?->course?->code ?? 'Exam').' Questions',
                'created_by' => $userId,
            ],
            [
                'description' => 'Questions added from exams.',
                'status' => 'active',
            ]
        );
    }

    public function getExamQuestions(Exam $exam): Collection
    {
        $query = ExamQuestion::where('exam_id', $exam->id)
            // Retired (archived) questions are no longer served for new exams;
            // past attempts keep their snapshot (§3, §14).
            ->whereHas('question', fn ($q) => $q->availableForAttempts())
            ->with('question.choices')
            ->orderBy('order');

        if ($exam->shuffle_questions) {
            $query->inRandomOrder();
        }

        return $query->get()->pluck('question')->filter()->values();
    }

    /**
 * Open a new attempt for the signed-in student.
 *
 * Student\ExamController@attempt has called this since the attempt routes
 * landed, but the method was never written — so starting an exam died with
 * "Call to undefined method ExamService::startAttempt()" and no student could
 * sit an exam at all.
 *
 * The attempt number continues the student's existing history, and the clock
 * starts now so the countdown the attempt page shows is measured from the same
 * moment.
     */
    public function startAttempt(Exam $exam): ExamAttempt
    {
        $studentId = auth()->id();

        if (! $studentId) {
            throw new \RuntimeException('Cannot start an exam attempt without an authenticated user.');
        }

        return DB::transaction(function () use ($exam, $studentId) {
            $attemptNumber = ExamAttempt::ofExam($exam->id)
                ->ofStudent($studentId)
                ->max('attempt_number') + 1;

            $attempt = ExamAttempt::create([
                'exam_id' => $exam->id,
                'student_id' => $studentId,
                'attempt_number' => $attemptNumber,
                'started_at' => now(),
                'status' => ExamAttempt::STATUS_IN_PROGRESS,
                'total_points' => $exam->total_points,
                'ip_address' => request()->ip(),
                'user_agent' => substr((string) request()->userAgent(), 0, 255),
                'metadata' => [
                    'started_from' => 'web',
                ],
            ]);

            AuditLog::create([
                'user_id' => $studentId,
                'action' => 'start',
                'resource_type' => ExamAttempt::class,
                'resource_id' => $attempt->id,
                'new_values' => [
                    'exam_id' => $exam->id,
                    'attempt_number' => $attemptNumber,
                ],
            ]);

            $this->snapshotPaper($exam, $attempt);

            // Create the monitoring profile and evaluate the attempt-number
            // rule. This is a review signal only; it never changes grading.
            $this->integrity->startSession($attempt);

            return $attempt;
        });
    }

    /**
     * Freeze the paper onto the attempt, one answer row per question.
     *
     * The exam page renders exclusively from an attempt's answer rows — the
     * question count, the navigation buttons, the cards and the progress figure
     * are all derived from that collection. Starting an attempt therefore has to
     * lay down those rows, or the student lands on a blank paper that reports
     * "0 Questions" and offers nothing to answer. QuizService::startAttempt has
     * always done this for quizzes; exams had no equivalent.
     *
     * Snapshotting at the start also means the paper cannot be altered once
     * somebody is sitting it, and `QuestionSnapshotService` records the marks
     * as they stood so grading never depends on later edits to the bank.
     */
    private function snapshotPaper(Exam $exam, ExamAttempt $attempt): void
    {
        $questions = $exam->questions()->with('choices')->get();

        // Capture before shuffling: captureMany keys by question id, so the
        // lookup stays O(1) whatever order the student meets the questions in.
        $snapshots = app(QuestionSnapshotService::class)->captureMany(
            $questions,
            $exam->pointsByQuestionId(),
            (bool) $exam->shuffle_choices
        );

        if ($exam->shuffle_questions) {
            $questions = $questions->shuffle();
        }

        $rows = $questions->map(fn (Question $question) => [
            'exam_attempt_id' => $attempt->id,
            'question_id' => $question->id,
            // Encoded here rather than left to the model: a bulk insert goes
            // straight to the query builder and skips the 'array' cast, so an
            // un-encoded snapshot arrives at the driver as a PHP array.
            'question_snapshot' => isset($snapshots[$question->id])
                ? json_encode($snapshots[$question->id])
                : null,
        ])->all();

        if ($rows !== []) {
            ExamAnswer::insert($rows);
        }
    }

    public function confirmStart(ExamAttempt $attempt): ExamAttempt
    {
        $attempt->update([
            'confirmed_before_start' => true,
            'confirmed_at' => now(),
        ]);

        return $attempt->fresh();
    }

    /**
     * Grade a submitted attempt against the paper frozen onto it at the start.
     *
     * This used to call sync() on a HasMany, which has no such method, so every
     * submission was a 500. It also read is_correct and points_awarded straight
     * off the request — nothing had graded the answers — so even had it worked,
     * every student would have scored zero.
     *
     * The rows already exist: startAttempt() wrote one per question, each
     * carrying the question as it stood. Grading is therefore an update against
     * that snapshot, which is also why editing the bank afterwards cannot change
     * a mark already earned.
     *
     * Essays and anything else the grader defers to a human are recorded as
     * pending, not as wrong: the attempt stops short of `graded` so it lands in
     * the instructor's queue instead of reporting a confident zero.
     */
    public function submitAttempt(ExamAttempt $attempt, array $answers): ExamAttempt
    {
        return DB::transaction(function () use ($attempt, $answers) {
            $rows = $attempt->answers()->with('question')->get();

            $earned = 0.0;
            $possible = 0.0;
            $awaitingMarking = 0;

            foreach ($rows as $answer) {
                $submitted = $answers[$answer->question_id] ?? null;
                $snapshot = $answer->snapshotArray();

                $grade = $this->grader->grade(
                    $submitted,
                    $snapshot,
                    $answer->question,
                    isset($snapshot['points']) ? (float) $snapshot['points'] : null
                );

                $answer->update([
                    'answer_text' => $this->encodeSubmitted($submitted),
                    'is_correct' => $grade['manual'] ? null : $grade['is_correct'],
                    'points_awarded' => $grade['manual'] ? 0 : $grade['points'],
                    'answered_at' => $answer->answered_at ?? now(),
                    'flagged_for_review' => $grade['manual'],
                ]);

                $earned += $grade['manual'] ? 0 : $grade['points'];
                $possible += $grade['max_points'];
                $awaitingMarking += $grade['manual'] ? 1 : 0;
            }

            $scorePercent = $possible > 0 ? round($earned / $possible * 100, 2) : 0.0;
            $fullyGraded = $awaitingMarking === 0;

            $attempt->update([
                'status' => $fullyGraded
                    ? ExamAttempt::STATUS_GRADED
                    : ExamAttempt::STATUS_SUBMITTED,
                'score' => $earned,
                'earned_points' => $earned,
                'total_points' => $possible,
                'score_percent' => $scorePercent,
                'submitted_at' => now(),
                'ended_at' => now(),
                'graded_at' => $fullyGraded ? now() : null,
                'flagged_for_review' => ! $fullyGraded,
                'is_passed' => $fullyGraded
                    ? $scorePercent >= (float) $attempt->exam->passing_score_percent
                    : null,
            ]);

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => $fullyGraded ? 'grade' : 'submit',
                'resource_type' => ExamAttempt::class,
                'resource_id' => $attempt->id,
                'new_values' => [
                    'earned_points' => $earned,
                    'total_points' => $possible,
                    'score_percent' => $scorePercent,
                    'awaiting_marking' => $awaitingMarking,
                ],
            ]);

            $exam = $attempt->exam;

            // Record the submission pattern after grading the paper. The
            // engine stores the elapsed percentage and evaluates the rapid
            // submission rule; it never alters the score.
            $answered = collect($answers)
                ->filter(fn ($value) => $value !== null && $value !== '' && $value !== [])
                ->count();
            $this->integrity->recordSubmission($attempt, [
                'answered' => $answered,
                'total_questions' => $rows->count(),
            ]);

            // Only a fully marked attempt may move the student's course grade;
            // a half-marked one would report a score that ignores the essays.
            if ($fullyGraded) {
                $this->recordCourseGrade($attempt, $exam, $earned, $possible, $scorePercent);
            }

            return $attempt->fresh();
        });
    }

    /**
     * Carry a fully marked exam into the gradebook.
     *
     * Mirrors QuizService and AssignmentService: the exam is represented in the
     * gradebook by a GradeItem pointing back at it, and the student's mark is
     * the Grade on that item.
     */
    private function recordCourseGrade(
        ExamAttempt $attempt,
        Exam $exam,
        float $earned,
        float $possible,
        float $scorePercent
    ): void {
        // show_score is a student-facing privacy setting. Releasing the
        // gradebook item unconditionally leaked the same percentage through
        // My Grades even when the exam result page hid it. Keep the marked
        // grade for the instructor, but only release it automatically when the
        // exam allows students to see their score. An instructor can still
        // release it manually from the gradebook.
        $release = (bool) $exam->show_score;

        $gradeItem = GradeItem::firstOrCreate([
            'related_type' => Exam::class,
            'related_id' => $exam->id,
        ], [
            'class_id' => $exam->class_id,
            'title' => $exam->title,
            'max_points' => $possible,
            'item_type' => GradeItem::TYPE_EXAM,
            'is_released' => $release,
            'released_at' => $release ? now() : null,
        ]);

        Grade::updateOrCreate(
            [
                'grade_item_id' => $gradeItem->id,
                'student_id' => $attempt->student_id,
            ],
            [
                'points' => $earned,
                'score_percent' => $scorePercent,
                'letter_grade' => $this->letterGrade($scorePercent),
                'graded_by' => auth()->id(),
                'graded_at' => now(),
            ]
        );
    }

    /**
     * Store a submitted answer in the shape the result page reads back.
     *
     * One choice becomes its id; several become a JSON list; free text is kept
     * verbatim. attempt_show.blade.php decodes exactly these three cases.
     */
    private function encodeSubmitted(mixed $submitted): ?string
    {
        if ($submitted === null || $submitted === '') {
            return null;
        }

        if (is_array($submitted)) {
            $ids = array_values(array_filter(array_map(
                static fn ($value) => is_array($value) ? null : $value,
                $submitted
            ), static fn ($value) => $value !== null && $value !== ''));

            return $ids === [] ? null : json_encode($ids);
        }

        return (string) $submitted;
    }

    protected function letterGrade(float $percent): string
    {
        if ($percent >= 90) return 'A';
        if ($percent >= 80) return 'B';
        if ($percent >= 70) return 'C';
        if ($percent >= 60) return 'D';
        return 'F';
    }

    /**
     * Apply an edit to an existing exam.
     *
     * Both the admin and instructor controllers have called this since the
     * resource routes landed, but the method was never written — so saving an
     * exam from either side died with
     * "Call to undefined method ExamService::updateExam()".
     *
     * Only keys actually present in $data are written, so a caller that omits
     * an optional column leaves the stored value alone instead of nulling it.
     * `slug` and `created_by` are deliberately never touched: the slug is the
     * exam's identity in URLs and the author is history.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateExam(Exam $exam, array $data): Exam
    {
        return DB::transaction(function () use ($exam, $data) {
            $tracked = ['title', 'exam_type', 'class_id', 'course_id', 'status'];
            $before = $exam->only($tracked);

            $editable = [
                'title', 'description', 'instructions', 'exam_type', 'class_id',
                'course_id', 'module_id', 'duration_minutes', 'total_points',
                'passing_score_percent', 'grade_weight', 'attempt_limit',
                'allow_review', 'requires_proctoring', 'proctoring_method',
                'proctoring_instructions', 'record_session', 'detect_tab_switch',
                'detect_copy_paste', 'allow_navigation', 'shuffle_questions',
                'shuffle_choices', 'show_question_number', 'show_timer',
                'auto_save_seconds', 'auto_submit_on_timeout', 'result_visibility',
                'show_correct_answers', 'show_score', 'results_release_date',
                'starts_at', 'ends_at', 'allowed_start_time', 'allowed_end_time',
                'video_url', 'video_duration_minutes', 'require_confirmation',
                'status',
            ];

            $attributes = array_intersect_key($data, array_flip($editable));

            if ($attributes !== []) {
                $exam->fill($attributes)->save();
            }

            $fresh = $exam->fresh();

            // show_score also controls whether an already-recorded exam mark is
            // released to My Grades. Keep both surfaces in sync when the setting
            // changes, instead of leaving an old released grade visible.
            if (array_key_exists('show_score', $attributes)) {
                GradeItem::where('related_type', Exam::class)
                    ->where('related_id', $exam->id)
                    ->update([
                        'is_released' => (bool) $fresh->show_score,
                        'released_at' => $fresh->show_score ? now() : null,
                    ]);
            }

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'update',
                'resource_type' => Exam::class,
                'resource_id' => $exam->id,
                'old_values' => $before,
                'new_values' => $fresh->only($tracked),
            ]);

            if (($before['status'] ?? null) !== Exam::STATUS_PUBLISHED && $fresh->status === Exam::STATUS_PUBLISHED) {
                app(NotificationService::class)->sendExamPublishedNotification($fresh);
            }

            return $fresh;
        });
    }

    public function deleteExam(Exam $exam): bool
    {
        return DB::transaction(function () use ($exam) {
            $exam->delete();

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'delete',
                'resource_type' => Exam::class,
                'resource_id' => $exam->id,
                'new_values' => ['title' => $exam->title],
            ]);

            return true;
        });
    }

    public function publishExam(Exam $exam): Exam
    {
        $exam->update([
            'status' => Exam::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);

        $fresh = $exam->fresh();
        app(NotificationService::class)->sendExamPublishedNotification($fresh);

        return $fresh;
    }

    public function closeExam(Exam $exam): Exam
    {
        $exam->update([
            'status' => Exam::STATUS_CLOSED,
            'closed_at' => now(),
        ]);

        return $exam->fresh();
    }

    /**
     * Append one browser proctoring event and keep its counter in sync.
     *
     * The row is locked so a burst of tab-switch and copy/paste reports cannot
     * lose log entries or counters. A closed attempt ignores late reports.
     */
    public function recordProctoringEvent(ExamAttempt $attempt, string $eventType, array $data = []): ?ExamAttempt
    {
        return DB::transaction(function () use ($attempt, $eventType, $data) {
            $locked = ExamAttempt::query()->lockForUpdate()->find($attempt->id);

            if (! $locked || $locked->status !== ExamAttempt::STATUS_IN_PROGRESS) {
                return null;
            }

            $log = $locked->proctoring_log ?? [];
            $log[] = [
                'event' => $eventType,
                'timestamp' => now()->toISOString(),
                'data' => $data,
            ];

            $updates = ['proctoring_log' => $log];

            if ($eventType === 'tab_switch') {
                $updates['tab_switch_count'] = (int) $locked->tab_switch_count + 1;
            } elseif (in_array($eventType, ['copy_paste', 'fullscreen_exit'], true)) {
                $updates['suspicious_activity_count'] = (int) $locked->suspicious_activity_count + 1;
            }

            $locked->update($updates);

            // Every allowlisted event also lands in the per-event monitoring
            // log, where the deterministic rule book can explain a flag.
            $this->integrity->recordActivity($locked, $eventType, $data);

            return $locked->fresh();
        });
    }

    /** Generate an Exam from the Test Bank with configurable quotas.
     *
     * This uses the same quota-based random selection as the Quiz Test Bank (#9)
     * -- total questions, per-category quotas, and per-difficulty quotas.
     * The generated exam uses snapshots (#14) so questions are frozen for the exam's lifetime.
     *
     * @param array{
     *     title: string,
     *     description?: string,
     *     instructions?: string,
     *     class_id: int,
     *     course_id?: int,
     *     module_id?: int,
     *     duration_minutes: int,
     *     passing_score_percent: int,
     *     grade_weight: int,
     *     attempt_limit: int,
     *     total_questions: int,
     *     category_quotas: array<int, int>,      # category_id => count
     *     difficulty_quotas: array<string, int>, # difficulty => count
     *     shuffle_questions?: bool,
     *     shuffle_choices?: bool,
     * } $data
     *
     * @throws ValidationException
     * @throws \Illuminate\Validation\ValidationException
     */
    public function generateFromTestBank(array $data): Exam
    {
        // Validate quota feasibility before creating the exam
        $totalQuestions = (int) ($data['total_questions'] ?? 0);
        $categoryQuotas = (array) ($data['category_quotas'] ?? []);
        $difficultyQuotas = (array) ($data['difficulty_quotas'] ?? []);

        if ($totalQuestions < 1) {
            throw ValidationException::withMessages([
                'total_questions' => 'Total questions must be at least 1.',
            ]);
        }

        // Get the available question pool from the Test Bank for this instructor
        $user = auth()->user();
        $pool = Question::query()
            ->with(['bank:id,title,created_by,is_shared', 'category:id,name'])
            ->where('status', '!=', Question::STATUS_ARCHIVED)
            ->whereNotNull('question_bank_id')
            ->whereHas('bank', function ($q) use ($user) {
                if ($user->isAdmin()) {
                    return;
                }
                $q->where('created_by', $user->id)->orWhere('is_shared', true);
            })
            ->get();

        if ($pool->count() < $totalQuestions) {
            throw ValidationException::withMessages([
                'total_questions' => sprintf(
                    'Only %d questions available in your Test Bank, but %d were requested.',
                    $pool->count(),
                    $totalQuestions
                ),
            ]);
        }

        // Resolve quotas using the same picker as Quiz Test Bank (#9)
        $picker = app(QuestionQuotaPicker::class);
        $drawn = $picker->pick($pool, $totalQuestions, $categoryQuotas, $difficultyQuotas);

        // Create the exam
        $examData = [
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'instructions' => $data['instructions'] ?? null,
            'exam_type' => $data['exam_type'] ?? Exam::TYPE_PRELIM,
            'class_id' => $data['class_id'],
            'course_id' => $data['course_id'] ?? null,
            'module_id' => $data['module_id'] ?? null,
            'duration_minutes' => $data['duration_minutes'] ?? 60,
            'total_points' => $totalQuestions, // Each question = 1 point by default
            'passing_score_percent' => $data['passing_score_percent'] ?? 60,
            'grade_weight' => $data['grade_weight'] ?? 30,
            'attempt_limit' => $data['attempt_limit'] ?? 1,
            'shuffle_questions' => $data['shuffle_questions'] ?? true,
            'shuffle_choices' => $data['shuffle_choices'] ?? true,
            'allow_navigation' => $data['allow_navigation'] ?? true,
            'auto_submit_on_timeout' => true,
            'result_visibility' => 'after_grading',
            'show_correct_answers' => false,
            'show_score' => true,
            'status' => 'draft',
            'created_by' => auth()->id(),
            'slug' => \Illuminate\Support\Str::slug($data['title']) . '-' . \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(8)),
        ];

        return DB::transaction(function () use ($examData, $drawn) {
            $exam = Exam::create($examData);

            // Attach drawn questions with points = 1 each
            $position = 1;
            foreach ($drawn as $question) {
                ExamQuestion::create([
                    'exam_id' => $exam->id,
                    'question_id' => $question->id,
                    'points' => 1,
                    'order' => $position++,
                    'is_required' => true,
                ]);
            }

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'create',
                'resource_type' => Exam::class,
                'resource_id' => $exam->id,
                'new_values' => [
                    'title' => $examData['title'],
                    'exam_type' => $examData['exam_type'],
                    'generated_from_test_bank' => true,
                    'total_questions' => count($drawn),
                    'category_quotas' => $drawn->pluck('category_id')->filter()->count() > 0 ? 'configured' : 'none',
                    'difficulty_quotas' => $drawn->pluck('difficulty')->count() > 0 ? 'configured' : 'none',
                ],
            ]);

            return $exam;
        });
    }
}