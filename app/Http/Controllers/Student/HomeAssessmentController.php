<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\ClassModel;
use App\Models\Enrollment;
use App\Models\GradeItem;
use App\Models\HomeBasedSubmission;
use App\Services\HomeBasedAssessmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeAssessmentController extends Controller
{
    public function __construct(private HomeBasedAssessmentService $home) {}

    public function index(Request $request, ClassModel $class): View
    {
        $this->ensureEnrolled($request, $class);

        $items = GradeItem::where('class_id', $class->id)
            ->homeBased()
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();

        $submissions = HomeBasedSubmission::where('student_id', $request->user()->id)
            ->whereIn('grade_item_id', $items->pluck('id'))
            ->latest('attempt')
            ->get()
            ->keyBy('grade_item_id');

        return view('student.grading.home', compact('class', 'items', 'submissions'));
    }

    public function submit(Request $request, ClassModel $class, GradeItem $gradeItem): RedirectResponse
    {
        $this->ensureEnrolled($request, $class);
        abort_unless($gradeItem->class_id === $class->id && $gradeItem->is_home_based, 404);

        $validated = $request->validate([
            'content' => ['nullable', 'string', 'max:10000', 'required_without:attachments'],
            'attachments' => ['nullable', 'array', 'max:5', 'required_without:content'],
            'attachments.*' => ['file', 'max:10240', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,zip,txt'],
        ]);

        $this->home->submit(
            $gradeItem,
            $request->user(),
            $validated,
            $request->file('attachments', [])
        );

        return back()->with('success', 'Home-based work submitted with a server timestamp.');
    }

    private function ensureEnrolled(Request $request, ClassModel $class): void
    {
        abort_unless(
            Enrollment::where('class_id', $class->id)
                ->where('student_id', $request->user()->id)
                ->where('status', Enrollment::STATUS_ACTIVE)
                ->exists(),
            403
        );
    }
}
