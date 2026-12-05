<?php

namespace App\Console\Commands;

use App\Models\AiUsageLog;
use App\Models\ExamActivityLog;
use Illuminate\Console\Command;

/**
 * Apply the configured monitoring retention windows.
 *
 * Only the raw event/log rows are pruned. Aggregated exam sessions, alerts and
 * investigation notes stay so a reviewed case keeps its history; deleting them
 * would erase the explanation behind a decision.
 */
class PruneMonitoringLogs extends Command
{
    protected $signature = 'monitoring:prune
        {--event-days= : Override exam_activity_logs retention (days)}
        {--ai-days= : Override ai_usage_logs retention (days)}';

    protected $description = 'Delete exam activity events and AI usage logs older than the configured retention window';

    public function handle(): int
    {
        $eventDays = (int) ($this->option('event-days') ?: config('exam_monitoring.retention_days', 365));
        $aiDays = (int) ($this->option('ai-days') ?: config('exam_monitoring.ai_usage_retention_days', 365));

        if ($eventDays < 1 || $aiDays < 1) {
            $this->error('Retention must be at least 1 day so logs are never pruned immediately.');

            return self::FAILURE;
        }

        $eventsCutoff = now()->subDays($eventDays);
        $aiCutoff = now()->subDays($aiDays);

        $events = ExamActivityLog::where('occurred_at', '<', $eventsCutoff)->delete();
        $ai = AiUsageLog::where('created_at', '<', $aiCutoff)->delete();

        $this->info(sprintf(
            'Pruned %d exam activity event(s) older than %d day(s) and %d AI usage log(s) older than %d day(s).',
            $events,
            $eventDays,
            $ai,
            $aiDays
        ));

        return self::SUCCESS;
    }
}
