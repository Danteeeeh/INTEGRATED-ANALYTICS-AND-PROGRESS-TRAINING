@extends('layouts.student')

@section('title', 'Train Your AI')
@php
    $activeNav = 'ai_trainer';
    $aiStats = $stats ?? [];
    $prefs = $model->study_preferences ?? [];
    $prediction = $prediction ?? [];
    $drivers = $prediction['drivers'] ?? [];
    $recommendations = $prediction['recommendations'] ?? [];
    $status = $prediction['status'] ?? 'insufficient_data';
    $readiness = (float) ($prediction['readiness_percent'] ?? 0);
    $coverage = (int) ($prediction['data_coverage'] ?? 0);
    $featureDefaults = $currentFeatures ?? [];
    $evidence = $prediction['evidence'] ?? [];
    $evidenceChips = array_filter([
        ['label' => 'Active classes', 'value' => $evidence['active_classes'] ?? null, 'icon' => 'fa-chalkboard-user'],
        ['label' => 'Quiz attempts', 'value' => $evidence['quiz_attempts'] ?? null, 'icon' => 'fa-clipboard-check'],
        ['label' => 'Exam attempts', 'value' => $evidence['exam_attempts'] ?? null, 'icon' => 'fa-file-lines'],
        ['label' => 'Released grades', 'value' => $evidence['released_grades'] ?? null, 'icon' => 'fa-star-half-stroke'],
        ['label' => 'Published assignments', 'value' => $evidence['published_assignments'] ?? null, 'icon' => 'fa-file-pen'],
        ['label' => 'Attendance records', 'value' => $evidence['attendance_records'] ?? null, 'icon' => 'fa-calendar-check'],
        ['label' => 'Lesson minutes', 'value' => $evidence['lesson_minutes'] ?? null, 'icon' => 'fa-clock'],
    ], fn (array $chip): bool => $chip['value'] !== null);
@endphp

@section('page-title-bar')
<div class="page-title-bar">
    <h2 class="page-title"><i class="fa-solid fa-sliders"></i> Train Your AI</h2>
    <div class="page-actions">
        <span class="ai-engine-chip"><i class="fa-solid fa-shield-halved"></i> Rule-based · no ML</span>
    </div>
</div>
@endsection

@section('content')
<div class="learning-shell ai-trainer-page">
    <x-user-page-header
        title="Train Your AI"
        subtitle="Teach your study assistant with your own notes and check-ins. Every answer is scored by a fixed rule book — no machine learning is trained."
        icon="fa-sliders"
        kicker="Your personal study profile"
    >
        <x-slot name="meta">
            <span><i class="fa-solid fa-microchip"></i> Engine v{{ $aiStats['rule_version'] ?? \App\Services\StudentAiTrainerService::RULE_VERSION }}</span>
            <span>·</span>
            <span>{{ $aiStats['checkins'] ?? 0 }} check-in{{ ($aiStats['checkins'] ?? 0) === 1 ? '' : 's' }}</span>
            <span>·</span>
            <span>{{ $aiStats['knowledge'] ?? 0 }} stud{{ ($aiStats['knowledge'] ?? 0) === 1 ? 'y note' : 'y notes' }}</span>
        </x-slot>
        <x-slot name="actions">
            <form method="POST" action="{{ route('student.ai-trainer.train') }}">
                @csrf
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-rotate"></i> Recalculate profile
                </button>
            </form>
            <a href="{{ route('student.assistant.index') }}" class="btn btn-secondary">
                <i class="fa-solid fa-robot"></i> Study Assistant
            </a>
        </x-slot>
    </x-user-page-header>

    <div class="ai-notice">
        <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
        <div>
            <strong>Deterministic by design, live data by default.</strong>
            Readiness is computed from six LMS signals against fixed point bands. The values come from your actual quiz/exam attempts, submissions, course progress, attendance records, and lesson activity — not placeholder data. Missing signals are excluded from the score, and the same inputs always produce the same result. Check-ins measure rule agreement; they do not train weights.
        </div>
    </div>

    <div class="ai-summary-grid">
        <section class="user-panel ai-readiness-panel ai-status-{{ $status }}" aria-labelledby="ai-readiness-title">
            <div class="user-panel-head">
                <h3 id="ai-readiness-title"><i class="fa-solid fa-gauge-high"></i> Rule-based readiness</h3>
                <span class="ai-status-pill">{{ $prediction['label'] ?? 'BUILDING A BASELINE' }}</span>
            </div>
            <div class="ai-readiness-body">
                <div class="ai-gauge" style="--ai-score: {{ $status === 'insufficient_data' ? 0 : max(0, min(100, $readiness)) }}%" role="img" aria-label="{{ $status === 'insufficient_data' ? 'Not enough signals to score readiness yet' : 'Readiness '.$readiness.' percent' }}">
                    <span>
                        <strong>{{ $status === 'insufficient_data' ? '—' : number_format($readiness, 1).'%' }}</strong>
                        <small>readiness</small>
                    </span>
                </div>
                <div class="ai-readiness-copy">
                    <p>{{ $prediction['summary'] ?? 'Complete a learning activity to activate more rules.' }}</p>
                    <div class="ai-meta-grid">
                        <div><span>Signal coverage</span><strong>{{ $coverage }}%</strong></div>
                        <div><span>Rule agreement</span><strong>{{ $aiStats['agreement'] === null ? 'Not measured' : number_format((float) $aiStats['agreement'], 1).'%' }}</strong></div>
                        <div><span>Last recalculated</span><strong>{{ $aiStats['last_calibrated_at']?->format('M j, Y g:i A') ?? 'Not yet' }}</strong></div>
                    </div>
                    @if(!empty($prediction['top_gap']))
                        <div class="ai-top-gap">
                            <i class="fa-solid {{ $prediction['top_gap']['icon'] ?? 'fa-lightbulb' }}"></i>
                            <div>
                                <strong>Biggest opportunity: {{ $prediction['top_gap']['label'] }}</strong>
                                <span>{{ $prediction['top_gap']['rule'] }} · {{ number_format($prediction['top_gap']['awarded'], 1) }} of {{ number_format($prediction['top_gap']['weight'], 0) }} points</span>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </section>

        <section class="user-panel ai-recommend-panel" aria-labelledby="ai-recommend-title">
            <div class="user-panel-head">
                <h3 id="ai-recommend-title"><i class="fa-solid fa-route"></i> Next steps</h3>
                <span class="ai-chip">{{ count($recommendations) }} rule{{ count($recommendations) === 1 ? '' : 's' }}</span>
            </div>
            <div class="user-panel-body">
                @forelse($recommendations as $recommendation)
                    <div class="ai-recommendation">
                        <span><i class="fa-solid {{ $recommendation['icon'] ?? 'fa-lightbulb' }}"></i></span>
                        <div>
                            <strong>{{ $recommendation['title'] }}</strong>
                            <small>{{ $recommendation['detail'] }}</small>
                        </div>
                    </div>
                @empty
                    <p class="ai-muted">No recommendations yet. Complete an activity or add a check-in.</p>
                @endforelse
            </div>
        </section>
    </div>

    <section class="user-panel" aria-labelledby="ai-rules-title">
        <div class="user-panel-head">
            <h3 id="ai-rules-title"><i class="fa-solid fa-table-list"></i> Signal breakdown &amp; rule book</h3>
            <span class="ai-chip">Total weight 100 points</span>
        </div>
        <div class="ai-evidence-strip" aria-label="Live records used in this score">
            <span class="ai-evidence-lead"><i class="fa-solid fa-database"></i> Live LMS records behind this score</span>
            @foreach($evidenceChips as $chip)
                <span class="ai-evidence-chip">
                    <i class="fa-solid {{ $chip['icon'] }}"></i>
                    {{ $chip['label'] }}: <strong>{{ number_format((int) $chip['value']) }}</strong>
                </span>
            @endforeach
        </div>
        <div class="user-table-wrap">
            <table class="table ai-rules-table">
                <thead>
                    <tr>
                        <th>Signal</th>
                        <th>Your value</th>
                        <th>Weight</th>
                        <th>Rule applied</th>
                        <th>Points</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($drivers as $driver)
                        <tr class="{{ $driver['available'] ? '' : 'ai-row-muted' }}">
                            <td>
                                <span class="ai-signal-name"><i class="fa-solid {{ $driver['icon'] }}"></i> {{ $driver['label'] }}</span>
                                @if(!empty($driver['source']))
                                    <span class="ai-signal-source">{{ $driver['source'] }}</span>
                                @endif
                            </td>
                            <td>{{ number_format((float) $driver['value'], $driver['unit'] === ' days' ? 0 : 1) }}{{ $driver['unit'] }}</td>
                            <td>{{ number_format((float) $driver['weight'], 0) }}</td>
                            <td>{{ $driver['rule'] }}</td>
                            <td>{{ number_format((float) $driver['awarded'], 1) }}</td>
                            <td>
                                @if($driver['available'])
                                    <span class="ai-signal-status ai-signal-{{ $driver['status'] }}">{{ ucfirst($driver['status']) }}</span>
                                @else
                                    <span class="ai-signal-status ai-signal-unknown">No data</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="user-panel-body ai-rule-details">
            <details>
                <summary><i class="fa-solid fa-book"></i> View the fixed score bands</summary>
                <div class="ai-band-grid">
                    @foreach($featureMeta as $key => $meta)
                        <div class="ai-band-card">
                            <strong>{{ $meta['label'] }} · {{ number_format((float) $meta['weight'], 0) }} pts</strong>
                            <ul>
                                @foreach(($ruleBook[$key] ?? []) as $band)
                                    <li><span>{{ $band[3] }}</span><b>{{ number_format((float) $meta['weight'] * (float) $band[1], 1) }} pts</b></li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            </details>
        </div>
    </section>

    <div class="ai-two-col">
        <section class="user-panel" aria-labelledby="ai-checkin-title">
            <div class="user-panel-head">
                <h3 id="ai-checkin-title"><i class="fa-solid fa-clipboard-list"></i> Add a study check-in</h3>
                <span class="ai-chip">Rule agreement</span>
            </div>
            <div class="user-panel-body">
                <p class="ai-muted">A check-in is a snapshot of your study week. It never changes the rules; it only lets the page report how often the rules agree with your own “on track” or “needs support” label.</p>
                <form method="POST" action="{{ route('student.ai-trainer.samples.store') }}" class="ai-form">
                    @csrf
                    <div class="ai-form-grid">
                        <div class="form-group">
                            <label for="checkin-course">Course (optional)</label>
                            <select id="checkin-course" name="course_id" class="form-control">
                                <option value="">All / general</option>
                                @foreach($courses as $course)
                                    <option value="{{ $course->id }}" @selected((string) old('course_id') === (string) $course->id)>{{ $course->code }} — {{ $course->title }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="checkin-label">Your outcome label</label>
                            <select id="checkin-label" name="outcome_label" class="form-control" required>
                                <option value="1" @selected(old('outcome_label', '1') === '1')>On track / passed</option>
                                <option value="0" @selected(old('outcome_label') === '0')>Needs support</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="checkin-quiz">Quiz &amp; exam average (%)</label>
                            <input id="checkin-quiz" type="number" step="0.01" min="0" max="100" name="quiz_score" class="form-control" value="{{ old('quiz_score', $featureDefaults['quiz_score'] ?? 0) }}" required>
                        </div>
                        <div class="form-group">
                            <label for="checkin-assignment">Assignment completion (%)</label>
                            <input id="checkin-assignment" type="number" step="0.01" min="0" max="100" name="assignment_rate" class="form-control" value="{{ old('assignment_rate', $featureDefaults['assignment_rate'] ?? 0) }}" required>
                        </div>
                        <div class="form-group">
                            <label for="checkin-progress">Lesson progress (%)</label>
                            <input id="checkin-progress" type="number" step="0.01" min="0" max="100" name="lesson_progress" class="form-control" value="{{ old('lesson_progress', $featureDefaults['lesson_progress'] ?? 0) }}" required>
                        </div>
                        <div class="form-group">
                            <label for="checkin-streak">Learning streak (days)</label>
                            <input id="checkin-streak" type="number" step="1" min="0" max="365" name="study_streak" class="form-control" value="{{ old('study_streak', (int) ($featureDefaults['study_streak'] ?? 0)) }}" required>
                        </div>
                        <div class="form-group">
                            <label for="checkin-attendance">Attendance rate (%)</label>
                            <input id="checkin-attendance" type="number" step="0.01" min="0" max="100" name="attendance_rate" class="form-control" value="{{ old('attendance_rate', $featureDefaults['attendance_rate'] ?? 0) }}" required>
                        </div>
                        <div class="form-group">
                            <label for="checkin-hours">Study hours</label>
                            <input id="checkin-hours" type="number" step="0.01" min="0" max="20" name="study_hours" class="form-control" value="{{ old('study_hours', $featureDefaults['study_hours'] ?? 0) }}" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="checkin-notes">Notes (optional)</label>
                        <input id="checkin-notes" type="text" maxlength="500" name="notes" class="form-control" value="{{ old('notes') }}" placeholder="What happened this week?">
                    </div>
                    <div class="ai-form-actions">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Save check-in</button>
                    </div>
                </form>
            </div>

            <div class="user-table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Course</th>
                            <th>Quiz</th>
                            <th>Assign.</th>
                            <th>Progress</th>
                            <th>Streak</th>
                            <th>Attend.</th>
                            <th>Hours</th>
                            <th>Label</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($samples as $sample)
                            <tr>
                                <td>{{ $sample->created_at?->format('M j, Y') }}</td>
                                <td>{{ $sample->course?->code ?? 'General' }}</td>
                                <td>{{ number_format((float) $sample->quiz_score, 1) }}%</td>
                                <td>{{ number_format((float) $sample->assignment_rate, 1) }}%</td>
                                <td>{{ number_format((float) $sample->lesson_progress, 1) }}%</td>
                                <td>{{ $sample->study_streak }}d</td>
                                <td>{{ number_format((float) $sample->attendance_rate, 1) }}%</td>
                                <td>{{ number_format((float) $sample->study_hours, 1) }}</td>
                                <td>
                                    <span class="ai-signal-status {{ $sample->outcome_label ? 'ai-signal-good' : 'ai-signal-risk' }}">
                                        {{ $sample->outcome_label ? 'On track' : 'Needs support' }}
                                    </span>
                                </td>
                                <td>
                                    <form method="POST" action="{{ route('student.ai-trainer.samples.destroy', $sample) }}" onsubmit="return confirm('Remove this check-in?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-secondary" aria-label="Remove check-in #{{ $sample->id }}"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="ai-empty-cell">No check-ins yet. Add your first one above.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="user-panel" aria-labelledby="ai-knowledge-title">
            <div class="user-panel-head">
                <h3 id="ai-knowledge-title"><i class="fa-solid fa-book-bookmark"></i> Teach your assistant a note</h3>
                <span class="ai-chip">{{ count($knowledge) }} saved</span>
            </div>
            <div class="user-panel-body">
                <p class="ai-muted">Notes are matched with deterministic keyword rules. They are only returned to you — your assistant does not call an external AI service.</p>
                <form method="POST" action="{{ route('student.ai-trainer.knowledge.store') }}" class="ai-form">
                    @csrf
                    <div class="ai-form-grid">
                        <div class="form-group">
                            <label for="note-course">Course (optional)</label>
                            <select id="note-course" name="course_id" class="form-control">
                                <option value="">All / general</option>
                                @foreach($courses as $course)
                                    <option value="{{ $course->id }}" @selected((string) old('course_id') === (string) $course->id)>{{ $course->code }} — {{ $course->title }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="note-topic">Topic</label>
                            <input id="note-topic" type="text" maxlength="150" name="topic" class="form-control" value="{{ old('topic') }}" placeholder="e.g. Photosynthesis" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="note-question">Question this note answers</label>
                        <input id="note-question" type="text" maxlength="1000" name="question" class="form-control" value="{{ old('question') }}" placeholder="What is photosynthesis?" required>
                    </div>
                    <div class="form-group">
                        <label for="note-answer">Answer</label>
                        <textarea id="note-answer" name="answer" rows="4" maxlength="3000" class="form-control" required>{{ old('answer') }}</textarea>
                    </div>
                    <div class="form-group">
                        <label for="note-keywords">Keywords (comma separated)</label>
                        <input id="note-keywords" type="text" maxlength="255" name="keywords" class="form-control" value="{{ old('keywords') }}" placeholder="photosynthesis, chlorophyll, plants">
                    </div>
                    <div class="ai-form-actions">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-book-medical"></i> Save study note</button>
                    </div>
                </form>
            </div>

            <div class="ai-note-list">
                @forelse($knowledge as $entry)
                    <article class="ai-note">
                        <div class="ai-note-head">
                            <div>
                                <span class="ai-note-topic">{{ $entry->topic }}</span>
                                <span class="ai-note-meta">{{ $entry->course?->code ?? 'General' }} · {{ $entry->hit_count }} hit{{ $entry->hit_count === 1 ? '' : 's' }}</span>
                            </div>
                            <form method="POST" action="{{ route('student.ai-trainer.knowledge.destroy', $entry) }}" onsubmit="return confirm('Remove this study note?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-secondary" aria-label="Remove study note"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </div>
                        <p class="ai-note-question">{{ $entry->question }}</p>
                        <p class="ai-note-answer">{{ Str::limit($entry->answer, 220) }}</p>
                        @if($entry->keywords)
                            <div class="ai-note-keywords">
                                @foreach(array_filter(array_map('trim', explode(',', $entry->keywords))) as $keyword)
                                    <span>{{ $keyword }}</span>
                                @endforeach
                            </div>
                        @endif
                    </article>
                @empty
                    <p class="ai-muted ai-pad">No study notes yet. Teach the assistant one above.</p>
                @endforelse
            </div>
        </section>
    </div>

    <div class="ai-two-col">
        <section class="user-panel" aria-labelledby="ai-preferences-title">
            <div class="user-panel-head">
                <h3 id="ai-preferences-title"><i class="fa-solid fa-sliders"></i> Assistant preferences</h3>
            </div>
            <div class="user-panel-body">
                <form method="POST" action="{{ route('student.ai-trainer.preferences.update') }}" class="ai-form">
                    @csrf
                    <div class="ai-form-grid">
                        <div class="form-group">
                            <label for="pref-language">Reply language</label>
                            <select id="pref-language" name="language" class="form-control" required>
                                <option value="auto" @selected(($prefs['language'] ?? 'auto') === 'auto')>Auto</option>
                                <option value="taglish" @selected(($prefs['language'] ?? '') === 'taglish')>Taglish</option>
                                <option value="english" @selected(($prefs['language'] ?? '') === 'english')>English</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="pref-style">Study style</label>
                            <select id="pref-style" name="study_style" class="form-control" required>
                                @foreach(['balanced' => 'Balanced', 'visual' => 'Visual', 'practice' => 'Practice', 'reading' => 'Reading'] as $value => $label)
                                    <option value="{{ $value }}" @selected(($prefs['study_style'] ?? 'balanced') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="pref-minutes">Daily study target (minutes)</label>
                            <input id="pref-minutes" type="number" min="10" max="480" name="daily_target_minutes" class="form-control" value="{{ $prefs['daily_target_minutes'] ?? 30 }}" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="pref-goal">Your goal</label>
                        <input id="pref-goal" type="text" maxlength="255" name="custom_goal" class="form-control" value="{{ $prefs['custom_goal'] ?? '' }}" placeholder="e.g. Pass my midterm and keep a 7-day streak">
                    </div>
                    <div class="ai-form-actions">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save preferences</button>
                    </div>
                </form>
            </div>
        </section>

        <section class="user-panel" aria-labelledby="ai-simulate-title">
            <div class="user-panel-head">
                <h3 id="ai-simulate-title"><i class="fa-solid fa-flask"></i> Simulate the rule book</h3>
                <span class="ai-chip">Deterministic</span>
            </div>
            <div class="user-panel-body">
                <p class="ai-muted">Change the six signals and preview the exact rule output. Nothing is saved and no model is fitted.</p>
                <form id="aiSimulateForm" class="ai-form">
                    <div class="ai-form-grid">
                        @foreach($featureMeta as $key => $meta)
                            <div class="form-group">
                                <label for="sim-{{ $key }}">{{ $meta['label'] }}</label>
                                <input id="sim-{{ $key }}" type="number" step="{{ $key === 'study_streak' ? '1' : '0.01' }}" min="0" max="{{ $meta['max'] }}" name="{{ $key }}" class="form-control" value="{{ $featureDefaults[$key] ?? 0 }}" required>
                            </div>
                        @endforeach
                    </div>
                    <div class="ai-form-actions">
                        <button type="submit" class="btn btn-secondary"><i class="fa-solid fa-play"></i> Preview readiness</button>
                    </div>
                </form>
                <div id="aiSimulateResult" class="ai-simulate-result" aria-live="polite">
                    <span class="ai-muted">Run a simulation to see the points awarded by each rule.</span>
                </div>
            </div>
        </section>
    </div>
</div>

<style>
    .ai-trainer-page { --ai-accent:#62c9f5; --ai-good:#34d399; --ai-watch:#fbbf24; --ai-risk:#fb7185; }
    .ai-engine-chip, .ai-chip, .ai-status-pill, .ai-signal-status {
        display:inline-flex; align-items:center; gap:6px; border-radius:999px;
        font-size:.64rem; font-weight:800; letter-spacing:.03em; padding:5px 10px;
    }
    .ai-engine-chip { color:var(--ai-accent); background:rgba(98,201,245,.12); border:1px solid rgba(98,201,245,.28); }
    .ai-chip { color:var(--dash-muted,#98a7c4); background:rgba(153,174,214,.08); border:1px solid var(--dash-line,rgba(153,174,214,.18)); }
    .ai-status-pill { color:#fff; background:rgba(77,143,240,.22); border:1px solid rgba(98,201,245,.35); }
    .ai-status-insufficient_data .ai-status-pill { background:rgba(98,201,245,.18); }
    .ai-status-on_track .ai-status-pill { background:rgba(52,211,153,.18); border-color:rgba(52,211,153,.4); }
    .ai-status-watch .ai-status-pill { background:rgba(251,191,36,.16); border-color:rgba(251,191,36,.38); }
    .ai-status-at_risk .ai-status-pill { background:rgba(251,113,133,.16); border-color:rgba(251,113,133,.38); }
    .ai-notice { display:flex; align-items:flex-start; gap:10px; padding:13px 16px; border:1px solid rgba(98,201,245,.28); border-radius:12px; background:rgba(77,143,240,.07); color:var(--dash-muted,#98a7c4); font-size:.76rem; line-height:1.55; }
    .ai-notice i { color:var(--ai-accent); margin-top:2px; }
    .ai-notice strong { color:var(--dash-text,#eef4ff); }
    .ai-summary-grid, .ai-two-col { display:grid; grid-template-columns:minmax(0,1.35fr) minmax(0,1fr); gap:16px; }
    .ai-readiness-body { display:flex; align-items:center; gap:20px; padding:18px; }
    .ai-gauge { display:grid; flex:0 0 auto; place-items:center; width:128px; height:128px; border-radius:50%; background:conic-gradient(var(--ai-accent) var(--ai-score), rgba(153,174,214,.16) 0); }
    .ai-status-on_track .ai-gauge { background:conic-gradient(var(--ai-good) var(--ai-score), rgba(153,174,214,.16) 0); }
    .ai-status-watch .ai-gauge { background:conic-gradient(var(--ai-watch) var(--ai-score), rgba(153,174,214,.16) 0); }
    .ai-status-at_risk .ai-gauge { background:conic-gradient(var(--ai-risk) var(--ai-score), rgba(153,174,214,.16) 0); }
    .ai-gauge > span { display:grid; place-items:center; align-content:center; width:100px; height:100px; border-radius:50%; background:var(--dash-surface,#151c2c); text-align:center; }
    .ai-gauge strong { color:var(--dash-text,#eef4ff); font-size:1.5rem; line-height:1; }
    .ai-gauge small { margin-top:4px; color:var(--dash-muted,#98a7c4); font-size:.56rem; text-transform:uppercase; letter-spacing:.06em; }
    .ai-readiness-copy { min-width:0; flex:1; }
    .ai-readiness-copy > p { margin:0 0 12px; color:var(--dash-muted,#98a7c4); font-size:.78rem; line-height:1.55; }
    .ai-meta-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:8px; }
    .ai-meta-grid > div { padding:9px 10px; border:1px solid var(--dash-line,rgba(153,174,214,.18)); border-radius:9px; background:rgba(77,143,240,.04); }
    .ai-meta-grid span { display:block; color:var(--dash-muted,#98a7c4); font-size:.58rem; text-transform:uppercase; letter-spacing:.05em; }
    .ai-meta-grid strong { display:block; margin-top:3px; color:var(--dash-text,#eef4ff); font-size:.72rem; }
    .ai-top-gap { display:flex; align-items:flex-start; gap:9px; margin-top:12px; padding:10px 11px; border:1px solid rgba(251,191,36,.25); border-radius:10px; background:rgba(251,191,36,.07); }
    .ai-top-gap i { color:var(--ai-watch); margin-top:2px; }
    .ai-top-gap div { display:flex; flex-direction:column; gap:2px; }
    .ai-top-gap strong { color:var(--dash-text,#eef4ff); font-size:.72rem; }
    .ai-top-gap span { color:var(--dash-muted,#98a7c4); font-size:.64rem; }
    .ai-recommend-panel .user-panel-body { display:flex; flex-direction:column; gap:9px; }
    .ai-recommendation { display:flex; align-items:flex-start; gap:9px; padding:10px; border:1px solid var(--dash-line,rgba(153,174,214,.18)); border-radius:10px; background:rgba(77,143,240,.035); }
    .ai-recommendation > span { display:grid; flex:0 0 auto; place-items:center; width:28px; height:28px; border-radius:8px; color:var(--ai-accent); background:rgba(98,201,245,.12); font-size:.7rem; }
    .ai-recommendation > div { display:flex; min-width:0; flex-direction:column; gap:3px; }
    .ai-recommendation strong { color:var(--dash-text,#eef4ff); font-size:.72rem; }
    .ai-recommendation small { color:var(--dash-muted,#98a7c4); font-size:.64rem; line-height:1.4; }
    .ai-muted { color:var(--dash-muted,#98a7c4); font-size:.74rem; line-height:1.55; }
    .ai-pad { padding:16px; }
    .ai-rules-table td, .ai-rules-table th { vertical-align:middle; }
    .ai-evidence-strip { display:flex; flex-wrap:wrap; align-items:center; gap:7px; padding:11px 15px; border-bottom:1px solid var(--dash-line,rgba(153,174,214,.18)); background:rgba(52,211,153,.035); }
    .ai-evidence-lead { display:inline-flex; align-items:center; gap:6px; margin-right:3px; color:var(--ai-good); font-size:.62rem; font-weight:850; letter-spacing:.04em; text-transform:uppercase; }
    .ai-evidence-chip { display:inline-flex; align-items:center; gap:5px; padding:4px 8px; border:1px solid var(--dash-line,rgba(153,174,214,.18)); border-radius:999px; color:var(--dash-muted,#98a7c4); font-size:.6rem; }
    .ai-evidence-chip i { color:var(--ai-good); }
    .ai-evidence-chip strong { color:var(--dash-text,#eef4ff); font-size:.62rem; }
    .ai-signal-source { display:block; max-width:270px; margin-top:3px; color:var(--dash-muted,#98a7c4); font-size:.56rem; line-height:1.35; white-space:normal; }
    .ai-signal-name { display:inline-flex; align-items:center; gap:7px; font-weight:700; color:var(--dash-text,#eef4ff); white-space:nowrap; }
    .ai-signal-name i { color:var(--ai-accent); }
    .ai-row-muted { opacity:.62; }
    .ai-signal-good { color:var(--ai-good); background:rgba(52,211,153,.12); border:1px solid rgba(52,211,153,.26); }
    .ai-signal-watch { color:var(--ai-watch); background:rgba(251,191,36,.12); border:1px solid rgba(251,191,36,.26); }
    .ai-signal-risk { color:var(--ai-risk); background:rgba(251,113,133,.12); border:1px solid rgba(251,113,133,.26); }
    .ai-signal-unknown { color:var(--dash-muted,#98a7c4); background:rgba(153,174,214,.08); border:1px solid var(--dash-line,rgba(153,174,214,.18)); }
    .ai-rule-details { padding-top:0; }
    .ai-rule-details summary { cursor:pointer; color:var(--ai-accent); font-size:.74rem; font-weight:750; }
    .ai-band-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:10px; margin-top:12px; }
    .ai-band-card { padding:11px; border:1px solid var(--dash-line,rgba(153,174,214,.18)); border-radius:10px; background:rgba(77,143,240,.03); }
    .ai-band-card strong { display:block; margin-bottom:7px; color:var(--dash-text,#eef4ff); font-size:.7rem; }
    .ai-band-card ul { display:flex; flex-direction:column; gap:5px; margin:0; padding:0; list-style:none; }
    .ai-band-card li { display:flex; justify-content:space-between; gap:8px; color:var(--dash-muted,#98a7c4); font-size:.62rem; }
    .ai-band-card b { color:var(--ai-accent); white-space:nowrap; }
    .ai-form { display:flex; flex-direction:column; gap:11px; }
    .ai-form-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:10px; }
    .ai-form-actions { display:flex; justify-content:flex-end; }
    .ai-form-actions .btn { display:inline-flex; align-items:center; gap:7px; }
    .ai-empty-cell { padding:24px 14px !important; text-align:center; color:var(--dash-muted,#98a7c4); }
    .ai-note-list { display:flex; flex-direction:column; gap:9px; padding:0 15px 15px; }
    .ai-note { padding:11px; border:1px solid var(--dash-line,rgba(153,174,214,.18)); border-radius:10px; background:rgba(77,143,240,.03); }
    .ai-note-head { display:flex; align-items:flex-start; justify-content:space-between; gap:10px; }
    .ai-note-topic { display:block; color:var(--dash-text,#eef4ff); font-size:.75rem; font-weight:800; }
    .ai-note-meta { display:block; margin-top:3px; color:var(--dash-muted,#98a7c4); font-size:.6rem; }
    .ai-note-question { margin:8px 0 3px; color:var(--dash-text,#eef4ff); font-size:.7rem; font-weight:700; }
    .ai-note-answer { margin:0; color:var(--dash-muted,#98a7c4); font-size:.66rem; line-height:1.45; }
    .ai-note-keywords { display:flex; flex-wrap:wrap; gap:5px; margin-top:8px; }
    .ai-note-keywords span { padding:2px 7px; border-radius:999px; color:var(--ai-accent); background:rgba(98,201,245,.1); font-size:.56rem; font-weight:700; }
    .ai-simulate-result { margin-top:12px; padding:12px; border:1px dashed var(--dash-line,rgba(153,174,214,.24)); border-radius:10px; }
    .ai-simulate-score { display:flex; align-items:center; justify-content:space-between; gap:10px; margin-bottom:9px; }
    .ai-simulate-score strong { color:var(--dash-text,#eef4ff); font-size:1rem; }
    .ai-simulate-score span { color:var(--ai-accent); font-size:.68rem; font-weight:800; }
    .ai-simulate-row { display:flex; align-items:center; justify-content:space-between; gap:10px; padding:5px 0; border-top:1px solid rgba(153,174,214,.08); color:var(--dash-muted,#98a7c4); font-size:.64rem; }
    .ai-simulate-row b { color:var(--dash-text,#eef4ff); font-size:.64rem; white-space:nowrap; }
    body.light-mode .ai-gauge > span { background:#fff; }
    body.light-mode .ai-gauge strong, body.light-mode .ai-top-gap strong { color:#16233c; }
    @media (max-width:1100px) {
        .ai-summary-grid, .ai-two-col { grid-template-columns:1fr; }
        .ai-band-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
    }
    @media (max-width:720px) {
        .ai-readiness-body { align-items:flex-start; flex-direction:column; }
        .ai-meta-grid, .ai-form-grid { grid-template-columns:1fr; }
        .ai-band-grid { grid-template-columns:1fr; }
    }
</style>

<script>
    (function () {
        const form = document.getElementById('aiSimulateForm');
        const result = document.getElementById('aiSimulateResult');
        if (!form || !result) return;

        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const endpoint = @json(route('student.ai-trainer.simulate'));

        function row(label, value, extra) {
            return '<div class="ai-simulate-row"><span>' + label + '</span><b>' + value + (extra ? ' · ' + extra : '') + '</b></div>';
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            const button = form.querySelector('button[type="submit"]');
            const original = button ? button.innerHTML : '';
            if (button) {
                button.disabled = true;
                button.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Calculating...';
            }

            const payload = {};
            new FormData(form).forEach(function (value, key) { payload[key] = value; });

            fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': csrf,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(payload)
            })
            .then(function (response) {
                if (!response.ok) throw new Error('HTTP ' + response.status);
                return response.json();
            })
            .then(function (data) {
                const prediction = data.prediction || {};
                const drivers = prediction.drivers || [];
                let html = '<div class="ai-simulate-score"><strong>' + Number(prediction.readiness_percent || 0).toFixed(1) + '% readiness</strong><span>' + (prediction.label || '') + ' · ' + Number(prediction.data_coverage || 0) + '% coverage</span></div>';
                drivers.forEach(function (driver) {
                    html += row(driver.label, Number(driver.awarded).toFixed(1) + ' / ' + Number(driver.weight).toFixed(0) + ' pts', driver.rule);
                });
                result.innerHTML = html;
            })
            .catch(function (error) {
                console.error('AI simulation failed:', error);
                result.innerHTML = '<span class="ai-muted">Simulation failed. Please try again.</span>';
            })
            .finally(function () {
                if (button) {
                    button.disabled = false;
                    button.innerHTML = original;
                }
            });
        });
    })();
</script>
@endsection
