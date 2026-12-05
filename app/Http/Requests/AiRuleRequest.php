<?php

namespace App\Http\Requests;

use App\Models\AiRule;
use App\Services\RuleEngineService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AiRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        $rule = $this->route('ai_rule') ?? $this->route('aiRule');
        $ruleId = $rule instanceof AiRule ? $rule->id : (is_numeric($rule) ? (int) $rule : null);

        return [
            'name' => ['required', 'string', 'max:120'],
            'code' => [
                'required',
                'string',
                'max:64',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('ai_rules', 'code')->ignore($ruleId),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['required', Rule::in(array_keys(AiRule::CATEGORY_LABELS))],
            'logic_operator' => ['required', Rule::in([AiRule::LOGIC_AND, AiRule::LOGIC_OR])],
            'priority' => ['required', 'integer', 'min:1', 'max:999'],
            'enabled' => ['sometimes', 'boolean'],
            'action_type' => ['required', Rule::in(array_keys(AiRule::ACTION_LABELS))],
            'outcome_label' => ['required', 'string', 'max:120'],
            'outcome_message' => ['nullable', 'string', 'max:1000'],
            'recommendation' => ['nullable', 'string', 'max:1000'],
            'conflict_group' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9_-]+$/i'],
            'conditions' => ['required', 'array', 'min:1', 'max:10'],
            'conditions.*.field' => ['required', Rule::in(array_keys(RuleEngineService::FIELDS))],
            'conditions.*.operator' => ['required', Rule::in(array_keys(RuleEngineService::OPERATORS))],
            'conditions.*.value' => ['required', 'numeric'],
            'conditions.*.value2' => ['nullable', 'numeric'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.regex' => 'The code may only contain lowercase letters, numbers, and single hyphens.',
            'conditions.required' => 'Add at least one condition before saving the rule.',
            'conditions.min' => 'Add at least one condition before saving the rule.',
            'conditions.*.field.in' => 'Choose a supported school signal.',
            'conditions.*.operator.in' => 'Choose a supported comparison operator.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $conditions = $this->input('conditions', []);

            foreach ($conditions as $index => $condition) {
                $field = $condition['field'] ?? null;
                $operator = $condition['operator'] ?? null;
                $meta = RuleEngineService::FIELDS[$field] ?? null;

                if ($meta === null || ! is_numeric($condition['value'] ?? null)) {
                    continue;
                }

                $value = (float) $condition['value'];

                if ($value < $meta['min'] || $value > $meta['max']) {
                    $validator->errors()->add(
                        "conditions.{$index}.value",
                        sprintf('%s must be between %s and %s.', $meta['label'], $meta['min'], $meta['max'])
                    );
                }

                if ($operator === 'between') {
                    if (! isset($condition['value2']) || ! is_numeric($condition['value2'])) {
                        $validator->errors()->add(
                            "conditions.{$index}.value2",
                            'A second threshold is required for a between rule.'
                        );
                        continue;
                    }

                    $second = (float) $condition['value2'];

                    if ($second < $meta['min'] || $second > $meta['max']) {
                        $validator->errors()->add(
                            "conditions.{$index}.value2",
                            sprintf('%s must be between %s and %s.', $meta['label'], $meta['min'], $meta['max'])
                        );
                    }

                    if ($second < $value) {
                        $validator->errors()->add(
                            "conditions.{$index}.value2",
                            'The upper threshold must be greater than or equal to the lower threshold.'
                        );
                    }
                }

                if (! isset(RuleEngineService::OPERATORS[$operator])) {
                    $validator->errors()->add(
                        "conditions.{$index}.operator",
                        'Choose a supported comparison operator.'
                    );
                }
            }
        });
    }
}
