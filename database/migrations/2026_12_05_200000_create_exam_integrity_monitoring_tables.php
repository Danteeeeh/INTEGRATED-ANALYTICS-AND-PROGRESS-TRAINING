<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * AI usage monitoring extends the existing ai_usage_logs table instead of
     * creating a second log. Exam monitoring adds a 1:1 session profile over
     * exam_attempts (sessions are already attempts) plus event, rule, alert and
     * investigation tables. No attempt or grading column is replaced.
     */
    public function up(): void
    {
        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->string('source', 20)->default('local_feature')->after('feature');
            $table->string('provider', 40)->nullable()->after('source');
            $table->string('model', 80)->nullable()->after('provider');
            $table->string('status', 20)->default('success')->after('action');
            $table->unsignedSmallInteger('http_status')->nullable()->after('status');
            $table->unsignedInteger('prompt_tokens')->nullable();
            $table->unsignedInteger('completion_tokens')->nullable();
            $table->unsignedInteger('total_tokens')->nullable();
            $table->decimal('estimated_cost', 12, 6)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('error_message')->nullable();

            $table->index(['source', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('exam_monitoring_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_attempt_id')->unique()->constrained('exam_attempts')->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();

            $table->unsignedTinyInteger('risk_score')->default(0);
            $table->string('risk_level', 16)->default('low');
            $table->unsignedInteger('event_count')->default(0);
            $table->unsignedInteger('suspicious_event_count')->default(0);
            $table->boolean('flagged_for_review')->default(false);
            $table->string('review_status', 20)->default('open');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('last_event_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['exam_id', 'risk_level']);
            $table->index(['student_id', 'risk_score']);
            $table->index(['review_status', 'created_at']);
            $table->index('flagged_for_review');
        });

        Schema::create('exam_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_monitoring_session_id')->constrained('exam_monitoring_sessions')->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->string('event_type', 32);
            $table->timestamp('occurred_at');
            $table->json('metadata')->nullable();
            $table->boolean('is_suspicious')->default(false);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->index(['exam_monitoring_session_id', 'occurred_at']);
            $table->index(['exam_id', 'event_type', 'occurred_at']);
            $table->index(['student_id', 'occurred_at']);
            $table->index(['event_type', 'occurred_at']);
        });

        Schema::create('exam_integrity_rules', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('event_type', 32);
            $table->string('comparison', 8)->default('gte');
            $table->unsignedInteger('threshold');
            $table->unsignedSmallInteger('window_minutes')->nullable();
            $table->unsignedSmallInteger('risk_points')->default(10);
            $table->string('action', 24)->default('flag_review');
            $table->unsignedSmallInteger('priority')->default(100);
            $table->boolean('enabled')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['event_type', 'enabled']);
            $table->index(['enabled', 'priority']);
        });

        Schema::create('exam_integrity_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_monitoring_session_id')->constrained('exam_monitoring_sessions')->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('rule_id')->nullable()->constrained('exam_integrity_rules')->nullOnDelete();
            $table->string('event_type', 32);
            $table->string('action', 24);
            $table->unsignedSmallInteger('risk_points')->default(0);
            $table->unsignedTinyInteger('risk_score_after')->default(0);
            $table->text('explanation');
            $table->string('status', 20)->default('open');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['exam_monitoring_session_id', 'rule_id']);
            $table->index(['exam_id', 'status']);
            $table->index(['student_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('exam_investigation_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_monitoring_session_id')->constrained('exam_monitoring_sessions')->cascadeOnDelete();
            $table->foreignId('exam_integrity_alert_id')->nullable()->constrained('exam_integrity_alerts')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note');
            $table->timestamps();

            $table->index(['exam_monitoring_session_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_investigation_notes');
        Schema::dropIfExists('exam_integrity_alerts');
        Schema::dropIfExists('exam_integrity_rules');
        Schema::dropIfExists('exam_activity_logs');
        Schema::dropIfExists('exam_monitoring_sessions');

        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->dropIndex(['source', 'created_at']);
            $table->dropIndex(['status', 'created_at']);
            $table->dropColumn([
                'source',
                'provider',
                'model',
                'status',
                'http_status',
                'prompt_tokens',
                'completion_tokens',
                'total_tokens',
                'estimated_cost',
                'duration_ms',
                'error_message',
            ]);
        });
    }
};
