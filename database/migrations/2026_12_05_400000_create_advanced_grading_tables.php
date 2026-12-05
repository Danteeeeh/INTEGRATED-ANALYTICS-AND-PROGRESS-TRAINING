<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grading_scales', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 40)->unique();
            $table->decimal('passing_grade', 5, 2)->default(75);
            $table->unsignedTinyInteger('decimal_places')->default(2);
            $table->string('rounding_mode', 20)->default('half_up');
            $table->json('transmutation')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'name']);
        });

        Schema::create('grading_schemes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('academic_period_id')->nullable()->constrained('academic_periods')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);

            $table->decimal('ww_weight', 5, 2)->default(30);
            $table->decimal('pt_weight', 5, 2)->default(50);
            $table->decimal('qa_weight', 5, 2)->default(20);

            $table->foreignId('grading_scale_id')->nullable()->constrained('grading_scales')->nullOnDelete();
            $table->string('missing_score_policy', 20)->default('incomplete');
            $table->unsignedTinyInteger('decimal_places')->default(2);
            $table->string('status', 20)->default('active');
            $table->timestamp('effective_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['class_id', 'academic_period_id', 'version'], 'grading_schemes_version_unique');
            $table->index(['class_id', 'academic_period_id', 'status'], 'grading_schemes_active_lookup');
        });

        Schema::create('grade_sheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('academic_period_id')->nullable()->constrained('academic_periods')->nullOnDelete();
            $table->foreignId('grading_scheme_id')->nullable()->constrained('grading_schemes')->nullOnDelete();
            $table->foreignId('instructor_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('status', 32)->default('draft');
            $table->timestamp('computed_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('review_started_at')->nullable();
            $table->foreignId('review_started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('returned_at')->nullable();
            $table->foreignId('returned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('locked_at')->nullable();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_notes')->nullable();

            $table->unsignedInteger('total_students')->default(0);
            $table->unsignedInteger('graded_students')->default(0);
            $table->unsignedInteger('incomplete_students')->default(0);
            $table->decimal('average_grade', 5, 2)->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();

            $table->unique(['class_id', 'academic_period_id'], 'grade_sheets_class_period_unique');
            $table->index(['status', 'academic_period_id'], 'grade_sheets_status_lookup');
            $table->index('instructor_id');
        });

        Schema::create('student_grade_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grade_sheet_id')->constrained('grade_sheets')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('academic_period_id')->nullable()->constrained('academic_periods')->nullOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();

            $table->decimal('ww_percent', 5, 2)->nullable();
            $table->decimal('pt_percent', 5, 2)->nullable();
            $table->decimal('qa_percent', 5, 2)->nullable();
            $table->decimal('initial_grade', 5, 2)->nullable();
            $table->decimal('final_grade', 5, 2)->nullable();
            $table->string('letter_grade', 8)->nullable();
            $table->string('remarks', 24)->default('incomplete');
            $table->string('status', 24)->default('computed');

            $table->boolean('is_official')->default(false);
            $table->timestamp('computed_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->json('calculation_payload')->nullable();
            $table->timestamps();

            $table->unique(['grade_sheet_id', 'student_id'], 'student_grade_sheet_unique');
            $table->index(['student_id', 'academic_period_id', 'is_official'], 'student_official_grades_lookup');
            $table->index(['class_id', 'status']);
        });

        Schema::create('student_grade_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_grade_record_id')->constrained('student_grade_records')->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->json('previous_values')->nullable();
            $table->json('new_values')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['student_grade_record_id', 'created_at'], 'student_grade_revisions_lookup');
        });

        Schema::create('grade_sheet_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grade_sheet_id')->constrained('grade_sheets')->cascadeOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['grade_sheet_id', 'created_at'], 'grade_sheet_events_lookup');
        });

        Schema::create('home_based_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grade_item_id')->constrained('grade_items')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('attempt')->default(1);
            $table->timestamp('submitted_at')->nullable();
            $table->text('content')->nullable();
            $table->json('attachments')->nullable();
            $table->string('status', 20)->default('submitted');
            $table->decimal('score', 8, 2)->nullable();
            $table->text('feedback')->nullable();
            $table->foreignId('evaluated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('evaluated_at')->nullable();
            $table->timestamps();

            $table->unique(['grade_item_id', 'student_id', 'attempt'], 'home_submission_attempt_unique');
            $table->index(['grade_item_id', 'status']);
            $table->index('student_id');
        });

        Schema::table('grade_items', function (Blueprint $table) {
            if (! Schema::hasColumn('grade_items', 'component')) {
                $table->string('component', 8)->nullable()->after('item_type');
            }

            if (! Schema::hasColumn('grade_items', 'delivery_mode')) {
                $table->string('delivery_mode', 20)->default('in_person')->after('component');
            }

            if (! Schema::hasColumn('grade_items', 'is_home_based')) {
                $table->boolean('is_home_based')->default(false)->after('delivery_mode');
            }

            if (! Schema::hasColumn('grade_items', 'home_instructions')) {
                $table->text('home_instructions')->nullable()->after('is_home_based');
            }

            $table->index(['class_id', 'component'], 'grade_items_component_lookup');
        });

        Schema::table('grades', function (Blueprint $table) {
            if (! Schema::hasColumn('grades', 'status')) {
                $table->string('status', 16)->default('graded')->after('score_percent');
            }

            $table->index(['grade_item_id', 'status'], 'grades_item_status_lookup');
        });
    }

    public function down(): void
    {
        Schema::table('grades', function (Blueprint $table) {
            $table->dropIndex('grades_item_status_lookup');
            $table->dropColumn('status');
        });

        Schema::table('grade_items', function (Blueprint $table) {
            $table->dropIndex('grade_items_component_lookup');
            $table->dropColumn(['component', 'delivery_mode', 'is_home_based', 'home_instructions']);
        });

        Schema::dropIfExists('home_based_submissions');
        Schema::dropIfExists('grade_sheet_events');
        Schema::dropIfExists('student_grade_revisions');
        Schema::dropIfExists('student_grade_records');
        Schema::dropIfExists('grade_sheets');
        Schema::dropIfExists('grading_schemes');
        Schema::dropIfExists('grading_scales');
    }
};
