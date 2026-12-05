<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\ClassModel;
use App\Models\GradeItem;
use App\Models\GradeSheet;
use App\Models\GradingScheme;
use App\Services\GradeWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GradeSheetController extends Controller
{
    public function __construct(private GradeWorkflowService $workflow) {}

    public function index(Request $request): View
    {
        $classes = ClassModel::query()
            ->where('instructor_id', $request->user()->id)
            ->with(['course', 'academicPeriod', 'gradeSheets' => fn ($query) => $query->latest('id')])
            ->withCount(['enrollments as active_students' => fn ($query) => $query->where('status', 'active')])
            ->orderBy('code')
            ->get();

        return view('instructor.grading.index', compact('classes'));
    }

    public function show(Request $request, ClassModel $class): View|RedirectResponse
    {
        $this->authorizeClass($request, $class);

        try {
            $sheet = $this->workflow->ensureSheet($class, $request->user());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->route('instructor.classes.gradebook.scheme.edit', $class)
                ->withErrors($e->errors());
        }

        $this->authorize('view', $sheet);

        return view('instructor.grading.sheet', [
            'class' => $class,
            'sheet' => $sheet->load(['records.student', 'scheme.scale', 'events.actor']),
            'records' => $sheet->records()->with('student')->get(),
            'homeItems' => GradeItem::where('class_id', $class->id)->homeBased()->withCount('homeSubmissions')->orderBy('position')->get(),
            'scheme' => $sheet->scheme,
        ]);
    }

    public function startAssessment(Request $request, ClassModel $class): RedirectResponse
    {
        $this->authorizeClass($request, $class);
        $sheet = $this->workflow->ensureSheet($class, $request->user());
        $this->authorize('compute', $sheet);

        $this->workflow->startAssessment($sheet, $request->user());

        return back()->with('success', 'Assessment period started.');
    }

    public function compute(Request $request, ClassModel $class): RedirectResponse
    {
        $this->authorizeClass($request, $class);
        $sheet = $this->workflow->ensureSheet($class, $request->user());
        $this->authorize('compute', $sheet);

        $this->workflow->compute($sheet, $request->user());

        return back()->with('success', 'Preliminary grades computed. This is not yet an official grade.');
    }

    public function submit(Request $request, ClassModel $class): RedirectResponse
    {
        $this->authorizeClass($request, $class);
        $sheet = $this->workflow->ensureSheet($class, $request->user());
        $this->authorize('submit', $sheet);

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->workflow->submit($sheet, $request->user(), $validated['notes'] ?? null);

        return back()->with('success', 'Grade sheet submitted for Academic Affairs review. Only AA can publish it.');
    }

    private function authorizeClass(Request $request, ClassModel $class): void
    {
        abort_unless(
            $request->user()->isAdmin() || $class->instructor_id === $request->user()->id,
            403
        );
    }
}
