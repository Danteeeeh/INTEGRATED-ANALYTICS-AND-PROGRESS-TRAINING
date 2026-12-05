<?php

namespace App\Services;

use App\Models\ExamActivityLog;
use App\Models\ExamAttempt;
use App\Models\ExamIntegrityAlert;
use App\Models\ExamIntegrityRule;
use App\Models\ExamMonitoringSession;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Deterministic exam integrity engine.
 *
 * Events are recorded first, then the published rule book is evaluated in
 * priority order. Every alert stores its explanation; a flag is a review
 * signal, never a finding that a student cheated. No model is trained and no
 * external detector is called.
 */
class ExamIntegrityService
{
    public const EVENT_ATTEMPT_STARTED = 'attempt_started';

    public const EVENT_SUBMISSION = 'submission';

    /**
     * Create (or load) the monitoring profile for an attempt. Sessions are
     * attempts: this table only adds risk and review state, it does not hold a
     * second copy of the exam or the student.
     */
    public function ensureSession(ExamAttempt $attempt): ExamMonitoringSession
    {
        return ExamMonitoringSession::firstOrCreate(
            ['exam_attempt_id' => $attempt->id],
            [
                'exam_id' => $attempt->exam_id,
                'student_id' => $attempt->student_id,
                'risk_score' => 0,
                'risk_level' => 'low',
                'review_status' => ExamMonitoringSession::REVIEW_OPEN,
            ]
        );
    }

    /**
     * Called when an attempt is opened. The attempt-number rule is evaluated
     * here so a second session is visible without waiting for a browser event.
     */
    public function startSession(ExamAttempt $attempt): ExamMonitoringSession
    {
        $session = $this->ensureSession($attempt);

        $this->recordActivity($attempt, self::EVENT_ATTEMPT_STARTED, [
            'source' => 'system',
            'attempt_number' => (int) $attempt->attempt_number,
        ]);

        return $session->fresh();
    }

    /**
     * Record one browser event with a server timestamp. Only allowlisted
     * metadata is persisted; clipboard text and page content are never read.
     */
    public function recordActivity(ExamAttempt $attempt, string $eventType, array $metadata = []): ?ExamActivityLog
    {
        if (! array_key_exists($eventType, ExamActivityLog::EVENT_LABELS)) {
            throw new InvalidArgumentException('Unsupported exam monitoring event: '.$eventType);
        }

        return DB::transaction(function () use ($attempt, $eventType, $metadata): ExamActivityLog {
            $session = $this->ensureSession($attempt);
            $occurredAt = now();
            $isSuspicious = in_array($eventType, ExamActivityLog::SUSPICIOUS_EVENTS, true);

            $log = ExamActivityLog::create([
                'exam_monitoring_session_id' => $session->id,
                'exam_id' => $attempt->exam_id,
                'student_id' => $attempt->student_id,
                'event_type' => $eventType,
                'occurred_at' => $occurredAt,
                'metadata' => $this->sanitizeMetadata($metadata),
                'is_suspicious' => $isSuspicious,
                'ip_address' => request()->ip(),
                'user_agent' => substr((string) request()->userAgent(), 0, 255),
            ]);

            $session->update([
                'event_count' => (int) $session->event_count + 1,
                'suspicious_event_count' => (int) $session->suspicious_event_count + ($isSuspicious ? 1 : 0),
                'last_event_at' => $occurredAt,
            ]);

            $this->evaluateSession($session->fresh());

            return $log;
        });
    }

    /**
     * Record the one submission event for an attempt and evaluate the
     * submission-pattern rule. Safe to call from both manual and auto-submit
     * paths because only the first row is counted.
     */
    public function recordSubmission(ExamAttempt $attempt, array $context = []): ?ExamActivityLog
    {
        return DB::transaction(function () use ($attempt, $context): ExamActivityLog {
            $session = $this->ensureSession($attempt);

            $log = ExamActivityLog::firstOrCreate(
                [
                    'exam_monitoring_session_id' => $session->id,
                    'event_type' => self::EVENT_SUBMISSION,
                ],
                [
                    'exam_id' => $attempt->exam_id,
                    'student_id' => $attempt->student_id,
                    'occurred_at' => now(),
                    'metadata' => $this->submissionMetadata($attempt, $context),
                    'is_suspicious' => false,
                    'ip_address' => request()->ip(),
                    'user_agent' => substr((string) request()->userAgent(), 0, 255),
                ]
            );

            if ($log->wasRecentlyCreated) {
                $session->update([
                    'event_count' => (int) $session->event_count + 1,
                    'last_event_at' => $log->occurred_at,
                ]);
            }

            $this->evaluateSession($session->fresh());

            return $log;
        });
    }

    /**
     * Evaluate every enabled rule against a session and persist the alerts.
     * Alerts are unique per session + rule so repeated events cannot inflate
     * the score; the risk score is the capped sum of active alerts.
     *
     * @return Collection<int, ExamIntegrityAlert> alerts created or refreshed
     */
    public function evaluateSession(ExamMonitoringSession $session): Collection
    {
        $session->loadMissing('attempt');

        $rules = ExamIntegrityRule::query()->enabled()->ordered()->get();
        $fired = collect();

        foreach ($rules as $rule) {
            $metric = $this->metricValue($rule, $session);

            if ($metric === null || ! $this->compare($metric, $rule->comparison, (float) $rule->threshold)) {
                continue;
            }

            $explanation = $this->explanation($rule, $metric);

            $alert = ExamIntegrityAlert::firstOrCreate(
                [
                    'exam_monitoring_session_id' => $session->id,
                    'rule_id' => $rule->id,
                ],
                [
                    'exam_id' => $session->exam_id,
                    'student_id' => $session->student_id,
                    'event_type' => $rule->event_type,
                    'action' => $rule->action,
                    'risk_points' => $rule->risk_points,
                    'risk_score_after' => 0,
                    'explanation' => $explanation,
                    'status' => ExamIntegrityAlert::STATUS_OPEN,
                ]
            );

            if ($alert->wasRecentlyCreated) {
                $fired->push($alert);
            } elseif ($alert->status === ExamIntegrityAlert::STATUS_OPEN) {
                // Keep a reviewed/dismissed decision stable; only refresh an
                // open alert while the rule still matches.
                $alert->update([
                    'risk_points' => $rule->risk_points,
                    'explanation' => $explanation,
                ]);
            }
        }

        $alerts = $session->alerts()->get();
        $active = $alerts->where('status', '!=', ExamIntegrityAlert::STATUS_DISMISSED);
        $risk = min(
            (int) config('exam_monitoring.max_risk_score', 100),
            (int) $active->sum('risk_points')
        );
        $flagged = $active->contains(fn (ExamIntegrityAlert $alert): bool => $alert->action === 'flag_review');

        $session->update([
            'risk_score' => $risk,
            'risk_level' => $this->riskLevel($risk),
            'flagged_for_review' => $flagged,
        ]);

        if ($alerts->isNotEmpty()) {
            $session->alerts()->update(['risk_score_after' => $risk]);
        }

        // Mirror the flag onto the existing attempt column so the instructor
        // exam page keeps working. Never clear a grading flag.
        if ($flagged && $session->attempt !== null && ! $session->attempt->flagged_for_review) {
            $session->attempt->update(['flagged_for_review' => true]);
        }

        return $fired;
    }

    public function compare(float $actual, string $comparison, float $threshold): bool
    {
        return match ($comparison) {
            'gte' => $actual >= $threshold,
            'lte' => $actual <= $threshold,
            default => false,
        };
    }

    public function riskLevel(int $score): string
    {
        $bands = (array) config('exam_monitoring.risk_bands', []);
        $critical = (int) ($bands['critical'] ?? 75);
        $high = (int) ($bands['high'] ?? 50);
        $medium = (int) ($bands['medium'] ?? 25);

        return match (true) {
            $score >= $critical => 'critical',
            $score >= $high => 'high',
            $score >= $medium => 'medium',
            default => 'low',
        };
    }

    private function metricValue(ExamIntegrityRule $rule, ExamMonitoringSession $session): ?float
    {
        return match ($rule->event_type) {
            'tab_switch' => (float) $this->eventCount($session, 'tab_switch', $rule->window_minutes),
            'copy_paste' => (float) $this->eventCount($session, 'copy_paste', $rule->window_minutes),
            'session_attempt' => $session->attempt !== null ? (float) $session->attempt->attempt_number : null,
            'suspicious_events' => (float) $this->suspiciousCount($session, $rule->window_minutes),
            'rapid_submission' => $this->submissionPercent($session),
            default => null,
        };
    }

    private function eventCount(ExamMonitoringSession $session, string $eventType, ?int $windowMinutes): int
    {
        $query = $session->activityLogs()->where('event_type', $eventType);

        if ($windowMinutes !== null && $windowMinutes > 0) {
            $query->where('occurred_at', '>=', now()->subMinutes($windowMinutes));
        }

        return $query->count();
    }

    private function suspiciousCount(ExamMonitoringSession $session, ?int $windowMinutes): int
    {
        $query = $session->activityLogs()->where('is_suspicious', true);

        if ($windowMinutes !== null && $windowMinutes > 0) {
            $query->where('occurred_at', '>=', now()->subMinutes($windowMinutes));
        }

        return $query->count();
    }

    private function submissionPercent(ExamMonitoringSession $session): ?float
    {
        $log = $session->activityLogs()
            ->where('event_type', self::EVENT_SUBMISSION)
            ->latest('id')
            ->first();

        $percent = $log?->metadata['percent_of_duration'] ?? null;

        return is_numeric($percent) ? (float) $percent : null;
    }

    private function explanation(ExamIntegrityRule $rule, float $metric): string
    {
        $symbol = ExamIntegrityRule::COMPARISON_SYMBOLS[$rule->comparison] ?? $rule->comparison;
        $window = $rule->window_minutes !== null && $rule->window_minutes > 0
            ? sprintf(' within %d minutes', $rule->window_minutes)
            : ' in this session';

        $metricLabel = match ($rule->event_type) {
            'tab_switch' => 'tab switch events',
            'copy_paste' => 'clipboard events',
            'session_attempt' => 'attempt number',
            'suspicious_events' => 'suspicious events',
            'rapid_submission' => 'percent of exam time used',
            default => 'recorded value',
        };

        $metricText = $rule->event_type === 'rapid_submission'
            ? number_format($metric, 2).'%'
            : (string) (int) $metric;

        $thresholdText = $rule->event_type === 'rapid_submission'
            ? $rule->threshold.'%'
            : (string) $rule->threshold;

        return sprintf(
            '%s matched: %s %s %s%s. Risk +%d. This is a review signal, not proof of cheating.',
            $rule->name,
            $metricText.' '.$metricLabel,
            $symbol,
            $thresholdText,
            $window,
            $rule->risk_points
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function sanitizeMetadata(array $metadata): ?array
    {
        $allowed = (array) config('exam_monitoring.metadata_keys', []);
        $clean = [];

        foreach ($metadata as $key => $value) {
            if (! in_array($key, $allowed, true)) {
                continue;
            }

            if (is_string($value)) {
                $value = mb_substr($value, 0, 120);
            } elseif (! is_numeric($value) && ! is_bool($value) && $value !== null) {
                continue;
            }

            $clean[$key] = $value;
        }

        return $clean !== [] ? $clean : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function submissionMetadata(ExamAttempt $attempt, array $context): array
    {
        $duration = (int) ($attempt->exam?->duration_minutes ?? 0) * 60;
        $spent = $attempt->started_at !== null
            ? max(0, (int) now()->diffInSeconds($attempt->started_at, true))
            : 0;
        $total = (int) ($context['total_questions'] ?? 0);
        $answered = (int) ($context['answered'] ?? 0);

        return [
            'source' => 'system',
            'time_spent_seconds' => $spent,
            'duration_seconds' => $duration,
            'percent_of_duration' => $duration > 0 ? round($spent / $duration * 100, 2) : null,
            'answered' => $answered,
            'total_questions' => $total,
            'answered_percent' => $total > 0 ? round($answered / $total * 100, 2) : null,
        ];
    }
}
