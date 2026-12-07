@extends('layouts.instructor')

@section('title', 'Grading Configuration')

@php
    $activeNav = 'gradebook';
    $pageTitle = 'Grading Configuration';
    $pageIcon = '<i class="fa-solid fa-sliders"></i>';

    $componentIcons = [
        'quiz' => 'fa-circle-question',
        'assignment' => 'fa-file-pen',
        'exam' => 'fa-file-signature',
        'attendance' => 'fa-calendar-check',
        'project' => 'fa-diagram-project',
        'participation' => 'fa-comments',
        'lab' => 'fa-flask',
    ];
    $componentColors = ['#4d8ff0', '#34d399', '#a78bfa', '#fbbf24', '#62c9f5', '#fb7185', '#22d3ee'];
@endphp

@push('styles')
<style>
    .gc-page {
        display: flex;
        flex-direction: column;
        gap: 18px;
    }

    .gc-banner {
        display: flex;
        gap: 12px;
        align-items: flex-start;
        padding: 14px 16px;
        border-radius: 12px;
        font-size: .84rem;
        line-height: 1.5;
        border: 1px solid var(--dash-line);
        background: var(--dash-surface);
        color: var(--dash-text);
    }
    .gc-banner i {
        margin-top: 3px;
        font-size: 1rem;
        flex: 0 0 auto;
    }
    .gc-banner strong {
        color: var(--dash-text);
    }
    .gc-banner-ok {
        background: rgba(16, 185, 129, .10);
        border-color: rgba(52, 211, 153, .36);
    }
    .gc-banner-ok i {
        color: var(--dash-status-active, #6ee7b7);
    }
    .gc-banner-warn {
        background: rgba(251, 191, 36, .10);
        border-color: rgba(251, 191, 36, .38);
    }
    .gc-banner-warn i {
        color: var(--dash-warning, #fbbf24);
    }
    body.light-mode .gc-banner-ok {
        background: #ecfdf5;
        border-color: #a7f3d0;
    }
    body.light-mode .gc-banner-warn {
        background: #fffbeb;
        border-color: #fde68a;
    }

    .gc-layout {
        display: grid;
        grid-template-columns: minmax(0, 1.65fr) minmax(290px, 1fr);
        gap: 18px;
        align-items: start;
    }
    .gc-side {
        display: flex;
        flex-direction: column;
        gap: 18px;
        position: sticky;
        top: 76px;
    }

    .gc-card {
        background: var(--dash-surface);
        border: 1px solid var(--dash-line);
        border-radius: 14px;
        box-shadow: 0 10px 26px rgba(3, 8, 20, .14);
        overflow: hidden;
    }
    body.light-mode .gc-card {
        box-shadow: 0 8px 24px rgba(31, 52, 88, .08);
    }

    .gc-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
        padding: 16px 20px;
        border-bottom: 1px solid var(--dash-line);
        background: linear-gradient(90deg, rgba(77, 143, 240, .10), transparent);
    }
    .gc-head h3 {
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: .95rem;
        font-weight: 800;
        color: var(--dash-text);
    }
    .gc-head h3 i {
        color: var(--dash-cyan, #62c9f5);
    }
    .gc-hint {
        margin: 4px 0 0;
        font-size: .78rem;
        color: var(--dash-muted);
    }

    .gc-body {
        padding: 18px 20px 20px;
    }

    /* Quick presets bar */
    .gc-presets {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 14px;
    }
    .gc-presets-label {
        font-size: .72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .06em;
        color: var(--dash-muted);
        margin-right: 2px;
    }
    .gc-preset-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 11px;
        border-radius: 999px;
        border: 1px solid var(--dash-line);
        background: var(--dash-surface-raised);
        color: var(--dash-text);
        font-size: .73rem;
        font-weight: 700;
        cursor: pointer;
        transition: border-color .15s, background .15s, color .15s;
    }
    .gc-preset-btn:hover {
        border-color: var(--dash-cyan, #62c9f5);
        background: rgba(77, 143, 240, .14);
        color: var(--dash-cyan, #62c9f5);
    }

    /* Component rows */
    .gc-list {
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .gc-row {
        display: grid;
        grid-template-columns: auto auto minmax(0, 1fr) auto;
        gap: 14px;
        align-items: center;
        padding: 14px 16px;
        border: 1px solid var(--dash-line);
        border-radius: 12px;
        background: var(--dash-surface-raised);
        transition: border-color .16s ease, background .16s ease, box-shadow .16s ease;
    }
    .gc-row:hover {
        border-color: rgba(98, 201, 245, .36);
    }
    .gc-row.is-on {
        border-color: rgba(91, 140, 255, .58);
        background: linear-gradient(135deg, rgba(77, 143, 240, .12), var(--dash-surface-raised) 68%);
        box-shadow: 0 6px 18px rgba(3, 8, 20, .16);
    }
    body.light-mode .gc-row.is-on {
        background: linear-gradient(135deg, rgba(37, 99, 235, .07), #ffffff 70%);
        border-color: rgba(37, 99, 235, .45);
        box-shadow: 0 6px 16px rgba(31, 52, 88, .08);
    }

    .gc-check {
        position: relative;
        display: inline-flex;
        align-items: center;
        cursor: pointer;
    }
    .gc-check input {
        position: absolute;
        opacity: 0;
        width: 0;
        height: 0;
    }
    .gc-check-box {
        display: block;
        width: 22px;
        height: 22px;
        border: 2px solid var(--dash-line);
        border-radius: 7px;
        background: var(--dash-bg);
        cursor: pointer;
        position: relative;
        transition: background .15s, border-color .15s, box-shadow .15s;
    }
    .gc-check input:focus-visible + .gc-check-box {
        outline: 2px solid var(--bcp-focus, var(--dash-accent));
        outline-offset: 2px;
    }
    .gc-check input:checked + .gc-check-box {
        background: linear-gradient(135deg, #4d8ff0, #2449c6);
        border-color: #4d8ff0;
        box-shadow: 0 4px 12px rgba(36, 73, 198, .35);
    }
    .gc-check input:checked + .gc-check-box::after {
        content: "";
        position: absolute;
        left: 6px;
        top: 2px;
        width: 5px;
        height: 10px;
        border: solid #ffffff;
        border-width: 0 2px 2px 0;
        transform: rotate(45deg);
    }

    .gc-icon {
        display: grid;
        place-items: center;
        width: 38px;
        height: 38px;
        border-radius: 10px;
        background: rgba(77, 143, 240, .14);
        color: var(--gc-color, var(--dash-cyan));
        font-size: .92rem;
        flex: 0 0 38px;
    }
    .gc-row:not(.is-on) .gc-icon {
        opacity: .55;
    }

    .gc-name {
        min-width: 0;
    }
    .gc-name strong {
        display: block;
        font-size: .9rem;
        font-weight: 750;
        color: var(--dash-text);
    }
    .gc-desc {
        display: block;
        margin-top: 2px;
        font-size: .76rem;
        color: var(--dash-muted);
        line-height: 1.4;
    }

    .gc-badges {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        margin-top: 8px;
    }
    .gc-badge {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        font-size: .64rem;
        font-weight: 750;
        text-transform: uppercase;
        letter-spacing: .04em;
        padding: 3px 8px;
        border-radius: 999px;
        background: rgba(148, 163, 184, .14);
        color: var(--dash-status-inactive, #cbd5e1);
    }
    .gc-badge-core {
        background: rgba(77, 143, 240, .16);
        color: var(--dash-status-info, #93c5fd);
    }
    .gc-badge-optional {
        background: rgba(251, 191, 36, .15);
        color: var(--dash-warning, #fbbf24);
    }
    .gc-badge-has {
        background: rgba(16, 185, 129, .15);
        color: var(--dash-status-active, #6ee7b7);
    }
    .gc-badge-none {
        background: rgba(244, 63, 94, .14);
        color: var(--dash-status-danger, #fda4af);
    }

    .gc-weight {
        position: relative;
        display: flex;
        align-items: center;
    }
    .gc-input {
        width: 104px;
        padding: 9px 30px 9px 12px !important;
        border: 1px solid var(--dash-line) !important;
        border-radius: 10px !important;
        background: var(--dash-bg) !important;
        color: var(--dash-text) !important;
        font-size: .9rem !important;
        font-weight: 700;
        text-align: right;
        font-variant-numeric: tabular-nums;
        transition: border-color .15s, opacity .15s;
    }
    body.light-mode .gc-input {
        background: #ffffff !important;
    }
    .gc-input:focus {
        border-color: var(--dash-cyan, #62c9f5) !important;
        outline: 2px solid rgba(98, 201, 245, .25);
    }
    .gc-input:disabled {
        opacity: .45;
        cursor: not-allowed;
    }
    .gc-suffix {
        position: absolute;
        right: 11px;
        font-size: .82rem;
        font-weight: 700;
        color: var(--dash-muted);
        pointer-events: none;
    }

    /* Total weight meter */
    .gc-total {
        margin-top: 20px;
        padding: 16px;
        border-radius: 12px;
        border: 1px solid var(--dash-line);
        background: var(--dash-surface-raised);
    }
    .gc-total-bar {
        height: 10px;
        border-radius: 999px;
        background: rgba(148, 163, 184, .18);
        overflow: hidden;
    }
    .gc-total-fill {
        height: 100%;
        border-radius: 999px;
        background: linear-gradient(90deg, #4d8ff0, #62c9f5);
        transition: width .22s ease, background .22s ease;
    }
    .gc-total-fill.is-short {
        background: linear-gradient(90deg, #d97706, #fbbf24);
    }
    .gc-total-fill.is-over {
        background: linear-gradient(90deg, #e11d48, #fb7185);
    }
    .gc-total-fill.is-ok {
        background: linear-gradient(90deg, #059669, #34d399);
    }
    .gc-total-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 12px;
        font-size: .88rem;
        color: var(--dash-text);
    }
    .gc-total-value {
        font-variant-numeric: tabular-nums;
        font-weight: 700;
        color: var(--dash-text);
    }
    .gc-total-state {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 3px 9px;
        border-radius: 999px;
        font-size: .72rem;
        font-weight: 800;
        margin-left: 8px;
    }
    .gc-total-state.is-ok {
        background: rgba(16, 185, 129, .15);
        color: var(--dash-status-active, #6ee7b7);
    }
    .gc-total-state.is-bad {
        background: rgba(244, 63, 94, .15);
        color: var(--dash-status-danger, #fda4af);
    }
    .gc-total-hint {
        margin: 8px 0 0;
        font-size: .78rem;
        font-weight: 600;
        color: var(--dash-status-danger, #fda4af);
        min-height: 1.15em;
    }

    .gc-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        flex-wrap: wrap;
        gap: 10px;
        margin-top: 18px;
        padding-top: 16px;
        border-top: 1px solid var(--dash-line);
    }

    /* Live breakdown preview card */
    .gc-stack-bar {
        display: flex;
        height: 14px;
        border-radius: 999px;
        overflow: hidden;
        background: rgba(148, 163, 184, .16);
        gap: 2px;
    }
    .gc-stack-seg {
        height: 100%;
        min-width: 0;
        transition: width .22s ease;
    }
    .gc-legend {
        list-style: none;
        margin: 14px 0 0;
        padding: 0;
        display: grid;
        gap: 8px;
    }
    .gc-legend-item {
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: .8rem;
        color: var(--dash-text);
    }
    .gc-legend-dot {
        width: 10px;
        height: 10px;
        border-radius: 999px;
        flex: 0 0 10px;
    }
    .gc-legend-pct {
        margin-left: auto;
        font-variant-numeric: tabular-nums;
        font-weight: 800;
        color: var(--dash-text);
    }
    .gc-legend-empty {
        font-size: .8rem;
        color: var(--dash-muted);
        text-align: center;
        padding: 12px 6px;
    }

    /* Info card steps */
    .gc-steps {
        margin: 0;
        padding-left: 18px;
        display: grid;
        gap: 8px;
        font-size: .81rem;
        line-height: 1.5;
        color: var(--dash-muted);
    }
    .gc-steps li::marker {
        color: var(--dash-cyan, #62c9f5);
        font-weight: 700;
    }
    .gc-note {
        margin: 16px 0 0;
        padding: 12px 14px;
        background: rgba(251, 191, 36, .10);
        border: 1px solid rgba(251, 191, 36, .32);
        border-radius: 10px;
        font-size: .79rem;
        line-height: 1.5;
        color: var(--dash-text);
    }
    .gc-note strong {
        color: var(--dash-warning, #fbbf24);
    }
    body.light-mode .gc-note {
        background: #fffbeb;
        border-color: #fde68a;
    }

    @media (max-width: 980px) {
        .gc-layout {
            grid-template-columns: 1fr;
        }
        .gc-side {
            position: static;
        }
    }
    @media (max-width: 600px) {
        .gc-row {
            grid-template-columns: auto 1fr;
            gap: 10px 12px;
        }
        .gc-icon {
            display: none;
        }
        .gc-weight {
            grid-column: 1 / -1;
            justify-content: flex-end;
        }
        .gc-input {
            width: 120px;
        }
    }
</style>
@endpush

@section('content')
    <div class="gc-page">
        <x-user-page-header
            title="Grading Configuration"
            subtitle="{{ $class->course?->title ?? $class->code }} — choose what is graded and how much each component is worth."
            icon="fa-sliders"
            kicker="Gradebook · {{ $class->code }}"
        >
            <x-slot name="actions">
                <a href="{{ route('instructor.classes.gradebook.index', $class) }}" class="btn btn-secondary">
                    <i class="fa-solid fa-arrow-left"></i> Back to Gradebook
                </a>
                @if ($configuration->exists)
                    <form method="POST" action="{{ route('instructor.classes.gradebook.grading-config.destroy', $class) }}"
                          onsubmit="return confirm('Remove the grading configuration and go back to per-item weights?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-secondary">
                            <i class="fa-solid fa-trash"></i> Remove Config
                        </button>
                    </form>
                @endif
            </x-slot>
        </x-user-page-header>

        @if ($configuration->exists && $configuration->isValid())
            <div class="gc-banner gc-banner-ok">
                <i class="fa-solid fa-circle-check"></i>
                <div>
                    <strong>Active configuration.</strong>
                    Components total {{ number_format($configuration->totalWeight(), 0) }}&percnt; and the gradebook is
                    using these weights instead of the per-item factors.
                </div>
            </div>
        @elseif ($configuration->exists)
            <div class="gc-banner gc-banner-warn">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <div>
                    <strong>Saved but not in use.</strong>
                    {{ $configuration->validationMessage() }} Until it balances, grades are still computed from the
                    per-item factors so the gradebook stays accurate.
                </div>
            </div>
        @endif

        <div class="gc-layout">
            {{-- Left: Interactive component weight builder --}}
            <form method="POST" action="{{ route('instructor.classes.gradebook.grading-config.update', $class) }}"
                  id="gc-form" class="gc-card">
                @csrf

                <div class="gc-head">
                    <div>
                        <h3><i class="fa-solid fa-list-check"></i> Graded components</h3>
                        <p class="gc-hint">
                            Tick a component to include it, then assign its percentage. The total must equal
                            {{ number_format($requiredTotal, 0) }}%.
                        </p>
                    </div>
                </div>

                <div class="gc-body">
                    <div class="gc-presets" aria-label="Quick weight presets">
                        <span class="gc-presets-label"><i class="fa-solid fa-wand-magic-sparkles"></i> Quick presets:</span>
                        <button type="button" class="gc-preset-btn" data-preset='{"quiz":30,"assignment":30,"exam":40}'>
                            Standard (30 / 30 / 40)
                        </button>
                        <button type="button" class="gc-preset-btn" data-preset='{"quiz":20,"assignment":25,"exam":40,"attendance":15}'>
                            With Attendance (20 / 25 / 40 / 15)
                        </button>
                        <button type="button" class="gc-preset-btn" data-preset="equal">
                            Split Equally
                        </button>
                    </div>

                    <div class="gc-list">
                        @foreach ($components as $type => $meta)
                            @php
                                $column = $meta['column'];
                                $value = (float) ($configuration->{$column} ?? 0);
                                $enabled = $value > 0;
                                $itemCount = (int) ($available[$type] ?? 0);
                                $mandatory = ! $meta['optional'];
                                $rowIcon = $componentIcons[$type] ?? 'fa-sliders';
                                $rowColor = $componentColors[$loop->index % count($componentColors)];
                            @endphp

                            <div class="gc-row {{ $enabled ? 'is-on' : '' }}"
                                 data-component="{{ $type }}"
                                 data-label="{{ $meta['label'] }}"
                                 data-color="{{ $rowColor }}">
                                <label class="gc-check" title="Include {{ $meta['label'] }}">
                                    <input type="checkbox"
                                           class="gc-enabled"
                                           data-weight="weights[{{ $type }}]"
                                           {{ $enabled ? 'checked' : '' }}>
                                    <span class="gc-check-box" aria-hidden="true"></span>
                                </label>

                                <span class="gc-icon" style="--gc-color:{{ $rowColor }};" aria-hidden="true">
                                    <i class="fa-solid {{ $rowIcon }}"></i>
                                </span>

                                <div class="gc-name">
                                    <strong>{{ $meta['label'] }}</strong>
                                    <span class="gc-desc">{{ $meta['hint'] }}</span>

                                    <span class="gc-badges">
                                        @if ($mandatory)
                                            <span class="gc-badge gc-badge-core">Core</span>
                                        @endif
                                        @if ($meta['optional'])
                                            <span class="gc-badge gc-badge-optional">Optional</span>
                                        @endif
                                        <span class="gc-badge {{ $itemCount > 0 ? 'gc-badge-has' : 'gc-badge-none' }}">
                                            {{ $itemCount }} grade item{{ $itemCount === 1 ? '' : 's' }}
                                        </span>
                                    </span>
                                </div>

                                <div class="gc-weight">
                                    <input type="number"
                                           name="weights[{{ $type }}]"
                                           class="gc-input"
                                           value="{{ $value > 0 ? rtrim(rtrim(number_format($value, 2), '0'), '.') : '' }}"
                                           min="0" max="100" step="0.01"
                                           placeholder="0"
                                           aria-label="{{ $meta['label'] }} weight percentage"
                                           {{ $enabled ? '' : 'disabled' }}>
                                    <span class="gc-suffix">%</span>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="gc-total" id="gc-total">
                        <div class="gc-total-bar">
                            <div class="gc-total-fill" id="gc-total-fill" style="width:0%"></div>
                        </div>

                        <div class="gc-total-row">
                            <strong>Total weight</strong>
                            <span class="gc-total-value">
                                <span id="gc-total-value">0.00</span>% / {{ number_format($requiredTotal, 0) }}%
                                <span class="gc-total-state" id="gc-total-state"></span>
                            </span>
                        </div>

                        <p class="gc-total-hint" id="gc-total-hint"></p>
                    </div>

                    <div class="gc-actions">
                        <a href="{{ route('instructor.classes.gradebook.index', $class) }}" class="btn btn-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary" id="gc-submit">
                            <i class="fa-solid fa-save"></i> Save Configuration
                        </button>
                    </div>
                </div>
            </form>

            {{-- Right: Live Weight Breakdown + Calculation Guide --}}
            <aside class="gc-side">
                <section class="gc-card">
                    <div class="gc-head">
                        <div>
                            <h3><i class="fa-solid fa-chart-pie"></i> Weight breakdown</h3>
                            <p class="gc-hint">Live distribution of your selected components</p>
                        </div>
                    </div>
                    <div class="gc-body">
                        <div class="gc-stack-bar" id="gc-stack-bar" aria-label="Selected grading weights distribution"></div>
                        <ul class="gc-legend" id="gc-legend">
                            <li class="gc-legend-empty">Select components to preview the weight split.</li>
                        </ul>
                    </div>
                </section>

                <section class="gc-card">
                    <div class="gc-head">
                        <div>
                            <h3><i class="fa-solid fa-circle-info"></i> How the final grade is calculated</h3>
                        </div>
                    </div>
                    <div class="gc-body">
                        <ol class="gc-steps">
                            <li>You select the components you grade and give each a percentage weight.</li>
                            <li>The LMS validates that the weights total exactly {{ number_format($requiredTotal, 0) }}%.</li>
                            <li>Students complete their quizzes, assignments and exams.</li>
                            <li>The system collects the scores for every released grade item.</li>
                            <li>The grade calculation module turns those into a final grade and a letter grade.</li>
                            <li>The result appears in the student grade report <em>and</em> the instructor gradebook, because both
                                read the same computation.</li>
                        </ol>

                        <p class="gc-note">
                            <strong>Attendance is opt-in.</strong> It is never given a weight automatically — tick it and set a
                            percentage if virtual class attendance should count toward the grade.
                        </p>
                    </div>
                </section>
            </aside>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    const REQUIRED = {{ \App\Models\GradeConfiguration::REQUIRED_TOTAL }};

    const form = document.getElementById('gc-form');
    if (! form) return;

    const rows = Array.from(form.querySelectorAll('.gc-row'));
    const fill = document.getElementById('gc-total-fill');
    const totalValue = document.getElementById('gc-total-value');
    const totalState = document.getElementById('gc-total-state');
    const totalHint = document.getElementById('gc-total-hint');
    const stackBar = document.getElementById('gc-stack-bar');
    const legend = document.getElementById('gc-legend');

    function escapeHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function recalc() {
        let total = 0;
        let enabled = 0;
        const activeBreakdown = [];

        rows.forEach(function (row) {
            const toggle = row.querySelector('.gc-enabled');
            const input = row.querySelector('.gc-input');
            const on = toggle.checked;

            row.classList.toggle('is-on', on);
            input.disabled = ! on;

            if (! on) {
                input.value = '';
                return;
            }

            enabled++;
            const value = parseFloat(input.value);
            const numeric = ! isNaN(value) && value > 0 ? value : 0;
            if (numeric > 0) {
                total += numeric;
            }

            activeBreakdown.push({
                label: row.dataset.label || row.dataset.component || 'Component',
                color: row.dataset.color || '#4d8ff0',
                value: numeric,
            });
        });

        total = Math.round(total * 100) / 100;

        // Live stacked bar + legend
        if (stackBar && legend) {
            if (activeBreakdown.length === 0) {
                stackBar.innerHTML = '';
                legend.innerHTML = '<li class="gc-legend-empty">Select components to preview the weight split.</li>';
            } else {
                const denom = Math.max(total, REQUIRED, 1);
                stackBar.innerHTML = activeBreakdown
                    .filter(function (item) { return item.value > 0; })
                    .map(function (item) {
                        const width = Math.max(0, (item.value / denom) * 100);
                        return '<span class="gc-stack-seg" style="width:' + width.toFixed(2) + '%;background:' + escapeHtml(item.color) + ';" title="' + escapeHtml(item.label + ': ' + item.value + '%') + '"></span>';
                    }).join('');

                legend.innerHTML = activeBreakdown.map(function (item) {
                    return '<li class="gc-legend-item">'
                        + '<span class="gc-legend-dot" style="background:' + escapeHtml(item.color) + ';"></span>'
                        + '<span>' + escapeHtml(item.label) + '</span>'
                        + '<span class="gc-legend-pct">' + item.value.toFixed(2).replace(/\.00$/, '') + '%</span>'
                        + '</li>';
                }).join('');
            }
        }

        const pct = Math.min(total / REQUIRED, 1) * 100;
        fill.style.width = pct + '%';
        fill.className = 'gc-total-fill ' + (total > REQUIRED ? 'is-over' : (Math.abs(total - REQUIRED) < 0.001 ? 'is-ok' : 'is-short'));

        totalValue.textContent = total.toFixed(2);

        if (enabled === 0) {
            fill.className = 'gc-total-fill is-short';
            totalState.textContent = 'Select at least one';
            totalState.className = 'gc-total-state is-bad';
            totalHint.textContent = '';
            return;
        }

        if (Math.abs(total - REQUIRED) < 0.001) {
            totalState.textContent = 'Balanced';
            totalState.className = 'gc-total-state is-ok';
            totalHint.textContent = '';
            return;
        }

        const diff = Math.abs(REQUIRED - total);
        totalState.textContent = 'Not balanced';
        totalState.className = 'gc-total-state is-bad';
        totalHint.textContent = 'Weights must total exactly ' + REQUIRED + '%. ' +
            (total < REQUIRED ? 'Add ' : 'Remove ') + diff.toFixed(2) + '%.';
    }

    // Quick preset buttons
    form.querySelectorAll('.gc-preset-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const presetRaw = btn.dataset.preset;
            if (presetRaw === 'equal') {
                const checkedRows = rows.filter(function (r) { return r.querySelector('.gc-enabled').checked; });
                const targets = checkedRows.length > 0 ? checkedRows : rows.slice(0, Math.min(3, rows.length));
                const count = targets.length;
                if (count === 0) return;

                const base = Math.floor((REQUIRED / count) * 100) / 100;
                let assigned = 0;

                rows.forEach(function (r) {
                    const toggle = r.querySelector('.gc-enabled');
                    const input = r.querySelector('.gc-input');
                    const idx = targets.indexOf(r);
                    if (idx === -1) {
                        toggle.checked = false;
                        input.value = '';
                    } else {
                        toggle.checked = true;
                        const val = idx === count - 1
                            ? Math.round((REQUIRED - assigned) * 100) / 100
                            : base;
                        assigned = Math.round((assigned + val) * 100) / 100;
                        input.value = String(val);
                    }
                });
                recalc();
                return;
            }

            try {
                const map = JSON.parse(presetRaw);
                rows.forEach(function (r) {
                    const key = r.dataset.component;
                    const toggle = r.querySelector('.gc-enabled');
                    const input = r.querySelector('.gc-input');
                    if (Object.prototype.hasOwnProperty.call(map, key) && Number(map[key]) > 0) {
                        toggle.checked = true;
                        input.value = String(map[key]);
                    } else {
                        toggle.checked = false;
                        input.value = '';
                    }
                });
                recalc();
            } catch (_) {}
        });
    });

    form.addEventListener('input', recalc);
    form.addEventListener('change', recalc);

    recalc();
})();
</script>
@endpush
