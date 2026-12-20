<?php

namespace App\Http\Controllers\Aa;

use App\Http\Controllers\Controller;
use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Read-only course listing for AA Staff — view only, no editing.
 */
class CourseController extends Controller
{
    public function index(Request $request): View
    {
        $filter = (string) $request->query('filter', 'all');

        $courses = Course::withCount([
            'classes',
            'modules',
            'modules as pending_modules_count' => fn ($q) => $q->where('aa_review_status', 'pending'),
            'modules as flagged_modules_count' => fn ($q) => $q->where('aa_review_status', 'flagged'),
        ])
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = $request->string('search');
                $q->where(function ($query) use ($search) {
                    $query->where('title', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            })
            ->when($filter === 'pending', fn ($q) => $q->whereHas('modules', fn ($m) => $m->where('aa_review_status', 'pending')))
            ->when($filter === 'flagged', fn ($q) => $q->whereHas('modules', fn ($m) => $m->where('aa_review_status', 'flagged')))
            ->when($filter === 'missing', fn ($q) => $q->doesntHave('modules'))
            ->orderBy('title')
            ->paginate(10)
            ->withQueryString();

        return view('aa.courses.index', compact('courses', 'filter'));
    }

    public function show(Course $course): View
    {
        $course->loadCount(['classes']);

        $classes = $course->classes()
            ->with(['instructor', 'section'])
            ->withCount(['enrollments'])
            ->orderByDesc('enrollments_count')
            ->get();

        $modules = $course->modules()
            ->with(['creator', 'aaReviewer'])
            ->withCount(['lessons'])
            ->orderByRaw('COALESCE(week_number, position) ASC')
            ->orderBy('position')
            ->get();

        return view('aa.courses.show', compact('course', 'classes', 'modules'));
    }
}
