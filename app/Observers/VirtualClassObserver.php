<?php

namespace App\Observers;

use App\Models\VirtualClass;
use App\Services\LearningSessionService;

/**
 * Keeps the session ledger in sync whenever a virtual class is created,
 * rescheduled, started, completed, cancelled, restored or removed.
 */
class VirtualClassObserver
{
    public function saved(VirtualClass $virtualClass): void
    {
        app(LearningSessionService::class)->syncVirtualClass($virtualClass);
    }

    public function deleted(VirtualClass $virtualClass): void
    {
        app(LearningSessionService::class)->cancelForVirtualClass($virtualClass);
    }

    public function restored(VirtualClass $virtualClass): void
    {
        app(LearningSessionService::class)->syncVirtualClass($virtualClass);
    }
}
