@php
    $routePrefix = auth()->user()->isAdmin() ? 'admin.' : 'instructor.';
    $layout = auth()->user()->isAdmin() ? 'layouts.admin' : 'layouts.instructor';
@endphp
@extends($layout)

@section('title', 'Test Bank — Preview')
@php
    $activeNav = 'question_banks';
@endphp

@section('content')
<div class="user-page">
    <x-user-page-header
        title="Test Bank"
        subtitle="Preview this question exactly as it reads before you place it in an assessment."
        icon="fa-eye"
    >
        <x-slot name="actions">
            <a href="{{ route($routePrefix.'test_bank.index') }}" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> Back to Questions</a>
        </x-slot>
    </x-user-page-header>

    @include('instructor.question-banks._tabs', ['activeTab' => 'questions'])

    <div class="user-panel">
        <div class="user-panel-body">
            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:18px;">
                <span class="badge" style="background:rgba(14,165,233,.15);color:#38bdf8;border:1px solid rgba(14,165,233,.3);">{{ $question->typeLabel() }}</span>
                <span class="badge" style="background:rgba(148,163,184,.14);color:var(--dash-text);border:1px solid var(--dash-line);">{{ $question->difficultyLabel() }}</span>
                <span class="badge" style="background:rgba(245,158,11,.15);color:#f59e0b;border:1px solid rgba(245,158,11,.3);">
                    {{ rtrim(rtrim(number_format((float) $question->default_points, 2), '0'), '.') }} point(s)
                </span>
                <span class="badge" style="background:rgba(148,163,184,.14);color:var(--dash-muted);border:1px solid var(--dash-line);">{{ $question->statusLabel() }}</span>
                @if($question->category)
                    <span class="badge" style="background:rgba(139,92,246,.16);color:#a78bfa;border:1px solid rgba(139,92,246,.3);"><i class="fa-solid fa-tag"></i> {{ $question->category->name }}</span>
                @endif
                @if($question->is_case_sensitive && in_array($question->question_type, ['identification', 'short_answer'], true))
                    <span class="badge" style="background:rgba(245,158,11,.16);color:#fbbf24;border:1px solid rgba(245,158,11,.35);">Case sensitive</span>
                @endif
            </div>

            <div class="clean-subcard" style="font-size:1.08rem;line-height:1.75;border-left:4px solid #3b82f6;margin-bottom:20px;">
                {!! app(\App\Services\HtmlSanitizer::class)->clean($question->question_text) !!}
            </div>

            @if($question->choices->isEmpty())
                <p style="color:var(--dash-muted);font-size:.9rem;">
                    @if(in_array($question->question_type, ['essay', 'short_answer'], true))
                        Open response — graded by the instructor.
                    @else
                        No answer key configured yet.
                    @endif
                </p>
            @else
                <div style="display:flex;flex-direction:column;gap:10px;">
                    @foreach($question->choices as $index => $choice)
                        @php
                            $key = chr(65 + $index);
                            $isCorrect = (bool) $choice->is_correct;
                            $highlight = $isCorrect && $isCorrectVisible;
                        @endphp
                        <div class="clean-subcard" style="display:flex;gap:12px;align-items:center;padding:13px 16px;{{ $highlight ? 'border-color:rgba(16,185,129,.45);background:rgba(16,185,129,.12);' : '' }}">
                            <span style="display:grid;place-items:center;width:28px;height:28px;border-radius:8px;font-size:.76rem;font-weight:800;flex:none;{{ $highlight ? 'background:#10b981;color:#fff;' : 'background:rgba(148,163,184,.16);color:var(--dash-muted);' }}">{{ $key }}</span>
                            <span style="flex:1;line-height:1.6;">{!! app(\App\Services\HtmlSanitizer::class)->clean($choice->choice_text) !!}</span>
                            @if($highlight)
                                <span style="font-size:.74rem;font-weight:700;color:#10b981;white-space:nowrap;"><i class="fa-solid fa-circle-check"></i> Correct</span>
                            @endif
                        </div>
                    @endforeach
                </div>

                @if(! $isCorrectVisible)
                    <p style="font-size:.78rem;color:var(--dash-muted);margin-top:12px;">
                        <i class="fa-solid fa-lock"></i> The answer key is hidden from this account.
                    </p>
                @endif
            @endif

            @if($question->explanation && $isCorrectVisible)
                <div class="alert alert-warning" style="margin-top:18px;display:block;">
                    <strong style="font-size:.82rem;"><i class="fa-solid fa-lightbulb"></i> Explanation</strong>
                    <div style="margin-top:6px;line-height:1.6;">{!! app(\App\Services\HtmlSanitizer::class)->clean($question->explanation) !!}</div>
                </div>
            @endif

            <div style="margin-top:20px;padding-top:14px;border-top:1px solid var(--dash-line);display:flex;flex-wrap:wrap;gap:20px;font-size:.82rem;color:var(--dash-muted);">
                <span><strong style="color:var(--dash-text);">Bank:</strong> {{ $question->bank?->title ?? '—' }}</span>
                <span><strong style="color:var(--dash-text);">Course:</strong> {{ $question->bank?->course?->code ?? '—' }}</span>
                <span><strong style="color:var(--dash-text);">Created by:</strong> {{ $question->creator?->name ?? '—' }}</span>
                <span><strong style="color:var(--dash-text);">Used in:</strong> {{ $question->quizzes()->count() }} quiz / {{ $question->exams()->count() }} exam</span>
            </div>

            <div class="user-actions" style="margin-top:18px;">
                @if($question->bank && ($question->bank->created_by === auth()->id() || auth()->user()->isAdmin()))
                    <a href="{{ route($routePrefix.'question_banks.edit', $question->bank) }}#question-{{ $question->id }}" class="btn btn-primary">
                        <i class="fa-solid fa-pen"></i> Edit in Bank
                    </a>
                @endif
                <a href="{{ route($routePrefix.'test_bank.index') }}" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> Back</a>
            </div>
        </div>
    </div>
</div>
@endsection
