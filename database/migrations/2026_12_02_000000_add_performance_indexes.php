<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the dashboard/report queries, and removal of two indexes that
 * are exact left-prefixes of existing unique keys (pure write overhead).
 *
 * Blueprint index/dropIndex works on MySQL/MariaDB, SQLite and PostgreSQL,
 * so no driver-specific raw SQL is needed. Every step is guarded with
 * hasIndex so the migration is safe to re-run after a partial failure.
 *
 * Back up the database before running this in production (scripts/backup-db.sh).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Per-student progress lookups (learning streaks, completion counts):
        // the existing unique key starts with lesson_id, so student-first
        // queries could not use it.
        $this->addIndex('lesson_progress', ['student_id', 'status']);

        // Time-windowed dashboard counts and the expired-attempt sweeper.
        $this->addIndex('quiz_attempts', ['created_at']);
        $this->addIndex('audit_logs', ['created_at']);
        $this->addIndex('enrollment_logs', ['created_at']);

        // Sync history page: latest runs by status.
        $this->addIndex('aa_sync_logs', ['status', 'created_at']);

        // Redundant: (quiz_id, student_id) is the left prefix of the unique
        // (quiz_id, student_id, attempt_number) key 'quiz_attempt_unique'.
        $this->dropIndex('quiz_attempts', 'quiz_attempts_quiz_id_student_id_index');

        // Redundant: (exam_id, student_id) is the left prefix of the unique
        // (exam_id, student_id, attempt_number) key.
        $this->dropIndex('exam_attempts', 'exam_attempts_exam_id_student_id_index');
    }

    public function down(): void
    {
        $this->dropIndex('lesson_progress', 'lesson_progress_student_id_status_index');
        $this->dropIndex('quiz_attempts', 'quiz_attempts_created_at_index');
        $this->dropIndex('audit_logs', 'audit_logs_created_at_index');
        $this->dropIndex('enrollment_logs', 'enrollment_logs_created_at_index');
        $this->dropIndex('aa_sync_logs', 'aa_sync_logs_status_created_at_index');

        $this->addIndex('quiz_attempts', ['quiz_id', 'student_id']);
        $this->addIndex('exam_attempts', ['exam_id', 'student_id']);
    }

    /**
     * @param  list<string>  $columns
     */
    private function addIndex(string $table, array $columns): void
    {
        $name = $table.'_'.implode('_', $columns).'_index';

        if (! Schema::hasTable($table) || Schema::hasIndex($table, $name)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($columns) {
            $blueprint->index($columns);
        });
    }

    private function dropIndex(string $table, string $name): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasIndex($table, $name)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($name) {
            $blueprint->dropIndex($name);
        });
    }
};