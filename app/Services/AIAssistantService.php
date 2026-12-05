<?php

namespace App\Services;

use App\Models\AiUsageLog;
use App\Models\Assignment;
use App\Models\CourseProgress;
use App\Models\Enrollment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AIAssistantService
{
    public function __construct(
        private StudentPerformanceAssessmentService $performanceAssessment,
        private StudentAiTrainerService $trainer,
        private AiMonitoringService $monitoring,
    ) {}

    /**
     * Answer a student's message from custom notes, the deterministic rule
     * engine, or real LMS data, and log the interaction for AI monitoring.
     */
    public function respond(User $student, string $message): string
    {
        $text = mb_strtolower(trim($message));
        $model = $this->trainer->getOrCreateModel($student);
        $prefs = $model->study_preferences ?? [];
        $lang = $prefs['language'] ?? 'auto';

        // 1. Check the student's custom notes first (keyword rules, not ML).
        $knowledgeMatch = $this->trainer->searchKnowledge($student, $message);
        if ($knowledgeMatch !== null) {
            $entry = $knowledgeMatch['entry'];
            $confidencePct = round($knowledgeMatch['score'] * 100);
            $header = $lang === 'taglish'
                ? "Base sa tinuro mong notes tungkol sa \"{$entry->topic}\" ({$confidencePct}% match):"
                : "From your study notes on \"{$entry->topic}\" ({$confidencePct}% match):";

            $reply = $header."\n\n".$entry->answer;

            if (! empty($prefs['custom_goal'])) {
                $reply .= "\n\nStudy goal reminder: ".$prefs['custom_goal'];
            }

            $this->monitoring->log(
                $student,
                AiUsageLog::FEATURE_AI_TUTOR,
                'chat_knowledge_rule_match',
                $message,
                $reply,
                [
                    'knowledge_id' => $entry->id,
                    'topic' => $entry->topic,
                    'match_score' => $knowledgeMatch['score'],
                ]
            );

            return $reply;
        }

        $classIds = $student->enrollments()
            ->where('status', 'active')
            ->pluck('class_id');

        if ($classIds->isEmpty()) {
            $reply = 'You are not enrolled in any active class yet. Enrollment is handled by the school through Academic Affairs — once your subjects are synced, I can help you plan your studies. You can still teach me custom study notes in Train Your AI.';
            $this->monitoring->log($student, AiUsageLog::FEATURE_AI_TUTOR, 'chat', $message, $reply);

            return $reply;
        }

        if ($this->containsAny($text, ['deadline', 'due', 'due date', 'upcoming', 'takdang', 'aralin', 'naka-isked', 'schedule'])) {
            $reply = $this->deadlines($student, $classIds);
            $this->monitoring->log($student, AiUsageLog::FEATURE_AI_TUTOR, 'chat_deadlines', $message, $reply);

            return $reply;
        }

        if ($this->containsAny($text, ['progress', 'status', 'percent', 'completion', 'paano na', 'kamusta', 'advance', 'bagsak', 'grade', 'predict', 'readiness', 'handa'])) {
            $reply = $this->progress($student, $classIds, $model);
            $this->monitoring->log($student, AiUsageLog::FEATURE_AI_TUTOR, 'chat_progress', $message, $reply);

            return $reply;
        }

        if ($this->containsAny($text, ['ano uunahin', 'uunahin', 'prioritize', 'priority', 'ano una', 'what first', 'where to start', 'anu-una'])) {
            $reply = $this->prioritize($student, $classIds);
            $this->monitoring->log($student, AiUsageLog::FEATURE_AI_TUTOR, 'chat_prioritize', $message, $reply);

            return $reply;
        }

        if ($this->containsAny($text, ['paano bumawi', 'bumawi', 'recover', 'catch up', 'behind', 'habol', 'back on track', 'bawi'])) {
            $reply = $this->recover($student, $classIds);
            $this->monitoring->log($student, AiUsageLog::FEATURE_AI_TUTOR, 'chat_recover', $message, $reply);

            return $reply;
        }

        // Fallback: point the student at what's actionable right now.
        $next = Assignment::whereIn('class_id', $classIds)
            ->published()
            ->where('due_date', '>=', Carbon::now())
            ->orderBy('due_date')
            ->first();

        $assessment = $this->assessment($student->id, $classIds);

        $parts = [
            'I can help you with your deadlines, progress, priorities, how to catch up, and any custom study notes you teach me in Train Your AI.',
            'Your current status: '.($assessment['summary'] ?? 'needs more activity to assess.'),
        ];

        $prediction = $this->trainer->predict($student, null, $model);
        if ($prediction['status'] !== 'insufficient_data') {
            $parts[] = 'Your rule-based readiness is '.$prediction['readiness_percent'].'% ('.$prediction['label'].').';
        }

        if ($next) {
            $parts[] = 'Your next upcoming assignment is "'.$next->title.'" due '.$next->due_date?->format('M d, Y').'.';
        } else {
            $parts[] = 'There are no upcoming assignment deadlines right now — a great time to work through your lessons.';
        }

        $parts[] = 'Try asking me: "What\'s due this week?", "How am I doing?", "What should I work on first?", or ask about any note you added in Train Your AI.';

        $reply = implode(' ', $parts);
        $this->monitoring->log($student, AiUsageLog::FEATURE_AI_TUTOR, 'chat_fallback', $message, $reply);

        return $reply;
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

            return '• '.$a->title.' — due '.$a->due_date?->format('M d, Y').($soon ? ' (soon!)' : '');
        });

        return 'Here are your upcoming assignment deadlines:'."\n".$lines->implode("\n");
    }

    protected function progress(User $student, Collection $classIds, $model = null): string
    {
        $assessment = $this->assessment($student->id, $classIds);
        $lines = ['Your learning status: '.($assessment['summary'] ?? 'Not enough activity yet.')];

        $prediction = $this->trainer->predict($student, null, $model);
        if ($prediction['status'] !== 'insufficient_data') {
            $agreement = $prediction['accuracy'] === null
                ? 'no check-ins yet'
                : 'check-in agreement '.$prediction['accuracy'].'%';

            $lines[] = sprintf(
                '• Rule-based readiness: %s%% (%s, %s)',
                $prediction['readiness_percent'],
                $prediction['label'],
                $agreement
            );

            if (! empty($prediction['top_gap'])) {
                $lines[] = '• Biggest opportunity: '.$prediction['top_gap']['label']
                    .' ('.$prediction['top_gap']['rule'].')';
            }
        }

        foreach ($assessment['signals'] ?? [] as $signal) {
            if (isset($signal['label']) && isset($signal['value'])) {
                $lines[] = '• '.$signal['label'].': '.$signal['value'];
            }
        }

        $lines[] = 'Keep following your learning plan and check upcoming work regularly.';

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
            $parts[] = 'Start with overdue work first:';
            $parts[] = $overdue->map(fn ($a) => '• '.$a->title.' (was due '.$a->due_date?->format('M d, Y').')')->implode("\n");
        }

        if ($next->isNotEmpty()) {
            $parts[] = 'Then, keep these upcoming deadlines in mind:';
            $parts[] = $next->map(fn ($a) => '• '.$a->title.' — due '.$a->due_date?->format('M d, Y'))->implode("\n");
        }

        if ($parts === []) {
            $parts[] = 'You have no assignment deadlines right now — use the time to review lessons and complete your learning plan items.';
        }

        $assessment = $this->assessment($student->id, $classIds);
        $recs = collect($assessment['recommendations'] ?? [])->take(2)
            ->map(fn ($r) => '• '.$r['title'].' — '.$r['detail'])
            ->implode("\n");

        if ($recs !== '') {
            $parts[] = 'Suggested focus for you:'."\n".$recs;
        }

        return implode("\n\n", $parts);
    }

    protected function recover(User $student, Collection $classIds): string
    {
        $assessment = $this->assessment($student->id, $classIds);
        $parts = ['You can still turn this around. Start small and be consistent.'];

        $recs = collect($assessment['recommendations'] ?? [])->take(3)
            ->map(fn ($r) => '• '.$r['title'].' — '.$r['detail'])
            ->implode("\n");

        if ($recs !== '') {
            $parts[] = 'Based on your data, focus on:'."\n".$recs;
        }

        $overdue = Assignment::whereIn('class_id', $classIds)
            ->published()
            ->where('due_date', '<', Carbon::now())
            ->orderBy('due_date')
            ->take(2)
            ->get();

        if ($overdue->isNotEmpty()) {
            $parts[] = 'Clear your overdue items first: '.$overdue->map(fn ($a) => $a->title)->implode(', ').'.';
        }

        $parts[] = 'Tip: a short, regular study session (15–30 minutes a day) rebuilds momentum faster than one long cram session.';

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
