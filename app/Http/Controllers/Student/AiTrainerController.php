<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\StudentAiKnowledge;
use App\Models\StudentAiTrainingSample;
use App\Services\StudentAiTrainerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AiTrainerController extends Controller
{
    public function __construct(private StudentAiTrainerService $trainer) {}

    public function index(Request $request): View
    {
        $payload = $this->trainer->workspacePayload($request->user());

        return view('student.ai-trainer.index', array_merge($payload, [
            'activeNav' => 'ai_trainer',
        ]));
    }

    public function train(Request $request): RedirectResponse|JsonResponse
    {
        // Rule evaluation is a single deterministic pass, so there are no
        // epochs or learning-rate parameters to accept.
        $model = $this->trainer->calibrateProfile($request->user());
        $prediction = $this->trainer->predict($request->user(), null, $model);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'model' => $model,
                'prediction' => $prediction,
                'message' => sprintf(
                    'Rule-based profile recalculated. Readiness: %.1f%% across %d%% of signals.',
                    $prediction['readiness_percent'],
                    $prediction['data_coverage']
                ),
            ]);
        }

        return redirect()
            ->route('student.ai-trainer.index')
            ->with('success', sprintf(
                'Rule-based profile recalculated in one pass: %.1f%% readiness across %d%% of your signals. No ML model was trained.',
                $prediction['readiness_percent'],
                $prediction['data_coverage']
            ));
    }

    public function simulate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'quiz_score' => ['required', 'numeric', 'min:0', 'max:100'],
            'assignment_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'lesson_progress' => ['required', 'numeric', 'min:0', 'max:100'],
            'study_streak' => ['required', 'integer', 'min:0', 'max:365'],
            'attendance_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'study_hours' => ['required', 'numeric', 'min:0', 'max:20'],
        ]);

        $prediction = $this->trainer->predict($request->user(), $validated);

        return response()->json([
            'success' => true,
            'prediction' => $prediction,
        ]);
    }

    public function storeSample(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'course_id' => ['nullable', 'exists:courses,id'],
            'quiz_score' => ['required', 'numeric', 'min:0', 'max:100'],
            'assignment_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'lesson_progress' => ['required', 'numeric', 'min:0', 'max:100'],
            'study_streak' => ['required', 'integer', 'min:0', 'max:365'],
            'attendance_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'study_hours' => ['required', 'numeric', 'min:0', 'max:20'],
            'outcome_label' => ['required', 'in:0,1'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->trainer->addCheckin($request->user(), $validated);

        return redirect()
            ->route('student.ai-trainer.index')
            ->with('success', 'Check-in saved. The rule book will use it to report agreement — no weights are trained.');
    }

    public function destroySample(Request $request, StudentAiTrainingSample $sample): RedirectResponse
    {
        $this->trainer->deleteCheckin($request->user(), $sample);

        return redirect()
            ->route('student.ai-trainer.index')
            ->with('success', 'Check-in removed. Rule agreement will be recalculated on your next profile refresh.');
    }

    public function storeKnowledge(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'course_id' => ['nullable', 'exists:courses,id'],
            'topic' => ['required', 'string', 'max:150'],
            'question' => ['required', 'string', 'max:1000'],
            'answer' => ['required', 'string', 'max:3000'],
            'keywords' => ['nullable', 'string', 'max:255'],
        ]);

        $this->trainer->addKnowledge($request->user(), $validated);

        return redirect()
            ->route('student.ai-trainer.index')
            ->with('success', 'Study note added to your AI Tutor knowledge base.');
    }

    public function destroyKnowledge(Request $request, StudentAiKnowledge $knowledge): RedirectResponse
    {
        $this->trainer->deleteKnowledge($request->user(), $knowledge);

        return redirect()
            ->route('student.ai-trainer.index')
            ->with('success', 'Study note removed from your AI Tutor.');
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'language' => ['required', 'in:auto,taglish,english'],
            'study_style' => ['required', 'in:balanced,visual,practice,reading'],
            'daily_target_minutes' => ['required', 'integer', 'min:10', 'max:480'],
            'custom_goal' => ['nullable', 'string', 'max:255'],
        ]);

        $this->trainer->savePreferences($request->user(), $validated);

        return redirect()
            ->route('student.ai-trainer.index')
            ->with('success', 'AI Tutor preferences updated.');
    }
}
