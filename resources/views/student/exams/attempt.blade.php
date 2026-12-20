@extends('layouts.student')

@section('title', 'Exam Attempt')
@php
    $activeNav = 'exams';
    $pageTitle = 'Taking Exam';
    $pageIcon = '<i class="fa-solid fa-file-signature"></i>';
    $questionCount = $inProgress->answers->count();
    $choiceLetters = range('A', 'Z');
@endphp

@section('content')
<div class="assess-shell" id="examContainer">
    <div class="assess-workspace-inner">
        {{-- Sticky Command Header --}}
        <header class="assess-topbar">
            <div class="assess-topbar-left">
                <div class="assess-title-group">
                    <div class="assess-title-row">
                        <span class="assess-type-badge is-exam"><i class="fa-solid fa-file-signature"></i> Exam</span>
                        <h1>{{ $exam->title }}</h1>
                    </div>
                    <div class="assess-subtitle">
                        <span><i class="fa-solid fa-book"></i> {{ $course->code ?? $course->title }}</span>
                        <span>·</span>
                        <span><i class="fa-solid fa-list-ol"></i> {{ $questionCount }} {{ \Illuminate\Support\Str::plural('Question', $questionCount) }}</span>
                        <span>·</span>
                        <span><i class="fa-solid fa-rotate-right"></i> Attempt {{ $inProgress->attempt_number }}</span>
                    </div>
                </div>
            </div>

            <div class="assess-topbar-controls">
                <span class="assess-autosave-pill" id="autoSaveWarning">
                    <i class="fa-solid fa-cloud-check"></i>
                    <span id="autoSaveLabel">Auto-save ready</span>
                </span>

                <div class="assess-progress-box">
                    <div class="assess-progress-top">
                        <span>Progress</span>
                        <strong id="progress">0/{{ $questionCount }}</strong>
                    </div>
                    <div class="assess-progress-track">
                        <div class="assess-progress-fill" id="progressBarFill"></div>
                    </div>
                </div>

                @if($exam->duration_minutes)
                    <div class="assess-timer normal" id="timerBox">
                        <div class="assess-timer-top">
                            <span class="assess-timer-label">Time Left</span>
                            <span class="assess-timer-clock" id="timerCircle">{{ sprintf('%02d:%02d', intdiv($remainingSeconds, 60), $remainingSeconds % 60) }}</span>
                        </div>
                        <div class="assess-timer-track">
                            <div class="assess-timer-fill" id="timerProgress" style="width: 100%;"></div>
                        </div>
                    </div>
                @endif

                <button type="button" class="assess-focus-btn" id="focusModeBtn" onclick="toggleFocusMode()">
                    <i class="fa-solid fa-expand" id="focusModeIcon"></i>
                    <span id="focusModeLabel">Full Screen</span>
                </button>
            </div>
        </header>

        {{-- Full-Screen Exam Mode Banner (also alerts if student exits fullscreen) --}}
        <div id="examFullscreenBanner"
             role="status"
             style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;padding:12px 16px;margin-bottom:14px;border-radius:10px;background:rgba(37,99,235,.12);border:1px solid rgba(59,130,246,.35);color:var(--dash-text);font-size:.84rem;">
            <span id="examFullscreenMessage">
                <i class="fa-solid fa-expand" style="color:var(--dash-accent);margin-right:6px;"></i>
                <strong>Full Screen Recommended:</strong> Enter Full Screen Focus Mode for a distraction-free exam.
                @if($exam->detect_tab_switch || $exam->requires_proctoring)
                    Exiting full screen during the exam is logged for review.
                @endif
            </span>
            <button type="button" class="btn btn-primary btn-sm" id="enterFullscreenBtn" onclick="enterExamFullscreen()">
                <i class="fa-solid fa-expand"></i> Enter Full Screen
            </button>
        </div>

        {{-- Transparency Disclosure (Section 7) --}}
        <details class="assess-notice">
            <summary class="assess-notice-head">
                <span class="assess-notice-title">
                    <i class="fa-solid fa-circle-info" style="color:#3b82f6;"></i>
                    Exam activity monitoring is on
                </span>
                <span style="font-size:.72rem;color:var(--assess-muted);font-weight:700;">Details <i class="fa-solid fa-chevron-down"></i></span>
            </summary>
            <div class="assess-notice-body">
                <p style="margin:0 0 6px;">
                    To support academic integrity, this exam records the following activity with a server timestamp. Your instructor and the school can review it.
                </p>
                <ul>
                    <li>When this attempt starts, is submitted, or is auto-submitted.</li>
                    <li>How many attempts you have made for this exam.</li>
                    @if($exam->detect_tab_switch)
                        <li>Tab switches, window focus loss or regain, full-screen exits, and leaving this exam page (that it happened, and when).</li>
                    @endif
                    @if($exam->detect_copy_paste)
                        <li>Copy, cut and paste events inside the exam — only that the event happened, never the text.</li>
                    @endif
                </ul>
                <p style="margin:6px 0 0;">
                    <strong>Not recorded:</strong> clipboard contents, passwords, private messages, unrelated browsing history, or the content of this page.
                    A flag is a review signal, <strong>not proof that you cheated</strong>; a person reviews the context before any decision.
                </p>
            </div>
        </details>

        @if($exam->requires_proctoring || $exam->proctoring_method || $exam->proctoring_instructions || $exam->detect_tab_switch || $exam->detect_copy_paste)
            <details class="assess-notice is-proctor" open>
                <summary class="assess-notice-head">
                    <span class="assess-notice-title">
                        <i class="fa-solid fa-shield-halved" style="color:#f59e0b;"></i>
                        Proctored exam
                        @if($exam->proctoringMethodLabel())
                            <span style="font-weight:600;color:var(--assess-muted);">· Method: {{ $exam->proctoringMethodLabel() }}</span>
                        @endif
                    </span>
                    <span style="font-size:.72rem;color:var(--assess-muted);font-weight:700;">Guidelines <i class="fa-solid fa-chevron-down"></i></span>
                </summary>
                <div class="assess-notice-body">
                    @if($exam->proctoring_instructions)
                        <p style="margin:0 0 8px;white-space:pre-wrap;">{{ $exam->proctoring_instructions }}</p>
                    @endif
                    @if($exam->detect_tab_switch || $exam->detect_copy_paste)
                        <ul>
                            @if($exam->detect_tab_switch)
                                <li>Leaving this page or switching tabs is recorded.</li>
                            @endif
                            @if($exam->detect_copy_paste)
                                <li>Copying, cutting and pasting inside this exam is recorded.</li>
                            @endif
                        </ul>
                    @endif
                </div>
            </details>
        @endif

        <form action="{{ route('student.courses.exams.attempt.store', [$course, $exam]) }}" method="POST" id="examForm">
            @csrf

            <div class="assess-grid {{ $exam->allow_navigation ? '' : 'is-single' }}">
                {{-- Left/Main Question Paper --}}
                <div>
                    @foreach($inProgress->answers as $index => $examAnswer)
                        @php
                            $snap = $examAnswer->snapshotArray();
                            $qid = $examAnswer->question_id;
                            $qtype = $snap['question_type'] ?? $examAnswer->question?->question_type;
                            $qpoints = $snap['points'] ?? ($examAnswer->question?->default_points ?? 1);
                            $qtext = $examAnswer->renderedQuestionText();
                            $qchoices = $examAnswer->renderedChoices();

                            $typeLabel = match ($qtype) {
                                'multiple_choice' => 'Multiple Choice',
                                'true_false' => 'True / False',
                                'multiple_answer' => 'Multiple Answer',
                                'identification' => 'Identification',
                                'short_answer' => 'Short Answer',
                                'essay' => 'Essay',
                                default => 'Question',
                            };
                        @endphp

                        <section class="question-card assess-paper" id="question-{{ $index }}" style="display: {{ $index === 0 ? 'block' : 'none' }};">
                            <div class="assess-paper-head">
                                <div class="assess-q-meta">
                                    <span class="assess-q-number">Question {{ $index + 1 }} of {{ $questionCount }}</span>
                                    <span class="assess-q-type">{{ $typeLabel }}</span>
                                </div>
                                <div class="assess-q-right">
                                    <span class="assess-points-pill">
                                        <i class="fa-solid fa-star"></i>
                                        {{ rtrim(rtrim(number_format((float) $qpoints, 2), '0'), '.') }} pts
                                    </span>
                                    @if($exam->allow_navigation)
                                        <button type="button" class="assess-flag-btn" data-flag-question="{{ $index }}" onclick="toggleFlag({{ $index }})">
                                            <i class="fa-regular fa-flag"></i>
                                            <span>Flag</span>
                                        </button>
                                    @endif
                                </div>
                            </div>

                            <div class="assess-paper-body">
                                <div class="assess-stem">{!! $qtext !!}</div>

                                @if($qtype === 'multiple_choice' || $qtype === 'true_false')
                                    <p class="assess-instruction-hint"><i class="fa-regular fa-circle-dot"></i> Select one best answer below.</p>
                                    <div class="assess-options">
                                        @foreach($qchoices as $choiceIdx => $choice)
                                            @php
                                                $isChecked = old('answers.'.$qid) == $choice['id'];
                                                $letter = $choice['key'] ?? ($choiceLetters[$choiceIdx] ?? ($choiceIdx + 1));
                                            @endphp
                                            <label class="choice-label assess-option {{ $isChecked ? 'is-selected' : '' }}">
                                                <input type="radio"
                                                       name="answers[{{ $qid }}]"
                                                       value="{{ $choice['id'] }}"
                                                       {{ $isChecked ? 'checked' : '' }}>
                                                <span class="assess-option-key">{{ $letter }}</span>
                                                <span class="assess-option-text">{!! $choice['text'] !!}</span>
                                                <span class="assess-option-check"><i class="fa-solid fa-check"></i></span>
                                            </label>
                                        @endforeach
                                    </div>
                                @elseif($qtype === 'multiple_answer')
                                    <p class="assess-instruction-hint"><i class="fa-regular fa-square-check"></i> Select all answers that apply.</p>
                                    <div class="assess-options">
                                        @foreach($qchoices as $choiceIdx => $choice)
                                            @php
                                                $isChecked = in_array($choice['id'], old('answers.'.$qid, []));
                                                $letter = $choice['key'] ?? ($choiceLetters[$choiceIdx] ?? ($choiceIdx + 1));
                                            @endphp
                                            <label class="choice-label assess-option is-checkbox {{ $isChecked ? 'is-selected' : '' }}">
                                                <input type="checkbox"
                                                       name="answers[{{ $qid }}][]"
                                                       value="{{ $choice['id'] }}"
                                                       {{ $isChecked ? 'checked' : '' }}>
                                                <span class="assess-option-key">{{ $letter }}</span>
                                                <span class="assess-option-text">{!! $choice['text'] !!}</span>
                                                <span class="assess-option-check"><i class="fa-solid fa-check"></i></span>
                                            </label>
                                        @endforeach
                                    </div>
                                @elseif($qtype === 'short_answer' || $qtype === 'essay' || $qtype === 'identification')
                                    <p class="assess-instruction-hint">
                                        <i class="fa-solid fa-keyboard"></i>
                                        {{ $qtype === 'essay' ? 'Write a clear, complete essay response below.' : ($qtype === 'identification' ? 'Type the exact term or phrase below.' : 'Enter your answer below.') }}
                                    </p>
                                    <div class="assess-editor-wrap">
                                        <textarea name="answers[{{ $qid }}]"
                                                  class="assess-textarea"
                                                  rows="{{ $qtype === 'essay' ? '10' : ($qtype === 'identification' ? '3' : '5') }}"
                                                  data-word-target="wc-{{ $index }}"
                                                  placeholder="{{ $qtype === 'identification' ? 'Type your answer...' : 'Write your answer here...' }}">{{ old('answers.'.$qid) }}</textarea>
                                        <div class="assess-editor-bar">
                                            <span><i class="fa-solid fa-shield-halved"></i> Draft protected by auto-save</span>
                                            <span id="wc-{{ $index }}">0 words · 0 chars</span>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </section>
                    @endforeach

                    {{-- Navigation Bar --}}
                    <div class="assess-nav-footer">
                        @if($exam->allow_navigation)
                            <button type="button" id="prevBtn" onclick="prevQuestion()" class="btn btn-secondary">
                                <i class="fa-solid fa-arrow-left"></i> Previous
                            </button>
                        @else
                            <span style="font-size:.74rem;color:var(--assess-muted);"><i class="fa-solid fa-lock"></i> Sequential mode</span>
                        @endif

                        <span class="assess-nav-pos" id="questionPosLabel">Question 1 of {{ $questionCount }}</span>

                        <div style="display:flex;gap:10px;align-items:center;">
                            <button type="button" id="nextBtn" onclick="nextQuestion()" class="btn btn-primary">
                                Next <i class="fa-solid fa-arrow-right"></i>
                            </button>
                            <button type="button" id="finishBtn" onclick="openSubmitModal()" class="btn btn-success" style="display:none;">
                                <i class="fa-solid fa-paper-plane"></i> Review &amp; Submit Exam
                            </button>
                        </div>
                    </div>

                    @if(!$exam->allow_navigation)
                        <div style="margin-top:16px;text-align:right;">
                            <button type="button" onclick="openSubmitModal()" class="btn btn-success">
                                <i class="fa-solid fa-check-circle"></i> Submit Exam
                            </button>
                        </div>
                    @endif
                </div>

                @if($exam->allow_navigation)
                    {{-- Right Sticky Question Navigator --}}
                    <aside class="assess-sidebar">
                        <div class="assess-side-card">
                            <div class="assess-side-head">
                                <h3><i class="fa-solid fa-table-cells"></i> Question Navigation</h3>
                                <span style="font-size:.72rem;color:var(--assess-muted);" id="progressPercentText">0%</span>
                            </div>
                            <div class="assess-side-body">
                                <div class="assess-mini-stats">
                                    <div class="assess-mini-stat is-done">
                                        <strong id="statAnswered">0</strong>
                                        <span>Answered</span>
                                    </div>
                                    <div class="assess-mini-stat">
                                        <strong id="statRemaining">{{ $questionCount }}</strong>
                                        <span>Left</span>
                                    </div>
                                    <div class="assess-mini-stat is-flag">
                                        <strong id="statFlagged">0</strong>
                                        <span>Flagged</span>
                                    </div>
                                </div>

                                <div class="assess-nav-grid" id="questionNav">
                                    @foreach($inProgress->answers as $index => $answer)
                                        <button type="button"
                                                onclick="goToQuestion({{ $index }})"
                                                class="question-nav-btn"
                                                data-question="{{ $index }}">
                                            {{ $index + 1 }}
                                        </button>
                                    @endforeach
                                </div>

                                <div class="assess-legend">
                                    <span><i class="assess-legend-dot" style="background:#2563eb;"></i> Current</span>
                                    <span><i class="assess-legend-dot" style="background:#10b981;"></i> Answered</span>
                                    <span><i class="assess-legend-dot" style="background:#f59e0b;"></i> Flagged</span>
                                    <span><i class="assess-legend-dot" style="background:rgba(148,163,184,.35);"></i> Unanswered</span>
                                </div>
                            </div>
                        </div>

                        <div class="assess-side-card">
                            <div class="assess-side-body">
                                <button type="button" onclick="openSubmitModal()" class="btn btn-success assess-submit-card-btn">
                                    <i class="fa-solid fa-check-circle"></i> Submit Exam
                                </button>
                                <p style="margin:10px 0 0;font-size:.72rem;color:var(--assess-muted);line-height:1.5;text-align:center;">
                                    Double-check all items before finalizing your exam attempt.
                                </p>
                            </div>
                        </div>
                    </aside>
                @endif
            </div>

            {{-- In-Page Review & Submit Modal --}}
            <div class="assess-modal-backdrop" id="submitModal" role="dialog" aria-modal="true" aria-labelledby="submitModalTitle">
                <div class="assess-modal">
                    <div class="assess-modal-head">
                        <span class="assess-modal-icon"><i class="fa-solid fa-paper-plane"></i></span>
                        <div>
                            <h3 id="submitModalTitle">Submit Exam?</h3>
                        </div>
                    </div>
                    <div class="assess-modal-body">
                        <p style="margin:0;">Once submitted, your exam attempt is finalized and cannot be changed.</p>
                        <div class="assess-modal-summary">
                            <div class="assess-mini-stat is-done"><strong id="modalAnswered">0</strong><span>Answered</span></div>
                            <div class="assess-mini-stat"><strong id="modalUnanswered">{{ $questionCount }}</strong><span>Unanswered</span></div>
                            <div class="assess-mini-stat is-flag"><strong id="modalFlagged">0</strong><span>Flagged</span></div>
                        </div>
                        <div class="assess-modal-warn" id="modalWarning" style="display:none;">
                            <i class="fa-solid fa-triangle-exclamation"></i> <span id="modalWarningText"></span>
                        </div>
                    </div>
                    <div class="assess-modal-foot">
                        <button type="button" class="btn btn-secondary" onclick="closeSubmitModal()">Continue Reviewing</button>
                        <button type="submit" class="btn btn-success" id="confirmSubmitBtn">
                            <i class="fa-solid fa-check-circle"></i> Confirm &amp; Submit Exam
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
    const attemptId = {{ $inProgress->id }};
    const storageKey = 'examAnswers_' + attemptId;
    let currentQuestion = 0;
    const totalQuestions = {{ $questionCount }};
    const allowNavigation = {{ $exam->allow_navigation ? 'true' : 'false' }};
    let answeredQuestions = new Set();
    let flaggedQuestions = new Set();
    let timeRemaining = {{ $remainingSeconds }};
    const deadline = Date.now() + timeRemaining * 1000;
    let timerInterval;

    // Proctoring state
    const proctoringUrl = '{{ route('student.courses.exams.attempt.proctor', [$course, $exam]) }}';
    const proctoringToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const proctoringLastSent = {};
    let confirmDialogOpen = false;
    let examSubmitting = false;

    document.addEventListener('DOMContentLoaded', function () {
        loadSavedAnswers();
        syncChoiceHighlights();
        syncAllWordCounts();
        syncAnsweredQuestions();
        startTimer();
        setInterval(autoSave, 30000);
    });

    function goToQuestion(index) {
        if (!allowNavigation && index !== currentQuestion && index !== currentQuestion + 1) {
            return;
        }
        if (index < 0 || index >= totalQuestions) return;
        const prevCard = document.getElementById('question-' + currentQuestion);
        if (prevCard) prevCard.style.display = 'none';
        currentQuestion = index;
        const nextCard = document.getElementById('question-' + currentQuestion);
        if (nextCard) nextCard.style.display = 'block';
        updateNavigation();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function nextQuestion() {
        if (currentQuestion < totalQuestions - 1) goToQuestion(currentQuestion + 1);
    }

    function prevQuestion() {
        if (!allowNavigation) return;
        if (currentQuestion > 0) goToQuestion(currentQuestion - 1);
    }

    function toggleFlag(index) {
        if (!allowNavigation) return;
        if (flaggedQuestions.has(index)) {
            flaggedQuestions.delete(index);
        } else {
            flaggedQuestions.add(index);
        }
        const btn = document.querySelector(`[data-flag-question="${index}"]`);
        if (btn) {
            const active = flaggedQuestions.has(index);
            btn.classList.toggle('is-flagged', active);
            btn.innerHTML = active
                ? '<i class="fa-solid fa-flag"></i><span>Flagged</span>'
                : '<i class="fa-regular fa-flag"></i><span>Flag</span>';
        }
        updateNavigation();
    }

    function syncChoiceHighlights() {
        document.querySelectorAll('.question-card .choice-label').forEach((label) => {
            const input = label.querySelector('input');
            label.classList.toggle('is-selected', Boolean(input && input.checked));
        });
    }

    function syncAllWordCounts() {
        document.querySelectorAll('.assess-textarea[data-word-target]').forEach(updateWordCount);
    }

    function updateWordCount(textarea) {
        const target = document.getElementById(textarea.dataset.wordTarget);
        if (!target) return;
        const text = textarea.value.trim();
        const words = text === '' ? 0 : text.split(/\s+/).length;
        target.textContent = `${words} ${words === 1 ? 'word' : 'words'} · ${textarea.value.length} chars`;
    }

    function syncAnsweredQuestions() {
        answeredQuestions.clear();
        document.querySelectorAll('.question-card').forEach((card, index) => {
            const answered = [...card.querySelectorAll('input, textarea')].some(input =>
                (input.type === 'radio' || input.type === 'checkbox') ? input.checked : input.value.trim() !== ''
            );
            if (answered) answeredQuestions.add(index);
        });
        updateNavigation();
    }

    function updateNavigation() {
        const prevBtn = document.getElementById('prevBtn');
        const nextBtn = document.getElementById('nextBtn');
        const finishBtn = document.getElementById('finishBtn');
        const posLabel = document.getElementById('questionPosLabel');

        if (prevBtn) {
            prevBtn.disabled = currentQuestion === 0;
            prevBtn.style.opacity = currentQuestion === 0 ? '0.5' : '1';
        }

        const isLast = currentQuestion >= totalQuestions - 1;
        if (nextBtn) nextBtn.style.display = isLast ? 'none' : 'inline-flex';
        if (finishBtn) finishBtn.style.display = isLast ? 'inline-flex' : 'none';
        if (posLabel) posLabel.textContent = `Question ${currentQuestion + 1} of ${totalQuestions}`;

        for (let i = 0; i < totalQuestions; i++) {
            const btn = document.querySelector(`[data-question="${i}"]`);
            if (!btn) continue;
            btn.classList.toggle('is-current', i === currentQuestion);
            btn.classList.toggle('is-answered', answeredQuestions.has(i));
            btn.classList.toggle('is-flagged', flaggedQuestions.has(i));
        }

        const answeredCount = answeredQuestions.size;
        const remainingCount = Math.max(0, totalQuestions - answeredCount);
        const pct = totalQuestions > 0 ? Math.round((answeredCount / totalQuestions) * 100) : 0;

        const progEl = document.getElementById('progress');
        if (progEl) progEl.textContent = `${answeredCount}/${totalQuestions}`;
        const barEl = document.getElementById('progressBarFill');
        if (barEl) barEl.style.width = pct + '%';
        const pctEl = document.getElementById('progressPercentText');
        if (pctEl) pctEl.textContent = pct + '%';

        const statAns = document.getElementById('statAnswered');
        const statRem = document.getElementById('statRemaining');
        const statFlg = document.getElementById('statFlagged');
        if (statAns) statAns.textContent = answeredCount;
        if (statRem) statRem.textContent = remainingCount;
        if (statFlg) statFlg.textContent = flaggedQuestions.size;
    }

    function openSubmitModal() {
        confirmDialogOpen = true;
        const answeredCount = answeredQuestions.size;
        const unanswered = Math.max(0, totalQuestions - answeredCount);
        document.getElementById('modalAnswered').textContent = answeredCount;
        document.getElementById('modalUnanswered').textContent = unanswered;
        document.getElementById('modalFlagged').textContent = flaggedQuestions.size;

        const warn = document.getElementById('modalWarning');
        const warnText = document.getElementById('modalWarningText');
        if (unanswered > 0 || flaggedQuestions.size > 0) {
            const parts = [];
            if (unanswered > 0) parts.push(`${unanswered} unanswered question(s)`);
            if (flaggedQuestions.size > 0) parts.push(`${flaggedQuestions.size} flagged for review`);
            warnText.textContent = `You still have ${parts.join(' and ')}.`;
            warn.style.display = 'block';
        } else {
            warn.style.display = 'none';
        }
        document.getElementById('submitModal').classList.add('is-open');
    }

    function closeSubmitModal() {
        confirmDialogOpen = false;
        document.getElementById('submitModal').classList.remove('is-open');
    }

    function startTimer() {
        @if($exam->duration_minutes)
            const totalTime = {{ $exam->duration_minutes * 60 }};
            let expiredHandled = false;

            function tick() {
                timeRemaining = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
                const minutes = Math.floor(timeRemaining / 60);
                const seconds = timeRemaining % 60;
                const timerBox = document.getElementById('timerBox');
                const timerCircle = document.getElementById('timerCircle');
                const timerProgress = document.getElementById('timerProgress');

                if (timerCircle) {
                    timerCircle.textContent = minutes.toString().padStart(2, '0') + ':' + seconds.toString().padStart(2, '0');
                }
                const progressPercent = Math.max(0, Math.min(100, (timeRemaining / totalTime) * 100));
                if (timerProgress) timerProgress.style.width = progressPercent + '%';

                timerBox?.classList.remove('normal', 'warning', 'danger');
                timerProgress?.classList.remove('warning', 'danger');

                if (timeRemaining <= 60) {
                    timerBox?.classList.add('danger');
                    timerProgress?.classList.add('danger');
                } else if (timeRemaining <= 300) {
                    timerBox?.classList.add('warning');
                    timerProgress?.classList.add('warning');
                } else {
                    timerBox?.classList.add('normal');
                }

                if (timeRemaining === 300) showNotification('5 minutes remaining on your exam.', 'warning');
                if (timeRemaining === 60) showNotification('1 minute remaining! Prepare to submit.', 'danger');
                if (timeRemaining === 30) showNotification('Only 30 seconds remaining!', 'danger');

                if (timeRemaining <= 0 && !expiredHandled) {
                    expiredHandled = true;
                    examSubmitting = true;
                    clearInterval(timerInterval);
                    showNotification('Time has expired. Submitting your answers automatically...', 'danger');
                    setTimeout(() => {
                        document.getElementById('examForm').requestSubmit();
                    }, 1500);
                }
            }

            if (timeRemaining > 0) {
                tick();
                timerInterval = setInterval(tick, 1000);
                document.addEventListener('visibilitychange', function () {
                    if (document.visibilityState === 'visible') tick();
                });
            }
        @endif
    }

    function showNotification(message, type) {
        const notification = document.createElement('div');
        notification.style.cssText = `
            position: fixed; top: 20px; left: 50%; transform: translateX(-50%);
            background: ${type === 'danger' ? '#dc2626' : type === 'warning' ? '#d97706' : '#059669'};
            color: #fff; padding: 12px 22px; border-radius: 12px; font-weight: 700; font-size: .85rem;
            box-shadow: 0 12px 30px rgba(0,0,0,.28); z-index: 10050;
        `;
        notification.textContent = message;
        document.body.appendChild(notification);
        setTimeout(() => notification.remove(), 3500);
    }

    function syncFullscreenUi(active) {
        const container = document.getElementById('examContainer');
        const banner = document.getElementById('examFullscreenBanner');
        const icon = document.getElementById('focusModeIcon');
        const label = document.getElementById('focusModeLabel');
        if (container) container.classList.toggle('focus-mode', active);
        document.body.style.overflow = active ? 'hidden' : '';
        if (icon) icon.className = active ? 'fa-solid fa-compress' : 'fa-solid fa-expand';
        if (label) label.textContent = active ? 'Exit Full Screen' : 'Full Screen';
        if (banner) banner.style.display = active ? 'none' : 'flex';
    }

    async function enterExamFullscreen() {
        const el = document.documentElement;
        try {
            if (!document.fullscreenElement && el.requestFullscreen) {
                await el.requestFullscreen();
            }
        } catch (e) {
            // Fall back to CSS Focus Mode if browser blocks requestFullscreen.
        }
        syncFullscreenUi(true);
    }

    async function toggleFocusMode() {
        if (document.fullscreenElement) {
            try {
                await document.exitFullscreen();
            } catch (e) {}
            syncFullscreenUi(false);
            return;
        }
        const container = document.getElementById('examContainer');
        if (container && container.classList.contains('focus-mode')) {
            syncFullscreenUi(false);
            return;
        }
        await enterExamFullscreen();
    }

    let hadEnteredFullscreen = false;
    document.addEventListener('fullscreenchange', function () {
        const inFs = !!document.fullscreenElement;
        if (inFs) {
            hadEnteredFullscreen = true;
            syncFullscreenUi(true);
            return;
        }
        syncFullscreenUi(false);
        if (hadEnteredFullscreen && !examSubmitting && !confirmDialogOpen) {
            const msg = document.getElementById('examFullscreenMessage');
            const banner = document.getElementById('examFullscreenBanner');
            if (msg) {
                msg.innerHTML = '<i class="fa-solid fa-triangle-exclamation" style="color:var(--dash-status-danger);margin-right:6px;"></i>'
                    + '<strong>Full Screen Exited:</strong> Please return to Full Screen Mode to continue your exam.';
            }
            if (banner) {
                banner.style.background = 'rgba(239,68,68,.12)';
                banner.style.borderColor = 'rgba(239,68,68,.4)';
            }
            @if($exam->detect_tab_switch || $exam->requires_proctoring)
                reportProctoringEvent('fullscreen_exit');
            @endif
        }
    });

    let autoSaveTimer;
    function scheduleAutoSave() {
        clearTimeout(autoSaveTimer);
        const label = document.getElementById('autoSaveLabel');
        if (label) label.textContent = 'Saving...';
        autoSaveTimer = setTimeout(autoSave, 800);
    }

    function autoSave() {
        const formData = new FormData(document.getElementById('examForm'));
        const answers = {};
        for (const [key, value] of formData.entries()) {
            if (!key.startsWith('answers')) continue;
            if (key.endsWith('[]')) {
                const cleanKey = key.slice(0, -2);
                if (!answers[cleanKey]) answers[cleanKey] = [];
                answers[cleanKey].push(value);
            } else {
                answers[key] = value;
            }
        }
        try {
            localStorage.setItem(storageKey, JSON.stringify(answers));
        } catch (e) {
            return;
        }
        const pill = document.getElementById('autoSaveWarning');
        const label = document.getElementById('autoSaveLabel');
        if (pill) pill.classList.add('is-saved');
        if (label) label.textContent = 'Saved ' + new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    }

    function loadSavedAnswers() {
        let answers;
        try {
            answers = JSON.parse(localStorage.getItem(storageKey) || '{}');
        } catch (e) {
            return;
        }
        for (const [key, value] of Object.entries(answers || {})) {
            if (!key.startsWith('answers')) continue;
            const elements = document.querySelectorAll(`[name="${key}"]`);
            elements.forEach(el => {
                if (el.type === 'radio') {
                    el.checked = el.value == value;
                } else if (el.type === 'checkbox') {
                    el.checked = Array.isArray(value) ? value.includes(el.value) : el.value == value;
                } else {
                    el.value = value;
                }
            });
        }
    }

    const examForm = document.getElementById('examForm');
    examForm.addEventListener('input', function (e) {
        if (e.target.matches('.assess-textarea[data-word-target]')) {
            updateWordCount(e.target);
        }
        syncAnsweredQuestions();
        scheduleAutoSave();
    });

    examForm.addEventListener('change', function () {
        syncChoiceHighlights();
        syncAnsweredQuestions();
        scheduleAutoSave();
    });

    examForm.addEventListener('submit', function () {
        examSubmitting = true;
    });

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') autoSave();
    });
    window.addEventListener('pagehide', autoSave);

    document.addEventListener('keydown', function (e) {
        if (e.target.matches('textarea, input[type="text"], [contenteditable]')) return;
        if (e.key === 'Escape') closeSubmitModal();
        if (e.key === 'ArrowRight' && !e.ctrlKey && !e.metaKey) {
            e.preventDefault();
            nextQuestion();
        } else if (allowNavigation && e.key === 'ArrowLeft' && !e.ctrlKey && !e.metaKey) {
            e.preventDefault();
            prevQuestion();
        }
    });

    function reportProctoringEvent(event) {
        if (confirmDialogOpen || examSubmitting) {
            return;
        }

        const now = Date.now();
        if (proctoringLastSent[event] && now - proctoringLastSent[event] < 2000) {
            return;
        }
        proctoringLastSent[event] = now;

        try {
            fetch(proctoringUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': proctoringToken,
                },
                body: JSON.stringify({ event: event }),
                keepalive: true,
            }).catch(() => {});
        } catch (e) {
            // A blocked beacon must never interrupt the exam itself.
        }
    }

    @if($exam->detect_tab_switch)
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'hidden') {
                reportProctoringEvent('tab_switch');
            }
        });
        window.addEventListener('blur', function () {
            reportProctoringEvent('focus_lost');
        });
        window.addEventListener('focus', function () {
            reportProctoringEvent('focus_regained');
        });
        window.addEventListener('beforeunload', function () {
            if (!examSubmitting && !confirmDialogOpen) {
                reportProctoringEvent('page_navigation');
            }
        });
    @endif

    @if($exam->detect_copy_paste)
        ['copy', 'cut', 'paste'].forEach(function (type) {
            document.addEventListener(type, function () {
                reportProctoringEvent('copy_paste');
            });
        });
    @endif
</script>
@endsection
