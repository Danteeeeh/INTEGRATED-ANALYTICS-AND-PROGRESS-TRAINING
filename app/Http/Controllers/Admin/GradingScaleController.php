<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GradingScale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class GradingScaleController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', GradingScale::class);

        $scales = GradingScale::withCount('schemes')->orderBy('name')->paginate(20);

        return view('admin.grading-scales.index', compact('scales'));
    }

    public function create(): View
    {
        $this->authorize('create', GradingScale::class);

        return view('admin.grading-scales.form', ['scale' => new GradingScale()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', GradingScale::class);

        $validated = $this->validateScale($request);
        GradingScale::create($validated + ['created_by' => $request->user()->id]);

        return redirect()->route('admin.grading-scales.index')
            ->with('success', 'Grading scale created.');
    }

    public function edit(GradingScale $gradingScale): View
    {
        $this->authorize('update', $gradingScale);

        return view('admin.grading-scales.form', ['scale' => $gradingScale]);
    }

    public function update(Request $request, GradingScale $gradingScale): RedirectResponse
    {
        $this->authorize('update', $gradingScale);

        $gradingScale->update($this->validateScale($request, $gradingScale));

        return redirect()->route('admin.grading-scales.index')
            ->with('success', 'Grading scale updated.');
    }

    public function destroy(GradingScale $gradingScale): RedirectResponse
    {
        $this->authorize('delete', $gradingScale);

        if ($gradingScale->schemes()->exists()) {
            return back()->with('error', 'This scale is used by a grading scheme and cannot be deleted.');
        }

        $gradingScale->delete();

        return redirect()->route('admin.grading-scales.index')
            ->with('success', 'Grading scale deleted.');
    }

    /** @return array<string, mixed> */
    private function validateScale(Request $request, ?GradingScale $existing = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => [
                'required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('grading_scales', 'code')->ignore($existing?->id),
            ],
            'passing_grade' => ['required', 'numeric', 'min:0', 'max:100'],
            'decimal_places' => ['required', 'integer', 'min:0', 'max:2'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'transmutation_text' => ['nullable', 'string'],
        ]);

        $rows = [];

        if (! empty($validated['transmutation_text'])) {
            $decoded = json_decode($validated['transmutation_text'], true);

            if (! is_array($decoded)) {
                throw ValidationException::withMessages([
                    'transmutation_text' => 'Transmutation table must be valid JSON.',
                ]);
            }

            foreach ($decoded as $row) {
                if (! is_array($row) || ! isset($row['min'], $row['max'], $row['grade'])) {
                    throw ValidationException::withMessages([
                        'transmutation_text' => 'Each row needs min, max and grade.',
                    ]);
                }

                $rows[] = [
                    'min' => (float) $row['min'],
                    'max' => (float) $row['max'],
                    'grade' => (float) $row['grade'],
                ];
            }
        }

        unset($validated['transmutation_text']);

        return $validated + [
            'transmutation' => $rows === [] ? null : $rows,
            'is_active' => $request->has('is_active') || ! $existing,
        ];
    }
}
