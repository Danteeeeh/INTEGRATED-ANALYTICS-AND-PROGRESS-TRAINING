@extends('layouts.instructor')

@section('title', 'F2F Manual Grading — '.$class->code)

@php $activeNav = 'gradebook'; @endphp

@section('content')
<div class="user-page">
    <x-user-page-header
        title="{{ $class->course?->title ?? $class->code }} — Face-to-Face (F2F) Manual Grading"
        subtitle="Create in-person assessments, encode raw scores in a spreadsheet grid, and auto-compute preliminary WW/PT/QA grades alongside Online LMS scores."
        icon="fa-chalkboard-user"
        kicker="Class {{ $class->code }}"
    >
        <x-slot name="actions">
            <a href="{{ route('instructor.classes.gradebook.index', $class) }}" class="btn btn-secondary">
                <i class="fa-solid fa-table"></i> Gradebook
            </a>
            <a href="{{ route('instructor.classes.gradebook.sheet.show', $class) }}" class="btn btn-secondary">
                <i class="fa-solid fa-table-list"></i> Grade Sheet
            </a>
            <a href="{{ route('instructor.classes.grading.f2f.export', $class) }}" class="btn btn-secondary">
                <i class="fa-solid fa-file-csv"></i> Export CSV
            </a>
        </x-slot>
    </x-user-page-header>

    @if(session('success'))
        <div class="alert alert-success" role="status" style="margin-bottom:16px;">
            <i class="fa-solid fa-circle-check"></i> {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px;">
            <strong>Please check the encoded values:</strong>
            <ul style="margin:6px 0 0 18px;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if(! $canEdit)
        <div class="alert alert-info" style="margin-bottom:16px;">
            <i class="fa-solid fa-lock"></i>
            This class's Grade Sheet is currently <strong>{{ $sheet?->statusLabel() }}</strong>. F2F scores are frozen for Academic Affairs review or publication.
        </div>
    @endif

    {{-- Summary KPIs --}}
    <div class="user-stat-grid">
        <x-user-stat-card label="Active Students" :value="$enrollments->count()" icon="fa-users" trend="Enrolled in class" />
        <x-user-stat-card label="F2F Items" :value="$f2fItems->count()" icon="fa-pen-to-square" :trend="$onlineItemCount.' online item(s)'" />
        <x-user-stat-card label="F2F Average" :value="$f2fAverage !== null ? number_format($f2fAverage, 1).'%' : '—'" icon="fa-chalkboard-user" trend="Encoded in-person scores" />
        <x-user-stat-card label="Online Average" :value="$onlineAverage !== null ? number_format($onlineAverage, 1).'%' : '—'" icon="fa-laptop" :trend="'Scheme: WW '.$effectiveScheme->ww_weight.'% · PT '.$effectiveScheme->pt_weight.'% · QA '.$effectiveScheme->qa_weight.'%'" />
    </div>

    {{-- Notice on AA Official Grades + Scheme --}}
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;padding:12px 16px;border-radius:10px;margin-bottom:18px;border:1px solid var(--dash-line, rgba(153,174,214,.2));background:var(--dash-surface-raised, rgba(59,130,246,.08));font-size:.82rem;">
        <div>
            <i class="fa-solid fa-circle-info" style="color:#60a5fa;margin-right:6px;"></i>
            Computed values are <strong>preliminary LMS grades</strong> combining F2F + Online items using
            <strong>WW {{ $effectiveScheme->ww_weight }}% · PT {{ $effectiveScheme->pt_weight }}% · QA {{ $effectiveScheme->qa_weight }}%</strong>.
            Official final grades are approved and published by Academic Affairs (AA).
        </div>
        <a href="{{ route('instructor.classes.gradebook.scheme.edit', $class) }}" class="btn btn-secondary btn-sm">
            <i class="fa-solid fa-sliders"></i> {{ $scheme ? 'Edit Scheme' : 'Configure Scheme' }}
        </a>
    </div>

    {{-- Add New F2F Assessment Form --}}
    @if($canEdit)
        <div class="user-panel" style="margin-bottom:20px;">
            <div class="user-panel-head">
                <h3><i class="fa-solid fa-plus-circle"></i> Add Face-to-Face (F2F) Assessment Item</h3>
            </div>
            <div class="user-panel-body">
                <form method="POST" action="{{ route('instructor.classes.grading.f2f.items.store', $class) }}">
                    @csrf
                    <div class="f2f-form-grid">
                        <div class="form-group">
                            <label for="f2f_title">Assessment Title</label>
                            <input id="f2f_title" name="title" type="text" class="form-control" required maxlength="255"
                                   value="{{ old('title') }}"
                                   placeholder="e.g. F2F Quiz 1, Lab Practical, Recitation, Midterm Paper Exam">
                        </div>
                        <div class="form-group">
                            <label for="f2f_component">Grading Component</label>
                            <select id="f2f_component" name="component" class="form-control" required>
                                <option value="ww" @selected(old('component', 'ww') === 'ww')>Written Works (WW)</option>
                                <option value="pt" @selected(old('component') === 'pt')>Performance Tasks (PT)</option>
                                <option value="qa" @selected(old('component') === 'qa')>Quarterly Assessment (QA)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="f2f_type">Activity Type</label>
                            <select id="f2f_type" name="item_type" class="form-control" required>
                                <option value="quiz" @selected(old('item_type', 'quiz') === 'quiz')>Quiz / Seatwork</option>
                                <option value="exam" @selected(old('item_type') === 'exam')>Written / Practical Exam</option>
                                <option value="project" @selected(old('item_type') === 'project')>Lab / Project / Output</option>
                                <option value="participation" @selected(old('item_type') === 'participation')>Recitation / Participation</option>
                                <option value="attendance" @selected(old('item_type') === 'attendance')>F2F Attendance Score</option>
                                <option value="assignment" @selected(old('item_type') === 'assignment')>Written Assignment</option>
                                <option value="other" @selected(old('item_type') === 'other')>Other F2F Activity</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="f2f_max_points">Max Points (HPS)</label>
                            <input id="f2f_max_points" name="max_points" type="number" step="0.5" min="1" max="1000"
                                   class="form-control" required value="{{ old('max_points', 20) }}">
                        </div>
                        <div class="form-group">
                            <label for="f2f_due_date">Session Date (optional)</label>
                            <input id="f2f_due_date" name="due_date" type="date" class="form-control" value="{{ old('due_date', now()->toDateString()) }}">
                        </div>
                        <div class="form-group" style="display:flex;align-items:flex-end;">
                            <button type="submit" class="btn btn-primary" style="width:100%;">
                                <i class="fa-solid fa-plus"></i> Add F2F Item
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Spreadsheet Score Matrix --}}
    <div class="user-panel">
        <div class="user-panel-head" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
            <h3><i class="fa-solid fa-table-cells"></i> Manual F2F Score Sheet &amp; Live Auto-Computation</h3>
            <input type="text" id="f2fStudentSearch" class="form-control" placeholder="Filter student name or ID..." style="max-width:260px;">
        </div>

        <div class="user-panel-body">
            @if($f2fItems->isEmpty())
                <div style="text-align:center;padding:34px 16px;opacity:.8;">
                    <i class="fa-solid fa-pen-ruler" style="font-size:2rem;margin-bottom:10px;opacity:.5;"></i>
                    <p style="margin:0 0 6px;font-weight:600;">No Face-to-Face (F2F) assessment items yet.</p>
                    <p style="margin:0;font-size:.84rem;">Add your first F2F quiz, recitation, lab practical, or written exam above to start encoding scores.</p>
                </div>
            @else
                {{-- Manage F2F items strip (separate from score form to avoid nested forms) --}}
                @if($canEdit)
                    <div class="f2f-item-strip">
                        @foreach($f2fItems as $item)
                            <div class="f2f-item-pill">
                                <span>
                                    <strong>{{ $item->title }}</strong>
                                    <small>{{ strtoupper((string) $item->component) }} · {{ rtrim(rtrim(number_format((float) $item->max_points, 2), '0'), '.') }} pts</small>
                                </span>
                                <form method="POST" action="{{ route('instructor.classes.grading.f2f.items.destroy', [$class, $item]) }}"
                                      onsubmit="return confirm('Remove F2F item \"{{ addslashes($item->title) }}\"?');" style="margin:0;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="f2f-pill-del" title="Remove F2F item" aria-label="Remove {{ $item->title }}">
                                        <i class="fa-solid fa-xmark"></i>
                                    </button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                @endif

                <form method="POST" action="{{ route('instructor.classes.grading.f2f.scores.save', $class) }}" id="f2fMatrixForm">
                    @csrf
                    <input type="hidden" name="recompute_sheet" id="recomputeSheetInput" value="0">

                    <div class="table-responsive" style="overflow-x:auto;">
                        <table class="table f2f-matrix-table" id="f2fMatrixTable">
                            <thead>
                                <tr>
                                    <th class="f2f-sticky-col">Student</th>
                                    @foreach($f2fItems as $item)
                                        <th style="min-width:138px;">
                                            <div style="font-weight:700;font-size:.82rem;">{{ $item->title }}</div>
                                            <div style="font-size:.7rem;opacity:.75;">
                                                <span class="f2f-comp-badge f2f-comp-{{ $item->component }}">{{ strtoupper((string) $item->component) }}</span>
                                                HPS: {{ rtrim(rtrim(number_format((float) $item->max_points, 2), '0'), '.') }}
                                            </div>
                                        </th>
                                    @endforeach
                                    <th class="f2f-calc-col">F2F %</th>
                                    <th class="f2f-calc-col">Online %</th>
                                    <th class="f2f-calc-col">WW %</th>
                                    <th class="f2f-calc-col">PT %</th>
                                    <th class="f2f-calc-col">QA %</th>
                                    <th class="f2f-calc-col">Preliminary</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($enrollments as $enrollment)
                                    @php
                                        $student = $enrollment->student;
                                        $sid = $enrollment->student_id;
                                        $sGrades = $gradesByStudent->get($sid, collect());
                                        $calc = $computed[$sid] ?? [];
                                        $f2fPct = $calc['modality_breakdown']['f2f']['percent'] ?? null;
                                        $onlinePct = $calc['modality_breakdown']['online']['percent'] ?? null;
                                        $prelim = $calc['provisional_grade'] ?? ($calc['final_grade'] ?? null);
                                        $fullName = $student?->full_name ?: ($student?->name ?? 'Student #'.$sid);
                                    @endphp
                                    <tr class="f2f-student-row"
                                        data-student-id="{{ $sid }}"
                                        data-search="{{ strtolower($fullName.' '.($student?->identifier ?? '')) }}">
                                        <td class="f2f-sticky-col">
                                            <div style="font-weight:600;font-size:.85rem;">{{ $fullName }}</div>
                                            <div style="font-size:.72rem;opacity:.7;">{{ $student?->identifier ?? 'ID #'.$sid }}</div>
                                        </td>

                                        @foreach($f2fItems as $item)
                                            @php
                                                $grade = $sGrades->get($item->id);
                                                $statusVal = $grade?->status ?? 'graded';
                                                $pointsVal = ($grade && $grade->points !== null) ? rtrim(rtrim(number_format((float) $grade->points, 2, '.', ''), '0'), '.') : '';
                                            @endphp
                                            <td>
                                                <div class="f2f-cell">
                                                    <input type="number"
                                                           name="scores[{{ $sid }}][{{ $item->id }}]"
                                                           value="{{ old("scores.{$sid}.{$item->id}", $pointsVal) }}"
                                                           step="0.5"
                                                           min="0"
                                                           max="{{ (float) $item->max_points }}"
                                                           data-student="{{ $sid }}"
                                                           data-item="{{ $item->id }}"
                                                           data-component="{{ $item->component }}"
                                                           data-max="{{ (float) $item->max_points }}"
                                                           class="form-control f2f-score-input"
                                                           placeholder="0–{{ rtrim(rtrim(number_format((float) $item->max_points, 2), '0'), '.') }}"
                                                           @disabled(! $canEdit || $statusVal !== 'graded')>
                                                    <select name="statuses[{{ $sid }}][{{ $item->id }}]"
                                                            data-student="{{ $sid }}"
                                                            data-item="{{ $item->id }}"
                                                            class="f2f-status-select"
                                                            @disabled(! $canEdit)>
                                                        <option value="graded" @selected($statusVal === 'graded')>Score</option>
                                                        <option value="excused" @selected($statusVal === 'excused')>Excused</option>
                                                        <option value="missing" @selected($statusVal === 'missing')>Missing</option>
                                                    </select>
                                                </div>
                                            </td>
                                        @endforeach

                                        <td class="f2f-calc-col"><strong data-live-f2f="{{ $sid }}">{{ $f2fPct !== null ? number_format($f2fPct, 1).'%' : '—' }}</strong></td>
                                        <td class="f2f-calc-col">{{ $onlinePct !== null ? number_format($onlinePct, 1).'%' : '—' }}</td>
                                        <td class="f2f-calc-col" data-live-ww="{{ $sid }}">{{ isset($calc['ww_percent']) && $calc['ww_percent'] !== null ? number_format($calc['ww_percent'], 1).'%' : '—' }}</td>
                                        <td class="f2f-calc-col" data-live-pt="{{ $sid }}">{{ isset($calc['pt_percent']) && $calc['pt_percent'] !== null ? number_format($calc['pt_percent'], 1).'%' : '—' }}</td>
                                        <td class="f2f-calc-col" data-live-qa="{{ $sid }}">{{ isset($calc['qa_percent']) && $calc['qa_percent'] !== null ? number_format($calc['qa_percent'], 1).'%' : '—' }}</td>
                                        <td class="f2f-calc-col">
                                            <span class="f2f-prelim-pill" data-live-prelim="{{ $sid }}">
                                                {{ $prelim !== null ? number_format($prelim, 2) : '—' }}
                                            </span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ $f2fItems->count() + 7 }}" style="text-align:center;padding:24px;opacity:.75;">
                                            No active enrolled students in this class yet.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if($canEdit && $enrollments->isNotEmpty())
                        <div style="display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap;margin-top:16px;">
                            <button type="submit" class="btn btn-secondary" onclick="document.getElementById('recomputeSheetInput').value='0';">
                                <i class="fa-solid fa-floppy-disk"></i> Save F2F Scores
                            </button>
                            <button type="submit" class="btn btn-primary" onclick="document.getElementById('recomputeSheetInput').value='1';">
                                <i class="fa-solid fa-calculator"></i> Save &amp; Compute Grade Sheet
                            </button>
                        </div>
                    @endif
                </form>
            @endif
        </div>
    </div>
</div>

<script>
(function () {
    const searchInput = document.getElementById('f2fStudentSearch');
    const table = document.getElementById('f2fMatrixTable');
    if (!table) return;

    const weights = {
        ww: {{ (float) $effectiveScheme->ww_weight }},
        pt: {{ (float) $effectiveScheme->pt_weight }},
        qa: {{ (float) $effectiveScheme->qa_weight }},
    };
    const nonF2fBase = @json($nonF2fBase);

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            const q = searchInput.value.trim().toLowerCase();
            table.querySelectorAll('.f2f-student-row').forEach(function (tr) {
                tr.style.display = (!q || (tr.dataset.search || '').includes(q)) ? '' : 'none';
            });
        });
    }

    function recalcRow(sid) {
        const row = table.querySelector('.f2f-student-row[data-student-id="' + sid + '"]');
        if (!row) return;

        const base = nonF2fBase[sid] || {
            ww: { earned: 0, possible: 0 },
            pt: { earned: 0, possible: 0 },
            qa: { earned: 0, possible: 0 },
        };

        const totals = {
            ww: { earned: Number(base.ww?.earned || 0), possible: Number(base.ww?.possible || 0) },
            pt: { earned: Number(base.pt?.earned || 0), possible: Number(base.pt?.possible || 0) },
            qa: { earned: Number(base.qa?.earned || 0), possible: Number(base.qa?.possible || 0) },
        };

        let f2fEarned = 0;
        let f2fPossible = 0;

        row.querySelectorAll('.f2f-score-input').forEach(function (inp) {
            const itemId = inp.dataset.item;
            const comp = inp.dataset.component || 'ww';
            const maxPts = Number(inp.dataset.max || 0);
            const sel = row.querySelector('.f2f-status-select[data-item="' + itemId + '"]');
            const status = sel ? sel.value : 'graded';

            const valStr = inp.value.trim();
            const val = valStr === '' ? null : Number(valStr);
            const invalid = status === 'graded' && val !== null && (isNaN(val) || val < 0 || val > maxPts);
            inp.classList.toggle('is-invalid', invalid);

            if (status === 'graded' && val !== null && !invalid && maxPts > 0) {
                f2fEarned += val;
                f2fPossible += maxPts;
                if (totals[comp]) {
                    totals[comp].earned += val;
                    totals[comp].possible += maxPts;
                }
            }
        });

        const f2fEl = row.querySelector('[data-live-f2f="' + sid + '"]');
        if (f2fEl) f2fEl.textContent = f2fPossible > 0 ? ((f2fEarned / f2fPossible) * 100).toFixed(1) + '%' : '—';

        let weightedSum = 0;
        let effectiveWeight = 0;

        ['ww', 'pt', 'qa'].forEach(function (c) {
            const el = row.querySelector('[data-live-' + c + '="' + sid + '"]');
            const pct = totals[c].possible > 0 ? (totals[c].earned / totals[c].possible) * 100 : null;
            if (el) el.textContent = pct !== null ? pct.toFixed(1) + '%' : '—';
            if (pct !== null && weights[c] > 0) {
                weightedSum += pct * (weights[c] / 100);
                effectiveWeight += weights[c];
            }
        });

        const prelimEl = row.querySelector('[data-live-prelim="' + sid + '"]');
        if (prelimEl) {
            prelimEl.textContent = effectiveWeight > 0
                ? (weightedSum / (effectiveWeight / 100)).toFixed(2)
                : '—';
        }
    }

    table.addEventListener('input', function (e) {
        if (e.target.classList.contains('f2f-score-input')) {
            recalcRow(e.target.dataset.student);
        }
    });

    table.addEventListener('change', function (e) {
        if (e.target.classList.contains('f2f-status-select')) {
            const sid = e.target.dataset.student;
            const itemId = e.target.dataset.item;
            const inp = table.querySelector('.f2f-score-input[data-student="' + sid + '"][data-item="' + itemId + '"]');
            if (inp) {
                const isScored = e.target.value === 'graded';
                inp.disabled = !isScored;
                if (!isScored) inp.value = '';
            }
            recalcRow(sid);
        }
    });
})();
</script>

<style>
.f2f-form-grid {
    display: grid;
    grid-template-columns: 2fr 1.2fr 1.2fr .8fr 1fr 1fr;
    gap: 10px;
}
.f2f-item-strip {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 14px;
}
.f2f-item-pill {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 5px 10px;
    border-radius: 999px;
    font-size: .76rem;
    background: var(--dash-surface-raised, rgba(59,130,246,.12));
    border: 1px solid var(--dash-line, rgba(153,174,214,.22));
}
.f2f-item-pill small { opacity: .75; margin-left: 4px; }
.f2f-pill-del {
    background: none;
    border: none;
    color: #ef4444;
    cursor: pointer;
    padding: 0 3px;
    font-size: .8rem;
}
.f2f-matrix-table th, .f2f-matrix-table td { vertical-align: middle; }
.f2f-sticky-col {
    position: sticky;
    left: 0;
    z-index: 2;
    min-width: 190px;
    background: var(--dash-surface, #151c2c);
}
body.light-mode .f2f-sticky-col { background: #ffffff; }
.f2f-cell { display: flex; flex-direction: column; gap: 4px; }
.f2f-score-input {
    width: 112px;
    padding: 5px 8px;
    font-size: .84rem;
    font-weight: 600;
}
.f2f-score-input.is-invalid { border-color: #ef4444 !important; background: rgba(239,68,68,.12) !important; }
.f2f-status-select {
    width: 112px;
    padding: 2px 6px;
    font-size: .7rem;
    border-radius: 6px;
    border: 1px solid var(--dash-line, rgba(153,174,214,.22));
    background: transparent;
    color: inherit;
    opacity: .85;
}
.f2f-comp-badge {
    display: inline-block;
    padding: 1px 6px;
    border-radius: 999px;
    font-weight: 700;
    font-size: .64rem;
    margin-right: 4px;
}
.f2f-comp-ww { background: rgba(59,130,246,.18); color: #60a5fa; }
.f2f-comp-pt { background: rgba(16,185,129,.18); color: #10b981; }
.f2f-comp-qa { background: rgba(245,158,11,.18); color: #f59e0b; }
.f2f-calc-col { text-align: center; white-space: nowrap; font-size: .83rem; }
.f2f-prelim-pill {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 999px;
    font-weight: 700;
    background: rgba(37,99,235,.16);
    color: #60a5fa;
}
body.light-mode .f2f-prelim-pill { background: #eff6ff; color: #1d4ed8; }
@media (max-width: 1100px) { .f2f-form-grid { grid-template-columns: repeat(2, 1fr); } }
@media (max-width: 640px) { .f2f-form-grid { grid-template-columns: 1fr; } }
</style>
@endsection
