<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\ClassModel;
use App\Models\CourseProgress;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\Grade;
use App\Models\LessonProgress;
use App\Models\QuizAttempt;
use App\Models\StudentAiKnowledge;
use App\Models\StudentAiModel;
use App\Models\StudentAiTrainingSample;
use App\Models\User;

/**
 * Student "Train Your AI" workspace — deterministic rule engine.
 *
 * Every result is produced by a fixed, explainable rule book:
 *  - six LMS signals are scored against published point bands (0–100);
 *  - missing signals are excluded from the denominator instead of being
 *    counted as failures;
 *  - readiness, risk and recommendations are pure functions of the inputs;
 *  - check-ins are only used to measure how often the rule book agrees with
 *    the student's own labels, never to fit weights.
 *
 * There is intentionally no machine learning here: no gradient descent, no
 * epochs, no loss curve and no learned weights. The same inputs always produce
 * the same output.
 */
class StudentAiTrainerService
{
    public const ENGINE = 'rule_based';

    public const RULE_VERSION = 1;

    /**
     * A check-in is treated as "on track" when the rule book gives it at least
     * this score. Used only for the agreement report, not for grading.
     */
    public const CHECKIN_PASS_SCORE = 60.0;

    public const FEATURE_META = [
        'quiz_score' => [
            'label' => 'Quiz & exam average',
            'max' => 100.0,
            'unit' => '%',
            'weight' => 25.0,
            'icon' => 'fa-clipboard-check',
            'source' => 'Graded quiz attempts, exam attempts, and released LMS grade items',
        ],
        'assignment_rate' => [
            'label' => 'Assignment completion',
            'max' => 100.0,
            'unit' => '%',
            'weight' => 20.0,
            'icon' => 'fa-file-pen',
            'source' => 'Your submissions for published assignments in your active classes',
        ],
        'lesson_progress' => [
            'label' => 'Lesson progress',
            'max' => 100.0,
            'unit' => '%',
            'weight' => 20.0,
            'icon' => 'fa-layer-group',
            'source' => 'Course progress saved as you complete lessons',
        ],
        'attendance_rate' => [
            'label' => 'Attendance rate',
            'max' => 100.0,
            'unit' => '%',
            'weight' => 15.0,
            'icon' => 'fa-calendar-check',
            'source' => 'Attendance records for your enrolled classes',
        ],
        'study_streak' => [
            'label' => 'Learning streak',
            'max' => 30.0,
            'unit' => ' days',
            'weight' => 10.0,
            'icon' => 'fa-fire',
            'source' => 'Consecutive days with completed lesson activity',
        ],
        'study_hours' => [
            'label' => 'Recorded study hours',
            'max' => 20.0,
            'unit' => ' hrs',
            'weight' => 10.0,
            'icon' => 'fa-clock',
            'source' => 'Time recorded on lessons, or your latest saved check-in',
        ],
    ];

    /**
     * Fixed score bands. Each band is [minimum value, share of weight, status, rule label].
     * They are evaluated from the highest minimum down.
     *
     * @var array<string, array<int, array{0: float, 1: float, 2: string, 3: string}>>
     */
    private const SCORE_BANDS = [
        'quiz_score' => [
            [85.0, 1.00, 'good', '85% and above'],
            [75.0, 0.80, 'good', '75% to 84%'],
            [65.0, 0.60, 'watch', '65% to 74%'],
            [60.0, 0.40, 'watch', '60% to 64%'],
            [0.01, 0.15, 'risk', '1% to 59%'],
            [0.0, 0.00, 'risk', '0%'],
        ],
        'assignment_rate' => [
            [95.0, 1.00, 'good', '95% and above'],
            [80.0, 0.80, 'good', '80% to 94%'],
            [60.0, 0.55, 'watch', '60% to 79%'],
            [40.0, 0.30, 'risk', '40% to 59%'],
            [0.01, 0.15, 'risk', '1% to 39%'],
            [0.0, 0.00, 'risk', '0%'],
        ],
        'lesson_progress' => [
            [80.0, 1.00, 'good', '80% and above'],
            [60.0, 0.80, 'good', '60% to 79%'],
            [40.0, 0.60, 'watch', '40% to 59%'],
            [20.0, 0.35, 'risk', '20% to 39%'],
            [0.01, 0.15, 'risk', '1% to 19%'],
            [0.0, 0.00, 'risk', '0%'],
        ],
        'attendance_rate' => [
            [95.0, 1.00, 'good', '95% and above'],
            [85.0, 0.80, 'good', '85% to 94%'],
            [75.0, 0.60, 'watch', '75% to 84%'],
            [60.0, 0.35, 'risk', '60% to 74%'],
            [0.0, 0.10, 'risk', 'Below 60%'],
        ],
        'study_streak' => [
            [14.0, 1.00, 'good', '14 days and above'],
            [7.0, 0.80, 'good', '7 to 13 days'],
            [3.0, 0.60, 'watch', '3 to 6 days'],
            [1.0, 0.35, 'watch', '1 to 2 days'],
            [0.0, 0.00, 'risk', 'No active streak'],
        ],
        'study_hours' => [
            [10.0, 1.00, 'good', '10 hours and above'],
            [6.0, 0.80, 'good', '6 to 9 hours'],
            [3.0, 0.60, 'watch', '3 to 5 hours'],
            [1.0, 0.35, 'watch', '1 to 2 hours'],
            [0.0, 0.00, 'risk', 'Less than 1 hour'],
        ],
    ];

    private const STOPWORDS = [
        'a', 'an', 'the', 'is', 'are', 'was', 'were', 'be', 'been', 'being',
        'am', 'do', 'does', 'did', 'have', 'has', 'had', 'in', 'on', 'at',
        'to', 'for', 'of', 'with', 'by', 'from', 'about', 'into', 'this',
        'that', 'these', 'those', 'what', 'which', 'who', 'whom', 'how',
        'why', 'when', 'where', 'can', 'could', 'would', 'should', 'will',
        'my', 'your', 'me', 'you', 'it', 'its', 'and', 'or', 'but', 'if',
        'ang', 'ng', 'sa', 'na', 'at', 'ay', 'ko', 'mo', 'ba', 'po', 'pa',
        'ito', 'iyan', 'iyon', 'ano', 'paano', 'kailan', 'saan', 'bakit',
        'mga', 'para', 'kung', 'kapag', 'yung', 'ung',
    ];

    public function __construct(
        private ContentProgressService $contentProgress,
        private AiMonitoringService $monitoring,
    ) {}

    public function getOrCreateModel(User $student): StudentAiModel
    {
        $model = StudentAiModel::firstOrCreate(
            ['student_id' => $student->id],
            [
                'model_type' => StudentAiModel::MODEL_RULE_BASED,
                'epochs' => 1,
                'learning_rate' => 0,
                'study_preferences' => [
                    'language' => 'auto',
                    'study_style' => 'balanced',
                    'daily_target_minutes' => 30,
                    'custom_goal' => '',
                ],
            ]
        );

        // A profile created by the earlier ML experiment is switched to the
        // rule engine the first time it is read. Learned coefficients and the
        // old ML accuracy are cleared because they are not rule agreement.
        if ($model->model_type !== StudentAiModel::MODEL_RULE_BASED
            || (is_array($model->weights) && ($model->weights['engine'] ?? null) !== self::ENGINE)) {
            $model->forceFill([
                'model_type' => StudentAiModel::MODEL_RULE_BASED,
                'epochs' => 1,
                'learning_rate' => 0,
                'accuracy' => null,
                'final_loss' => null,
                'weights' => null,
                'loss_history' => null,
                'last_trained_at' => null,
            ])->saveQuietly();

            $model->refresh();
        }

        return $model;
    }

    /**
     * Extract the student's live section-scoped LMS metrics.
     *
     * @return array<string, float|int>
     */
    public function extractCurrentFeatures(User $student): array
    {
        return $this->extractFeatureState($student)['features'];
    }

    /**
     * Extract features plus the evidence needed to explain which rules ran.
     *
     * @return array{
     *     features: array<string, float|int>,
     *     availability: array<string, bool>,
     *     evidence: array<string, int|float|string|null>
     * }
     */
    public function extractFeatureState(User $student): array
    {
        $enrolledClassIds = Enrollment::where('student_id', $student->id)
            ->where('status', Enrollment::STATUS_ACTIVE)
            ->pluck('class_id');

        $classIds = $this->contentProgress->sectionScopedClassIds($student->id, $enrolledClassIds);
        $courseIds = $classIds->isEmpty()
            ? collect()
            : ClassModel::whereIn('id', $classIds)->pluck('course_id')->filter()->values();

        // 1. Quiz + exam average.
        $quizIds = $classIds->isEmpty()
            ? collect()
            : (clone $this->contentProgress->sectionScopedQuizzesQuery($classIds, $courseIds))->pluck('quizzes.id');
        $examIds = $classIds->isEmpty()
            ? collect()
            : (clone $this->contentProgress->sectionScopedExamsQuery($classIds, $courseIds))->pluck('exams.id');

        $quizScores = QuizAttempt::where('student_id', $student->id)
            ->whereIn('quiz_id', $quizIds)
            ->whereIn('status', [QuizAttempt::STATUS_SUBMITTED, QuizAttempt::STATUS_AUTO_SUBMITTED, QuizAttempt::STATUS_GRADED])
            ->whereNotNull('score_percent')
            ->pluck('score_percent');

        $examScores = ExamAttempt::where('student_id', $student->id)
            ->whereIn('exam_id', $examIds)
            ->whereIn('status', [ExamAttempt::STATUS_SUBMITTED, ExamAttempt::STATUS_AUTO_SUBMITTED, ExamAttempt::STATUS_GRADED, ExamAttempt::STATUS_REVIEWED])
            ->whereNotNull('score_percent')
            ->pluck('score_percent');

        $allTestScores = $quizScores->concat($examScores)->map(fn ($score) => (float) $score);

        if ($allTestScores->isEmpty()) {
            $gradeClassIds = $this->contentProgress->sectionScopedGradeClassIds($student->id, $classIds);
            $allTestScores = Grade::where('student_id', $student->id)
                ->whereHas('item', fn ($query) => $query->where('is_released', true)->whereIn('class_id', $gradeClassIds))
                ->whereNotNull('score_percent')
                ->pluck('score_percent')
                ->map(fn ($score) => (float) $score);
        }

        $quizScoreAvailable = $allTestScores->isNotEmpty();
        $quizScore = $quizScoreAvailable ? round((float) $allTestScores->avg(), 2) : 0.0;

        // 2. Assignment completion %.
        $publishedAssignments = $classIds->isEmpty()
            ? collect()
            : $this->contentProgress->sectionScopedAssignmentsQuery($classIds, $courseIds)
                ->get(['assignments.id', 'assignments.due_date']);
        $publishedAssignmentIds = $publishedAssignments->pluck('id');

        $assignmentRate = 0.0;
        $submittedCount = 0;
        $missingAssignments = 0;
        $overdueAssignments = 0;
        if ($publishedAssignmentIds->isNotEmpty()) {
            $submittedIds = AssignmentSubmission::where('student_id', $student->id)
                ->whereIn('assignment_id', $publishedAssignmentIds)
                ->whereIn('status', [
                    AssignmentSubmission::STATUS_SUBMITTED,
                    AssignmentSubmission::STATUS_GRADED,
                    AssignmentSubmission::STATUS_RETURNED,
                    AssignmentSubmission::STATUS_RESUBMITTED,
                ])
                ->distinct('assignment_id')
                ->pluck('assignment_id');
            $submittedCount = $submittedIds->count();
            $missingAssignments = max(0, $publishedAssignmentIds->count() - $submittedCount);
            $overdueAssignments = $publishedAssignments
                ->filter(fn (Assignment $assignment): bool => $assignment->due_date !== null && $assignment->due_date->isPast())
                ->whereNotIn('id', $submittedIds)
                ->count();
            $assignmentRate = round(($submittedCount / $publishedAssignmentIds->count()) * 100, 2);
        }

        // 3. Lesson / course progress %.
        $lessonProgress = 0.0;
        $lessonProgressAvailable = false;
        if ($classIds->isNotEmpty()) {
            $progressRows = CourseProgress::where('student_id', $student->id)
                ->whereIn('class_id', $classIds)
                ->pluck('progress_percent');
            if ($progressRows->isNotEmpty()) {
                $lessonProgressAvailable = true;
                $lessonProgress = round((float) $progressRows->avg(), 2);
            }
        }

        // 4. Learning streak (days).
        $studyStreak = $this->contentProgress->learningStreak($student->id);

        // 5. Attendance rate %.
        $attendanceRate = 0.0;
        $attendanceAvailable = false;
        $attendanceRecordCount = 0;
        $absentCount = 0;
        $lateCount = 0;
        if ($classIds->isNotEmpty()) {
            $records = AttendanceRecord::where('student_id', $student->id)
                ->whereIn('class_id', $classIds)
                ->get(['status']);
            if ($records->isNotEmpty()) {
                $attendanceAvailable = true;
                $attendanceRecordCount = $records->count();
                $absentCount = $records->where('status', AttendanceRecord::STATUS_ABSENT)->count();
                $lateCount = $records->where('status', AttendanceRecord::STATUS_LATE)->count();
                $attended = $records->whereIn('status', [AttendanceRecord::STATUS_PRESENT, AttendanceRecord::STATUS_LATE])->count();
                $attendanceRate = round(($attended / $records->count()) * 100, 2);
            }
        }

        // 6. Study hours, taken from lesson activity or the latest check-in.
        $seconds = (int) LessonProgress::where('student_id', $student->id)->sum('total_seconds');
        $latestSampleHours = StudentAiTrainingSample::where('student_id', $student->id)
            ->latest('id')
            ->value('study_hours');
        $studyHoursAvailable = $seconds > 0 || $latestSampleHours !== null;
        $studyHours = $seconds > 0
            ? round(min(20.0, $seconds / 3600), 2)
            : (float) ($latestSampleHours ?? 0.0);

        $features = [
            'quiz_score' => max(0.0, min(100.0, $quizScore)),
            'assignment_rate' => max(0.0, min(100.0, $assignmentRate)),
            'lesson_progress' => max(0.0, min(100.0, $lessonProgress)),
            'study_streak' => max(0, min(30, $studyStreak)),
            'attendance_rate' => max(0.0, min(100.0, $attendanceRate)),
            'study_hours' => max(0.0, min(20.0, $studyHours)),
        ];

        $availability = [
            'quiz_score' => $quizScoreAvailable,
            'assignment_rate' => $publishedAssignmentIds->isNotEmpty(),
            'lesson_progress' => $lessonProgressAvailable,
            // A zero-day streak is a real signal for an enrolled student, not
            // missing data, so it always participates in the score.
            'study_streak' => $classIds->isNotEmpty() || $studyStreak > 0,
            'attendance_rate' => $attendanceAvailable,
            'study_hours' => $studyHoursAvailable,
        ];

        return [
            'features' => $features,
            'availability' => $availability,
            'evidence' => [
                'quiz_attempts' => $quizScores->count(),
                'exam_attempts' => $examScores->count(),
                'released_grades' => $allTestScores->count() - $quizScores->count() - $examScores->count(),
                'published_assignments' => $publishedAssignmentIds->count(),
                'submitted_assignments' => $submittedCount,
                'missing_assignments' => $missingAssignments,
                'overdue_assignments' => $overdueAssignments,
                'attendance_records' => $attendanceRecordCount,
                'absent_count' => $absentCount,
                'late_count' => $lateCount,
                'lesson_minutes' => round($seconds / 60),
                'active_classes' => $classIds->count(),
            ],
        ];
    }

    /**
     * Recalculate and snapshot the deterministic profile.
     *
     * This is a single pass. It does not learn, adjust, or persist weights —
     * it stores the rule book version, the current score and how often the
     * rule book agrees with the student's own check-in labels.
     */
    public function calibrateProfile(User $student): StudentAiModel
    {
        $state = $this->extractFeatureState($student);
        $evaluation = $this->evaluateRules($state['features'], $state['availability']);

        $samples = StudentAiTrainingSample::where('student_id', $student->id)
            ->orderBy('id')
            ->get();

        $agreementCount = 0;
        foreach ($samples as $sample) {
            $sampleFeatures = [
                'quiz_score' => (float) $sample->quiz_score,
                'assignment_rate' => (float) $sample->assignment_rate,
                'lesson_progress' => (float) $sample->lesson_progress,
                'study_streak' => (float) $sample->study_streak,
                'attendance_rate' => (float) $sample->attendance_rate,
                'study_hours' => (float) $sample->study_hours,
            ];
            $sampleAvailability = array_fill_keys(array_keys(self::FEATURE_META), true);
            $sampleEvaluation = $this->evaluateRules($sampleFeatures, $sampleAvailability);
            $predictedLabel = $sampleEvaluation['readiness_percent'] >= self::CHECKIN_PASS_SCORE ? 1 : 0;

            if ($predictedLabel === (int) $sample->outcome_label) {
                $agreementCount++;
            }
        }

        $agreement = $samples->isNotEmpty()
            ? round(($agreementCount / $samples->count()) * 100, 2)
            : null;

        $model = $this->getOrCreateModel($student);
        $model->update([
            'model_type' => StudentAiModel::MODEL_RULE_BASED,
            'epochs' => 1,
            'learning_rate' => 0,
            'accuracy' => $agreement,
            'final_loss' => null,
            'samples_count' => $samples->count(),
            'real_samples_count' => $state['evidence']['quiz_attempts'] + $state['evidence']['exam_attempts'] + $state['evidence']['released_grades'],
            'weights' => [
                'engine' => self::ENGINE,
                'version' => self::RULE_VERSION,
                'weights' => array_map(fn (array $meta) => $meta['weight'], self::FEATURE_META),
                'bands' => self::SCORE_BANDS,
                'calibrated_at' => now()->toIso8601String(),
            ],
            'loss_history' => null,
            'last_trained_at' => now(),
        ]);

        $this->monitoring->log(
            $student,
            \App\Models\AiUsageLog::FEATURE_AI_TRAINER_RULES,
            'calibrate_profile',
            'Recalculated rule-based readiness profile (single pass, no ML)',
            sprintf(
                'Readiness %s%%, coverage %s%%, rule agreement %s',
                $evaluation['readiness_percent'],
                $evaluation['data_coverage'],
                $agreement === null ? 'not measured yet' : $agreement.'%'
            ),
            [
                'engine' => self::ENGINE,
                'rule_version' => self::RULE_VERSION,
                'readiness' => $evaluation['readiness_percent'],
                'data_coverage' => $evaluation['data_coverage'],
                'agreement' => $agreement,
                'checkins' => $samples->count(),
            ]
        );

        AuditLog::create([
            'user_id' => $student->id,
            'action' => 'ai_profile_calibrated',
            'resource_type' => StudentAiModel::class,
            'resource_id' => $model->id,
            'new_values' => [
                'engine' => self::ENGINE,
                'rule_version' => self::RULE_VERSION,
                'readiness' => $evaluation['readiness_percent'],
                'agreement' => $agreement,
                'checkins' => $samples->count(),
            ],
        ]);

        return $model->fresh();
    }

    /**
     * Evaluate readiness & risk with the fixed rule book.
     *
     * @param  array<string, float|int>  $features
     * @param  array<string, bool>  $availability
     * @return array<string, mixed>
     */
    public function predict(User $student, ?array $overrideFeatures = null, ?StudentAiModel $model = null): array
    {
        $model ??= $this->getOrCreateModel($student);

        if ($overrideFeatures !== null) {
            $features = $this->normaliseOverrides($overrideFeatures);
            $availability = array_fill_keys(array_keys(self::FEATURE_META), true);
            $evidence = ['manual_simulation' => 1];
        } else {
            $state = $this->extractFeatureState($student);
            $features = $state['features'];
            $availability = $state['availability'];
            $evidence = $state['evidence'];
        }

        return $this->buildPrediction($model, $features, $availability, $evidence);
    }

    /**
     * Save a labelled self check-in. These records calibrate the explanation
     * (rule agreement), never the weights.
     *
     * @param  array<string, mixed>  $data
     */
    public function addCheckin(User $student, array $data): StudentAiTrainingSample
    {
        $sample = StudentAiTrainingSample::create([
            'student_id' => $student->id,
            'course_id' => $data['course_id'] ?? null,
            'source' => StudentAiTrainingSample::SOURCE_SELF_CHECKIN,
            'quiz_score' => (float) $data['quiz_score'],
            'assignment_rate' => (float) $data['assignment_rate'],
            'lesson_progress' => (float) $data['lesson_progress'],
            'study_streak' => (int) $data['study_streak'],
            'attendance_rate' => (float) $data['attendance_rate'],
            'study_hours' => (float) $data['study_hours'],
            'outcome_label' => (int) ($data['outcome_label'] ? 1 : 0),
            'notes' => $data['notes'] ?? null,
        ]);

        $this->monitoring->log(
            $student,
            \App\Models\AiUsageLog::FEATURE_AI_TRAINER_RULES,
            'add_checkin',
            'Added self check-in (label='.$sample->outcome_label.')',
            'Stored check-in #'.$sample->id,
            ['checkin_id' => $sample->id, 'outcome_label' => $sample->outcome_label]
        );

        return $sample;
    }

    public function deleteCheckin(User $student, StudentAiTrainingSample $sample): void
    {
        abort_unless($sample->student_id === $student->id, 403);
        $sampleId = $sample->id;
        $sample->delete();

        $this->monitoring->log(
            $student,
            \App\Models\AiUsageLog::FEATURE_AI_TRAINER_RULES,
            'delete_checkin',
            'Deleted self check-in #'.$sampleId
        );
    }

    /**
     * Add a custom note / Q&A entry to the student's AI Study Assistant.
     *
     * @param  array<string, mixed>  $data
     */
    public function addKnowledge(User $student, array $data): StudentAiKnowledge
    {
        $entry = StudentAiKnowledge::create([
            'student_id' => $student->id,
            'course_id' => $data['course_id'] ?? null,
            'topic' => trim((string) $data['topic']),
            'question' => trim((string) $data['question']),
            'answer' => trim((string) $data['answer']),
            'keywords' => isset($data['keywords']) ? trim((string) $data['keywords']) : null,
        ]);

        $this->monitoring->log(
            $student,
            \App\Models\AiUsageLog::FEATURE_AI_TRAINER_KNOWLEDGE,
            'add_knowledge',
            $entry->topic.': '.$entry->question,
            'Saved custom study knowledge #'.$entry->id,
            ['knowledge_id' => $entry->id, 'course_id' => $entry->course_id]
        );

        return $entry;
    }

    public function deleteKnowledge(User $student, StudentAiKnowledge $knowledge): void
    {
        abort_unless($knowledge->student_id === $student->id, 403);
        $knowledgeId = $knowledge->id;
        $knowledge->delete();

        $this->monitoring->log(
            $student,
            \App\Models\AiUsageLog::FEATURE_AI_TRAINER_KNOWLEDGE,
            'delete_knowledge',
            'Removed custom study knowledge #'.$knowledgeId
        );
    }

    /**
     * Save the student's AI Tutor personalization preferences.
     *
     * @param  array<string, mixed>  $preferences
     */
    public function savePreferences(User $student, array $preferences): StudentAiModel
    {
        $model = $this->getOrCreateModel($student);
        $existing = $model->study_preferences ?? [];

        $merged = array_merge($existing, [
            'language' => $preferences['language'] ?? ($existing['language'] ?? 'auto'),
            'study_style' => $preferences['study_style'] ?? ($existing['study_style'] ?? 'balanced'),
            'daily_target_minutes' => (int) ($preferences['daily_target_minutes'] ?? ($existing['daily_target_minutes'] ?? 30)),
            'custom_goal' => trim((string) ($preferences['custom_goal'] ?? ($existing['custom_goal'] ?? ''))),
        ]);

        $model->update(['study_preferences' => $merged]);

        $this->monitoring->log(
            $student,
            \App\Models\AiUsageLog::FEATURE_AI_TRAINER_KNOWLEDGE,
            'update_preferences',
            'Updated AI Tutor preferences ('.$merged['language'].', '.$merged['study_style'].')',
            'Daily target: '.$merged['daily_target_minutes'].' mins',
            $merged
        );

        return $model->fresh();
    }

    /**
     * Match a question to the student's own notes with deterministic keyword
     * rules. No vectors are learned and no frequencies are fitted.
     *
     * @return array{entry: StudentAiKnowledge, score: float, matched_keywords: array<int, string>}|null
     */
    public function searchKnowledge(User $student, string $query): ?array
    {
        $entries = StudentAiKnowledge::where('student_id', $student->id)->get();
        if ($entries->isEmpty()) {
            return null;
        }

        $queryText = mb_strtolower(trim($query));
        $queryTokens = $this->tokenize($query);
        if ($queryTokens === []) {
            return null;
        }

        $bestEntry = null;
        $bestScore = 0.0;
        $bestKeywords = [];

        foreach ($entries as $entry) {
            $keywords = $entry->keywords
                ? array_values(array_filter(array_map('trim', explode(',', mb_strtolower($entry->keywords)))))
                : [];

            $matchedKeywords = [];
            foreach ($keywords as $keyword) {
                if ($keyword !== '' && mb_strpos($queryText, $keyword) !== false) {
                    $matchedKeywords[] = $keyword;
                }
            }

            // Rule 1: an exact keyword is the strongest signal (35 points each,
            // capped at 60).
            $score = min(60.0, count($matchedKeywords) * 35.0);

            // Rule 2: topic words must appear in the question (25 points when
            // every topic token matches, otherwise proportional).
            $topicTokens = $this->tokenize((string) $entry->topic);
            if ($topicTokens !== []) {
                $topicOverlap = count(array_intersect($queryTokens, $topicTokens));
                $score += $topicOverlap === count($topicTokens)
                    ? 25.0
                    : min(15.0, ($topicOverlap / count($topicTokens)) * 25.0);
            }

            // Rule 3: shared words across the note text, capped at 20 points.
            $entryTokens = $this->tokenize(implode(' ', array_filter([
                $entry->topic,
                $entry->question,
                $entry->keywords,
                $entry->answer,
            ])));
            $entryOverlap = count(array_intersect($queryTokens, $entryTokens));
            $score += min(20.0, ($entryOverlap / max(1, count($queryTokens))) * 20.0);

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestEntry = $entry;
                $bestKeywords = $matchedKeywords;
            }
        }

        if (! $bestEntry || $bestScore < 30.0) {
            return null;
        }

        $bestEntry->increment('hit_count');

        return [
            'entry' => $bestEntry->fresh(),
            'score' => round(min(1.0, $bestScore / 100), 3),
            'matched_keywords' => array_values(array_unique($bestKeywords)),
        ];
    }

    /**
     * Summarize data for the Student "Train Your AI" dashboard/workspace.
     *
     * @return array<string, mixed>
     */
    public function workspacePayload(User $student): array
    {
        $model = $this->getOrCreateModel($student);
        $state = $this->extractFeatureState($student);
        $prediction = $this->buildPrediction($model, $state['features'], $state['availability'], $state['evidence']);
        $samples = StudentAiTrainingSample::where('student_id', $student->id)
            ->with('course:id,code,title')
            ->latest('id')
            ->limit(25)
            ->get();
        $knowledge = StudentAiKnowledge::where('student_id', $student->id)
            ->with('course:id,code,title')
            ->latest('id')
            ->get();
        $courses = $student->enrollments()
            ->where('status', Enrollment::STATUS_ACTIVE)
            ->with('class.course:id,code,title')
            ->get()
            ->pluck('class.course')
            ->filter()
            ->unique('id')
            ->values();

        return [
            'model' => $model,
            'currentFeatures' => $state['features'],
            'availability' => $state['availability'],
            'prediction' => $prediction,
            'samples' => $samples,
            'knowledge' => $knowledge,
            'courses' => $courses,
            'featureMeta' => self::FEATURE_META,
            'ruleBook' => self::SCORE_BANDS,
            'stats' => [
                'checkins' => StudentAiTrainingSample::where('student_id', $student->id)->count(),
                'knowledge' => StudentAiKnowledge::where('student_id', $student->id)->count(),
                'coverage' => $prediction['data_coverage'],
                'agreement' => $model->accuracy,
                'last_calibrated_at' => $model->last_trained_at,
                'engine' => self::ENGINE,
                'rule_version' => self::RULE_VERSION,
            ],
        ];
    }

    /**
     * @param  array<string, float|int>  $features
     * @param  array<string, bool>  $availability
     * @param  array<string, mixed>  $evidence
     * @return array<string, mixed>
     */
    private function buildPrediction(StudentAiModel $model, array $features, array $availability, array $evidence): array
    {
        $evaluation = $this->evaluateRules($features, $availability);

        return [
            'engine' => self::ENGINE,
            'rule_version' => self::RULE_VERSION,
            'is_calibrated' => $model->isCalibrated(),
            'features' => $features,
            'availability' => $availability,
            'evidence' => $evidence,
            'readiness_percent' => $evaluation['readiness_percent'],
            'risk_percent' => $evaluation['risk_percent'],
            'status' => $evaluation['status'],
            'label' => $evaluation['label'],
            'summary' => $evaluation['summary'],
            'data_coverage' => $evaluation['data_coverage'],
            'confidence' => $evaluation['data_coverage'],
            'drivers' => $evaluation['drivers'],
            'recommendations' => $evaluation['recommendations'],
            'top_gap' => $evaluation['top_gap'],
            'accuracy' => $model->accuracy,
            'samples_count' => $model->samples_count,
            'real_samples_count' => $model->real_samples_count,
            'last_trained_at' => $model->last_trained_at,
            'last_calibrated_at' => $model->last_trained_at,
            'model_type' => $model->model_type,
        ];
    }

    /**
     * @param  array<string, float|int>  $features
     * @param  array<string, bool>  $availability
     * @return array{readiness_percent: float, risk_percent: float, status: string, label: string, summary: string, data_coverage: int, drivers: array<int, array<string, mixed>>, recommendations: array<int, array<string, string>>, top_gap: array<string, mixed>|null}
     */
    private function evaluateRules(array $features, array $availability): array
    {
        $awardedTotal = 0.0;
        $availableWeight = 0.0;
        $availableCount = 0;
        $drivers = [];
        $recommendations = [];

        foreach (self::FEATURE_META as $key => $meta) {
            $available = (bool) ($availability[$key] ?? false);
            $value = max(0.0, min((float) $meta['max'], (float) ($features[$key] ?? 0.0)));
            $band = $this->bandFor($key, $value);
            $awarded = $available ? round($meta['weight'] * $band['share'], 2) : 0.0;

            if ($available) {
                $awardedTotal += $awarded;
                $availableWeight += (float) $meta['weight'];
                $availableCount++;
            }

            $gap = $available ? round($meta['weight'] - $awarded, 2) : 0.0;

            $drivers[] = [
                'key' => $key,
                'label' => $meta['label'],
                'icon' => $meta['icon'],
                'source' => $meta['source'] ?? null,
                'value' => $value,
                'unit' => $meta['unit'],
                'max' => $meta['max'],
                'weight' => $meta['weight'],
                'awarded' => $awarded,
                'ratio_percent' => $available ? round(($awarded / $meta['weight']) * 100, 1) : 0.0,
                'status' => $available ? $band['status'] : 'unknown',
                'rule' => $available ? $band['rule'] : 'No data yet — excluded from the score',
                'available' => $available,
                'gap' => $gap,
            ];

            if ($available) {
                $recommendation = $this->recommendationFor($key, $value, $band['status']);
                if ($recommendation !== null) {
                    $recommendations[] = $recommendation;
                }
            }
        }

        usort($drivers, function (array $a, array $b): int {
            if ($a['available'] !== $b['available']) {
                return $a['available'] ? -1 : 1;
            }

            return $b['gap'] <=> $a['gap'];
        });

        $readiness = $availableWeight > 0
            ? round(($awardedTotal / $availableWeight) * 100, 1)
            : 0.0;
        $coverage = (int) round($availableWeight);

        if ($availableCount < 2) {
            $status = 'insufficient_data';
            $label = 'BUILDING A BASELINE';
            $summary = 'Add a check-in or complete a learning activity to activate more rules.';
        } elseif ($readiness >= 70) {
            $status = 'on_track';
            $label = 'ON TRACK';
            $summary = sprintf(
                'Your rule-based readiness is %.1f%% across %d of %d signals.',
                $readiness,
                $availableCount,
                count(self::FEATURE_META)
            );
        } elseif ($readiness >= 45) {
            $status = 'watch';
            $label = 'NEEDS FOCUS';
            $summary = sprintf(
                'Your rule-based readiness is %.1f%% — one or two signals need attention.',
                $readiness
            );
        } else {
            $status = 'at_risk';
            $label = 'AT RISK';
            $summary = sprintf(
                'Your rule-based readiness is %.1f%% — focus on the lowest rule first.',
                $readiness
            );
        }

        $topGap = collect($drivers)
            ->filter(fn (array $driver): bool => $driver['available'])
            ->sortByDesc('gap')
            ->first();

        if ($topGap !== null && $status !== 'insufficient_data') {
            $summary .= ' Biggest opportunity: '.$topGap['label'].' ('.$topGap['rule'].').';
        }

        $recommendations = collect($recommendations)
            ->unique('title')
            ->values()
            ->take(4)
            ->all();

        if ($recommendations === []) {
            $recommendations[] = $status === 'insufficient_data'
                ? [
                    'title' => 'Add your first check-in',
                    'detail' => 'Open the check-in form and record one honest snapshot of your study week.',
                    'icon' => 'fa-clipboard-list',
                ]
                : [
                    'title' => 'Maintain your momentum',
                    'detail' => 'All available rules are within target. Keep following your course schedule.',
                    'icon' => 'fa-compass',
                ];
        }

        return [
            'readiness_percent' => $readiness,
            'risk_percent' => round(100 - $readiness, 1),
            'status' => $status,
            'label' => $label,
            'summary' => $summary,
            'data_coverage' => min(100, $coverage),
            'drivers' => $drivers,
            'recommendations' => $recommendations,
            'top_gap' => $topGap,
        ];
    }

    /**
     * @return array{share: float, status: string, rule: string}
     */
    private function bandFor(string $key, float $value): array
    {
        foreach (self::SCORE_BANDS[$key] as [$minimum, $share, $status, $rule]) {
            if ($value >= $minimum) {
                return ['share' => $share, 'status' => $status, 'rule' => $rule];
            }
        }

        $bands = self::SCORE_BANDS[$key];
        $last = end($bands);

        return ['share' => $last[1], 'status' => $last[2], 'rule' => $last[3]];
    }

    /**
     * @return array{title: string, detail: string, icon: string}|null
     */
    private function recommendationFor(string $key, float $value, string $status): ?array
    {
        if ($status === 'good') {
            return null;
        }

        return match ($key) {
            'quiz_score' => [
                'title' => $value < 60 ? 'Review quiz topics' : 'Strengthen quiz preparation',
                'detail' => $value < 60
                    ? 'Revisit the lessons behind your lowest quiz and try a practice activity.'
                    : 'Review missed concepts before your next quiz or exam.',
                'icon' => $value < 60 ? 'fa-book-open' : 'fa-lightbulb',
            ],
            'assignment_rate' => [
                'title' => $value < 60 ? 'Complete missing assignments' : 'Plan the next submission',
                'detail' => $value < 60
                    ? 'Start with the oldest missing assignment to reopen the rule for this signal.'
                    : 'Choose the next due assignment and set a short completion target.',
                'icon' => 'fa-file-pen',
            ],
            'lesson_progress' => [
                'title' => $value < 40 ? 'Continue the next lesson' : 'Keep a steady pace',
                'detail' => $value < 40
                    ? 'Open your most recently accessed course and finish one lesson today.'
                    : 'A short, regular session will move this course toward completion.',
                'icon' => $value < 40 ? 'fa-play' : 'fa-route',
            ],
            'attendance_rate' => [
                'title' => 'Attend your scheduled classes',
                'detail' => 'Attendance below 85% lowers the rule score. Join the next live class or class session.',
                'icon' => 'fa-calendar-check',
            ],
            'study_streak' => [
                'title' => 'Rebuild your study streak',
                'detail' => 'Study for at least 15 minutes today. Three consecutive days activates the next band.',
                'icon' => 'fa-bolt',
            ],
            'study_hours' => [
                'title' => 'Block focused study time',
                'detail' => 'Aim for at least three recorded hours. Split it into short, repeatable sessions.',
                'icon' => 'fa-clock',
            ],
            default => null,
        };
    }

    /**
     * @param  array<string, float|int>  $features
     * @return array<string, float>
     */
    private function normaliseOverrides(array $features): array
    {
        $normalised = [];
        foreach (self::FEATURE_META as $key => $meta) {
            $normalised[$key] = max(0.0, min((float) $meta['max'], (float) ($features[$key] ?? 0.0)));
        }

        return $normalised;
    }

    /**
     * @return array<int, string>
     */
    private function tokenize(string $text): array
    {
        $clean = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', mb_strtolower($text));
        $parts = preg_split('/\s+/', trim((string) $clean)) ?: [];

        return array_values(array_filter(
            $parts,
            fn (string $token) => mb_strlen($token) >= 2 && ! in_array($token, self::STOPWORDS, true)
        ));
    }

}
