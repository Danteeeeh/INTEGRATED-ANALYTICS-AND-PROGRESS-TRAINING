<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_ai_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('model_type', 64)->default('rule_based');
            // Legacy snapshot columns: the rule engine records a single pass
            // (epochs = 1, learning rate = 0) and never fits weights.
            $table->unsignedInteger('epochs')->default(1);
            $table->decimal('learning_rate', 6, 4)->default(0);
            $table->decimal('accuracy', 5, 2)->nullable();
            $table->decimal('final_loss', 8, 5)->nullable();
            $table->unsignedInteger('samples_count')->default(0);
            $table->unsignedInteger('real_samples_count')->default(0);
            $table->json('weights')->nullable();
            $table->json('loss_history')->nullable();
            $table->json('study_preferences')->nullable();
            $table->timestamp('last_trained_at')->nullable();
            $table->timestamps();
        });

        Schema::create('student_ai_training_samples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->string('source', 32)->default('self_checkin');
            $table->decimal('quiz_score', 5, 2)->default(0);
            $table->decimal('assignment_rate', 5, 2)->default(0);
            $table->decimal('lesson_progress', 5, 2)->default(0);
            $table->unsignedInteger('study_streak')->default(0);
            $table->decimal('attendance_rate', 5, 2)->default(100);
            $table->decimal('study_hours', 5, 2)->default(2.00);
            $table->unsignedTinyInteger('outcome_label'); // 1 = on track/passed, 0 = needs support
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['student_id', 'created_at']);
        });

        Schema::create('student_ai_knowledge', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->string('topic', 150);
            $table->text('question');
            $table->text('answer');
            $table->string('keywords', 255)->nullable();
            $table->unsignedInteger('hit_count')->default(0);
            $table->timestamps();

            $table->index(['student_id', 'course_id']);
        });

        Schema::create('ai_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('role_slug', 50)->nullable();
            $table->string('feature', 64);
            $table->string('action', 64);
            $table->string('prompt_summary', 500)->nullable();
            $table->string('response_summary', 500)->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['feature', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_logs');
        Schema::dropIfExists('student_ai_knowledge');
        Schema::dropIfExists('student_ai_training_samples');
        Schema::dropIfExists('student_ai_models');
    }
};
