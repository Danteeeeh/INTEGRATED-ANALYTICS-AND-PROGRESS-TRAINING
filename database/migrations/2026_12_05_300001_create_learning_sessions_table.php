<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_sessions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('academic_period_id')->nullable()->constrained('academic_periods')->nullOnDelete();
            $table->foreignId('virtual_class_id')->nullable()->unique()->constrained('virtual_classes')->nullOnDelete();

            $table->string('title')->nullable();
            $table->date('session_date');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();

            // f2f | online. Stored as a string (not ENUM) so a future hybrid
            // classification can be added without rebuilding the column.
            $table->string('modality', 16);

            // scheduled | completed | cancelled. Only completed sessions are
            // counted by the modality analytics.
            $table->string('status', 16)->default('scheduled');

            // attendance | virtual_class — where the session record came from.
            $table->string('source', 24)->default('attendance');

            // Stable identity used to stop duplicate attendance sessions:
            // "attendance:{class}:{date}" or "virtual_class:{id}".
            $table->string('dedupe_key', 191)->unique();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['class_id', 'session_date']);
            $table->index(['status', 'modality']);
            $table->index(['academic_period_id', 'session_date']);
            $table->index(['session_date', 'modality']);
        });

        Schema::table('attendance_records', function (Blueprint $table) {
            $table->foreignId('learning_session_id')
                ->nullable()
                ->after('virtual_class_id')
                ->constrained('learning_sessions')
                ->nullOnDelete();

            $table->index('learning_session_id');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('learning_session_id');
        });

        Schema::dropIfExists('learning_sessions');
    }
};
