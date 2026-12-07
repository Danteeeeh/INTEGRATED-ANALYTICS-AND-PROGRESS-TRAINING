<?php

namespace App\Http\Controllers\Aa;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\ClassModel;
use App\Models\GradeSheet;
use App\Models\StudentGradeRecord;
use App\Services\GradeWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GradingController extends Controller
{
    public function __construct(private GradeWorkflowService $workflow) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', GradeSheet::class);

        $query = GradeSheet::with(['class.course', 'instructor', 'academicPeriod', 'scheme.scale'])
            ->withCount([
                'records',
                'records as official_count' => fn ($q) => $q->where('is_official', true),
                'records as incomplete_count' => fn ($q) => $q->where('remarks', 'incomplete'),
            ]);

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('academic_period_id')) {
            $query->where('academic_period_id', $request->integer('academic_period_id'));
        }

        if ($request->filled('class_id')) {
            $query->where('class_id', $request->integer('class_id'));
        }

        $sheets = $query->latest('id')->paginate(10)->withQueryString();

        $stats = [
            'total' => GradeSheet::count(),
            'awaiting_review' => GradeSheet::whereIn('status', [GradeSheet::STATUS_SUBMITTED_FOR_REVIEW, GradeSheet::STATUS_UNDER_ACADEMIC_REVIEW])->count(),
            'approved' => GradeSheet::where('status', GradeSheet::STATUS_APPROVED)->count(),
            'published' => GradeSheet::whereIn('status', [GradeSheet::STATUS_PUBLISHED, GradeSheet::STATUS_LOCKED])->count(),
            'returned' => GradeSheet::where('status', GradeSheet::STATUS_RETURNED_FOR_CORRECTION)->count(),
            'incomplete_records' => StudentGradeRecord::where('remarks', 'incomplete')->count(),
            'average_official' => (float) (StudentGradeRecord::where('is_official', true)->avg('final_grade') ?? 0),
        ];

        return view('aa.grading.index', [
            'sheets' => $sheets,
            'stats' => $stats,
            'statuses' => GradeSheet::LABELS,
            'periods' => AcademicPeriod::orderByDesc('start_date')->get(['id', 'name']),
            'classes' => ClassModel::with('course')->orderBy('code')->get(['id', 'code', 'course_id']),
        ]);
    }

    public function show(GradeSheet $gradeSheet): View
    {
        $this->authorize('view', $gradeSheet);

        $gradeSheet->load([
            'class.course', 'instructor', 'academicPeriod', 'scheme.scale',
            'records.student', 'events.actor',
        ]);

        return view('aa.grading.show', [
            'sheet' => $gradeSheet,
            'records' => $gradeSheet->records->sortBy(fn ($record) => $record->student?->last_name),
        ]);
    }

    public function startReview(Request $request, GradeSheet $gradeSheet): RedirectResponse
    {
        $this->authorize('review', $gradeSheet);
        $this->workflow->startReview($gradeSheet, $request->user(), $request->input('review_notes'));

        return back()->with('success', 'Academic review started.');
    }

    public function approve(Request $request, GradeSheet $gradeSheet): RedirectResponse
    {
        $this->authorize('approve', $gradeSheet);
        $this->workflow->approve($gradeSheet, $request->user(), $request->input('review_notes'));

        return back()->with('success', 'Grades approved. They are still not visible as official until published.');
    }

    public function returnForCorrection(Request $request, GradeSheet $gradeSheet): RedirectResponse
    {
        $this->authorize('returnForCorrection', $gradeSheet);

        $validated = $request->validate([
            'review_notes' => ['required', 'string', 'max:2000'],
        ]);

        $this->workflow->returnForCorrection($gradeSheet, $request->user(), $validated['review_notes']);

        return back()->with('success', 'Grade sheet returned to the teacher for correction.');
    }

    public function publish(Request $request, GradeSheet $gradeSheet): RedirectResponse
    {
        $this->authorize('publish', $gradeSheet);
        $this->workflow->publish($gradeSheet, $request->user());

        return back()->with('success', 'Official grades published. The teacher can no longer overwrite them.');
    }

    public function lock(Request $request, GradeSheet $gradeSheet): RedirectResponse
    {
        $this->authorize('lock', $gradeSheet);
        $this->workflow->lock($gradeSheet, $request->user());

        return back()->with('success', 'Grading period locked.');
    }

    public function adjust(Request $request, StudentGradeRecord $record): RedirectResponse
    {
        $this->authorize('adjust', $record);

        $validated = $request->validate([
            'final_grade' => ['required', 'numeric', 'min:0', 'max:100'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $this->workflow->adjust($record, (float) $validated['final_grade'], $request->user(), $validated['reason']);

        return back()->with('success', 'Official grade adjusted. The previous value is preserved in the revision history.');
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', GradeSheet::class);

        $query = StudentGradeRecord::with(['student', 'class.course', 'academicPeriod'])
            ->where('is_official', true);

        if ($request->filled('academic_period_id')) {
            $query->where('academic_period_id', $request->integer('academic_period_id'));
        }

        $filename = 'official-grades-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Student ID', 'Student Name', 'Class', 'Course', 'Period', 'WW %', 'PT %', 'QA %', 'Initial Grade', 'Final Grade', 'Remarks', 'Published At']);

            foreach ($query->orderBy('class_id')->orderBy('student_id')->cursor() as $row) {
                fputcsv($out, [
                    $row->student?->identifier,
                    $row->student?->name,
                    $row->class?->code,
                    $row->class?->course?->title,
                    $row->academicPeriod?->name,
                    $row->ww_percent,
                    $row->pt_percent,
                    $row->qa_percent,
                    $row->initial_grade,
                    $row->final_grade,
                    $row->remarks,
                    $row->published_at?->toDateTimeString(),
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
