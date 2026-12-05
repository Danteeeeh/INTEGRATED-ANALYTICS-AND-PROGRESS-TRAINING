@extends('layouts.admin')

@section('title', $rule ? 'Edit AI Rule' : 'New AI Rule')

@php
    $activeNav = 'ai_rules';
    $editing = $rule !== null;
    $action = $editing ? route('admin.ai-rules.update', $rule) : route('admin.ai-rules.store');
    $conditions = old('conditions');
    if (! is_array($conditions) || $conditions === []) {
        $conditions = $editing
            ? $rule->conditions->map(fn ($condition) => [
                'field' => $condition->field,
                'operator' => $condition->operator,
                'value' => $condition->value,
                'value2' => $condition->value2,
            ])->values()->all()
            : [['field' => 'attendance_rate', 'operator' => 'lt', 'value' => 75, 'value2' => '']];
    }
@endphp

@section('content')
<div class="user-page">
    <x-user-page-header
        title="{{ $editing ? 'Edit Rule' : 'New Rule' }}"
        subtitle="{{ $editing ? 'Change thresholds, priority or conflict handling. Every change is recorded in the configuration history.' : 'Create a readable school rule from live LMS signals. Nothing is trained; the conditions are the whole decision.' }}"
        icon="fa-diagram-project"
        kicker="Rule builder"
    >
        <x-slot name="actions">
            <a href="{{ route('admin.ai-rules.index') }}" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> Back to rules</a>
        </x-slot>
    </x-user-page-header>

    @if($errors->any())
        <div class="ai-form-errors" role="alert">
            <strong><i class="fa-solid fa-triangle-exclamation"></i> The rule was not saved.</strong>
            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ $action }}" method="POST">
        @csrf
        @if($editing)
            @method('PUT')
        @endif

        <div class="user-panel">
            <div class="user-panel-head">
                <h3><i class="fa-solid fa-circle-info"></i> Rule definition</h3>
                <span class="ai-builder-chip">{{ $editing ? 'Editing #'.$rule->id : 'New rule' }}</span>
            </div>
            <div class="user-panel-body">
                <div class="form-grid">
                    <div class="form-field">
                        <label for="rule-name">Rule name <span class="required">*</span></label>
                        <input id="rule-name" type="text" name="name" value="{{ old('name', $rule?->name) }}" required maxlength="120" placeholder="e.g. Attendance follow-up">
                        <span class="field-error">{{ $errors->first('name') }}</span>
                    </div>
                    <div class="form-field">
                        <label for="rule-code">Rule code <span class="required">*</span></label>
                        <input id="rule-code" type="text" name="code" value="{{ old('code', $rule?->code) }}" required maxlength="64" pattern="[a-z0-9]+(?:-[a-z0-9]+)*" placeholder="e.g. attendance-follow-up">
                        <small class="ai-field-help">Lowercase letters, numbers and single hyphens. Used in logs and explanations.</small>
                        <span class="field-error">{{ $errors->first('code') }}</span>
                    </div>
                    <div class="form-field">
                        <label for="rule-category">Category <span class="required">*</span></label>
                        <select id="rule-category" name="category" required>
                            @foreach($categories as $value => $label)
                                <option value="{{ $value }}" @selected(old('category', $rule?->category ?? 'academic_performance') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <span class="field-error">{{ $errors->first('category') }}</span>
                    </div>
                    <div class="form-field">
                        <label for="rule-priority">Priority <span class="required">*</span></label>
                        <input id="rule-priority" type="number" name="priority" value="{{ old('priority', $rule?->priority ?? 100) }}" required min="1" max="999" step="1">
                        <small class="ai-field-help">Higher numbers run first. When two matched rules share a conflict group, the higher priority is applied.</small>
                        <span class="field-error">{{ $errors->first('priority') }}</span>
                    </div>
                    <div class="form-field">
                        <label for="rule-logic">Combine conditions with <span class="required">*</span></label>
                        <select id="rule-logic" name="logic_operator" required>
                            @foreach($logicOptions as $value => $label)
                                <option value="{{ $value }}" @selected(old('logic_operator', $rule?->logic_operator ?? 'AND') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <span class="field-error">{{ $errors->first('logic_operator') }}</span>
                    </div>
                    <div class="form-field">
                        <label for="rule-enabled">Status</label>
                        <label class="ai-switch-row" for="rule-enabled">
                            <input id="rule-enabled" type="checkbox" name="enabled" value="1" @checked(old('enabled', $rule?->enabled ?? true))>
                            <span>Evaluate this rule on the next run</span>
                        </label>
                        <span class="field-error">{{ $errors->first('enabled') }}</span>
                    </div>
                    <div class="form-field full">
                        <label for="rule-description">Description</label>
                        <textarea id="rule-description" name="description" rows="3" maxlength="2000" placeholder="Explain in plain language what this rule watches.">{{ old('description', $rule?->description) }}</textarea>
                        <span class="field-error">{{ $errors->first('description') }}</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="user-panel">
            <div class="user-panel-head">
                <h3><i class="fa-solid fa-list-check"></i> Conditions &amp; thresholds</h3>
                <span class="ai-builder-chip">All fields come from live LMS records</span>
            </div>
            <div class="user-panel-body">
                <p class="ai-builder-hint">A condition compares one recorded signal with a numeric threshold. For <strong>between</strong>, enter both the lower and upper threshold. Missing data never becomes a false match.</p>

                <div id="conditionRows" class="ai-condition-rows">
                    @foreach($conditions as $index => $condition)
                        <div class="ai-condition-row">
                            <div class="ai-condition-field">
                                <label>Signal</label>
                                <select name="conditions[{{ $index }}][field]" class="ai-condition-signal" required>
                                    @foreach(collect($fields)->groupBy('group') as $group => $groupFields)
                                        <optgroup label="{{ $group }}">
                                            @foreach($groupFields as $key => $meta)
                                                <option value="{{ $key }}" @selected(($condition['field'] ?? '') === $key)>{{ $meta['label'] }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                            </div>
                            <div class="ai-condition-field">
                                <label>Operator</label>
                                <select name="conditions[{{ $index }}][operator]" class="ai-condition-operator" required>
                                    @foreach($operators as $key => $operator)
                                        <option value="{{ $key }}" @selected(($condition['operator'] ?? '') === $key)>{{ $operator['symbol'] }} — {{ $operator['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="ai-condition-field">
                                <label>Threshold</label>
                                <input type="number" class="ai-condition-value" name="conditions[{{ $index }}][value]" value="{{ $condition['value'] ?? '' }}" step="0.01" required>
                            </div>
                            <div class="ai-condition-field ai-condition-second">
                                <label>Upper threshold</label>
                                <input type="number" class="ai-condition-value2" name="conditions[{{ $index }}][value2]" value="{{ $condition['value2'] ?? '' }}" step="0.01">
                            </div>
                            <button type="button" class="ai-condition-remove" title="Remove condition" aria-label="Remove condition"><i class="fa-solid fa-trash"></i></button>
                        </div>
                    @endforeach
                </div>

                <button type="button" id="addCondition" class="btn btn-secondary ai-add-condition"><i class="fa-solid fa-plus"></i> Add condition</button>
                <span class="field-error">{{ $errors->first('conditions') }}</span>
            </div>
        </div>

        <div class="user-panel">
            <div class="user-panel-head">
                <h3><i class="fa-solid fa-flag"></i> Decision &amp; conflict handling</h3>
            </div>
            <div class="user-panel-body">
                <div class="form-grid">
                    <div class="form-field">
                        <label for="rule-action">Action type <span class="required">*</span></label>
                        <select id="rule-action" name="action_type" required>
                            @foreach($actions as $value => $label)
                                <option value="{{ $value }}" @selected(old('action_type', $rule?->action_type ?? 'flag') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <span class="field-error">{{ $errors->first('action_type') }}</span>
                    </div>
                    <div class="form-field">
                        <label for="rule-conflict">Conflict group</label>
                        <input id="rule-conflict" type="text" name="conflict_group" value="{{ old('conflict_group', $rule?->conflict_group) }}" maxlength="64" pattern="[A-Za-z0-9_-]+" placeholder="e.g. academic-risk">
                        <small class="ai-field-help">Optional. Within a group, only the highest-priority matched rule is applied. Leave blank to allow every match.</small>
                        <span class="field-error">{{ $errors->first('conflict_group') }}</span>
                    </div>
                    <div class="form-field full">
                        <label for="rule-outcome">Outcome label <span class="required">*</span></label>
                        <input id="rule-outcome" type="text" name="outcome_label" value="{{ old('outcome_label', $rule?->outcome_label) }}" required maxlength="120" placeholder="e.g. Attendance follow-up">
                        <span class="field-error">{{ $errors->first('outcome_label') }}</span>
                    </div>
                    <div class="form-field full">
                        <label for="rule-message">Decision explanation</label>
                        <textarea id="rule-message" name="outcome_message" rows="3" maxlength="1000" placeholder="Shown in the decision log, e.g. Attendance is below the school's 75% threshold.">{{ old('outcome_message', $rule?->outcome_message) }}</textarea>
                        <span class="field-error">{{ $errors->first('outcome_message') }}</span>
                    </div>
                    <div class="form-field full">
                        <label for="rule-recommendation">Recommendation</label>
                        <textarea id="rule-recommendation" name="recommendation" rows="3" maxlength="1000" placeholder="Optional next step for the adviser or student.">{{ old('recommendation', $rule?->recommendation) }}</textarea>
                        <span class="field-error">{{ $errors->first('recommendation') }}</span>
                    </div>
                </div>

                <div class="ai-builder-actions">
                    <a href="{{ route('admin.ai-rules.index') }}" class="btn btn-secondary">Cancel</a>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ $editing ? 'Save changes' : 'Create rule' }}</button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection

@push('styles')
<style>
.ai-form-errors{padding:13px 15px;border:1px solid rgba(248,113,113,.35);border-radius:12px;background:rgba(248,113,113,.08);color:#fecaca;font-size:.72rem}
.ai-form-errors strong{display:block;margin-bottom:6px;color:#f87171}
.ai-form-errors ul{margin:0;padding-left:18px;line-height:1.6}
.ai-builder-chip{display:inline-flex;padding:4px 9px;border:1px solid rgba(98,201,245,.24);border-radius:999px;background:rgba(98,201,245,.08);color:#62c9f5;font-size:.6rem;font-weight:750}
.ai-field-help{display:block;margin-top:4px;color:var(--dash-muted,#98a7c4);font-size:.58rem;line-height:1.4}
.ai-switch-row{display:flex;align-items:center;gap:8px;padding:8px 10px;border:1px solid var(--dash-line,rgba(153,174,214,.18));border-radius:9px;color:var(--dash-text,#eef4ff);font-size:.7rem;font-weight:650}
.ai-switch-row input{width:16px;height:16px;accent-color:#34d399}
.ai-builder-hint{margin:0 0 12px;color:var(--dash-muted,#98a7c4);font-size:.68rem;line-height:1.55}
.ai-builder-hint strong{color:var(--dash-text,#eef4ff)}
.ai-condition-rows{display:flex;flex-direction:column;gap:8px}
.ai-condition-row{display:grid;grid-template-columns:2fr 1.4fr 1fr 1fr auto;gap:8px;align-items:end;padding:9px;border:1px solid var(--dash-line,rgba(153,174,214,.18));border-radius:10px;background:rgba(77,143,240,.025)}
.ai-condition-field label{display:block;margin-bottom:3px;color:var(--dash-muted,#98a7c4);font-size:.56rem;font-weight:750;text-transform:uppercase;letter-spacing:.04em}
.ai-condition-field input,.ai-condition-field select{width:100%;padding:6px 8px;border:1px solid var(--dash-line,rgba(153,174,214,.22));border-radius:7px;background:rgba(9,13,24,.35);color:var(--dash-text,#eef4ff);font-size:.68rem}
.ai-condition-second.is-hidden{display:none}
.ai-condition-remove{display:grid;place-items:center;width:30px;height:30px;border:1px solid rgba(248,113,113,.25);border-radius:7px;background:rgba(248,113,113,.08);color:#f87171;cursor:pointer}
.ai-condition-remove:hover{background:rgba(248,113,113,.16)}
.ai-add-condition{margin-top:10px}
.ai-builder-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:14px;padding-top:13px;border-top:1px solid var(--dash-line,rgba(153,174,214,.18))}
@media (max-width:900px){.ai-condition-row{grid-template-columns:1fr 1fr}.ai-condition-row .ai-condition-remove{width:100%;grid-column:1/-1}}
</style>
@endpush

@push('scripts')
<script>
(() => {
    const fieldMeta = @json($fields);
    const rows = document.getElementById('conditionRows');
    const addButton = document.getElementById('addCondition');
    let nextIndex = {{ count($conditions) }};

    const applyFieldMeta = (row) => {
        const signal = row.querySelector('.ai-condition-signal');
        const value = row.querySelector('.ai-condition-value');
        const value2 = row.querySelector('.ai-condition-value2');
        const meta = fieldMeta[signal.value] || {};
        [value, value2].forEach((input) => {
            if (!input) return;
            input.min = meta.min ?? 0;
            input.max = meta.max ?? 100;
            input.step = meta.step ?? 0.01;
        });
    };

    const toggleSecond = (row) => {
        const operator = row.querySelector('.ai-condition-operator').value;
        const second = row.querySelector('.ai-condition-second');
        if (!second) return;
        second.classList.toggle('is-hidden', operator !== 'between');
    };

    const wireRow = (row) => {
        row.querySelector('.ai-condition-signal')?.addEventListener('change', () => applyFieldMeta(row));
        row.querySelector('.ai-condition-operator')?.addEventListener('change', () => toggleSecond(row));
        row.querySelector('.ai-condition-remove')?.addEventListener('click', () => {
            if (rows.querySelectorAll('.ai-condition-row').length <= 1) return;
            row.remove();
        });
        applyFieldMeta(row);
        toggleSecond(row);
    };

    rows.querySelectorAll('.ai-condition-row').forEach(wireRow);

    addButton?.addEventListener('click', () => {
        const row = document.createElement('div');
        row.className = 'ai-condition-row';
        row.innerHTML = `
            <div class="ai-condition-field">
                <label>Signal</label>
                <select name="conditions[${nextIndex}][field]" class="ai-condition-signal" required>
                    @foreach(collect($fields)->groupBy('group') as $group => $groupFields)
                        <optgroup label="{{ $group }}">
                            @foreach($groupFields as $key => $meta)
                                <option value="{{ $key }}">{{ $meta['label'] }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <div class="ai-condition-field">
                <label>Operator</label>
                <select name="conditions[${nextIndex}][operator]" class="ai-condition-operator" required>
                    @foreach($operators as $key => $operator)
                        <option value="{{ $key }}">{{ $operator['symbol'] }} — {{ $operator['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ai-condition-field">
                <label>Threshold</label>
                <input type="number" class="ai-condition-value" name="conditions[${nextIndex}][value]" step="0.01" required>
            </div>
            <div class="ai-condition-field ai-condition-second">
                <label>Upper threshold</label>
                <input type="number" class="ai-condition-value2" name="conditions[${nextIndex}][value2]" step="0.01">
            </div>
            <button type="button" class="ai-condition-remove" title="Remove condition" aria-label="Remove condition"><i class="fa-solid fa-trash"></i></button>
        `;
        rows.appendChild(row);
        nextIndex++;
        wireRow(row);
    });
})();
</script>
@endpush
