<?php

namespace App\Http\Requests;

use App\Models\LearningSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LearningModalityFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('learning_modality.view');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'academic_year' => ['nullable', 'string', 'max:20'],
            'semester' => ['nullable', 'string', 'max:40'],
            'academic_period_id' => ['nullable', 'integer', 'exists:academic_periods,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'program_id' => ['nullable', 'integer', 'exists:programs,id'],
            'year_level' => ['nullable', 'string', 'max:40'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'instructor_id' => ['nullable', 'integer', 'exists:users,id'],
            'modality' => ['nullable', Rule::in(LearningSession::MODALITIES)],
            'date_from' => ['nullable', 'date'],
            'date_to' => $this->filled('date_from')
                ? ['nullable', 'date', 'after_or_equal:date_from']
                : ['nullable', 'date'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(array_map(
            fn ($value) => is_string($value) ? trim($value) : $value,
            $this->only([
                'academic_year', 'semester', 'year_level', 'modality',
                'date_from', 'date_to',
            ])
        ));
    }
}
