<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Configurable, deterministic school rules. Nothing here trains a model:
     * a rule is a list of readable conditions evaluated against LMS records.
     */
    public function up(): void
    {
        Schema::create('ai_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('code', 64)->unique();
            $table->text('description')->nullable();
            $table->string('category', 40)->default('academic_performance');
            $table->string('logic_operator', 3)->default('AND');
            $table->unsignedSmallInteger('priority')->default(100);
            $table->boolean('enabled')->default(true);
            $table->string('action_type', 40)->default('flag');
            $table->string('outcome_label', 120)->nullable();
            $table->text('outcome_message')->nullable();
            $table->text('recommendation')->nullable();
            $table->string('conflict_group', 64)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['enabled', 'category']);
            $table->index(['priority', 'id']);
        });

        Schema::create('ai_rule_conditions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rule_id')->constrained('ai_rules')->cascadeOnDelete();
            $table->string('field', 64);
            $table->string('operator', 16);
            $table->decimal('value', 12, 2);
            $table->decimal('value2', 12, 2)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['rule_id', 'sort_order']);
        });

        Schema::create('ai_rule_executions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('scope', 24)->default('all_students');
            $table->string('status', 24)->default('completed');
            $table->unsignedInteger('rules_evaluated')->default(0);
            $table->unsignedInteger('rules_matched')->default(0);
            $table->unsignedInteger('students_evaluated')->default(0);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->json('summary')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['created_at', 'scope']);
            $table->index(['student_id', 'created_at']);
        });

        Schema::create('ai_rule_evaluation_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('execution_id')->constrained('ai_rule_executions')->cascadeOnDelete();
            $table->foreignId('rule_id')->nullable()->constrained('ai_rules')->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('matched')->default(false);
            $table->boolean('applied')->default(false);
            $table->string('outcome_label', 120)->nullable();
            $table->text('explanation')->nullable();
            $table->json('condition_results')->nullable();
            $table->json('context')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamps();

            $table->index(['execution_id', 'matched']);
            $table->index(['rule_id', 'created_at']);
            $table->index(['student_id', 'created_at']);
        });

        Schema::create('ai_rule_configuration_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rule_id')->nullable()->constrained('ai_rules')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 24);
            $table->json('changes')->nullable();
            $table->timestamps();

            $table->index(['rule_id', 'created_at']);
            $table->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_rule_configuration_history');
        Schema::dropIfExists('ai_rule_evaluation_results');
        Schema::dropIfExists('ai_rule_executions');
        Schema::dropIfExists('ai_rule_conditions');
        Schema::dropIfExists('ai_rules');
    }
};
