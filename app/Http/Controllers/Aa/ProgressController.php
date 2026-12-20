<?php

namespace App\Http\Controllers\Aa;

use App\Http\Controllers\Controller;
use App\Models\Course;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Read-only LMS progress view for AA Staff — view only.
 *
 * Shows how far students have gone through the LMS side of their subjects
 * (modules/lessons/quizzes/assignments). This is LMS activity data, NOT the
 * official grade — that stays in AA.
 */
class ProgressController extends Controller
{
    public function index(): View
    {
        // Aggregate the persisted course_progress rows (kept up to date by
        // ContentProgressService on activity events) instead of recomputing
        // live progress for every course × student pair.
        $activeCounts = DB::table('enrollments')
            ->join('classes', 'classes.id', '=', 'enrollments.class_id')
            ->where('enrollments.status', 'active')
            ->whereNull('classes.deleted_at')
            ->groupBy('classes.course_id')
            ->selectRaw('classes.course_id, COUNT(*) as students')
            ->pluck('students', 'course_id');

        $progressSums = DB::table('course_progress')
            ->join('classes', 'classes.id', '=', 'course_progress.class_id')
            ->join('enrollments', function ($join) {
                $join->on('enrollments.student_id', '=', 'course_progress.student_id')
                    ->on('enrollments.class_id', '=', 'course_progress.class_id');
            })
            ->where('enrollments.status', 'active')
            ->whereNull('classes.deleted_at')
            ->groupBy('classes.course_id')
            ->selectRaw('classes.course_id, SUM(course_progress.progress_percent) as total')
            ->pluck('total', 'course_id');

        $progressData = Course::orderBy('title')->get()
            ->map(function ($course) use ($activeCounts, $progressSums) {
                $students = (int) ($activeCounts[$course->id] ?? 0);

                return [
                    'course' => $course,
                    'students' => $students,
                    // Enrollments without a persisted row count as 0%, matching
                    // a student who has not started any LMS activity yet.
                    'average' => $students > 0
                        ? (float) ($progressSums[$course->id] ?? 0) / $students
                        : 0,
                ];
            })
            ->filter(fn ($row) => $row['students'] > 0)
            ->values();

        $perPage = 10;
        $page = max(1, (int) request()->query('page', 1));
        $paginated = new LengthAwarePaginator(
            $progressData->forPage($page, $perPage)->values(),
            $progressData->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()],
        );

        return view('aa.progress.index', ['progressData' => $paginated]);
    }
}