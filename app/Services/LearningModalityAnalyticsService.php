<?php

namespace App\Services;

use App\Models\AcademicPeriod;
use App\Models\Department;
use App\Models\LearningSession;
use App\Models\Program;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * F2F vs Online analytics over the learning_sessions ledger.
 *
 * Only completed, non-cancelled sessions are counted. The percentage is
 * computed from grouped aggregates (never from page-loaded rows), and every
 * breakdown is a single grouped query, so the report has no N+1 scans.
 */
class LearningModalityAnalyticsService
{
    public function summary(array $filters, ?User $user = null): array
    {
        $query = $this->baseQuery($filters, $user);

        $counts = (clone $query)
            ->selectRaw(
                "COUNT(*) as total,
                 SUM(CASE WHEN ls.modality = 'f2f' THEN 1 ELSE 0 END) as f2f_count,
                 SUM(CASE WHEN ls.modality = 'online' THEN 1 ELSE 0 END) as online_count"
            )
            ->first();

        $total = (int) ($counts->total ?? 0);
        $f2f = (int) ($counts->f2f_count ?? 0);
        $online = (int) ($counts->online_count ?? 0);

        return [
            'total' => $total,
            'f2f' => $f2f,
            'online' => $online,
            'f2f_percentage' => $this->percentage($f2f, $total),
            'online_percentage' => $this->percentage($online, $total),
            'by_month' => $this->monthBreakdown($query),
            'by_department' => $this->groupedBreakdown($query, $this->departmentExpression()),
            'by_program' => $this->groupedBreakdown($query, $this->programExpression()),
            'by_year_level' => $this->groupedBreakdown($query, $this->yearLevelExpression(), 10),
            'by_section' => $this->groupedBreakdown($query, $this->sectionExpression(), 25),
            'by_subject' => $this->groupedBreakdown($query, 'co.code', 25),
            'by_teacher' => $this->groupedBreakdown($query, $this->teacherExpression(), 25),
        ];
    }

    /**
     * Shape the aggregated summary for the two dashboard charts.
     */
    public function chartData(array $summary): array
    {
        return [
            'total' => $summary['total'],
            'f2f' => $summary['f2f'],
            'online' => $summary['online'],
            'months' => array_map(fn (array $row) => $row['label'], $summary['by_month']),
            'monthF2f' => array_map(fn (array $row) => $row['f2f'], $summary['by_month']),
            'monthOnline' => array_map(fn (array $row) => $row['online'], $summary['by_month']),
        ];
    }

    public function filterOptions(?User $user = null): array
    {
        $classes = $this->classScopeQuery($user);

        return [
            'academic_years' => AcademicPeriod::query()
                ->whereNotNull('academic_year')
                ->distinct()
                ->orderByDesc('academic_year')
                ->pluck('academic_year'),
            'semesters' => AcademicPeriod::query()
                ->whereNotNull('semester')
                ->distinct()
                ->orderBy('semester')
                ->pluck('semester'),
            'periods' => AcademicPeriod::query()
                ->orderByDesc('start_date')
                ->get(['id', 'name']),
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'programs' => Program::query()->orderBy('code')->get(['id', 'code', 'name']),
            'sections' => (clone $classes)
                ->whereNotNull('sec.id')
                ->select('sec.id', 'sec.name', 'sec.year_level')
                ->distinct()
                ->orderBy('sec.name')
                ->get(),
            'year_levels' => (clone $classes)
                ->whereNotNull('sec.year_level')
                ->distinct()
                ->orderBy('sec.year_level')
                ->pluck('sec.year_level'),
            'subjects' => (clone $classes)
                ->select('co.id', 'co.code', 'co.title')
                ->distinct()
                ->orderBy('co.code')
                ->get(),
            'teachers' => (clone $classes)
                ->join('users as teacher_option', 'teacher_option.id', '=', 'c.instructor_id')
                ->select('teacher_option.id', 'teacher_option.first_name', 'teacher_option.last_name')
                ->distinct()
                ->orderBy('teacher_option.last_name')
                ->get(),
        ];
    }

    /**
     * Per-class rows for CSV export. Streaming keeps a large report bounded.
     */
    public function classRows(array $filters, ?User $user = null): LazyCollection
    {
        $query = $this->baseQuery($filters, $user);

        $section = $this->sectionExpression();
        $program = $this->programExpression();
        $department = $this->departmentExpression();
        $yearLevel = $this->yearLevelExpression();
        $teacher = $this->teacherExpression();

        return (clone $query)
            ->selectRaw(
                "c.id as class_id,
                 c.code as class_code,
                 co.code as course_code,
                 co.title as course_title,
                 {$section} as section,
                 {$program} as program,
                 {$department} as department,
                 {$yearLevel} as year_level,
                 {$teacher} as teacher,
                 COALESCE(ap.academic_year, 'Unassigned') as academic_year,
                 COALESCE(ap.semester, 'Unassigned') as semester,
                 COUNT(*) as total,
                 SUM(CASE WHEN ls.modality = 'f2f' THEN 1 ELSE 0 END) as f2f_count,
                 SUM(CASE WHEN ls.modality = 'online' THEN 1 ELSE 0 END) as online_count"
            )
            ->groupByRaw("c.id, c.code, co.code, co.title, {$section}, {$program}, {$department}, {$yearLevel}, {$teacher}, COALESCE(ap.academic_year, 'Unassigned'), COALESCE(ap.semester, 'Unassigned')")
            ->orderBy('c.code')
            ->cursor()
            ->map(function ($row) {
                $total = (int) $row->total;
                $f2f = (int) $row->f2f_count;
                $online = (int) $row->online_count;

                return [
                    'class_code' => $row->class_code,
                    'course_code' => $row->course_code,
                    'course_title' => $row->course_title,
                    'section' => $row->section,
                    'program' => $row->program,
                    'department' => $row->department,
                    'year_level' => $row->year_level,
                    'teacher' => $row->teacher,
                    'academic_year' => $row->academic_year,
                    'semester' => $row->semester,
                    'f2f' => $f2f,
                    'online' => $online,
                    'total' => $total,
                    'f2f_percentage' => $this->percentage($f2f, $total),
                    'online_percentage' => $this->percentage($online, $total),
                ];
            });
    }

    private function baseQuery(array $filters, ?User $user): Builder
    {
        $query = DB::table('learning_sessions as ls')
            ->join('classes as c', 'c.id', '=', 'ls.class_id')
            ->join('courses as co', 'co.id', '=', 'c.course_id')
            ->leftJoin('sections as sec', 'sec.id', '=', 'c.section_id')
            ->leftJoin('programs as p', 'p.id', '=', 'sec.program_id')
            ->leftJoin('departments as d', 'd.id', '=', 'p.department_id')
            ->leftJoin('programs as cp', 'cp.id', '=', 'co.program_id')
            ->leftJoin('departments as cd', 'cd.id', '=', 'co.department_id')
            ->leftJoin('users as teacher', 'teacher.id', '=', 'c.instructor_id')
            ->leftJoin('academic_periods as ap', 'ap.id', '=', 'ls.academic_period_id')
            ->whereNull('ls.deleted_at')
            ->whereNull('c.deleted_at')
            ->where('ls.status', LearningSession::STATUS_COMPLETED);

        $this->applyScope($query, $user);
        $this->applyFilters($query, $filters);

        return $query;
    }

    private function applyScope(Builder $query, ?User $user): void
    {
        if ($user?->isInstructor()) {
            $query->where('c.instructor_id', $user->id);
        }

        if ($user?->isStudent()) {
            $query->whereExists(function (Builder $sub) use ($user) {
                $sub->selectRaw('1')
                    ->from('enrollments as e')
                    ->whereColumn('e.class_id', 'c.id')
                    ->where('e.student_id', $user->id)
                    ->where('e.status', 'active');
            });
        }
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        $query
            ->when($filters['academic_year'] ?? null, fn (Builder $q, $value) => $q->where('ap.academic_year', $value))
            ->when($filters['semester'] ?? null, fn (Builder $q, $value) => $q->where('ap.semester', $value))
            ->when($filters['academic_period_id'] ?? null, fn (Builder $q, $value) => $q->where('ls.academic_period_id', $value))
            ->when($filters['year_level'] ?? null, fn (Builder $q, $value) => $q->where('sec.year_level', $value))
            ->when($filters['section_id'] ?? null, fn (Builder $q, $value) => $q->where('c.section_id', $value))
            ->when($filters['course_id'] ?? null, fn (Builder $q, $value) => $q->where('c.course_id', $value))
            ->when($filters['instructor_id'] ?? null, fn (Builder $q, $value) => $q->where('c.instructor_id', $value))
            ->when($filters['modality'] ?? null, fn (Builder $q, $value) => $q->where('ls.modality', $value))
            ->when($filters['date_from'] ?? null, fn (Builder $q, $value) => $q->whereDate('ls.session_date', '>=', $value))
            ->when($filters['date_to'] ?? null, fn (Builder $q, $value) => $q->whereDate('ls.session_date', '<=', $value));

        // Department/program can live on either the section's program or the
        // course itself. Both are matched so a filter never silently misses a
        // class because of where the dimension was recorded.
        $query->when($filters['department_id'] ?? null, function (Builder $q, $value) {
            $q->where(function (Builder $w) use ($value) {
                $w->where('d.id', $value)->orWhere('cd.id', $value);
            });
        });

        $query->when($filters['program_id'] ?? null, function (Builder $q, $value) {
            $q->where(function (Builder $w) use ($value) {
                $w->where('p.id', $value)->orWhere('cp.id', $value);
            });
        });
    }

    private function groupedBreakdown(Builder $query, string $expression, int $limit = 50): array
    {
        $rows = (clone $query)
            ->selectRaw(
                "{$expression} as label,
                 COUNT(*) as total,
                 SUM(CASE WHEN ls.modality = 'f2f' THEN 1 ELSE 0 END) as f2f_count,
                 SUM(CASE WHEN ls.modality = 'online' THEN 1 ELSE 0 END) as online_count"
            )
            ->groupByRaw($expression)
            ->orderByDesc('total')
            ->limit($limit)
            ->get();

        return $rows->map(function ($row) {
            $total = (int) $row->total;
            $f2f = (int) $row->f2f_count;

            return [
                'label' => (string) ($row->label ?: 'Unassigned'),
                'total' => $total,
                'f2f' => $f2f,
                'online' => (int) $row->online_count,
                'f2f_percentage' => $this->percentage($f2f, $total),
                'online_percentage' => $this->percentage((int) $row->online_count, $total),
            ];
        })->all();
    }

    private function monthBreakdown(Builder $query): array
    {
        $expression = $this->monthExpression();

        $rows = (clone $query)
            ->selectRaw(
                "{$expression} as label,
                 COUNT(*) as total,
                 SUM(CASE WHEN ls.modality = 'f2f' THEN 1 ELSE 0 END) as f2f_count,
                 SUM(CASE WHEN ls.modality = 'online' THEN 1 ELSE 0 END) as online_count"
            )
            ->groupByRaw($expression)
            ->orderByRaw('label asc')
            ->get();

        return $rows->map(fn ($row) => [
            'label' => (string) $row->label,
            'total' => (int) $row->total,
            'f2f' => (int) $row->f2f_count,
            'online' => (int) $row->online_count,
        ])->all();
    }

    private function classScopeQuery(?User $user): Builder
    {
        $query = DB::table('classes as c')
            ->join('courses as co', 'co.id', '=', 'c.course_id')
            ->leftJoin('sections as sec', 'sec.id', '=', 'c.section_id')
            ->whereNull('c.deleted_at');

        $this->applyScope($query, $user);

        return $query;
    }

    private function percentage(int $part, int $total): float
    {
        if ($total <= 0) {
            return 0.0;
        }

        return round(($part / $total) * 100, 2);
    }

    private function departmentExpression(): string
    {
        return "COALESCE(d.name, cd.name, 'Unassigned')";
    }

    private function programExpression(): string
    {
        return "COALESCE(p.name, cp.name, 'Unassigned')";
    }

    private function sectionExpression(): string
    {
        return "COALESCE(sec.name, 'Unassigned')";
    }

    private function yearLevelExpression(): string
    {
        return "COALESCE(sec.year_level, 'Unassigned')";
    }

    private function teacherExpression(): string
    {
        return "COALESCE(teacher.last_name, 'Unassigned')";
    }

    private function monthExpression(): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlite' => "strftime('%Y-%m', ls.session_date)",
            'pgsql' => "to_char(ls.session_date, 'YYYY-MM')",
            default => "DATE_FORMAT(ls.session_date, '%Y-%m')",
        };
    }
}
