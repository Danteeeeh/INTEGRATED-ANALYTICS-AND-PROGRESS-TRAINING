<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('courses')) {
            Schema::table('courses', function (Blueprint $table) {
                if (! Schema::hasColumn('courses', 'subject_type')) {
                    $table->string('subject_type', 20)->nullable()->default('major')->index();
                }
                if (! Schema::hasColumn('courses', 'curriculum_code')) {
                    $table->string('curriculum_code', 100)->nullable()->index();
                }
                if (! Schema::hasColumn('courses', 'curriculum_version')) {
                    $table->string('curriculum_version', 60)->nullable();
                }
                if (! Schema::hasColumn('courses', 'curriculum_synced_at')) {
                    $table->timestamp('curriculum_synced_at')->nullable();
                }
            });
        }

        if (! Schema::hasTable('curriculum_grading_templates')) {
            Schema::create('curriculum_grading_templates', function (Blueprint $table) {
                $table->id();
                $table->string('subject_type', 20)->index(); // major | minor
                $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
                $table->foreignId('academic_period_id')->nullable()->constrained('academic_periods')->nullOnDelete();
                $table->decimal('ww_weight', 5, 2)->default(30.00);
                $table->decimal('pt_weight', 5, 2)->default(50.00);
                $table->decimal('qa_weight', 5, 2)->default(20.00);
                $table->string('source_system', 40)->default('curriculum');
                $table->string('external_id', 120)->nullable()->index();
                $table->string('version', 60)->default('v1');
                $table->boolean('is_active')->default(true)->index();
                $table->boolean('is_locked')->default(true);
                $table->text('notes')->nullable();
                $table->timestamp('synced_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('grading_schemes')) {
            Schema::table('grading_schemes', function (Blueprint $table) {
                if (! Schema::hasColumn('grading_schemes', 'source')) {
                    $table->string('source', 30)->default('default')->index(); // curriculum | manual_override | default
                }
                if (! Schema::hasColumn('grading_schemes', 'subject_type_snapshot')) {
                    $table->string('subject_type_snapshot', 20)->nullable();
                }
                if (! Schema::hasColumn('grading_schemes', 'curriculum_template_id')) {
                    $table->foreignId('curriculum_template_id')
                        ->nullable()
                        ->constrained('curriculum_grading_templates')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('grading_schemes', 'is_locked')) {
                    $table->boolean('is_locked')->default(false);
                }
            });
        }

        if (Schema::hasTable('modules')) {
            Schema::table('modules', function (Blueprint $table) {
                if (! Schema::hasColumn('modules', 'week_number')) {
                    $table->unsignedSmallInteger('week_number')->nullable()->index();
                }
                if (! Schema::hasColumn('modules', 'syllabus_external_id')) {
                    $table->string('syllabus_external_id', 120)->nullable()->index();
                }
                if (! Schema::hasColumn('modules', 'is_from_curriculum')) {
                    $table->boolean('is_from_curriculum')->default(false);
                }
            });
        }

        if (Schema::hasTable('grade_submissions')) {
            Schema::table('grade_submissions', function (Blueprint $table) {
                if (! Schema::hasColumn('grade_submissions', 'batch_code')) {
                    $table->string('batch_code', 100)->nullable()->unique();
                }
                if (! Schema::hasColumn('grade_submissions', 'registrar_export_status')) {
                    $table->string('registrar_export_status', 30)->default('pending')->index(); // pending | exported | failed
                }
                if (! Schema::hasColumn('grade_submissions', 'registrar_exported_at')) {
                    $table->timestamp('registrar_exported_at')->nullable();
                }
                if (! Schema::hasColumn('grade_submissions', 'external_batch_ref')) {
                    $table->string('external_batch_ref', 120)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('grade_submissions')) {
            Schema::table('grade_submissions', function (Blueprint $table) {
                foreach (['external_batch_ref', 'registrar_exported_at', 'registrar_export_status', 'batch_code'] as $col) {
                    if (Schema::hasColumn('grade_submissions', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('modules')) {
            Schema::table('modules', function (Blueprint $table) {
                foreach (['is_from_curriculum', 'syllabus_external_id', 'week_number'] as $col) {
                    if (Schema::hasColumn('modules', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('grading_schemes')) {
            Schema::table('grading_schemes', function (Blueprint $table) {
                if (Schema::hasColumn('grading_schemes', 'curriculum_template_id')) {
                    $table->dropConstrainedForeignId('curriculum_template_id');
                }
                foreach (['is_locked', 'subject_type_snapshot', 'source'] as $col) {
                    if (Schema::hasColumn('grading_schemes', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        Schema::dropIfExists('curriculum_grading_templates');

        if (Schema::hasTable('courses')) {
            Schema::table('courses', function (Blueprint $table) {
                foreach (['curriculum_synced_at', 'curriculum_version', 'curriculum_code', 'subject_type'] as $col) {
                    if (Schema::hasColumn('courses', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
