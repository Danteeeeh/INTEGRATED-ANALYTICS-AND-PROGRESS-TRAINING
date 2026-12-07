@php
    $routePrefix = auth()->user()->isAdmin() ? 'admin.' : 'instructor.';
    $layout = auth()->user()->isAdmin() ? 'layouts.admin' : 'layouts.instructor';
@endphp
@extends($layout)

@section('title', 'Test Bank — Question Statistics')
@php $activeNav = 'question_banks'; @endphp

@section('content')
<div class="user-page">
    <x-user-page-header
        title="Test Bank"
        subtitle="How often each question is used, and how well students do on it."
        icon="fa-chart-column"
        kicker="Item analysis"
    >
        <x-slot name="actions">
            <a href="{{ route($routePrefix.'test_bank.index') }}" class="btn btn-secondary"><i class="fa-solid fa-list-check"></i> All Questions</a>
        </x-slot>
    </x-user-page-header>

    @include('instructor.question-banks._tabs', ['activeTab' => 'statistics'])

    <div class="user-panel">
        <form class="tb-filter-bar" method="GET" action="{{ route($routePrefix.'question_banks.statistics.index') }}">
            <div class="tb-search-field">
                <input class="form-control" name="q" value="{{ request('q') }}" placeholder="Search question text..." aria-label="Search questions">
            </div>

            <select class="form-control" name="course_id" aria-label="Filter course">
                <option value="">All Courses</option>
                @foreach($courses as $course)
                    <option value="{{ $course->id }}" @selected(request('course_id') == $course->id)>{{ $course->code }} — {{ $course->title }}</option>
                @endforeach
            </select>

            <select class="form-control" name="category_id" aria-label="Filter category">
                <option value="">All Categories</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" @selected(request('category_id') == $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>

            <select class="form-control" name="question_type" aria-label="Filter type">
                <option value="">All Types</option>
                @foreach([
                    'multiple_choice' => 'Multiple Choice',
                    'multiple_answer' => 'Multiple Answer',
                    'true_false' => 'True / False',
                    'identification' => 'Identification',
                    'short_answer' => 'Short Answer',
                    'essay' => 'Essay',
                ] as $value => $label)
                    <option value="{{ $value }}" @selected(request('question_type') === $value)>{{ $label }}</option>
                @endforeach
            </select>

            <select class="form-control" name="difficulty" aria-label="Filter difficulty">
                <option value="">All Difficulties</option>
                @foreach(['easy' => 'Easy', 'medium' => 'Moderate', 'hard' => 'Difficult'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('difficulty') === $value)>{{ $label }}</option>
                @endforeach
            </select>

            <select class="form-control" name="sort" aria-label="Sort by">
                <option value="usage" @selected(request('sort', 'usage') === 'usage')>Most used</option>
                <option value="answered" @selected(request('sort') === 'answered')>Most answered</option>
            </select>

            <div class="tb-filter-actions">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> Filter</button>
                @if(request()->hasAny(['q', 'course_id', 'category_id', 'question_type', 'difficulty', 'sort']))
                    <a href="{{ route($routePrefix.'question_banks.statistics.index') }}" class="btn btn-secondary">Reset</a>
                @endif
            </div>
        </form>

        {{-- §11 — these figures suggest; they never change the question itself. --}}
        <p class="tb-advisory">
            <i class="fa-solid fa-circle-info"></i>
            <span>Recommendations are advisory only. Nothing here edits, retires or re-weights a question.</span>
        </p>

        @if($questions->isEmpty())
            <div class="user-empty tb-empty-wrap">
                <i class="fa-solid fa-chart-column"></i>
                <h3>No questions to report on yet</h3>
                <p>Statistics will appear once students answer quizzes or exams using questions from your Test Bank.</p>
            </div>
        @else
            <div class="user-table-wrap">
                <table class="user-table">
                    <thead>
                        <tr>
                            <th>Question</th>
                            <th>Category</th>
                            <th>Difficulty</th>
                            <th>Used In</th>
                            <th style="text-align:center;">Responses</th>
                            <th style="text-align:center;">Correct</th>
                            <th>Recommendation</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($questions as $question)
                            @php
                                $usage = $question->usage;
                                $insight = $question->insight;
                                $diffClass = match ($question->difficulty) {
                                    'easy' => 'tb-chip--easy',
                                    'hard' => 'tb-chip--hard',
                                    default => 'tb-chip--medium',
                                };
                                $toneChip = match ($insight['tone'] ?? 'muted') {
                                    'info' => 'tb-chip--type',
                                    'warning' => 'tb-chip--medium',
                                    'danger' => 'tb-chip--hard',
                                    'success' => 'tb-chip--easy',
                                    default => 'tb-chip--muted',
                                };
                            @endphp
                            <tr>
                                <td>
                                    <a href="{{ route($routePrefix.'test_bank.questions.preview', $question) }}" class="user-cell-primary">
                                        {{ \Illuminate\Support\Str::limit($question->question_text, 80) }}
                                    </a>
                                    <div class="user-email">{{ $question->bank?->title ?? '—' }} · {{ $question->typeLabel() }}</div>
                                </td>
                                <td>
                                    @if($question->category)
                                        <span class="tb-chip tb-chip--muted">{{ $question->category->name }}</span>
                                    @else
                                        <span class="user-email">—</span>
                                    @endif
                                </td>
                                <td><span class="tb-chip {{ $diffClass }}">{{ $question->difficultyLabel() }}</span></td>
                                <td>
                                    <span class="tb-chip tb-chip--count">{{ $usage['quizzes'] }} quiz · {{ $usage['exams'] }} exam</span>
                                </td>
                                <td style="text-align:center;"><strong>{{ $usage['answered'] }}</strong></td>
                                <td style="text-align:center;">
                                    @if($usage['mastery'] === null)
                                        <span class="user-email">—</span>
                                    @else
                                        <strong>{{ $usage['mastery'] }}&percnt;</strong>
                                        <div class="user-email">{{ $usage['correct'] }} of {{ $usage['answered'] }}</div>
                                    @endif
                                </td>
                                <td style="max-width:340px">
                                    <span class="tb-chip {{ $toneChip }}">{{ $insight['label'] }}</span>
                                    <div class="tb-insight-msg">{{ $insight['message'] }}</div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="user-pagination">
                {{ $questions->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
