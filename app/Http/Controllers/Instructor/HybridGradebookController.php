<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\ClassModel;
use App\Models\Grade;
use App\Services\AuditService;
use App\Services\HybridGradebookService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

class HybridGradebookController extends Controller
{
    public function __construct(
        private HybridGradebookService $matrix,
        private AuditService $audit,
    ) {}

    public function index(Request $request, ClassModel $class): View
    {
        $this->ensureClassOwner($class, $request);
        $this->authorize('view', Grade::class, ['class' => $class]);

        $class->load(['course', 'section', 'academicPeriod']);
        $term = $this->matrix->normalizeTerm($request->query('term', 'prelim'));
        $weeks = $this->parseWeeks($request->query('weeks'));

        $matrix = $this->matrix->buildMatrix($class, $term, $weeks);

        return view('instructor.gradebook.matrix', compact('class', 'matrix'));
    }

    public function store(Request $request, ClassModel $class): RedirectResponse
    {
        $this->ensureClassOwner($class, $request);
        $this->authorize('view', Grade::class, ['class' => $class]);

        $validated = $request->validate([
            'term' => 'required|in:prelim,midterm,finals',
            'scores' => 'required|array',
            'max_scores' => 'nullable|array',
        ]);

        $saved = $this->matrix->saveScores(
            $class,
            $validated['term'],
            $validated['scores'],
            (int) $request->user()->id,
            $validated['max_scores'] ?? []
        );

        $this->audit->log(
            $request->user(),
            'hybrid_gradebook_updated',
            'class',
            (int) $class->id,
            null,
            ['term' => $validated['term'], 'cells_saved' => $saved],
            $request,
        );

        return redirect()
            ->route('instructor.classes.gradebook.matrix', ['class' => $class, 'term' => $validated['term']])
            ->with('success', "Saved {$saved} gradebook cell(s) for ".strtoupper($validated['term']).'.');
    }

    public function exportExcel(Request $request, ClassModel $class): Response
    {
        $this->ensureClassOwner($class, $request);
        $this->authorize('view', Grade::class, ['class' => $class]);

        $class->load(['course', 'section', 'academicPeriod']);
        $term = $this->matrix->normalizeTerm($request->query('term', 'prelim'));
        $matrix = $this->matrix->buildMatrix($class, $term, $this->parseWeeks($request->query('weeks')));

        $xml = $this->matrix->toExcelXml($matrix);
        $filename = Str::slug($class->code.'-'.$term.'-gradebook').'.xls';

        return response($xml, 200, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function exportPdf(Request $request, ClassModel $class): View
    {
        $this->ensureClassOwner($class, $request);
        $this->authorize('view', Grade::class, ['class' => $class]);

        $class->load(['course', 'section', 'academicPeriod', 'instructor']);
        $term = $this->matrix->normalizeTerm($request->query('term', 'prelim'));
        $matrix = $this->matrix->buildMatrix($class, $term, $this->parseWeeks($request->query('weeks')));

        return view('instructor.gradebook.matrix-pdf', compact('class', 'matrix'));
    }

    public function updateSemesterMeeting(Request $request, ClassModel $class): RedirectResponse
    {
        abort_unless((int) $class->instructor_id === (int) $request->user()->id || $request->user()->isAdmin(), 403);

        $class->update([
            'semester_meeting_provider' => 'livekit',
            'semester_meeting_url' => null,
        ]);

        return back()->with('success', 'Whole-semester meeting link is locked to the built-in LiveKit Virtual Classroom.');
    }

    private function ensureClassOwner(ClassModel $class, Request $request): void
    {
        $user = $request->user();
        abort_unless($user && ((int) $class->instructor_id === (int) $user->id || $user->isAdmin()), 403);
    }

    /**
     * @return array<int, string>|null
     */
    private function parseWeeks(mixed $raw): ?array
    {
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }
}
