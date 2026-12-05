<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\LearningModalityFilterRequest;
use App\Models\LearningSession;
use App\Services\LearningModalityAnalyticsService;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LearningModalityController extends Controller
{
    public function index(LearningModalityFilterRequest $request, LearningModalityAnalyticsService $service): View
    {
        $this->authorize('viewAny', LearningSession::class);

        $filters = $request->validated();
        $summary = $service->summary($filters, $request->user());

        return view('instructor.modality.index', [
            'filters' => $filters,
            'summary' => $summary,
            'options' => $service->filterOptions($request->user()),
            'chartData' => $service->chartData($summary),
            'exportRoute' => route('instructor.modality.export'),
            'canExport' => true,
            'scopeLabel' => 'My classes',
        ]);
    }

    public function export(LearningModalityFilterRequest $request, LearningModalityAnalyticsService $service): StreamedResponse
    {
        $this->authorize('export', LearningSession::class);

        $filters = $request->validated();
        $user = $request->user();
        $filename = 'my-learning-modality-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($service, $filters, $user) {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                'Class Code', 'Course Code', 'Course Title', 'Section', 'Program',
                'Department', 'Year Level', 'Teacher', 'Academic Year', 'Semester',
                'Completed F2F', 'Completed Online', 'Completed Total',
                'F2F %', 'Online %',
            ]);

            foreach ($service->classRows($filters, $user) as $row) {
                fputcsv($handle, [
                    $row['class_code'],
                    $row['course_code'],
                    $row['course_title'],
                    $row['section'],
                    $row['program'],
                    $row['department'],
                    $row['year_level'],
                    $row['teacher'],
                    $row['academic_year'],
                    $row['semester'],
                    $row['f2f'],
                    $row['online'],
                    $row['total'],
                    number_format($row['f2f_percentage'], 2, '.', ''),
                    number_format($row['online_percentage'], 2, '.', ''),
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
