<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\ClassModel;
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
        $this->authorizeClass($request, $class);

        $items = GradeItem::where('class_id', $class->id)
            ->homeBased()
            ->withCount([
                'homeSubmissions',
                'homeSubmissions as evaluated_count' => fn ($query) => $query->where('status', HomeBasedSubmission::STATUS_EVALUATED),
            ])
            ->orderByDesc('id')
            ->get();

        return view('instructor.grading.home-index', compact('class', 'items'));
    }

    public function store(Request $request, ClassModel $class): RedirectResponse
    {
        $this->authorizeClass($request, $class);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'component' => ['required', 'in:ww,pt,qa'],
            'item_type' => ['required', 'in:assignment,quiz,project,exam,participation,other'],
            'delivery_mode' => ['required', 'in:home_based,online,alternative'],
            'max_points' => ['required', 'numeric', 'min:1', 'max:1000'],
            'due_date' => ['nullable', 'date'],
            'home_instructions' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->home->createItem($class, $validated, $request->user());

        return back()->with('success', 'Home-based assessment created. It feeds the same WW/PT/QA formula as any other score.');
    }

    public function show(Request $request, ClassModel $class, GradeItem $gradeItem): View
    {
        $this->authorizeClass($request, $class);
        abort_unless($gradeItem->class_id === $class->id && $gradeItem->is_home_based, 404);

        $submissions = HomeBasedSubmission::where('grade_item_id', $gradeItem->id)
            ->with(['student', 'evaluator'])
            ->orderByDesc('submitted_at')
            ->get();

        return view('instructor.grading.home-show', compact('class', 'gradeItem', 'submissions'));
    }

    public function evaluate(Request $request, ClassModel $class, HomeBasedSubmission $submission): RedirectResponse
    {
        $this->authorizeClass($request, $class);
        abort_unless($submission->item?->class_id === $class->id, 404);
        $this->authorize('evaluate', $submission);

        $validated = $request->validate([
            'score' => ['required', 'numeric', 'min:0', 'max:'.$submission->item->max_points],
            'feedback' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', 'in:evaluated,returned'],
        ]);

        $this->home->evaluate(
            $submission,
            $request->user(),
            (float) $validated['score'],
            $validated['feedback'] ?? null,
            $validated['status']
        );

        return back()->with('success', 'Submission evaluated. The score now feeds the same grade formula.');
    }

    private function authorizeClass(Request $request, ClassModel $class): void
    {
        abort_unless(
            $request->user()->isAdmin() || $class->instructor_id === $request->user()->id,
            403
        );
    }
}
