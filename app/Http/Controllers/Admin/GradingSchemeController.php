<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassModel;
use App\Models\GradingScale;
use App\Models\GradingScheme;
use App\Services\GradingSchemeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Administrator-owned weight configuration. Faculty still own the day-to-day
 * class scheme, but the Super Admin can set the institutional WW/PT/QA weights
 * for any class. Every save is versioned by GradingSchemeService.
 */
class GradingSchemeController extends Controller
{
    public function __construct(private GradingSchemeService $schemes) {}

    public function index(): View
    {
        $classes = ClassModel::with(['course', 'academicPeriod', 'gradingSchemes' => fn ($query) => $query->latest('version')])
            ->orderBy('code')
            ->paginate(10);

        return view('admin.grading-schemes.index', compact('classes'));
    }

    public function edit(ClassModel $class): View
    {
        $scheme = $this->schemes->activeFor($class) ?? new GradingScheme([
            'ww_weight' => 30,
            'pt_weight' => 50,
            'qa_weight' => 20,
            'decimal_places' => 2,
            'missing_score_policy' => GradingScheme::POLICY_INCOMPLETE,
        ]);

        return view('admin.grading-schemes.form', [
            'class' => $class->load('course', 'academicPeriod'),
            'scheme' => $scheme,
            'scales' => GradingScale::where('is_active', true)->orderBy('name')->get(),
            'versions' => GradingScheme::where('class_id', $class->id)->orderByDesc('version')->get(),
        ]);
    }

    public function update(Request $request, ClassModel $class): RedirectResponse
    {
        $validated = $request->validate([
            'ww_weight' => ['required', 'numeric', 'min:0', 'max:100'],
            'pt_weight' => ['required', 'numeric', 'min:0', 'max:100'],
            'qa_weight' => ['required', 'numeric', 'min:0', 'max:100'],
            'grading_scale_id' => ['nullable', 'integer', 'exists:grading_scales,id'],
            'missing_score_policy' => ['required', 'in:incomplete,zero,exclude'],
            'decimal_places' => ['required', 'integer', 'min:0', 'max:2'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $scheme = $this->schemes->save($class, $validated, $request->user());

        return redirect()->route('admin.grading-schemes.edit', $class)
            ->with('success', 'Grading scheme version '.$scheme->version.' saved.');
    }
}
