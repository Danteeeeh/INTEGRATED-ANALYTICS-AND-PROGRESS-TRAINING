<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            if (! Schema::hasColumn('classes', 'delivery_mode')) {
                $table->string('delivery_mode', 20)->default('hybrid')->after('schedule');
            }
            if (! Schema::hasColumn('classes', 'online_schedule')) {
                $table->string('online_schedule', 255)->nullable()->after('delivery_mode');
            }
            if (! Schema::hasColumn('classes', 'f2f_schedule')) {
                $table->string('f2f_schedule', 255)->nullable()->after('online_schedule');
            }
            if (! Schema::hasColumn('classes', 'is_registrar_synced')) {
                $table->boolean('is_registrar_synced')->default(false)->after('f2f_schedule');
            }
            if (! Schema::hasColumn('classes', 'semester_meeting_provider')) {
                $table->string('semester_meeting_provider', 20)->default('livekit')->after('is_registrar_synced');
            }
            if (! Schema::hasColumn('classes', 'semester_meeting_url')) {
                $table->string('semester_meeting_url', 500)->nullable()->after('semester_meeting_provider');
            }
        });

        Schema::table('modules', function (Blueprint $table) {
            if (! Schema::hasColumn('modules', 'aa_review_status')) {
                $table->string('aa_review_status', 30)->default('pending')->after('status');
            }
            if (! Schema::hasColumn('modules', 'aa_review_notes')) {
                $table->text('aa_review_notes')->nullable()->after('aa_review_status');
            }
            if (! Schema::hasColumn('modules', 'aa_reviewed_by')) {
                $table->foreignId('aa_reviewed_by')->nullable()->after('aa_review_notes')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('modules', 'aa_reviewed_at')) {
                $table->timestamp('aa_reviewed_at')->nullable()->after('aa_reviewed_by');
            }
        });

        if (! Schema::hasTable('hybrid_gradebook_entries')) {
            Schema::create('hybrid_gradebook_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
                $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
                $table->string('term', 20)->default('prelim');
                $table->string('category', 30)->default('class_standing');
                $table->string('component', 40);
                $table->string('week_label', 16)->default('W1');
                $table->string('delivery_mode', 16)->default('f2f');
                $table->decimal('score', 8, 2)->nullable();
                $table->decimal('max_score', 8, 2)->default(20.00);
                $table->string('source', 20)->default('manual');
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(
                    ['class_id', 'student_id', 'term', 'component', 'week_label', 'delivery_mode'],
                    'hybrid_gb_unique_entry'
                );
                $table->index(['class_id', 'term'], 'hybrid_gb_class_term_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hybrid_gradebook_entries');

        Schema::table('modules', function (Blueprint $table) {
            if (Schema::hasColumn('modules', 'aa_reviewed_by')) {
                $table->dropConstrainedForeignId('aa_reviewed_by');
            }
            foreach (['aa_review_status', 'aa_review_notes', 'aa_reviewed_at'] as $col) {
                if (Schema::hasColumn('modules', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('classes', function (Blueprint $table) {
            foreach ([
                'delivery_mode',
                'online_schedule',
                'f2f_schedule',
                'is_registrar_synced',
                'semester_meeting_provider',
                'semester_meeting_url',
            ] as $col) {
                if (Schema::hasColumn('classes', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
