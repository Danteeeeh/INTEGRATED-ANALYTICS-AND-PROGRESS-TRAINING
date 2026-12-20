<?php

namespace App\Http\Controllers\Aa;

use App\Http\Controllers\Controller;
use App\Models\AaSyncLog;
use App\Models\ClassModel;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Role;
use App\Models\User;
use Illuminate\View\View;

/**
 * AA Staff / Academic Officer dashboard — VIEW-ONLY.
 *
 * The AA system remains the source of truth for official records and final
 * grades; this panel exists purely so AA can look at what the LMS holds
 * (who is enrolled, which classes exist, LMS-side progress). No create,
 * update, or delete actions are exposed anywhere in this controller.
 */
class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $studentRoleId = Role::where('slug', Role::STUDENT)->value('id');
        $instructorRoleId = Role::where('slug', Role::INSTRUCTOR)->value('id');

        $stats = [
            'students' => User::where('role_id', $studentRoleId)->where('status', 'active')->count(),
            'instructors' => User::where('role_id', $instructorRoleId)->where('status', 'active')->count(),
            'courses' => Course::count(),
            'classes' => ClassModel::where('status', 'active')->count(),
            'enrollments_active' => Enrollment::where('status', 'active')->count(),
            'enrollments_completed' => Enrollment::where('status', 'completed')->count(),
            'enrollments_pending' => Enrollment::where('status', 'pending')->count(),
        ];

        $aaLastSync = AaSyncLog::with('performedBy')->latest('started_at')->first();
        $aaSyncRecent = AaSyncLog::with('performedBy')
            ->latest('started_at')
            ->paginate(5, ['*'], 'sync_page')
            ->withQueryString();

        // Courses ordered by class count, with active enrollment count in one query.
        $courseOverview = Course::withCount([
            'classes',
            'enrollments as enrollments_count' => fn ($q) => $q->where('enrollments.status', 'active'),
        ])
            ->orderByDesc('classes_count')
            ->orderBy('title')
            ->paginate(5, ['*'], 'courses_page')
            ->withQueryString();

        $recentEnrollments = Enrollment::with(['student', 'class.course'])
            ->orderByDesc('created_at')
            ->paginate(5, ['*'], 'enrollments_page')
            ->withQueryString();

        $inspectionCounts = [
            'pending' => Course::whereHas('modules', fn ($q) => $q->where('aa_review_status', 'pending'))->count(),
            'missing' => Course::doesntHave('modules')->count(),
            'flagged' => Course::whereHas('modules', fn ($q) => $q->where('aa_review_status', 'flagged'))->count(),
        ];

        return view('aa.dashboard', compact(
            'stats',
            'aaLastSync',
            'aaSyncRecent',
            'courseOverview',
            'recentEnrollments',
            'inspectionCounts',
        ));
    }
}
