<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('virtual_classes')) {
            return;
        }

        // Replace the unique index on livekit_room_name with a non-unique index
        // so instructors can intentionally reuse an existing built-in classroom
        // room across multiple scheduled sessions of the same class.
        $indexes = collect(Schema::getIndexes('virtual_classes'));
        $uniqueRoomIndex = $indexes->first(function (array $idx): bool {
            return ($idx['unique'] ?? false)
                && ($idx['columns'] ?? []) === ['livekit_room_name'];
        });

        if ($uniqueRoomIndex) {
            Schema::table('virtual_classes', function (Blueprint $table) use ($uniqueRoomIndex) {
                $table->dropUnique($uniqueRoomIndex['name']);
            });
        }

        $hasPlainRoomIndex = collect(Schema::getIndexes('virtual_classes'))->contains(function (array $idx): bool {
            return ! ($idx['unique'] ?? false)
                && ($idx['columns'] ?? []) === ['livekit_room_name'];
        });

        if (! $hasPlainRoomIndex && Schema::hasColumn('virtual_classes', 'livekit_room_name')) {
            Schema::table('virtual_classes', function (Blueprint $table) {
                $table->index('livekit_room_name', 'virtual_classes_livekit_room_name_index');
            });
        }

        if (! Schema::hasColumn('virtual_classes', 'reused_from_id')) {
            Schema::table('virtual_classes', function (Blueprint $table) {
                $table->foreignId('reused_from_id')
                    ->nullable()
                    ->after('livekit_room_name')
                    ->constrained('virtual_classes')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('virtual_classes')) {
            return;
        }

        if (Schema::hasColumn('virtual_classes', 'reused_from_id')) {
            Schema::table('virtual_classes', function (Blueprint $table) {
                $table->dropConstrainedForeignId('reused_from_id');
            });
        }

        $plainIndex = collect(Schema::getIndexes('virtual_classes'))->first(function (array $idx): bool {
            return ! ($idx['unique'] ?? false)
                && ($idx['columns'] ?? []) === ['livekit_room_name'];
        });

        if ($plainIndex) {
            Schema::table('virtual_classes', function (Blueprint $table) use ($plainIndex) {
                $table->dropIndex($plainIndex['name']);
            });
        }
    }
};
