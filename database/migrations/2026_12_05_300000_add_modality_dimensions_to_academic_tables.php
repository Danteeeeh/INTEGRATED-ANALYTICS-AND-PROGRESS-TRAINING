<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dimension columns used by the F2F vs Online modality report.
     *
     * Every column is nullable (attendance modality is defaulted for existing
     * rows) so production data is preserved and no backfill guess is forced on
     * records that genuinely have no academic-year/semester metadata yet.
     */
    public function up(): void
    {
        Schema::table('academic_periods', function (Blueprint $table) {
            $table->string('academic_year', 20)->nullable()->after('name');
            $table->string('semester', 40)->nullable()->after('academic_year');

            $table->index('academic_year');
            $table->index('semester');
        });

        Schema::table('sections', function (Blueprint $table) {
            $table->string('year_level', 40)->nullable()->after('name');

            $table->index('year_level');
        });

        Schema::table('attendance_records', function (Blueprint $table) {
            // Historical rows are treated as face-to-face unless the backfill
            // can prove they belong to a virtual class.
            $table->string('modality', 16)->default('f2f')->after('session_title');

            $table->index(['class_id', 'attendance_date', 'modality'], 'attendance_modality_lookup');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropIndex('attendance_modality_lookup');
            $table->dropColumn('modality');
        });

        Schema::table('sections', function (Blueprint $table) {
            $table->dropIndex(['year_level']);
            $table->dropColumn('year_level');
        });

        Schema::table('academic_periods', function (Blueprint $table) {
            $table->dropIndex(['academic_year']);
            $table->dropIndex(['semester']);
            $table->dropColumn(['academic_year', 'semester']);
        });
    }
};
