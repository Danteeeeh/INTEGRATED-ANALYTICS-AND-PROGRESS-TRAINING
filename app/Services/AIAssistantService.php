<?php

namespace App\Services;

use App\Models\AiChatbotKnowledge;
use App\Models\AiChatbotSetting;
use App\Models\AiChatConversation;
use App\Models\AiChatMessage;
use App\Models\AiUsageLog;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\CourseProgress;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\StudentAiKnowledge;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class AIAssistantService
{
    public const STUDY_MODES = [
        'tutor' => [
            'label' => 'Study Tutor',
            'icon' => 'fa-graduation-cap',
            'instruction' => 'Act as an encouraging, structured ChatGPT-style tutor. Explain clearly with short sections and concrete examples.',
        ],
        'explain' => [
            'label' => 'Explain Simply',
            'icon' => 'fa-lightbulb',
            'instruction' => 'Explain the topic in the simplest possible terms using everyday analogies and step-by-step breakdowns. Match English or Taglish naturally.',
        ],
        'quiz' => [
            'label' => 'Quiz Me',
            'icon' => 'fa-circle-question',
            'instruction' => 'Generate 3 to 5 interactive practice review questions (mix of multiple-choice and short answer) based on the student\'s topic or enrolled course, with an Answer Key & brief explanation at the bottom.',
        ],
        'plan' => [
            'label' => 'Study Plan',
            'icon' => 'fa-calendar-check',
            'instruction' => 'Create a realistic, prioritized action plan with time blocks using the student\'s actual deadlines, overdue items, and enrolled courses.',
        ],
        'summarize' => [
            'label' => 'Summarize',
            'icon' => 'fa-list-check',
            'instruction' => 'Condense the topic or lesson into a clean reviewer: Key Takeaways, Important Terms/Formulas, and Common Mistakes to Avoid.',
        ],
    ];

    private const STOPWORDS = [
        'the', 'and', 'for', 'are', 'but', 'not', 'you', 'all', 'can', 'her',
        'was', 'one', 'our', 'out', 'has', 'have', 'had', 'this', 'that', 'with',
        'from', 'they', 'will', 'what', 'when', 'where', 'which', 'how', 'why',
        'who', 'about', 'into', 'your', 'please', 'help', 'explain', 'tell',
        'ang', 'mga', 'nang', 'para', 'sa', 'ng', 'na', 'ba', 'ko', 'mo', 'po',
        'ano', 'paano', 'bakit', 'saan', 'kailan', 'sino', 'yung', 'ito', 'iyan',
        'ako', 'ikaw', 'siya', 'kami', 'tayo', 'nila', 'namin', 'natin', 'lang',
    ];

    public function __construct(
        private StudentPerformanceAssessmentService $performanceAssessment,
        private StudentAiTrainerService $trainer,
        private AiMonitoringService $monitoring,
        private AiLlmClient $llm,
    ) {}

    /**
     * Backward-compatible single-turn responder returning just the reply text.
     */
    public function respond(User $student, string $message): string
    {
        $result = $this->chat($student, $message);

        return $result['reply'];
    }

    /**
     * Full ChatGPT-style conversational turn with persistent thread history,
     * live LMS grounding, school knowledge base, and multi-provider LLM support.
     *
     * @return array{
     *     reply: string,
     *     conversation: ?AiChatConversation,
     *     user_message: ?AiChatMessage,
     *     assistant_message: ?AiChatMessage,
     *     mode: string,
     *     provider: ?string,
     *     model: ?string,
     *     sources: array<int, array{type: string, label: string}>,
     *     fallback: bool,
     *     tokens_used: ?int
     * }
     */
    public function chat(
        User $student,
        string $message,
        ?AiChatConversation $conversation = null,
        ?int $courseId = null,
        string $studyMode = 'tutor'
    ): array {
        $cleanMessage = trim($message);
        $studyMode = array_key_exists($studyMode, self::STUDY_MODES) ? $studyMode : 'tutor';
        $setting = AiChatbotSetting::current();

        if (! $setting->is_enabled) {
            return [
                'reply' => 'The AI Study Assistant is currently paused by your administrator. Please check back later.',
                'conversation' => $conversation,
                'user_message' => null,
                'assistant_message' => null,
                'mode' => 'disabled',
                'provider' => null,
                'model' => null,
                'sources' => [],
                'fallback' => false,
                'tokens_used' => null,
            ];
        }

        $enrolledCourses = $this->enrolledCourses($student);
        $enrolledCourseIds = $enrolledCourses->pluck('id');
        $scopedCourseId = ($courseId !== null && $enrolledCourseIds->contains($courseId)) ? $courseId : null;

        if ($conversation !== null) {
            if ($conversation->user_id !== $student->id) {
                $conversation = null;
            } elseif ($scopedCourseId === null && $conversation->course_id !== null && $enrolledCourseIds->contains($conversation->course_id)) {
                $scopedCourseId = $conversation->course_id;
            }
        }

        $canPersist = $this->hasChatTables();
        if ($canPersist && $conversation === null) {
            $conversation = AiChatConversation::create([
                'user_id' => $student->id,
                'course_id' => $scopedCourseId,
                'title' => $this->generateConversationTitle($cleanMessage),
                'last_message_at' => now(),
            ]);
        } elseif ($canPersist && $conversation !== null) {
            if ($scopedCourseId !== null && $conversation->course_id !== $scopedCourseId) {
                $conversation->course_id = $scopedCourseId;
            }
            if ($conversation->title === 'New Study Chat' || $conversation->title === '') {
                $conversation->title = $this->generateConversationTitle($cleanMessage);
            }
            $conversation->last_message_at = now();
            $conversation->save();
        }

        $history = [];
        if ($canPersist && $conversation !== null) {
            $limit = max(2, min(20, (int) ($setting->history_turns ?: 10)));
            $history = $conversation->messages()
                ->orderByDesc('id')
                ->limit($limit)
                ->get()
                ->reverse()
                ->map(fn (AiChatMessage $m) => [
                    'role' => $m->role,
                    'content' => $m->content,
                ])
                ->values()
                ->all();
        }

        $userMsg = null;
        if ($canPersist && $conversation !== null) {
            $userMsg = $conversation->messages()->create([
                'role' => AiChatMessage::ROLE_USER,
                'content' => $cleanMessage,
                'source' => AiUsageLog::SOURCE_LOCAL_FEATURE,
            ]);
        }

        $history[] = ['role' => 'user', 'content' => $cleanMessage];

        $bundle = $this->buildStudentGroundingBundle($student, $cleanMessage, $enrolledCourses, $scopedCourseId, $setting);
        $sources = $bundle['sources'];

        $reply = '';
        $mode = 'local';
        $provider = null;
        $model = null;
        $tokensUsed = null;
        $fallback = false;
        $fallbackError = null;

        if ($this->llm->isConfigured($setting)) {
            $systemPrompt = $this->composeSystemPrompt($setting, $bundle['context_text'], $studyMode);
            $llmResult = $this->llm->complete($history, $systemPrompt, $setting);

            if ($llmResult['ok'] && is_string($llmResult['reply'])) {
                $reply = $llmResult['reply'];
                $mode = 'llm';
                $provider = $llmResult['provider'];
                $model = $llmResult['model'];
                $tokensUsed = $llmResult['total_tokens'];

                $this->monitoring->recordApiRequest(
                    $student,
                    AiUsageLog::FEATURE_AI_TUTOR,
                    'chat_llm',
                    [
                        'provider' => $provider,
                        'model' => $model,
                        'http_status' => $llmResult['http_status'],
                        'prompt_tokens' => $llmResult['prompt_tokens'],
                        'completion_tokens' => $llmResult['completion_tokens'],
                        'total_tokens' => $llmResult['total_tokens'],
                        'duration_ms' => $llmResult['duration_ms'],
                        'prompt_summary' => $cleanMessage,
                        'response_summary' => $reply,
                        'metadata' => [
                            'conversation_id' => $conversation?->id,
                            'course_id' => $scopedCourseId,
                            'sources_count' => count($sources),
                        ],
                    ]
                );
            } else {
                $fallback = true;
                $fallbackError = $llmResult['error'] ?? 'Provider request failed';
                $provider = $llmResult['provider'];
                $model = $llmResult['model'];

                $this->monitoring->recordApiFailure(
                    $student,
                    AiUsageLog::FEATURE_AI_TUTOR,
                    'chat_llm_error',
                    $llmResult['http_status'],
                    $fallbackError,
                    [
                        'provider' => $provider,
                        'model' => $model,
                        'conversation_id' => $conversation?->id,
                        'duration_ms' => $llmResult['duration_ms'],
                    ]
                );
            }
        }

        if ($mode !== 'llm') {
            [$reply, $localAction] = $this->buildLocalGroundedReply($student, $cleanMessage, $bundle, $setting, $studyMode);
            if ($fallback) {
                $reply .= "\n\n_Note: The external AI model was temporarily unavailable, so this reply was generated from local LMS data._";
            }

            $this->monitoring->log(
                $student,
                AiUsageLog::FEATURE_AI_TUTOR,
                $localAction,
                $cleanMessage,
                $reply,
                [
                    'conversation_id' => $conversation?->id,
                    'course_id' => $scopedCourseId,
                    'fallback' => $fallback,
                    'sources_count' => count($sources),
                ]
            );
        }

        $assistantMsg = null;
        if ($canPersist && $conversation !== null) {
            $assistantMsg = $conversation->messages()->create([
                'role' => AiChatMessage::ROLE_ASSISTANT,
                'content' => $reply,
                'source' => $mode === 'llm' ? AiUsageLog::SOURCE_EXTERNAL_API : AiUsageLog::SOURCE_LOCAL_FEATURE,
                'provider' => ($mode === 'llm' && $provider !== null) ? Str::limit((string) $provider, 40, '') : null,
                'model' => ($mode === 'llm' && $model !== null) ? Str::limit((string) $model, 80, '') : null,
                'tokens_used' => $tokensUsed,
                'metadata' => [
                    'mode' => $mode,
                    'sources' => $sources,
                    'fallback' => $fallback,
                ],
            ]);
            $conversation->update(['last_message_at' => now()]);
        }

        return [
            'reply' => $reply,
            'conversation' => $conversation,
            'user_message' => $userMsg,
            'assistant_message' => $assistantMsg,
            'mode' => $mode,
            'study_mode' => $studyMode,
            'provider' => $mode === 'llm' ? $provider : null,
            'model' => $mode === 'llm' ? $model : null,
            'sources' => $sources,
            'fallback' => $fallback,
            'fallback_error' => $fallback ? $fallbackError : null,
            'tokens_used' => $tokensUsed,
        ];
    }

    /**
     * Admin sandbox preview: test persona, training knowledge, and LLM provider
     * without writing to student conversation threads.
     *
     * @return array{
     *     reply: string,
     *     mode: string,
     *     provider: ?string,
     *     model: ?string,
     *     sources: array<int, array{type: string, label: string}>,
     *     tokens_used: ?int,
     *     duration_ms: ?int,
     *     error: ?string
     * }
     */
    public function sandboxPreview(User $admin, string $message, ?int $courseId = null): array
    {
        $cleanMessage = trim($message);
        $setting = AiChatbotSetting::current();
        $courseIds = $courseId ? collect([$courseId]) : collect();

        $knowledgeMatches = $this->searchSchoolKnowledge($cleanMessage, $courseIds, false);
        $lessonMatches = ($setting->use_lms_lessons && $courseId)
            ? $this->searchCourseLessons($cleanMessage, $courseIds)
            : collect();

        $sources = [];
        $contextLines = ['=== ADMIN SANDBOX PREVIEW (NO STUDENT PERSONAL DATA) ==='];

        if ($courseId && ($course = Course::find($courseId))) {
            $contextLines[] = "Selected Course Scope: {$course->code} - {$course->title}";
        }

        if ($knowledgeMatches->isNotEmpty()) {
            $contextLines[] = "\n=== SCHOOL TRAINING KNOWLEDGE BASE ===";
            foreach ($knowledgeMatches as $item) {
                $entry = $item['entry'];
                $sources[] = ['type' => 'knowledge', 'label' => 'Knowledge: '.$entry->title];
                $contextLines[] = "[{$entry->categoryLabel()}] {$entry->title}\n".Str::limit(trim($entry->content), 900);
            }
        }

        if ($lessonMatches->isNotEmpty()) {
            $contextLines[] = "\n=== MATCHING COURSE LESSONS ===";
            foreach ($lessonMatches as $item) {
                $lesson = $item['lesson'];
                $sources[] = ['type' => 'lesson', 'label' => 'Lesson: '.$lesson->title];
                $contextLines[] = "Lesson: {$lesson->title}\n".$item['excerpt'];
            }
        }

        $contextText = implode("\n\n", $contextLines);

        if ($this->llm->isConfigured($setting)) {
            $systemPrompt = $this->composeSystemPrompt($setting, $contextText);
            $result = $this->llm->complete(
                [['role' => 'user', 'content' => $cleanMessage]],
                $systemPrompt,
                $setting
            );

            if ($result['ok'] && is_string($result['reply'])) {
                $this->monitoring->recordApiRequest(
                    $admin,
                    AiUsageLog::FEATURE_AI_TUTOR,
                    'admin_sandbox_test',
                    [
                        'provider' => $result['provider'],
                        'model' => $result['model'],
                        'http_status' => $result['http_status'],
                        'prompt_tokens' => $result['prompt_tokens'],
                        'completion_tokens' => $result['completion_tokens'],
                        'total_tokens' => $result['total_tokens'],
                        'duration_ms' => $result['duration_ms'],
                        'prompt_summary' => $cleanMessage,
                        'response_summary' => $result['reply'],
                    ]
                );

                return [
                    'reply' => $result['reply'],
                    'mode' => 'llm',
                    'provider' => $result['provider'],
                    'model' => $result['model'],
                    'sources' => $sources,
                    'tokens_used' => $result['total_tokens'],
                    'duration_ms' => $result['duration_ms'],
                    'error' => null,
                ];
            }

            $this->monitoring->recordApiFailure(
                $admin,
                AiUsageLog::FEATURE_AI_TUTOR,
                'admin_sandbox_test',
                $result['http_status'],
                $result['error'] ?? 'Sandbox API call failed',
                ['provider' => $result['provider'], 'model' => $result['model']]
            );

            return [
                'reply' => $this->sandboxLocalFallback($knowledgeMatches, $lessonMatches),
                'mode' => 'local_fallback',
                'provider' => $result['provider'],
                'model' => $result['model'],
                'sources' => $sources,
                'tokens_used' => null,
                'duration_ms' => $result['duration_ms'],
                'error' => $result['error'],
            ];
        }

        return [
            'reply' => $this->sandboxLocalFallback($knowledgeMatches, $lessonMatches),
            'mode' => 'local',
            'provider' => null,
            'model' => null,
            'sources' => $sources,
            'tokens_used' => null,
            'duration_ms' => null,
            'error' => null,
        ];
    }

    /**
     * Get the student's active enrolled courses for the chat course filter dropdown.
     *
     * @return Collection<int, Course>
     */
    public function enrolledCourses(User $student): Collection
    {
        $courseIds = $student->enrollments()
            ->where('status', 'active')
            ->with('class:id,course_id')
            ->get()
            ->pluck('class.course_id')
            ->filter()
            ->unique()
            ->values();

        if ($courseIds->isEmpty()) {
            return collect();
        }

        return Course::whereIn('id', $courseIds)
            ->orderBy('code')
            ->get(['id', 'code', 'title', 'description']);
    }

    private function composeSystemPrompt(AiChatbotSetting $setting, string $contextText, string $studyMode = 'tutor'): string
    {
        $modeInstruction = self::STUDY_MODES[$studyMode]['instruction'] ?? self::STUDY_MODES['tutor']['instruction'];
        $modeLabel = self::STUDY_MODES[$studyMode]['label'] ?? 'Study Tutor';

        $parts = [
            'Bot Identity: '.($setting->bot_name ?: 'LMS Study Assistant'),
            trim((string) ($setting->system_prompt ?: AiChatbotSetting::defaultSystemPrompt())),
            "=== ACTIVE STUDY MODE: {$modeLabel} ===\n{$modeInstruction}",
        ];

        $guardrails = trim((string) ($setting->guardrails ?: AiChatbotSetting::defaultGuardrails()));
        if ($guardrails !== '') {
            $parts[] = "=== GUARDRAILS ===\n".$guardrails;
        }

        if (trim($contextText) !== '') {
            $parts[] = $contextText;
        }

        return implode("\n\n", $parts);
    }

    /**
     * Gather all live LMS data, lessons, school knowledge, and student notes
     * needed to ground the chatbot response for this turn.
     *
     * @param  Collection<int, Course>  $enrolledCourses
     * @return array<string, mixed>
     */
    private function buildStudentGroundingBundle(
        User $student,
        string $message,
        Collection $enrolledCourses,
        ?int $scopedCourseId,
        AiChatbotSetting $setting
    ): array {
        $activeEnrollments = $student->enrollments()
            ->where('status', 'active')
            ->with('class:id,course_id,code')
            ->get();

        $allClassIds = $activeEnrollments->pluck('class_id')->filter()->values();
        $scopedClassIds = $scopedCourseId !== null
            ? $activeEnrollments->filter(fn ($e) => $e->class?->course_id === $scopedCourseId)->pluck('class_id')->values()
            : $allClassIds;

        $effectiveClassIds = $scopedClassIds->isNotEmpty() ? $scopedClassIds : $allClassIds;
        $searchCourseIds = $scopedCourseId !== null
            ? collect([$scopedCourseId])
            : $enrolledCourses->pluck('id');

        $aiModel = $this->trainer->getOrCreateModel($student);
        $prefs = is_array($aiModel->study_preferences) ? $aiModel->study_preferences : [];

        $prediction = $this->trainer->predict($student, null, $aiModel);
        $assessment = $effectiveClassIds->isNotEmpty()
            ? $this->assessment($student->id, $effectiveClassIds)
            : ['summary' => null, 'signals' => [], 'recommendations' => []];

        $progressByClass = CourseProgress::where('student_id', $student->id)
            ->whereIn('class_id', $allClassIds)
            ->pluck('progress_percent', 'class_id');

        $upcomingAssignments = $effectiveClassIds->isNotEmpty()
            ? Assignment::whereIn('class_id', $effectiveClassIds)
                ->published()
                ->whereNotNull('due_date')
                ->where('due_date', '>=', Carbon::now()->subDays(7))
                ->orderBy('due_date')
                ->limit(8)
                ->get(['id', 'class_id', 'title', 'due_date'])
            : collect();

        $upcomingQuizzes = $effectiveClassIds->isNotEmpty()
            ? Quiz::whereIn('class_id', $effectiveClassIds)
                ->where('status', 'published')
                ->where(function ($q) {
                    $q->whereNull('availability_until')->orWhere('availability_until', '>=', Carbon::now());
                })
                ->orderBy('availability_until')
                ->limit(5)
                ->get(['id', 'class_id', 'title', 'availability_until'])
            : collect();

        $knowledgeMatches = $this->searchSchoolKnowledge($message, $searchCourseIds, true);
        $lessonMatches = $setting->use_lms_lessons && $searchCourseIds->isNotEmpty()
            ? $this->searchCourseLessons($message, $searchCourseIds)
            : collect();

        $studentNoteMatch = $setting->use_student_notes
            ? $this->trainer->searchKnowledge($student, $message)
            : null;

        $studentNotesList = $setting->use_student_notes
            ? StudentAiKnowledge::where('student_id', $student->id)
                ->when($scopedCourseId !== null, fn ($q) => $q->where(function ($sq) use ($scopedCourseId) {
                    $sq->whereNull('course_id')->orWhere('course_id', $scopedCourseId);
                }))
                ->latest('hit_count')
                ->limit(3)
                ->get()
            : collect();

        $sources = [];
        $lines = [];

        $studentName = trim(($student->first_name ?? '').' '.($student->last_name ?? '')) ?: $student->email;
        $lines[] = '=== LIVE STUDENT LMS CONTEXT ===';
        $lines[] = "Student: {$studentName}";
        $lines[] = 'Current Date/Time: '.Carbon::now()->format('M d, Y g:i A');
        if (! empty($prefs['language'])) {
            $lines[] = 'Preferred Language Setting: '.$prefs['language'];
        }
        if (! empty($prefs['study_style'])) {
            $lines[] = 'Study Style: '.$prefs['study_style'];
        }
        if (! empty($prefs['custom_goal'])) {
            $lines[] = 'Personal Study Goal: '.$prefs['custom_goal'];
        }

        if ($enrolledCourses->isNotEmpty()) {
            $courseSummary = $enrolledCourses->map(function (Course $course) use ($activeEnrollments, $progressByClass, $scopedCourseId) {
                $class = $activeEnrollments->first(fn ($e) => $e->class?->course_id === $course->id);
                $pct = $class ? round((float) ($progressByClass[$class->class_id] ?? 0), 1) : 0;
                $focusTag = ($scopedCourseId === $course->id) ? ' [FOCUSED COURSE]' : '';

                return "- {$course->code}: {$course->title} ({$pct}% progress){$focusTag}";
            })->implode("\n");
            $lines[] = "Enrolled Courses:\n".$courseSummary;
        } else {
            $lines[] = 'Enrolled Courses: None synced yet (enrollments are handled by Academic Affairs).';
        }

        if (($prediction['status'] ?? 'insufficient_data') !== 'insufficient_data') {
            $readinessLine = sprintf(
                'Rule-based Readiness: %s%% (%s)',
                $prediction['readiness_percent'],
                $prediction['label']
            );
            if (! empty($prediction['top_gap']['label'])) {
                $readinessLine .= ' | Top area to improve: '.$prediction['top_gap']['label'];
            }
            $lines[] = $readinessLine;
        }

        if (! empty($assessment['summary'])) {
            $lines[] = 'Performance Summary: '.$assessment['summary'];
        }

        if ($upcomingAssignments->isNotEmpty()) {
            $assignLines = $upcomingAssignments->map(function ($a) {
                $isOverdue = $a->due_date && $a->due_date->isPast();
                $status = $isOverdue ? 'OVERDUE' : 'Upcoming';

                return "- [{$status}] {$a->title} (due ".$a->due_date?->format('M d, Y g:i A').')';
            })->implode("\n");
            $lines[] = "Assignments:\n".$assignLines;
        }

        if ($upcomingQuizzes->isNotEmpty()) {
            $quizLines = $upcomingQuizzes->map(function ($q) {
                $due = $q->availability_until ? 'until '.$q->availability_until->format('M d, Y') : 'open';

                return "- {$q->title} ({$due})";
            })->implode("\n");
            $lines[] = "Published Quizzes:\n".$quizLines;
        }

        if ($knowledgeMatches->isNotEmpty()) {
            $lines[] = "\n=== SCHOOL & COURSE TRAINING KNOWLEDGE ===";
            foreach ($knowledgeMatches as $match) {
                /** @var AiChatbotKnowledge $entry */
                $entry = $match['entry'];
                $sources[] = ['type' => 'knowledge', 'label' => $entry->title];
                $lines[] = "[{$entry->categoryLabel()}] {$entry->title}\n".Str::limit(trim($entry->content), 850);
            }
        }

        if ($lessonMatches->isNotEmpty()) {
            $lines[] = "\n=== RELEVANT PUBLISHED LESSONS FROM ENROLLED COURSES ===";
            foreach ($lessonMatches as $match) {
                /** @var Lesson $lesson */
                $lesson = $match['lesson'];
                $courseCode = $lesson->module?->course?->code;
                $label = $courseCode ? "Lesson ({$courseCode}): {$lesson->title}" : "Lesson: {$lesson->title}";
                $sources[] = ['type' => 'lesson', 'label' => $label];
                $lines[] = "{$label}\n".$match['excerpt'];
            }
        }

        if ($studentNoteMatch !== null) {
            $note = $studentNoteMatch['entry'];
            $sources[] = ['type' => 'note', 'label' => 'Your Note: '.$note->topic];
            $lines[] = "\n=== MATCHED STUDENT STUDY NOTE ===\nTopic: {$note->topic}\nQuestion: {$note->question}\nAnswer: ".Str::limit($note->answer, 700);
        } elseif ($studentNotesList->isNotEmpty()) {
            $noteText = $studentNotesList->map(fn ($n) => "- {$n->topic}: ".Str::limit($n->answer, 200))->implode("\n");
            $lines[] = "\n=== STUDENT SAVED STUDY NOTES ===\n".$noteText;
        }

        return [
            'class_ids' => $effectiveClassIds,
            'all_class_ids' => $allClassIds,
            'enrolled_courses' => $enrolledCourses,
            'ai_model' => $aiModel,
            'prefs' => $prefs,
            'prediction' => $prediction,
            'assessment' => $assessment,
            'knowledge_matches' => $knowledgeMatches,
            'lesson_matches' => $lessonMatches,
            'student_note_match' => $studentNoteMatch,
            'sources' => array_slice($sources, 0, 5),
            'context_text' => implode("\n", $lines),
        ];
    }

    /**
     * Local grounded fallback responder when no external LLM API is configured
     * or when the external provider fails.
     *
     * @param  array<string, mixed>  $bundle
     * @return array{0: string, 1: string} [reply, action]
     */
    private function buildLocalGroundedReply(
        User $student,
        string $message,
        array $bundle,
        AiChatbotSetting $setting,
        string $studyMode = 'tutor'
    ): array {
        $text = mb_strtolower(trim($message));
        $prefs = $bundle['prefs'] ?? [];
        $lang = $prefs['language'] ?? 'auto';
        $classIds = $bundle['class_ids'];

        // Respect explicit Study Plan mode even on short prompts
        if ($studyMode === 'plan' && $classIds->isNotEmpty()) {
            return [$this->prioritize($student, $classIds)."\n\n".$this->recover($student, $classIds), 'chat_study_plan'];
        }

        // Respect explicit Quiz Me mode using matched lessons or enrolled courses
        if ($studyMode === 'quiz' && $classIds->isNotEmpty()) {
            /** @var Collection $lessonMatches */
            $lessonMatches = $bundle['lesson_matches'];
            if ($lessonMatches->isNotEmpty()) {
                $top = $lessonMatches->first();
                $lesson = $top['lesson'];
                $reply = "### Practice Review: {$lesson->title}\n\n"
                    ."Use these active-recall prompts based on your lesson:\n"
                    ."1. In your own words, what is the main concept covered in **{$lesson->title}**?\n"
                    ."2. What real-world example demonstrates this topic?\n"
                    ."3. Which part of this lesson could show up on a quiz or exam, and how would you solve it?\n\n"
                    ."**Lesson Reference Excerpt:**\n".$top['excerpt'];

                return [$reply, 'chat_quiz_mode'];
            }
        }

        // 1. Direct match from student's own study notes
        if (! empty($bundle['student_note_match'])) {
            $entry = $bundle['student_note_match']['entry'];
            $confidencePct = round($bundle['student_note_match']['score'] * 100);
            $header = $lang === 'taglish'
                ? "Base sa tinuro mong notes tungkol sa **{$entry->topic}** ({$confidencePct}% match):"
                : "From your study notes on **{$entry->topic}** ({$confidencePct}% match):";

            $reply = $header."\n\n".$entry->answer;
            if (! empty($prefs['custom_goal'])) {
                $reply .= "\n\n**Study goal reminder:** ".$prefs['custom_goal'];
            }

            return [$reply, 'chat_knowledge_rule_match'];
        }

        // 2. Direct match from Admin School/Course Training Knowledge Base
        /** @var Collection $knowledgeMatches */
        $knowledgeMatches = $bundle['knowledge_matches'];
        if ($knowledgeMatches->isNotEmpty() && ($knowledgeMatches->first()['score'] ?? 0) >= 0.25) {
            /** @var AiChatbotKnowledge $top */
            $top = $knowledgeMatches->first()['entry'];
            $reply = "### {$top->title}\n\n".trim($top->content);

            return [$reply, 'chat_school_knowledge'];
        }

        // 3. Direct match from Enrolled Course Lessons
        /** @var Collection $lessonMatches */
        $lessonMatches = $bundle['lesson_matches'];
        if ($lessonMatches->isNotEmpty() && ($lessonMatches->first()['score'] ?? 0) >= 0.25) {
            $topLesson = $lessonMatches->first();
            /** @var Lesson $lesson */
            $lesson = $topLesson['lesson'];
            $courseLabel = $lesson->module?->course ? ($lesson->module->course->code.' — '.$lesson->module->course->title) : 'Your Course';
            $reply = "### {$lesson->title}\n**Course:** {$courseLabel}\n\n".$topLesson['excerpt']
                ."\n\nWould you like me to summarize your upcoming deadlines or suggest what to review next?";

            return [$reply, 'chat_lesson_match'];
        }

        // 4. Greeting / Intro
        if ($this->containsAny($text, ['hello', 'hi ', 'hey', 'kamusta', 'kumusta', 'good morning', 'good afternoon', 'good evening', 'sino ka', 'who are you']) && mb_strlen($text) <= 45) {
            $name = $student->first_name ?: 'there';
            $reply = "Hi **{$name}**! I'm **{$setting->bot_name}**.\n\n"
                ."I can help you with:\n"
                ."- **Deadlines & schedule** — upcoming assignments and quizzes\n"
                ."- **Progress & readiness** — how you're doing across your enrolled subjects\n"
                ."- **Priorities & catch-up plans** — what to finish first\n"
                ."- **Course lessons & school guides** — ask about topics from your enrolled lessons or LMS guides";

            return [$reply, 'chat_greeting'];
        }

        if ($classIds->isEmpty()) {
            $reply = 'You are not enrolled in any active class yet. Enrollment is handled by the school through Academic Affairs — once your subjects are synced, I can help you plan your studies. You can still ask general school or study questions anytime.';

            return [$reply, 'chat'];
        }

        if ($this->containsAny($text, ['deadline', 'due', 'due date', 'upcoming', 'takdang', 'aralin', 'naka-isked', 'schedule'])) {
            return [$this->deadlines($student, $classIds), 'chat_deadlines'];
        }

        if ($this->containsAny($text, ['progress', 'status', 'percent', 'completion', 'paano na', 'advance', 'bagsak', 'grade', 'predict', 'readiness', 'handa'])) {
            return [$this->progress($student, $classIds, $bundle['ai_model']), 'chat_progress'];
        }

        if ($this->containsAny($text, ['ano uunahin', 'uunahin', 'prioritize', 'priority', 'ano una', 'what first', 'where to start', 'anu-una'])) {
            return [$this->prioritize($student, $classIds), 'chat_prioritize'];
        }

        if ($this->containsAny($text, ['paano bumawi', 'bumawi', 'recover', 'catch up', 'behind', 'habol', 'back on track', 'bawi'])) {
            return [$this->recover($student, $classIds), 'chat_recover'];
        }

        if ($this->containsAny($text, ['quiz me', 'practice', 'review question', 'reviewer', 'flashcard', 'study plan'])) {
            $enrolledList = $bundle['enrolled_courses']
                ->map(fn (Course $c) => "- **{$c->code}**: {$c->title}")
                ->implode("\n");

            $reply = "### Study & Review Plan\n"
                ."Here are your active subjects:\n{$enrolledList}\n\n"
                ."**Quick active-recall routine:**\n"
                ."1. Pick one lesson from your current module and read its objectives.\n"
                ."2. Close your notes and write 3 key concepts you remember.\n"
                ."3. Ask me to explain tricky terms or give you practice questions anytime.\n\n"
                .'_Tip: Once an AI LLM provider (OpenAI, Gemini, Groq, etc.) is connected in Admin -> Chatbot Training, I can generate interactive ChatGPT-style practice quizzes and step-by-step explanations on any topic._';

            return [$reply, 'chat_study_tips'];
        }

        // General fallback pointing at actionable LMS data
        $next = Assignment::whereIn('class_id', $classIds)
            ->published()
            ->where('due_date', '>=', Carbon::now())
            ->orderBy('due_date')
            ->first();

        $assessment = $bundle['assessment'];
        $prediction = $bundle['prediction'];

        $parts = [
            'I am currently running in **Local LMS Mode** (no external ChatGPT/LLM API key is connected yet), so I answer directly from your live LMS data, published lessons, school training guides, and your personal study notes.',
            '**Your current status:** '.($assessment['summary'] ?? 'needs more activity to assess.'),
        ];

        if (($prediction['status'] ?? 'insufficient_data') !== 'insufficient_data') {
            $parts[] = '**Rule-based readiness:** '.$prediction['readiness_percent'].'% ('.$prediction['label'].').';
        }

        if ($next) {
            $parts[] = '**Next upcoming assignment:** "'.$next->title.'" due '.$next->due_date?->format('M d, Y').'.';
        } else {
            $parts[] = 'There are no upcoming assignment deadlines right now — a great time to review your lessons.';
        }

        $parts[] = 'Try asking: *"What\'s due this week?"*, *"How am I doing?"*, *"What should I work on first?"*, or ask about a specific lesson title from your enrolled courses.';

        return [implode("\n\n", $parts), 'chat_fallback'];
    }

    /**
     * Search active Admin Chatbot Knowledge entries using deterministic token overlap.
     *
     * @param  Collection<int, int>  $courseIds
     * @return Collection<int, array{entry: AiChatbotKnowledge, score: float}>
     */
    private function searchSchoolKnowledge(string $message, Collection $courseIds, bool $incrementHits): Collection
    {
        try {
            if (! Schema::hasTable('ai_chatbot_knowledge')) {
                return collect();
            }
        } catch (Throwable) {
            return collect();
        }

        $tokens = $this->tokenize($message);
        if ($tokens === []) {
            return collect();
        }

        $query = AiChatbotKnowledge::query()
            ->active()
            ->where(function ($q) use ($courseIds) {
                $q->whereNull('course_id');
                if ($courseIds->isNotEmpty()) {
                    $q->orWhereIn('course_id', $courseIds);
                }
            })
            ->orderByDesc('priority')
            ->limit(80)
            ->get();

        $scored = $query->map(function (AiChatbotKnowledge $entry) use ($tokens, $message) {
            $haystack = mb_strtolower($entry->title.' '.$entry->keywords.' '.$entry->content);
            $titleKeywords = mb_strtolower($entry->title.' '.$entry->keywords);

            $hits = 0.0;
            foreach ($tokens as $token) {
                if (mb_strpos($titleKeywords, $token) !== false) {
                    $hits += 1.5;
                } elseif (mb_strpos($haystack, $token) !== false) {
                    $hits += 0.7;
                }
            }

            $score = $hits / max(1, count($tokens));
            if (mb_strpos(mb_strtolower($entry->title), mb_strtolower(trim($message))) !== false && mb_strlen(trim($message)) >= 4) {
                $score += 0.6;
            }

            // Boost slightly by priority (0..100 -> 0..0.1)
            $score += min(100, max(0, (int) $entry->priority)) * 0.001;

            return ['entry' => $entry, 'score' => round($score, 3)];
        })
            ->filter(fn ($row) => $row['score'] >= 0.22)
            ->sortByDesc('score')
            ->take(3)
            ->values();

        if ($incrementHits) {
            foreach ($scored as $row) {
                $row['entry']->increment('hit_count');
            }
        }

        return $scored;
    }

    /**
     * Search published lessons belonging to the student's enrolled courses.
     *
     * @param  Collection<int, int>  $courseIds
     * @return Collection<int, array{lesson: Lesson, score: float, excerpt: string}>
     */
    private function searchCourseLessons(string $message, Collection $courseIds): Collection
    {
        if ($courseIds->isEmpty()) {
            return collect();
        }

        $tokens = $this->tokenize($message);
        if ($tokens === []) {
            return collect();
        }

        $lessons = Lesson::query()
            ->published()
            ->whereHas('module', fn ($q) => $q->whereIn('course_id', $courseIds))
            ->with('module.course:id,code,title')
            ->limit(60)
            ->get(['id', 'module_id', 'title', 'description', 'objectives', 'content']);

        return $lessons->map(function (Lesson $lesson) use ($tokens) {
            $cleanContent = trim(preg_replace('/\s+/', ' ', strip_tags((string) $lesson->content)) ?? '');
            $cleanDesc = trim(strip_tags((string) $lesson->description));
            $cleanObj = trim(strip_tags((string) $lesson->objectives));

            $titleText = mb_strtolower($lesson->title.' '.$cleanDesc);
            $bodyText = mb_strtolower($cleanObj.' '.$cleanContent);

            $hits = 0.0;
            foreach ($tokens as $token) {
                if (mb_strpos($titleText, $token) !== false) {
                    $hits += 1.5;
                } elseif (mb_strpos($bodyText, $token) !== false) {
                    $hits += 0.6;
                }
            }

            $score = $hits / max(1, count($tokens));
            $excerptParts = array_filter([
                $cleanDesc !== '' ? 'Summary: '.Str::limit($cleanDesc, 200) : null,
                $cleanObj !== '' ? 'Objectives: '.Str::limit($cleanObj, 200) : null,
                $cleanContent !== '' ? Str::limit($cleanContent, 500) : null,
            ]);

            return [
                'lesson' => $lesson,
                'score' => round($score, 3),
                'excerpt' => implode("\n", $excerptParts) ?: 'Published lesson available in your course.',
            ];
        })
            ->filter(fn ($row) => $row['score'] >= 0.25)
            ->sortByDesc('score')
            ->take(3)
            ->values();
    }

    /**
     * @param  Collection<int, array{entry: AiChatbotKnowledge, score: float}>  $knowledgeMatches
     * @param  Collection<int, array{lesson: Lesson, score: float, excerpt: string}>  $lessonMatches
     */
    private function sandboxLocalFallback(Collection $knowledgeMatches, Collection $lessonMatches): string
    {
        if ($knowledgeMatches->isNotEmpty()) {
            $top = $knowledgeMatches->first()['entry'];

            return "### {$top->title}\n\n".trim($top->content)
                ."\n\n_(Local preview — connect an LLM API key above for full ChatGPT-style conversational generation.)_";
        }

        if ($lessonMatches->isNotEmpty()) {
            $top = $lessonMatches->first();

            return "### {$top['lesson']->title}\n\n".$top['excerpt']
                ."\n\n_(Local preview — connect an LLM API key above for full ChatGPT-style conversational generation.)_";
        }

        return 'No external LLM provider is currently active, and no exact keyword match was found in the training knowledge base for this prompt. Add a knowledge entry or configure an AI provider (OpenAI, Gemini, Groq, OpenRouter, or Ollama) to test full ChatGPT-style responses.';
    }

    /**
     * @return array<int, string>
     */
    private function tokenize(string $text): array
    {
        $clean = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', mb_strtolower($text)) ?? '';
        $words = preg_split('/\s+/u', trim($clean)) ?: [];

        return array_values(array_unique(array_filter($words, function ($w) {
            return mb_strlen($w) >= 3 && ! in_array($w, self::STOPWORDS, true);
        })));
    }

    private function generateConversationTitle(string $message): string
    {
        $singleLine = trim(preg_replace('/\s+/', ' ', $message) ?? '');

        return $singleLine !== '' ? Str::limit($singleLine, 58) : 'New Study Chat';
    }

    private function hasChatTables(): bool
    {
        try {
            return Schema::hasTable('ai_chat_conversations') && Schema::hasTable('ai_chat_messages');
        } catch (Throwable) {
            return false;
        }
    }

    protected function deadlines(User $student, Collection $classIds): string
    {
        $assignments = Assignment::whereIn('class_id', $classIds)
            ->published()
            ->where('due_date', '>=', Carbon::now()->subDay())
            ->orderBy('due_date')
            ->take(5)
            ->get();

        if ($assignments->isEmpty()) {
            return 'You have no upcoming assignment deadlines right now.';
        }

        $lines = $assignments->map(function ($a) {
            $soon = $a->due_date && $a->due_date->between(Carbon::now(), Carbon::now()->addDays(3));

            return '- **'.$a->title.'** — due '.$a->due_date?->format('M d, Y').($soon ? ' *(soon!)*' : '');
        });

        return "### Upcoming Assignment Deadlines\n".$lines->implode("\n");
    }

    protected function progress(User $student, Collection $classIds, $model = null): string
    {
        $assessment = $this->assessment($student->id, $classIds);
        $lines = ['### Your Learning Status', $assessment['summary'] ?? 'Not enough activity yet.'];

        $prediction = $this->trainer->predict($student, null, $model);
        if ($prediction['status'] !== 'insufficient_data') {
            $agreement = $prediction['accuracy'] === null
                ? 'no check-ins yet'
                : 'check-in agreement '.$prediction['accuracy'].'%';

            $lines[] = sprintf(
                '- **Rule-based readiness:** %s%% (%s, %s)',
                $prediction['readiness_percent'],
                $prediction['label'],
                $agreement
            );

            if (! empty($prediction['top_gap'])) {
                $lines[] = '- **Biggest opportunity:** '.$prediction['top_gap']['label']
                    .' ('.$prediction['top_gap']['rule'].')';
            }
        }

        foreach ($assessment['signals'] ?? [] as $signal) {
            if (isset($signal['label']) && isset($signal['value'])) {
                $lines[] = '- **'.$signal['label'].':** '.$signal['value'];
            }
        }

        $lines[] = "\nKeep following your learning plan and check upcoming work regularly.";

        return implode("\n", $lines);
    }

    protected function prioritize(User $student, Collection $classIds): string
    {
        $overdue = Assignment::whereIn('class_id', $classIds)
            ->published()
            ->where('due_date', '<', Carbon::now())
            ->orderBy('due_date')
            ->take(3)
            ->get();

        $next = Assignment::whereIn('class_id', $classIds)
            ->published()
            ->where('due_date', '>=', Carbon::now())
            ->orderBy('due_date')
            ->take(3)
            ->get();

        $parts = [];

        if ($overdue->isNotEmpty()) {
            $parts[] = "### 1. Start with Overdue Work\n".$overdue->map(fn ($a) => '- **'.$a->title.'** (was due '.$a->due_date?->format('M d, Y').')')->implode("\n");
        }

        if ($next->isNotEmpty()) {
            $parts[] = "### Upcoming Deadlines\n".$next->map(fn ($a) => '- **'.$a->title.'** — due '.$a->due_date?->format('M d, Y'))->implode("\n");
        }

        if ($parts === []) {
            $parts[] = 'You have no assignment deadlines right now — use the time to review lessons and complete your learning plan items.';
        }

        $assessment = $this->assessment($student->id, $classIds);
        $recs = collect($assessment['recommendations'] ?? [])->take(2)
            ->map(fn ($r) => '- **'.$r['title'].'** — '.$r['detail'])
            ->implode("\n");

        if ($recs !== '') {
            $parts[] = "### Suggested Focus\n".$recs;
        }

        return implode("\n\n", $parts);
    }

    protected function recover(User $student, Collection $classIds): string
    {
        $assessment = $this->assessment($student->id, $classIds);
        $parts = ['### Catch-Up Plan', 'You can still turn this around. Start small and be consistent.'];

        $recs = collect($assessment['recommendations'] ?? [])->take(3)
            ->map(fn ($r) => '- **'.$r['title'].'** — '.$r['detail'])
            ->implode("\n");

        if ($recs !== '') {
            $parts[] = "**Based on your data, focus on:**\n".$recs;
        }

        $overdue = Assignment::whereIn('class_id', $classIds)
            ->published()
            ->where('due_date', '<', Carbon::now())
            ->orderBy('due_date')
            ->take(2)
            ->get();

        if ($overdue->isNotEmpty()) {
            $parts[] = '**Clear your overdue items first:** '.$overdue->map(fn ($a) => $a->title)->implode(', ').'.';
        }

        $parts[] = '**Tip:** A short, regular study session (15–30 minutes a day) rebuilds momentum faster than one long cram session.';

        return implode("\n\n", $parts);
    }

    protected function assessment(int $studentId, Collection $classIds): array
    {
        $overallProgress = CourseProgress::where('student_id', $studentId)
            ->whereIn('class_id', $classIds)
            ->pluck('progress_percent')
            ->avg() ?? 0;

        $streak = app(ContentProgressService::class)->learningStreak($studentId);

        return $this->performanceAssessment->assess($studentId, $classIds, (float) $overallProgress, $streak);
    }

    protected function containsAny(string $text, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (mb_strpos($text, $needle) !== false) {
                return true;
            }
        }

        return false;
    }
}
