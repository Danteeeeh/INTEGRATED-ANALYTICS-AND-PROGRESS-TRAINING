<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\ClassModel;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeItem;
use App\Models\GradingScheme;
use App\Services\F2fGradingService;
use App\Services\GradeComputationService;
use App\Services\GradingSchemeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class F2fGradingController extends Controller
{
    public function __construct(
        private F2fGradingService $f2f,
        private GradeComputationService $computation,
        private GradingSchemeService $schemes,
    ) {}

    public function index(Request $request, ClassModel $class): View
    {
        $this->authorizeInstructor($request, $class);

        $class->load(['course', 'academicPeriod']);

        $f2fItems = GradeItem::where('class_id', $class->id)
            ->faceToFace()
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $allReleasedItems = GradeItem::where('class_id', $class->id)
            ->where('is_released', true)
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $enrollments = Enrollment::where('class_id', $class->id)
            ->where('status', Enrollment::STATUS_ACTIVE)
            ->with('student')
            ->get()
            ->sortBy(fn ($e) => strtolower(trim(($e->student?->last_name ?? '').' '.($e->student?->first_name ?? ''))))
            ->values();

        $studentIds = $enrollments->pluck('student_id')->all();

        $gradesByStudent = Grade::whereIn('student_id', $studentIds)
            ->whereIn('grade_item_id', $allReleasedItems->pluck('id'))
            ->get()
            ->groupBy('student_id')
            ->map(fn ($rows) => $rows->keyBy('grade_item_id'));

        $periodId = $class->academic_period_id ?? $class->course?->academic_period_id;
        $scheme = $periodId ? $this->schemes->activeFor($class, $periodId) : null;
        $effectiveScheme = $scheme ?? new GradingScheme([
            'ww_weight' => 30,
            'pt_weight' => 50,
            'qa_weight' => 20,
            'missing_score_policy' => GradingScheme::POLICY_EXCLUDE,
            'decimal_places' => 2,
        ]);

        $computed = $this->computation->forClass($class, $effectiveScheme, $studentIds);

        // Pre-compute non-F2F earned/possible per component per student so the
        // client-side live spreadsheet preview accurately combines Online + F2F!
        $nonF2fBase = [];
        foreach ($studentIds as $sid) {
            $base = [
                'ww' => ['earned' => 0.0, 'possible' => 0.0],
                'pt' => ['earned' => 0.0, 'possible' => 0.0],
                'qa' => ['earned' => 0.0, 'possible' => 0.0],
            ];
            $studentGrades = $gradesByStudent->get($sid, collect());
            foreach ($allReleasedItems as $item) {
                if ($item->isFaceToFace()) {
                    continue;
                }
                $comp = GradingScheme::componentForItem($item);
                $g = $studentGrades->get($item->id);
                if ($g && ! in_array($g->status, ['excused', 'missing', 'incomplete'], true) && $g->points !== null) {
                    $base[$comp]['earned'] += (float) $g->points;
                    $base[$comp]['possible'] += (float) $item->max_points;
                }
            }
            $nonF2fBase[$sid] = $base;
        }

        $f2fAverage = collect($computed)
            ->map(fn ($row) => $row['modality_breakdown']['f2f']['percent'] ?? null)
            ->filter(fn ($v) => $v !== null)
            ->avg();

        $onlineAverage = collect($computed)
            ->map(fn ($row) => $row['modality_breakdown']['online']['percent'] ?? null)
            ->filter(fn ($v) => $v !== null)
            ->avg();

        $canEdit = $this->f2f->canEdit($class);
        $sheet = $this->f2f->activeSheet($class);

        return view('instructor.grading.f2f', [
            'activeNav' => 'gradebook',
            'class' => $class,
            'f2fItems' => $f2fItems,
            'onlineItemCount' => $allReleasedItems->filter(fn (GradeItem $i) => $i->modalityBucket() === 'online')->count(),
            'enrollments' => $enrollments,
            'gradesByStudent' => $gradesByStudent,
            'computed' => $computed,
            'nonF2fBase' => $nonF2fBase,
            'scheme' => $scheme,
            'effectiveScheme' => $effectiveScheme,
            'f2fAverage' => $f2fAverage,
            'onlineAverage' => $onlineAverage,
            'canEdit' => $canEdit,
            'sheet' => $sheet,
        ]);
    }

    public function storeItem(Request $request, ClassModel $class): RedirectResponse
    {
        $this->authorizeInstructor($request, $class);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'component' => ['required', 'in:ww,pt,qa'],
            'item_type' => ['required', 'in:quiz,exam,assignment,project,participation,attendance,other'],
            'max_points' => ['required', 'numeric', 'min:1', 'max:1000'],
            'due_date' => ['nullable', 'date'],
        ]);

        $item = $this->f2f->createItem($class, $validated, $request->user());

        return redirect()
            ->route('instructor.classes.grading.f2f.index', $class)
            ->with('success', "F2F assessment \"{$item->title}\" added. You can now encode scores below.");
    }

    public function updateItem(Request $request, ClassModel $class, GradeItem $gradeItem): RedirectResponse
    {
        $this->authorizeInstructor($request, $class);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'component' => ['required', 'in:ww,pt,qa'],
            'item_type' => ['required', 'in:quiz,exam,assignment,project,participation,attendance,other'],
            'max_points' => ['required', 'numeric', 'min:1', 'max:1000'],
            'due_date' => ['nullable', 'date'],
        ]);

        $item = $this->f2f->updateItem($class, $gradeItem, $validated, $request->user());

        return redirect()
            ->route('instructor.classes.grading.f2f.index', $class)
            ->with('success', "F2F assessment \"{$item->title}\" updated.");
    }

    public function destroyItem(Request $request, ClassModel $class, GradeItem $gradeItem): RedirectResponse
    {
        $this->authorizeInstructor($request, $class);

        $title = $gradeItem->title;
        $this->f2f->deleteItem($class, $gradeItem, $request->user());

        return redirect()
            ->route('instructor.classes.grading.f2f.index', $class)
            ->with('success', "F2F assessment \"{$title}\" removed.");
    }

    public function saveScores(Request $request, ClassModel $class): RedirectResponse
    {
        $this->authorizeInstructor($request, $class);

        $validated = $request->validate([
            'scores' => ['nullable', 'array'],
            'statuses' => ['nullable', 'array'],
            'feedback' => ['nullable', 'array'],
            'recompute_sheet' => ['nullable', 'boolean'],
        ]);

        $result = $this->f2f->saveMatrix(
            $class,
            (array) ($validated['scores'] ?? []),
            (array) ($validated['statuses'] ?? []),
            (array) ($validated['feedback'] ?? []),
            $request->user(),
            $request->boolean('recompute_sheet')
        );

        $message = "Saved {$result['saved']} F2F score(s)";
        if ($result['cleared'] > 0) {
            $message .= ", cleared {$result['cleared']}";
        }
        if ($result['recomputed']) {
            $message .= ', and recomputed preliminary Grade Sheet values.';
        } elseif ($result['recompute_note']) {
            $message .= '. '.$result['recompute_note'];
        } else {
            $message .= '.';
        }

        return redirect()
            ->route('instructor.classes.grading.f2f.index', $class)
            ->with('success', $message);
    }

    public function exportCsv(Request $request, ClassModel $class): StreamedResponse
    {
        $this->authorizeInstructor($request, $class);

        $f2fItems = GradeItem::where('class_id', $class->id)
            ->faceToFace()
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $enrollments = Enrollment::where('class_id', $class->id)
            ->where('status', Enrollment::STATUS_ACTIVE)
            ->with('student')
            ->get();

        $studentIds = $enrollments->pluck('student_id')->all();
        $gradesByStudent = Grade::whereIn('student_id', $studentIds)
            ->whereIn('grade_item_id', $f2fItems->pluck('id'))
            ->get()
            ->groupBy('student_id')
            ->map(fn ($rows) => $rows->keyBy('grade_item_id'));

        $periodId = $class->academic_period_id ?? $class->course?->academic_period_id;
        $scheme = ($periodId ? $this->schemes->activeFor($class, $periodId) : null)
            ?? new GradingScheme([
                'ww_weight' => 30,
                'pt_weight' => 50,
                'qa_weight' => 20,
                'missing_score_policy' => GradingScheme::POLICY_EXCLUDE,
                'decimal_places' => 2,
            ]);

        $computed = $this->computation->forClass($class, $scheme, $studentIds);
        $filename = 'f2f-grades-'.Str::slug($class->code ?? 'class-'.$class->id).'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($enrollments, $f2fItems, $gradesByStudent, $computed) {
            $handle = fopen('php://output', 'w');

            $headers = ['Student ID', 'Student Name'];
            foreach ($f2fItems as $item) {
                $headers[] = $item->title.' ('.strtoupper((string) $item->component).' / '.$item->max_points.')';
            }
            $headers = array_merge($headers, ['F2F %', 'Online %', 'WW %', 'PT %', 'QA %', 'Preliminary LMS Grade', 'Remarks']);
            fputcsv($handle, $headers);

            foreach ($enrollments as $enrollment) {
                $student = $enrollment->student;
                $sid = $enrollment->student_id;
                $sGrades = $gradesByStudent->get($sid, collect());
                $calc = $computed[$sid] ?? [];

                $row = [
                    $student?->identifier ?? $sid,
                    $student?->full_name ?: ($student?->name ?? 'Student'),
                ];

                foreach ($f2fItems as $item) {
                    $g = $sGrades->get($item->id);
                    if (! $g) {
                        $row[] = '';
                    } elseif ($g->status !== 'graded' || $g->points === null) {
                        $row[] = strtoupper((string) $g->status);
                    } else {
                        $row[] = $g->points;
                    }
                }

                $row[] = $calc['modality_breakdown']['f2f']['percent'] ?? '';
                $row[] = $calc['modality_breakdown']['online']['percent'] ?? '';
                $row[] = $calc['ww_percent'] ?? '';
                $row[] = $calc['pt_percent'] ?? '';
                $row[] = $calc['qa_percent'] ?? '';
                $row[] = $calc['provisional_grade'] ?? ($calc['final_grade'] ?? '');
                $row[] = ucfirst((string) ($calc['remarks'] ?? 'incomplete'));

                fputcsv($handle, $row);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Strictly Faculty-only: only the assigned instructor of this class may
     * encode and compute F2F manual grades.
     */
    private function authorizeInstructor(Request $request, ClassModel $class): void
    {
        abort_unless(
            $request->user()->isInstructor() && (int) $class->instructor_id === (int) $request->user()->id,
            403
        );
    }
}
