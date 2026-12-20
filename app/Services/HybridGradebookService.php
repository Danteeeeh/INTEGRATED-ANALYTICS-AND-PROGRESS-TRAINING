<?php

namespace App\Services;

use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\ClassModel;
use App\Models\ExamAttempt;
use App\Models\HybridGradebookEntry;
use App\Models\QuizAttempt;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds the PRELIM / MIDTERM / FINALS Hybrid Gradebook Matrix.
 *
 * Online columns are auto-pulled from live LMS records (read-only).
 * F2F columns are manually entered by the teacher and persisted in `hybrid_gradebook_entries`.
 */
class HybridGradebookService
{
    public function terms(): array
    {
        return config('hybrid_gradebook.terms', [
            'prelim' => 'PRELIM',
            'midterm' => 'MIDTERM',
            'finals' => 'FINALS',
        ]);
    }

    public function categories(): array
    {
        return config('hybrid_gradebook.categories', []);
    }

    public function defaultWeeks(): array
    {
        return config('hybrid_gradebook.default_weeks', ['W1', 'W2', 'W3']);
    }

    public function normalizeTerm(?string $term): string
    {
        $term = strtolower(trim((string) $term));
        $terms = $this->terms();

        return array_key_exists($term, $terms) ? $term : array_key_first($terms);
    }

    /**
     * Build full matrix payload for a class + term.
     *
     * @param  array<int, string>  $weeks
     * @return array<string, mixed>
     */
    public function buildMatrix(ClassModel $class, string $term, ?array $weeks = null): array
    {
        $term = $this->normalizeTerm($term);
        $categories = $this->categories();
        $weeks = $this->resolveWeeks($class->id, $term, $weeks);

        $enrollments = $class->enrollments()
            ->where('status', 'active')
            ->with('student')
            ->get()
            ->sortBy(fn ($e) => $e->student?->name ?? '')
            ->values();

        $studentIds = $enrollments->pluck('student_id')->filter()->values();

        // Stored manual entries for this class + term
        $entries = HybridGradebookEntry::where('class_id', $class->id)
            ->where('term', $term)
            ->get()
            ->keyBy(fn (HybridGradebookEntry $e) => $this->entryKey(
                $e->student_id,
                $e->component,
                $e->week_label,
                $e->delivery_mode
            ));

        // Live LMS Online signals (read-only)
        $onlineSignals = $this->pullOnlineSignals($class->id, $studentIds);

        $rows = [];
        foreach ($enrollments as $enrollment) {
            $student = $enrollment->student;
            if (! $student) {
                continue;
            }

            $sid = (int) $student->id;
            $online = $onlineSignals[$sid] ?? [
                'quizzes' => null,
                'assignments' => null,
                'attendance' => null,
                'exams' => null,
            ];

            $cells = [];
            $categoryScores = [];

            foreach ($categories as $catKey => $catDef) {
                $catWeightedSum = 0.0;
                $catWeightUsed = 0.0;

                foreach ($catDef['components'] as $compKey => $compDef) {
                    $isWeekly = (bool) ($compDef['weekly'] ?? false);
                    $weekLabels = $isWeekly ? $weeks : ['TERM'];
                    $compRatios = [];

                    foreach ($weekLabels as $wLabel) {
                        $entry = $entries->get($this->entryKey($sid, $compKey, $wLabel, HybridGradebookEntry::MODE_F2F));
                        $score = $entry?->score !== null ? (float) $entry->score : null;
                        $maxScore = $entry?->max_score !== null ? (float) $entry->max_score : (float) ($compDef['default_max'] ?? 20.0);

                        $cells["{$compKey}.{$wLabel}"] = [
                            'score' => $score,
                            'max_score' => $maxScore,
                        ];

                        if ($score !== null && $maxScore > 0) {
                            $compRatios[] = min(100.0, max(0.0, ($score / $maxScore) * 100.0));
                        }
                    }

                    // If component also has live Online LMS data and no manual override, include it
                    $onlineKey = $compDef['online_source'] ?? null;
                    if ($onlineKey && isset($online[$onlineKey]) && $online[$onlineKey] !== null) {
                        $compRatios[] = (float) $online[$onlineKey];
                    }

                    if (! empty($compRatios)) {
                        $compAvg = array_sum($compRatios) / count($compRatios);
                        $compWeight = (float) ($compDef['weight'] ?? 0.0);
                        $catWeightedSum += $compAvg * ($compWeight / 100.0);
                        $catWeightUsed += $compWeight;
                    }
                }

                $categoryPercent = $catWeightUsed > 0
                    ? round(($catWeightedSum / ($catWeightUsed / 100.0)), 2)
                    : null;

                $categoryScores[$catKey] = $categoryPercent;
            }

            // Compute Term Total across configured categories
            $termTotal = null;
            $termWeightSum = 0.0;
            $termWeightedScore = 0.0;
            foreach ($categories as $catKey => $catDef) {
                if ($categoryScores[$catKey] !== null) {
                    $w = (float) ($catDef['weight'] ?? 0.0);
                    $termWeightedScore += $categoryScores[$catKey] * ($w / 100.0);
                    $termWeightSum += $w;
                }
            }
            if ($termWeightSum > 0) {
                $termTotal = round(($termWeightedScore / ($termWeightSum / 100.0)), 2);
            }

            // Explicit Online vs F2F summary averages
            $onlineValues = array_filter([
                $online['quizzes'] ?? null,
                $online['assignments'] ?? null,
                $online['attendance'] ?? null,
            ], fn ($v) => $v !== null);
            $onlineAvg = ! empty($onlineValues) ? round(array_sum($onlineValues) / count($onlineValues), 2) : null;

            $f2fAvg = $categoryScores['class_standing'] ?? null;

            $rows[] = [
                'student' => $student,
                'student_identifier' => $student->student_id ?? ('#'.$student->id),
                'cells' => $cells,
                'online' => $online,
                'online_avg' => $onlineAvg,
                'f2f_avg' => $f2fAvg,
                'categories' => $categoryScores,
                'term_total' => $termTotal,
            ];
        }

        return [
            'class' => $class,
            'term' => $term,
            'term_label' => $this->terms()[$term] ?? strtoupper($term),
            'terms' => $this->terms(),
            'weeks' => $weeks,
            'categories' => $categories,
            'rows' => $rows,
        ];
    }

    /**
     * Save teacher-submitted F2F / manual scores for a class + term.
     *
     * @param  array<int, array<string, mixed>>  $scores  [student_id => ["quiz.W1" => "18", ...]]
     */
    public function saveScores(ClassModel $class, string $term, array $scores, int $userId, array $maxScores = []): int
    {
        $term = $this->normalizeTerm($term);
        $categories = $this->categories();
        $componentMap = [];

        foreach ($categories as $catKey => $catDef) {
            foreach ($catDef['components'] as $compKey => $compDef) {
                $componentMap[$compKey] = [
                    'category' => $catKey,
                    'default_max' => (float) ($compDef['default_max'] ?? 20.0),
                ];
            }
        }

        $saved = 0;

        DB::transaction(function () use ($class, $term, $scores, $userId, $maxScores, $componentMap, &$saved) {
            foreach ($scores as $studentId => $studentCells) {
                if (! is_array($studentCells)) {
                    continue;
                }

                $sid = (int) $studentId;
                if ($sid <= 0) {
                    continue;
                }

                foreach ($studentCells as $cellKey => $rawValue) {
                    if (! str_contains($cellKey, '.')) {
                        continue;
                    }

                    [$component, $weekLabel] = explode('.', $cellKey, 2);
                    if (! isset($componentMap[$component])) {
                        continue;
                    }

                    $weekLabel = strtoupper(trim($weekLabel));
                    if ($weekLabel === '') {
                        continue;
                    }

                    $score = ($rawValue === null || trim((string) $rawValue) === '')
                        ? null
                        : max(0.0, (float) $rawValue);

                    $maxKey = "{$component}.{$weekLabel}";
                    $maxScore = isset($maxScores[$maxKey]) && (float) $maxScores[$maxKey] > 0
                        ? (float) $maxScores[$maxKey]
                        : $componentMap[$component]['default_max'];

                    HybridGradebookEntry::updateOrCreate(
                        [
                            'class_id' => $class->id,
                            'student_id' => $sid,
                            'term' => $term,
                            'component' => $component,
                            'week_label' => $weekLabel,
                            'delivery_mode' => HybridGradebookEntry::MODE_F2F,
                        ],
                        [
                            'category' => $componentMap[$component]['category'],
                            'score' => $score,
                            'max_score' => $maxScore,
                            'source' => HybridGradebookEntry::SOURCE_MANUAL,
                            'updated_by' => $userId,
                        ]
                    );

                    $saved++;
                }
            }
        });

        return $saved;
    }

    /**
     * Generate an Excel-compatible SpreadsheetML (.xls) XML string matching the reference layout.
     */
    public function toExcelXml(array $matrix): string
    {
        $esc = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $termLabel = $matrix['term_label'];
        $class = $matrix['class'];
        $weeks = $matrix['weeks'];
        $categories = $matrix['categories'];

        // Build flat header structure matching the uploaded PRELIM matrix
        $topGroupCells = [];
        $subHeaderCells = [];
        $weekHeaderCells = [];

        $topGroupCells[] = '<Cell ss:StyleID="Group"><Data ss:Type="String">STUDENT</Data></Cell>';
        $subHeaderCells[] = '<Cell ss:StyleID="Header"><Data ss:Type="String">Student ID</Data></Cell>';
        $weekHeaderCells[] = '<Cell ss:StyleID="Sub"><Data ss:Type="String">ID</Data></Cell>';

        $topGroupCells[] = '<Cell ss:StyleID="Group"><Data ss:Type="String"> </Data></Cell>';
        $subHeaderCells[] = '<Cell ss:StyleID="Header"><Data ss:Type="String">Student Name</Data></Cell>';
        $weekHeaderCells[] = '<Cell ss:StyleID="Sub"><Data ss:Type="String"> </Data></Cell>';

        foreach ($categories as $catDef) {
            $colSpan = 0;
            foreach ($catDef['components'] as $compDef) {
                $isWeekly = (bool) ($compDef['weekly'] ?? false);
                $span = $isWeekly ? count($weeks) : 1;
                $colSpan += $span;

                $mergeAttr = $span > 1 ? ' ss:MergeAcross="'.($span - 1).'"' : '';
                $subHeaderCells[] = '<Cell'.$mergeAttr.' ss:StyleID="Header"><Data ss:Type="String">'
                    .$esc($compDef['label'].' '.rtrim(rtrim(number_format((float) $compDef['weight'], 2), '0'), '.').'%')
                    .'</Data></Cell>';

                if ($isWeekly) {
                    foreach ($weeks as $w) {
                        $weekHeaderCells[] = '<Cell ss:StyleID="Sub"><Data ss:Type="String">'.$esc($w).'</Data></Cell>';
                    }
                } else {
                    $weekHeaderCells[] = '<Cell ss:StyleID="Sub"><Data ss:Type="String">Score</Data></Cell>';
                }
            }

            $groupMerge = $colSpan > 1 ? ' ss:MergeAcross="'.($colSpan - 1).'"' : '';
            $topGroupCells[] = '<Cell'.$groupMerge.' ss:StyleID="Group"><Data ss:Type="String">'
                .$esc($catDef['label'].' '.rtrim(rtrim(number_format((float) $catDef['weight'], 2), '0'), '.').'%')
                .'</Data></Cell>';
        }

        // Online Class (LMS), F2F, and Total summary columns
        $topGroupCells[] = '<Cell ss:MergeAcross="2" ss:StyleID="Group"><Data ss:Type="String">SUMMARY</Data></Cell>';
        $subHeaderCells[] = '<Cell ss:StyleID="Header"><Data ss:Type="String">Online Class (LMS)</Data></Cell>';
        $subHeaderCells[] = '<Cell ss:StyleID="Header"><Data ss:Type="String">F2F / CS</Data></Cell>';
        $subHeaderCells[] = '<Cell ss:StyleID="Header"><Data ss:Type="String">TOTAL (%)</Data></Cell>';
        $weekHeaderCells[] = '<Cell ss:StyleID="Sub"><Data ss:Type="String">Auto</Data></Cell>';
        $weekHeaderCells[] = '<Cell ss:StyleID="Sub"><Data ss:Type="String">Input</Data></Cell>';
        $weekHeaderCells[] = '<Cell ss:StyleID="Sub"><Data ss:Type="String">Term</Data></Cell>';

        $totalCols = 2;
        foreach ($categories as $catDef) {
            foreach ($catDef['components'] as $compDef) {
                $totalCols += ! empty($compDef['weekly']) ? count($weeks) : 1;
            }
        }
        $totalCols += 3;

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<?mso-application progid="Excel.Sheet"?>'."\n";
        $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'."\n";
        $xml .= ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">'."\n";
        $xml .= '<Styles>'
            .'<Style ss:ID="Title"><Font ss:Bold="1" ss:Size="14"/><Alignment ss:Horizontal="Center"/><Interior ss:Color="#1E3A8A" ss:Pattern="Solid"/><Font ss:Bold="1" ss:Size="14" ss:Color="#FFFFFF"/></Style>'
            .'<Style ss:ID="Group"><Font ss:Bold="1" ss:Color="#FFFFFF"/><Alignment ss:Horizontal="Center"/><Interior ss:Color="#475569" ss:Pattern="Solid"/></Style>'
            .'<Style ss:ID="Header"><Font ss:Bold="1"/><Alignment ss:Horizontal="Center"/><Interior ss:Color="#CBD5E1" ss:Pattern="Solid"/></Style>'
            .'<Style ss:ID="Sub"><Font ss:Bold="1" ss:Size="9"/><Alignment ss:Horizontal="Center"/><Interior ss:Color="#E2E8F0" ss:Pattern="Solid"/></Style>'
            .'<Style ss:ID="Num"><Alignment ss:Horizontal="Center"/></Style>'
            .'<Style ss:ID="Total"><Font ss:Bold="1"/><Alignment ss:Horizontal="Center"/><Interior ss:Color="#DCFCE7" ss:Pattern="Solid"/></Style>'
            .'</Styles>'."\n";
        $xml .= '<Worksheet ss:Name="'.$esc($termLabel).'"><Table>'."\n";

        // Title banner
        $xml .= '<Row><Cell ss:MergeAcross="'.($totalCols - 1).'" ss:StyleID="Title"><Data ss:Type="String">'
            .$esc($termLabel.' — '.$class->code.' ('.($class->course?->code ?? '').' '.$class->section?->name.')')
            .'</Data></Cell></Row>'."\n";
        $xml .= '<Row>'.implode('', $topGroupCells).'</Row>'."\n";
        $xml .= '<Row>'.implode('', $subHeaderCells).'</Row>'."\n";
        $xml .= '<Row>'.implode('', $weekHeaderCells).'</Row>'."\n";

        foreach ($matrix['rows'] as $row) {
            $xml .= '<Row>';
            $xml .= '<Cell><Data ss:Type="String">'.$esc($row['student_identifier']).'</Data></Cell>';
            $xml .= '<Cell><Data ss:Type="String">'.$esc($row['student']->name).'</Data></Cell>';

            foreach ($categories as $catDef) {
                foreach ($catDef['components'] as $compKey => $compDef) {
                    $weekLabels = ! empty($compDef['weekly']) ? $weeks : ['TERM'];
                    foreach ($weekLabels as $w) {
                        $val = $row['cells']["{$compKey}.{$w}"]['score'] ?? null;
                        if ($val !== null) {
                            $xml .= '<Cell ss:StyleID="Num"><Data ss:Type="Number">'.$val.'</Data></Cell>';
                        } else {
                            $xml .= '<Cell ss:StyleID="Num"><Data ss:Type="String"></Data></Cell>';
                        }
                    }
                }
            }

            foreach ([$row['online_avg'], $row['f2f_avg']] as $summaryVal) {
                if ($summaryVal !== null) {
                    $xml .= '<Cell ss:StyleID="Num"><Data ss:Type="Number">'.$summaryVal.'</Data></Cell>';
                } else {
                    $xml .= '<Cell ss:StyleID="Num"><Data ss:Type="String"></Data></Cell>';
                }
            }

            if ($row['term_total'] !== null) {
                $xml .= '<Cell ss:StyleID="Total"><Data ss:Type="Number">'.$row['term_total'].'</Data></Cell>';
            } else {
                $xml .= '<Cell ss:StyleID="Total"><Data ss:Type="String"></Data></Cell>';
            }
            $xml .= '</Row>'."\n";
        }

        $xml .= '</Table></Worksheet></Workbook>';

        return $xml;
    }

    /**
     * @param  array<int, string>|null  $requestedWeeks
     * @return array<int, string>
     */
    protected function resolveWeeks(int $classId, string $term, ?array $requestedWeeks = null): array
    {
        $weeks = $this->defaultWeeks();

        if (! empty($requestedWeeks)) {
            foreach ($requestedWeeks as $w) {
                $clean = strtoupper(trim((string) $w));
                if ($clean !== '' && ! in_array($clean, $weeks, true)) {
                    $weeks[] = $clean;
                }
            }
        }

        $storedWeeks = HybridGradebookEntry::where('class_id', $classId)
            ->where('term', $term)
            ->where('week_label', 'like', 'W%')
            ->distinct()
            ->pluck('week_label')
            ->toArray();

        foreach ($storedWeeks as $w) {
            $clean = strtoupper(trim((string) $w));
            if ($clean !== '' && ! in_array($clean, $weeks, true)) {
                $weeks[] = $clean;
            }
        }

        usort($weeks, function (string $a, string $b) {
            $na = (int) preg_replace('/\D+/', '', $a);
            $nb = (int) preg_replace('/\D+/', '', $b);

            return $na <=> $nb ?: strcmp($a, $b);
        });

        return $weeks;
    }

    /**
     * Auto-pull Online LMS scores per student (read-only).
     *
     * @param  Collection<int, int>  $studentIds
     * @return array<int, array<string, float|null>>
     */
    protected function pullOnlineSignals(int $classId, Collection $studentIds): array
    {
        $result = [];
        if ($studentIds->isEmpty()) {
            return $result;
        }

        $quizAvgs = QuizAttempt::query()
            ->join('quizzes', 'quizzes.id', '=', 'quiz_attempts.quiz_id')
            ->where('quizzes.class_id', $classId)
            ->whereIn('quiz_attempts.student_id', $studentIds)
            ->whereNotNull('quiz_attempts.score_percent')
            ->groupBy('quiz_attempts.student_id')
            ->selectRaw('quiz_attempts.student_id, AVG(quiz_attempts.score_percent) as avg_pct')
            ->pluck('avg_pct', 'student_id');

        $assignAvgs = DB::table('grades')
            ->join('grade_items', 'grade_items.id', '=', 'grades.grade_item_id')
            ->where('grade_items.class_id', $classId)
            ->where('grade_items.item_type', 'assignment')
            ->whereIn('grades.student_id', $studentIds)
            ->whereNotNull('grades.score_percent')
            ->whereNull('grade_items.deleted_at')
            ->groupBy('grades.student_id')
            ->selectRaw('grades.student_id, AVG(grades.score_percent) as avg_pct')
            ->pluck('avg_pct', 'student_id');

        $attendanceRates = AttendanceRecord::query()
            ->where('class_id', $classId)
            ->whereIn('student_id', $studentIds)
            ->groupBy('student_id')
            ->selectRaw("student_id, (SUM(CASE WHEN status IN ('present','late','excused') THEN 1 ELSE 0 END) * 100.0 / NULLIF(COUNT(*), 0)) as rate")
            ->pluck('rate', 'student_id');

        $examAvgs = ExamAttempt::query()
            ->join('exams', 'exams.id', '=', 'exam_attempts.exam_id')
            ->where('exams.class_id', $classId)
            ->whereIn('exam_attempts.student_id', $studentIds)
            ->whereNotNull('exam_attempts.score_percent')
            ->groupBy('exam_attempts.student_id')
            ->selectRaw('exam_attempts.student_id, AVG(exam_attempts.score_percent) as avg_pct')
            ->pluck('avg_pct', 'student_id');

        foreach ($studentIds as $sid) {
            $sid = (int) $sid;
            $result[$sid] = [
                'quizzes' => isset($quizAvgs[$sid]) ? round((float) $quizAvgs[$sid], 2) : null,
                'assignments' => isset($assignAvgs[$sid]) ? round((float) $assignAvgs[$sid], 2) : null,
                'attendance' => isset($attendanceRates[$sid]) ? round((float) $attendanceRates[$sid], 2) : null,
                'exams' => isset($examAvgs[$sid]) ? round((float) $examAvgs[$sid], 2) : null,
            ];
        }

        return $result;
    }

    protected function entryKey(int $studentId, string $component, string $weekLabel, string $mode): string
    {
        return "{$studentId}|{$component}|".strtoupper($weekLabel)."|{$mode}";
    }
}
