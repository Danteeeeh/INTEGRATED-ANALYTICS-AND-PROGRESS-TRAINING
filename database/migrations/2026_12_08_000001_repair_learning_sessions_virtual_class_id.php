<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Repair learning_sessions rows created by the initial backfill migration
     * where dedupe_key was set to "virtual_class:{id}" while virtual_class_id
     * remained NULL, causing unique-key collisions on subsequent saves.
     */
    public function up(): void
    {
        if (! Schema::hasTable('learning_sessions') || ! Schema::hasTable('virtual_classes')) {
            return;
        }

        $rows = DB::table('learning_sessions')
            ->whereNull('virtual_class_id')
            ->where('dedupe_key', 'like', 'virtual_class:%')
            ->get(['id', 'dedupe_key']);

        foreach ($rows as $row) {
            $vcId = (int) substr((string) $row->dedupe_key, strlen('virtual_class:'));
            if ($vcId <= 0) {
                continue;
            }

            if (! DB::table('virtual_classes')->where('id', $vcId)->exists()) {
                continue;
            }

            $alreadyLinked = DB::table('learning_sessions')
                ->where('virtual_class_id', $vcId)
                ->where('id', '!=', $row->id)
                ->exists();

            if ($alreadyLinked) {
                continue;
            }

            DB::table('learning_sessions')
                ->where('id', $row->id)
                ->update([
                    'virtual_class_id' => $vcId,
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        // Data repair migration; nothing to roll back.
    }
};
