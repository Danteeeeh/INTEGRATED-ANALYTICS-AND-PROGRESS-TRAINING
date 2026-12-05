@extends('layouts.student')

@section('title', 'Exam Attempt')
@php
    $activeNav = 'exams';
    $pageTitle = 'Taking Exam';
    $pageIcon = '<i class="fa-solid fa-file-alt"></i>';
@endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title">
            <i class="fa-solid fa-file-alt"></i>
            {{ $exam->title }} - Attempt {{ $inProgress->attempt_number }}
        </h2>
    </div>
@endsection

@section('content')
    <style>
        .exam-container {
            transition: all 0.3s ease;
            max-width: 1200px;
            margin: 0 auto;
        }

        .exam-container.focus-mode {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            z-index: 9999;
            background: #f8fafc;
            overflow-y: auto;
            padding: 20px;
            max-width: none;
        }

        .exam-container.focus-mode .focus-btn {
            display: block;
        }

        .focus-btn {
            display: none;
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 10000;
            background: #ef4444;
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }

        .focus-btn:hover {
            background: #dc2626;
        }

        .timer-circle {
            width: 90px;
            height: 90px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            font-weight: 700;
            color: white;
            transition: all 0.3s ease;
            position: relative;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }

        .timer-circle.warning {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            animation: pulse 1s infinite;
        }

        .timer-circle.danger {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            animation: pulse 0.5s infinite;
        }

        .timer-circle.normal {
            background: linear-gradient(135deg, #10b981, #059669);
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }

        @keyframes slideDown {
            from { transform: translateX(-50%) translateY(-100%); opacity: 0; }
            to { transform: translateX(-50%) translateY(0); opacity: 1; }
        }

        @keyframes slideUp {
            from { transform: translateX(-50%) translateY(0); opacity: 1; }
            to { transform: translateX(-50%) translateY(-100%); opacity: 0; }
        }

        .timer-progress-bar {
            height: 8px;
            background: #e2e8f0;
            border-radius: 4px;
            overflow: hidden;
            margin-top: 10px;
        }

        .timer-progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #10b981, #059669);
            transition: width 1s linear, background 0.3s ease;
        }

        .timer-progress-fill.warning {
            background: linear-gradient(90deg, #f59e0b, #d97706);
        }

        .timer-progress-fill.danger {
            background: linear-gradient(90deg, #ef4444, #dc2626);
        }

        .choice-label {
            position: relative;
        }

        .choice-label:hover {
            border-color: #3b82f6 !important;
            background: #f8fafc !important;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.15) !important;
        }

        .choice-label input:checked + span {
            color: #1e293b;
            font-weight: 600;
        }

        .choice-label input:checked {
            accent-color: #3b82f6;
        }

        .question-card {
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 768px) {
            .timer-circle {
                width: 70px;
                height: 70px;
                font-size: 1.5rem;
            }
        }
    </style>

    <div class="exam-container" id="examContainer">
        <!-- Focus Mode Button -->
        <button type="button" class="focus-btn" onclick="toggleFocusMode()">
            <i class="fa-solid fa-compress"></i> Exit Focus Mode
        </button>

        <!-- Exam Info Bar -->
        <div style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); padding: 28px; border-radius: 20px; color: white; margin-bottom: 28px; box-shadow: 0 10px 30px rgba(102, 126, 234, 0.4);">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 24px;">
                <div style="flex: 1; min-width: 250px;">
                    <div style="font-size: 1.5rem; font-weight: 800; margin-bottom: 8px; line-height: 1.3;">{{ $exam->title }}</div>
                    <div style="font-size: 1rem; opacity: 0.95; font-weight: 500;">
                        <i class="fa-solid fa-list-ol" style="margin-right: 6px;"></i>
                        {{ $inProgress->answers->count() }} Questions
                        <span style="margin: 0 8px; opacity: 0.5;">•</span>
                        <i class="fa-solid fa-redo" style="margin-right: 6px;"></i>
                        Attempt {{ $inProgress->attempt_number }}
                    </div>
                </div>

                @if($exam->duration_minutes)
                    <div style="text-align: center; min-width: 140px;">
                        <div style="font-size: 0.9rem; opacity: 0.95; margin-bottom: 8px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px;">Time Remaining</div>
                        <div class="timer-circle normal" id="timerCircle">{{ sprintf('%02d:%02d', intdiv($remainingSeconds, 60), $remainingSeconds % 60) }}</div>
                        <div class="timer-progress-bar">
                            <div class="timer-progress-fill" id="timerProgress" style="width: 100%;"></div>
                        </div>
                    </div>
                @endif

                <div style="text-align: center; min-width: 120px;">
                    <div style="font-size: 0.9rem; opacity: 0.95; margin-bottom: 8px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px;">Progress</div>
                    <div id="progress" style="font-size: 2rem; font-weight: 800; line-height: 1;">0/{{ $inProgress->answers->count() }}</div>
                    <div style="font-size: 0.85rem; opacity: 0.9; margin-top: 6px; font-weight: 500;">
                        {{ $inProgress->answers->count() > 0 ? round((0 / $inProgress->answers->count()) * 100) : 0 }}&percnt; Complete
                    </div>
                </div>

                <button type="button" onclick="toggleFocusMode()"
                        style="background: rgba(255,255,255,0.25); border: 2px solid rgba(255,255,255,0.4); color: white; padding: 14px 24px; border-radius: 10px; cursor: pointer; font-weight: 700; font-size: 0.95rem; transition: all 0.2s; backdrop-filter: blur(10px);">
                    <i class="fa-solid fa-expand" style="margin-right: 8px;"></i> Focus Mode
                </button>
            </div>
        </div>

    {{-- Transparency (Section 7): the student is told what monitoring is on
         before they answer anything. There is no hidden monitoring. --}}
    <div class="form-card" style="margin-bottom: 28px; background: #eff6ff; border: 1px solid #bfdbfe; border-left: 5px solid #3b82f6; border-radius: 16px; padding: 20px 24px;">
        <h3 style="margin: 0 0 8px; color: #1e3a8a; font-size: 1rem; font-weight: 800;">
            <i class="fa-solid fa-circle-info" style="margin-right: 8px;"></i> Exam activity monitoring is on
        </h3>
        <p style="margin: 0 0 8px; color: #1e40af; font-size: 0.88rem; line-height: 1.6;">
            To support academic integrity, this exam records the following activity with a server timestamp. Your instructor and the school can review it.
        </p>
        <ul style="margin: 0 0 8px; padding-left: 20px; color: #1e40af; font-size: 0.86rem; line-height: 1.7;">
            <li>When this attempt starts, is submitted, or is auto-submitted.</li>
            <li>How many attempts you have made for this exam.</li>
            @if($exam->detect_tab_switch)
                <li>Tab switches, window focus loss or regain, and leaving this exam page (that it happened, and when).</li>
            @endif
            @if($exam->detect_copy_paste)
                <li>Copy, cut and paste events inside the exam — only that the event happened, never the text.</li>
            @endif
        </ul>
        <p style="margin: 0; color: #1e40af; font-size: 0.84rem; line-height: 1.6;">
            <strong>Not recorded:</strong> clipboard contents, passwords, private messages, unrelated browsing history, or the content of this page.
            A flag is a review signal, <strong>not proof that you cheated</strong>; a person reviews the context before any decision.
        </p>
    </div>

    @if($exam->requires_proctoring || $exam->proctoring_method || $exam->proctoring_instructions || $exam->detect_tab_switch || $exam->detect_copy_paste)
        <div class="form-card" style="margin-bottom: 28px; background: #fff7ed; border: 1px solid #fed7aa; border-left: 5px solid #f97316; border-radius: 16px; padding: 22px 24px;">
            <h3 style="margin: 0 0 10px; color: #9a3412; font-size: 1.05rem; font-weight: 800;">
                <i class="fa-solid fa-shield-halved" style="margin-right: 8px;"></i> Proctored exam
            </h3>
            @if($exam->proctoringMethodLabel())
                <div style="font-size: 0.9rem; color: #9a3412; margin-bottom: 8px; font-weight: 700;">
                    Method: {{ $exam->proctoringMethodLabel() }}
                </div>
            @endif
            @if($exam->proctoring_instructions)
                <p style="margin: 0 0 10px; color: #7c2d12; font-size: 0.92rem; line-height: 1.6; white-space: pre-wrap;">{{ $exam->proctoring_instructions }}</p>
            @endif
            @if($exam->detect_tab_switch || $exam->detect_copy_paste)
                <ul style="margin: 0; padding-left: 20px; color: #7c2d12; font-size: 0.88rem; line-height: 1.7;">
                    @if($exam->detect_tab_switch)
                        <li>Leaving this page or switching tabs is recorded.</li>
                    @endif
                    @if($exam->detect_copy_paste)
                        <li>Copying, cutting and pasting inside this exam is recorded.</li>
                    @endif
                </ul>
            @endif
        </div>
    @endif

    @if($exam->allow_navigation)
    <!-- Question Navigation -->
    <div class="form-card" style="margin-bottom: 28px; background: white; border-radius: 20px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); padding: 28px; border: 1px solid #e2e8f0;">
        <h3 style="margin: 0 0 20px 0; color: #1e293b; font-size: 1.25rem; font-weight: 700; display: flex; align-items: center;">
            <i class="fa-solid fa-list-ol" style="color: #3b82f6; margin-right: 10px; font-size: 1.1rem;"></i>
            Question Navigation
        </h3>
        <div id="questionNav" style="display: flex; flex-wrap: wrap; gap: 12px; margin-top: 20px;">
            @foreach($inProgress->answers as $index => $answer)
                <button type="button"
                        onclick="goToQuestion({{ $index }})"
                        class="question-nav-btn"
                        data-question="{{ $index }}"
                        style="width: 48px; height: 48px; border: 2px solid #e2e8f0; border-radius: 12px; background: white; cursor: pointer; font-weight: 700; color: #64748b; transition: all 0.25s ease; font-size: 1.1rem; box-shadow: 0 2px 4px rgba(0,0,0,0.05);">
                    {{ $index + 1 }}
                </button>
            @endforeach
        </div>
        <div style="display: flex; gap: 24px; margin-top: 20px; font-size: 0.9rem; color: #64748b; flex-wrap: wrap; padding-top: 20px; border-top: 1px solid #f1f5f9;">
            <div style="display: flex; align-items: center; gap: 8px;">
                <div style="width: 24px; height: 24px; background: linear-gradient(135deg, #3b82f6, #2563eb); border-radius: 8px; box-shadow: 0 2px 4px rgba(59, 130, 246, 0.3);"></div>
                <span style="font-weight: 600; color: #1e293b;">Current</span>
            </div>
            <div style="display: flex; align-items: center; gap: 8px;">
                <div style="width: 24px; height: 24px; background: linear-gradient(135deg, #22c55e, #16a34a); border-radius: 8px; box-shadow: 0 2px 4px rgba(34, 197, 94, 0.3);"></div>
                <span style="font-weight: 600; color: #1e293b;">Answered</span>
            </div>
            <div style="display: flex; align-items: center; gap: 8px;">
                <div style="width: 24px; height: 24px; background: #f8fafc; border: 2px solid #e2e8f0; border-radius: 8px;"></div>
                <span style="font-weight: 600; color: #1e293b;">Unanswered</span>
            </div>
        </div>
    </div>
    @endif

    <!-- Exam Form -->
    <form action="{{ route('student.courses.exams.attempt.store', [$course, $exam]) }}"
          method="POST" id="examForm">
        @csrf

        @foreach($inProgress->answers as $index => $examAnswer)
            @php
                // Prefer the frozen copy taken when the exam started (§14). Falls
                // back to the live question for attempts predating snapshots, and
                // keeps working if the original was later trashed.
                $snap = $examAnswer->snapshotArray();
                $qid = $examAnswer->question_id;
                $qtype = $snap['question_type'] ?? $examAnswer->question?->question_type;
                $qpoints = $snap['points'] ?? ($examAnswer->question?->default_points ?? 1);
                $qtext = $examAnswer->renderedQuestionText();
                $qchoices = $examAnswer->renderedChoices();

                $typeLabel = match ($qtype) {
                    'multiple_choice' => 'Multiple Choice',
                    'true_false' => 'True/False',
                    'multiple_answer' => 'Multiple Answer',
                    'identification' => 'Identification',
                    'short_answer' => 'Short Answer',
                    'essay' => 'Essay',
                    default => 'Question',
                };
            @endphp
            <div class="question-card" id="question-{{ $index }}"
                 style="display: {{ $index === 0 ? 'block' : 'none' }}; margin-bottom: 24px;">

                <div class="form-card" style="background: white; border-radius: 20px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); padding: 32px; border: 1px solid #e2e8f0;">
                    <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 24px; flex-wrap: wrap; gap: 16px;">
                        <h3 style="margin: 0; display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
                            <span style="background: linear-gradient(135deg, #3b82f6, #2563eb); color: white; padding: 10px 20px; border-radius: 30px; font-size: 0.95rem; font-weight: 700; box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);">
                                Question {{ $index + 1 }}
                            </span>
                            <span style="background: #f1f5f9; color: #64748b; padding: 8px 16px; border-radius: 20px; font-size: 0.9rem; font-weight: 600; border: 1px solid #e2e8f0;">
                                {{ $typeLabel }}
                            </span>
                        </h3>
                        <span style="background: linear-gradient(135deg, #fef3c7, #fde68a); color: #d97706; padding: 8px 16px; border-radius: 20px; font-size: 0.9rem; font-weight: 700; box-shadow: 0 2px 8px rgba(217, 119, 6, 0.2);">
                            <i class="fa-solid fa-star" style="margin-right: 6px;"></i>
                            {{ rtrim(rtrim(number_format((float) $qpoints, 2), '0'), '.') }} pts
                        </span>
                    </div>

                    <div style="font-size: 1.25rem; color: #1e293b; margin-bottom: 28px; line-height: 1.8; font-weight: 600; padding: 20px; background: #f8fafc; border-radius: 16px; border-left: 4px solid #3b82f6;">
                        {!! $qtext !!}
                    </div>

                    @if($qtype === 'multiple_choice' || $qtype === 'true_false')
                        <div style="display: flex; flex-direction: column; gap: 16px;">
                            @foreach($qchoices as $choice)
                                <label class="choice-label"
                                       style="display: flex; align-items: center; padding: 20px 24px; border: 2px solid #e2e8f0; border-radius: 14px; cursor: pointer; transition: all 0.3s ease; background: white; box-shadow: 0 2px 8px rgba(0,0,0,0.04);">
                                    <input type="radio"
                                           name="answers[{{ $qid }}]"
                                           value="{{ $choice['id'] }}"
                                           {{ old('answers.'.$qid) == $choice['id'] ? 'checked' : '' }}
                                           style="width: 24px; height: 24px; margin-right: 16px; accent-color: #3b82f6; cursor: pointer;">
                                    <span style="flex: 1; font-size: 1.05rem; color: #334155; line-height: 1.6;"><strong>{{ $choice['key'] }}.</strong> {!! $choice['text'] !!}</span>
                                </label>
                            @endforeach
                        </div>

                    @elseif($qtype === 'multiple_answer')
                        <div style="display: flex; flex-direction: column; gap: 16px;">
                            @foreach($qchoices as $choice)
                                <label class="choice-label"
                                       style="display: flex; align-items: center; padding: 20px 24px; border: 2px solid #e2e8f0; border-radius: 14px; cursor: pointer; transition: all 0.3s ease; background: white; box-shadow: 0 2px 8px rgba(0,0,0,0.04);">
                                    <input type="checkbox"
                                           name="answers[{{ $qid }}][]"
                                           value="{{ $choice['id'] }}"
                                           {{ in_array($choice['id'], old('answers.'.$qid, [])) ? 'checked' : '' }}
                                           style="width: 24px; height: 24px; margin-right: 16px; accent-color: #3b82f6; cursor: pointer;">
                                    <span style="flex: 1; font-size: 1.05rem; color: #334155; line-height: 1.6;"><strong>{{ $choice['key'] }}.</strong> {!! $choice['text'] !!}</span>
                                </label>
                            @endforeach
                        </div>

                    @elseif($qtype === 'short_answer' || $qtype === 'essay' || $qtype === 'identification')
                        {{-- Identification gets the same free-text field as short
                             answer: the accepted answer and its case-sensitivity
                             are grading concerns, not rendering ones. --}}
                        <div>
                            <textarea name="answers[{{ $qid }}]"
                                      rows="{{ $qtype === 'essay' ? '12' : '6' }}"
                                      placeholder="{{ $qtype === 'identification' ? 'Type your answer...' : 'Enter your answer here...' }}"
                                      style="width: 100%; padding: 20px; border: 2px solid #e2e8f0; border-radius: 14px; font-family: inherit; font-size: 1.05rem; resize: vertical; transition: all 0.2s; line-height: 1.7; background: #f8fafc;">{{ old('answers.'.$qid) }}</textarea>
                        </div>
                    @endif
                </div>
            </div>
        @endforeach

        <!-- Navigation Buttons -->
        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 36px; gap: 20px;">
            @if($exam->allow_navigation)
                <button type="button" id="prevBtn" onclick="prevQuestion()"
                        style="flex: 1; padding: 16px 32px; border-radius: 14px; cursor: pointer; background: #f1f5f9; color: #64748b; border: 2px solid #e2e8f0; font-weight: 700; font-size: 1.05rem; transition: all 0.2s; box-shadow: 0 2px 8px rgba(0,0,0,0.05);">
                    <i class="fa-solid fa-arrow-left" style="margin-right: 8px;"></i> Previous
                </button>
            @endif

            <button type="button" id="nextBtn" onclick="nextQuestion()"
                    style="flex: 1; padding: 16px 32px; border-radius: 14px; cursor: pointer; background: linear-gradient(135deg, #3b82f6, #2563eb); color: white; border: none; font-weight: 700; font-size: 1.05rem; transition: all 0.2s; box-shadow: 0 4px 16px rgba(59, 130, 246, 0.35); display: flex; align-items: center; justify-content: center;">
                Next <i class="fa-solid fa-arrow-right" style="margin-left: 8px;"></i>
            </button>
        </div>

        <!-- Submit Button -->
        <div style="text-align: center; margin-top: 40px; padding-top: 40px; border-top: 2px solid #e2e8f0;">
            <button type="submit" onclick="return confirmSubmit()"
                    style="padding: 18px 48px; border-radius: 14px; cursor: pointer; font-size: 1.15rem; font-weight: 800; background: linear-gradient(135deg, #22c55e, #16a34a); color: white; border: none; box-shadow: 0 6px 20px rgba(34, 197, 94, 0.35); transition: all 0.2s;">
                <i class="fa-solid fa-check-circle" style="margin-right: 10px;"></i> Submit Exam
            </button>
            <div style="font-size: 0.95rem; color: #64748b; margin-top: 14px; font-weight: 600;">
                <i class="fa-solid fa-info-circle" style="margin-right: 6px;"></i>
                Make sure you have answered all questions before submitting
            </div>
        </div>
    </form>

    <!-- Auto-save Warning -->
    <div id="autoSaveWarning" style="display: none; position: fixed; bottom: 24px; right: 24px; background: linear-gradient(135deg, #10b981, #059669); color: white; padding: 14px 24px; border-radius: 12px; box-shadow: 0 8px 24px rgba(16, 185, 129, 0.3); font-weight: 600; z-index: 10000;">
        <i class="fa-solid fa-save"></i> Answers auto-saved
    </div>

    <script>
        const attemptId = {{ $inProgress->id }};
        const storageKey = 'examAnswers_' + attemptId;
        let currentQuestion = 0;
        let totalQuestions = {{ $inProgress->answers->count() }};
        const allowNavigation = {{ $exam->allow_navigation ? 'true' : 'false' }};
        let answeredQuestions = new Set();
        // Server-computed from started_at + duration, so a refresh, reconnect
        // or phone lock resumes the same clock instead of a fresh full one.
        let timeRemaining = {{ $remainingSeconds }};
        // Absolute deadline: background tabs throttle timers, so decrementing
        // a counter would drift and submit late after the laptop wakes.
        const deadline = Date.now() + timeRemaining * 1000;
        let timerInterval;

        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            loadSavedAnswers();
            syncAnsweredQuestions();
            startTimer();

            // Auto-save every 30 seconds
            setInterval(autoSave, 30000);
        });

        function goToQuestion(index) {
            // With navigation locked, the only legal move is the next question.
            // Hiding the buttons is not enough: keyboard and console calls also
            // go through this function.
            if (!allowNavigation && index !== currentQuestion && index !== currentQuestion + 1) {
                return;
            }

            // Hide current question
            document.getElementById('question-' + currentQuestion).style.display = 'none';

            // Show new question
            currentQuestion = index;
            document.getElementById('question-' + currentQuestion).style.display = 'block';

            updateNavigation();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function nextQuestion() {
            if (currentQuestion < totalQuestions - 1) {
                goToQuestion(currentQuestion + 1);
            }
        }

        function prevQuestion() {
            if (!allowNavigation) {
                return;
            }

            if (currentQuestion > 0) {
                goToQuestion(currentQuestion - 1);
            }
        }

        // Rebuild the answered set from what is actually on screen. Restored
        // answers (localStorage, or server-side old() input) are set
        // programmatically, so they never fire an input event; without this
        // scan the counter, the green nav buttons and the submit warning all
        // read them as unanswered.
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
            // Update navigation buttons
            const prevBtn = document.getElementById('prevBtn');
            const nextBtn = document.getElementById('nextBtn');

            if (prevBtn) {
                prevBtn.disabled = currentQuestion === 0;
                prevBtn.style.opacity = currentQuestion === 0 ? '0.5' : '1';
                prevBtn.style.cursor = currentQuestion === 0 ? 'not-allowed' : 'pointer';
            }

            if (nextBtn) {
                nextBtn.style.display = currentQuestion === totalQuestions - 1 ? 'none' : 'flex';
            }

            // Update question navigation buttons
            for (let i = 0; i < totalQuestions; i++) {
                const btn = document.querySelector(`[data-question="${i}"]`);
                if (btn) {
                    btn.style.borderColor = '#e2e8f0';
                    btn.style.background = 'white';
                    btn.style.color = '#64748b';
                    btn.style.boxShadow = 'none';

                    if (i === currentQuestion) {
                        btn.style.borderColor = '#3b82f6';
                        btn.style.background = 'linear-gradient(135deg, #3b82f6, #2563eb)';
                        btn.style.color = 'white';
                        btn.style.boxShadow = '0 4px 12px rgba(59, 130, 246, 0.3)';
                    } else if (answeredQuestions.has(i)) {
                        btn.style.borderColor = '#22c55e';
                        btn.style.background = 'linear-gradient(135deg, #22c55e, #16a34a)';
                        btn.style.color = 'white';
                        btn.style.boxShadow = '0 4px 12px rgba(34, 197, 94, 0.3)';
                    }
                }
            }

            // Update progress
            document.getElementById('progress').textContent = answeredQuestions.size + '/' + totalQuestions;
            const progressPercent = Math.round((answeredQuestions.size / totalQuestions) * 100);
            const progressText = document.querySelector('#progress').nextElementSibling;
            if (progressText) {
                progressText.textContent = progressPercent + '% Complete';
            }
        }

        function startTimer() {
            @if($exam->duration_minutes)
                const totalTime = {{ $exam->duration_minutes * 60 }};
                let expiredHandled = false;

                function tick() {
                    timeRemaining = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));

                    const minutes = Math.floor(timeRemaining / 60);
                    const seconds = timeRemaining % 60;
                    const timerCircle = document.getElementById('timerCircle');
                    const timerProgress = document.getElementById('timerProgress');

                    timerCircle.textContent = minutes.toString().padStart(2, '0') + ':' + seconds.toString().padStart(2, '0');

                    // Update progress bar (clamped: an extension can outlive the
                    // nominal duration, and a bar over 100% looks broken).
                    const progressPercent = Math.max(0, Math.min(100, (timeRemaining / totalTime) * 100));
                    timerProgress.style.width = progressPercent + '%';

                    // Timer color states
                    timerCircle.classList.remove('normal', 'warning', 'danger');
                    timerProgress.classList.remove('warning', 'danger');

                    if (timeRemaining <= 60) {
                        timerCircle.classList.add('danger');
                        timerProgress.classList.add('danger');
                    } else if (timeRemaining <= 300) {
                        timerCircle.classList.add('warning');
                        timerProgress.classList.add('warning');
                    } else {
                        timerCircle.classList.add('normal');
                    }

                    // Warning when 5 minutes remaining
                    if (timeRemaining === 300) {
                        showNotification('⚠️ You have 5 minutes remaining!', 'warning');
                    }

                    // Warning when 1 minute remaining
                    if (timeRemaining === 60) {
                        showNotification('⚠️ You have 1 minute remaining!', 'danger');
                    }

                    // Warning when 30 seconds remaining
                    if (timeRemaining === 30) {
                        showNotification('⚠️ Only 30 seconds left!', 'danger');
                    }

                    // Auto-submit when time expires
                    if (timeRemaining <= 0 && !expiredHandled) {
                        expiredHandled = true;
                        clearInterval(timerInterval);
                        showNotification('⏰ Time has expired! Your answers will be auto-submitted.', 'danger');
                        setTimeout(() => {
                            document.getElementById('examForm').requestSubmit();
                        }, 2000);
                    }
                }

                if (timeRemaining > 0) {
                    // Paint at once so the progress bar matches the server-rendered
                    // clock before the first interval fires.
                    tick();
                    timerInterval = setInterval(tick, 1000);

                    // A tab that wakes up after being throttled must resync its
                    // clock immediately, not wait for the next interval.
                    document.addEventListener('visibilitychange', function () {
                        if (document.visibilityState === 'visible') tick();
                    });
                }
            @endif
        }

        function showNotification(message, type) {
            const notification = document.createElement('div');
            notification.style.cssText = `
                position: fixed;
                top: 20px;
                left: 50%;
                transform: translateX(-50%);
                background: ${type === 'danger' ? '#ef4444' : type === 'warning' ? '#f59e0b' : '#10b981'};
                color: white;
                padding: 16px 24px;
                border-radius: 12px;
                font-weight: 600;
                box-shadow: 0 8px 24px rgba(0,0,0,0.2);
                z-index: 10001;
                animation: slideDown 0.3s ease;
            `;
            notification.textContent = message;
            document.body.appendChild(notification);

            setTimeout(() => {
                notification.style.animation = 'slideUp 0.3s ease';
                setTimeout(() => notification.remove(), 300);
            }, 3000);
        }

        function toggleFocusMode() {
            const container = document.getElementById('examContainer');
            container.classList.toggle('focus-mode');

            if (container.classList.contains('focus-mode')) {
                document.body.style.overflow = 'hidden';
            } else {
                document.body.style.overflow = '';
            }
        }

        let autoSaveTimer;

        // Typing an essay must not write localStorage on every keystroke; the
        // 30s interval started on page load is the safety net if the tab closes
        // before the debounce fires.
        function scheduleAutoSave() {
            clearTimeout(autoSaveTimer);
            autoSaveTimer = setTimeout(autoSave, 800);
        }

        function autoSave() {
            const formData = new FormData(document.getElementById('examForm'));
            const answers = {};

            for (const [key, value] of formData.entries()) {
                // Only answers belong in the safety copy. Persisting _token would
                // restore a stale CSRF token after a session rotation and make
                // the real submit fail with 419.
                if (!key.startsWith('answers')) continue;

                if (key.endsWith('[]')) {
                    const cleanKey = key.slice(0, -2);
                    if (!answers[cleanKey]) {
                        answers[cleanKey] = [];
                    }
                    answers[cleanKey].push(value);
                } else {
                    answers[key] = value;
                }
            }

            try {
                localStorage.setItem(storageKey, JSON.stringify(answers));
            } catch (e) {
                // Private mode or a full quota: the form still submits normally.
                return;
            }

            // Show auto-save notification
            const warning = document.getElementById('autoSaveWarning');
            warning.style.display = 'block';
            setTimeout(() => {
                warning.style.display = 'none';
            }, 2000);
        }

        function loadSavedAnswers() {
            let answers;
            try {
                answers = JSON.parse(localStorage.getItem(storageKey) || '{}');
            } catch (e) {
                // Corrupt or blocked storage must not stop the timer/navigation.
                return;
            }

            for (const [key, value] of Object.entries(answers || {})) {
                // Older saves included _token; never write that back.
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

        function confirmSubmit() {
            const unanswered = totalQuestions - answeredQuestions.size;
            const message = unanswered > 0
                ? `You have ${unanswered} unanswered question(s). Are you sure you want to submit?`
                : 'Are you sure you want to submit your exam? This action cannot be undone.';

            // Opening the browser confirm dialog can fire window.blur. That is
            // the student submitting, not switching tabs, so it must not be
            // recorded as a proctoring event.
            confirmDialogOpen = true;
            const confirmed = confirm(message);
            confirmDialogOpen = false;

            // Only the server knows whether the submission was accepted, so
            // nothing is cleared here: the results page removes the safety
            // copy once the attempt is stored. Cancelling loses nothing.
            return confirmed;
        }

        // One delegated listener owns the answered state: restored answers,
        // radios, checkboxes and textareas all take the same path.
        document.getElementById('examForm').addEventListener('input', function () {
            syncAnsweredQuestions();
            scheduleAutoSave();
        });

        document.getElementById('examForm').addEventListener('submit', function () {
            examSubmitting = true;
        });

        // A background tab never fires the 30s interval, and a sleeping laptop
        // may unload the page without warning. Flush the debounce so the last
        // answers are in the safety copy the server falls back to.
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'hidden') autoSave();
        });
        window.addEventListener('pagehide', autoSave);

        // Keyboard navigation
        document.addEventListener('keydown', function(e) {
            if (e.key === 'ArrowRight' && !e.ctrlKey) {
                e.preventDefault();
                nextQuestion();
            } else if (allowNavigation && e.key === 'ArrowLeft' && !e.ctrlKey) {
                e.preventDefault();
                prevQuestion();
            }
        });

        // Style radio/checkbox selections
        document.querySelectorAll('.choice-label').forEach(label => {
            label.addEventListener('mouseenter', function() {
                if (!this.querySelector('input').checked) {
                    this.style.borderColor = '#3b82f6';
                    this.style.background = '#eff6ff';
                }
            });

            label.addEventListener('mouseleave', function() {
                if (!this.querySelector('input').checked) {
                    this.style.borderColor = '#e2e8f0';
                    this.style.background = 'white';
                }
            });
        });

        document.querySelectorAll('.choice-label input').forEach(input => {
            input.addEventListener('change', function() {
                const parent = this.closest('.choice-label');
                const allLabels = document.querySelectorAll('.choice-label');

                if (this.type === 'radio') {
                    allLabels.forEach(label => {
                        label.style.borderColor = '#e2e8f0';
                        label.style.background = 'white';
                        label.style.boxShadow = '0 2px 4px rgba(0,0,0,0.02)';
                    });
                }

                if (this.checked) {
                    parent.style.borderColor = '#3b82f6';
                    parent.style.background = 'linear-gradient(135deg, #eff6ff, #dbeafe)';
                    parent.style.boxShadow = '0 4px 12px rgba(59, 130, 246, 0.2)';
                }
            });
        });

        // Proctoring beacons: only enabled detectors send anything.
        const proctoringUrl = '{{ route('student.courses.exams.attempt.proctor', [$course, $exam]) }}';
        const proctoringToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const proctoringLastSent = {};
        let confirmDialogOpen = false;
        let examSubmitting = false;

        function reportProctoringEvent(event) {
            if (confirmDialogOpen || examSubmitting) {
                return;
            }

            const now = Date.now();

            // visibilitychange and blur can both fire for one tab switch, and
            // copy/cut/paste can overlap. One report per event per two seconds
            // keeps the counters meaningful.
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
            // Focus loss/regain are their own events so the risk rules can
            // distinguish a tab switch from an alt-tab or an OS notification.
            window.addEventListener('blur', function () {
                reportProctoringEvent('focus_lost');
            });
            window.addEventListener('focus', function () {
                reportProctoringEvent('focus_regained');
            });

            // Only a real navigation away (refresh/close/back) is reported; the
            // submit path deliberately skips it.
            window.addEventListener('beforeunload', function () {
                if (! examSubmitting && ! confirmDialogOpen) {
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
