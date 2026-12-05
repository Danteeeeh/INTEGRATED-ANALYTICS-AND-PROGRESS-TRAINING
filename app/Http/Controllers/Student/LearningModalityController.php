<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Http\Requests\LearningModalityFilterRequest;
use App\Models\LearningSession;
use App\Services\LearningModalityAnalyticsService;
use Illuminate\View\View;

class LearningModalityController extends Controller
{
    public function index(LearningModalityFilterRequest $request, LearningModalityAnalyticsService $service): View
    {
        $this->authorize('viewAny', LearningSession::class);

        $filters = $request->validated();
        $summary = $service->summary($filters, $request->user());

        return view('student.modality.index', [
            'filters' => $filters,
            'summary' => $summary,
            'options' => $service->filterOptions($request->user()),
            'chartData' => $service->chartData($summary),
            'exportRoute' => null,
            'canExport' => false,
            'scopeLabel' => 'My enrolled classes',
        ]);
    }
}
