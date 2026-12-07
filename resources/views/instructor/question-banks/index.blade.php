@extends('layouts.instructor')

@section('title', 'Test Bank')
@php
    $activeNav = 'question_banks';
    $totalBanks = method_exists($questionBanks, 'total') ? $questionBanks->total() : $questionBanks->count();
    $myBanksOnPage = $questionBanks->filter(fn ($b) => $b->created_by === auth()->id())->count();
    $sharedOnPage = $questionBanks->filter(fn ($b) => (bool) $b->is_shared)->count();
    $questionsOnPage = $questionBanks->sum(fn ($b) => (int) ($b->questions_count ?? $b->questions->count()));
@endphp

@section('content')
<div class="user-page">
    <x-user-page-header
        title="Test Bank"
        subtitle="Reusable question banks for your quizzes, assignments and exams."
        icon="fa-database"
        kicker="Assessment library"
    >
        <x-slot name="actions">
            <a href="{{ route('instructor.test_bank.index') }}" class="btn btn-secondary"><i class="fa-solid fa-list-check"></i> All Questions</a>
            <a href="{{ route('instructor.question_banks.create') }}" class="btn btn-primary"><i class="fa-solid fa-plus"></i> New Bank</a>
        </x-slot>
    </x-user-page-header>

    @include('instructor.question-banks._tabs', ['activeTab' => 'banks'])

    <div class="user-stat-grid">
        <x-user-stat-card label="Question Banks" :value="$totalBanks" icon="fa-database" trend="Matching filters" />
        <x-user-stat-card label="Questions Listed" :value="$questionsOnPage" icon="fa-circle-question" trend="On this page" />
        <x-user-stat-card label="Created By You" :value="$myBanksOnPage" icon="fa-user-pen" trend="Editable banks" />
        <x-user-stat-card label="Shared Banks" :value="$sharedOnPage" icon="fa-share-nodes" trend="Reusable across faculty" />
    </div>

    @if(session('success'))
        <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ session('error') }}</div>
    @endif

    <div class="user-panel">
        <form class="tb-filter-bar" method="GET" action="{{ route('instructor.question_banks.index') }}">
            <div class="tb-search-field">
                <input class="form-control" name="search" value="{{ request('search') }}" placeholder="Search question banks..." aria-label="Search question banks">
            </div>

            <select class="form-control" name="scope" aria-label="Filter scope">
                <option value="">All Banks</option>
                <option value="mine" @selected(request('scope') === 'mine')>My Banks</option>
                <option value="shared" @selected(request('scope') === 'shared')>Shared With Me</option>
            </select>

            <select class="form-control" name="course_id" aria-label="Filter course">
                <option value="">All Courses</option>
                @foreach($courses as $course)
                    <option value="{{ $course->id }}" @selected(request('course_id') == $course->id)>{{ $course->code }} — {{ $course->title }}</option>
                @endforeach
            </select>

            <select class="form-control" name="class_id" aria-label="Filter class">
                <option value="">All Classes</option>
                @foreach($classes as $class)
                    <option value="{{ $class->id }}" @selected(request('class_id') == $class->id)>{{ $class->code }} — {{ $class->course?->title }}</option>
                @endforeach
            </select>

            <select class="form-control" name="status" aria-label="Filter status">
                <option value="">All Statuses</option>
                @foreach(['draft' => 'Draft', 'active' => 'Active', 'archived' => 'Archived'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>

            <div class="tb-filter-actions">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> Filter</button>
                @if(request()->hasAny(['search', 'scope', 'course_id', 'class_id', 'status']))
                    <a href="{{ route('instructor.question_banks.index') }}" class="btn btn-secondary">Reset</a>
                @endif
            </div>
        </form>

        @if($questionBanks->isEmpty())
            <div class="user-empty tb-empty-wrap">
                <i class="fa-solid fa-database"></i>
                <h3>No question banks yet</h3>
                <p>Create a reusable bank to organize multiple-choice, identification, and essay questions for your quizzes and exams.</p>
                <a href="{{ route('instructor.question_banks.create') }}" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Create your first bank</a>
            </div>
        @else
            <div class="user-table-wrap">
                <table class="user-table">
                    <thead>
                        <tr>
                            <th>Bank</th>
                            <th>Course / Class</th>
                            <th>Category</th>
                            <th style="text-align:center;">Questions</th>
                            <th>Status</th>
                            <th>Created By</th>
                            <th style="text-align:right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($questionBanks as $bank)
                            @php $qCount = (int) ($bank->questions_count ?? $bank->questions->count()); @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('instructor.question_banks.show', $bank) }}" class="user-cell-primary">{{ $bank->title }}</a>
                                    <div class="user-email">{{ $bank->code ?? '—' }}</div>
                                </td>
                                <td>
                                    <span class="tb-chip tb-chip--type">{{ $bank->course?->code ?? 'General' }}</span>
                                    <div class="user-email" style="margin-top:4px;">{{ $bank->class?->code ?? 'All classes' }}</div>
                                </td>
                                <td>
                                    @if($bank->category)
                                        <span class="tb-chip tb-chip--muted"><i class="fa-solid fa-tag"></i> {{ $bank->category }}</span>
                                    @else
                                        <span class="user-email">—</span>
                                    @endif
                                </td>
                                <td style="text-align:center;">
                                    <span class="tb-chip tb-chip--count">{{ $qCount }}</span>
                                </td>
                                <td>
                                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                                        <x-user-status-badge status="{{ $bank->status }}" />
                                        @if($bank->is_shared)
                                            <span class="tb-chip tb-chip--shared"><i class="fa-solid fa-share-nodes"></i> Shared</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    {{ $bank->creator?->name ?? '—' }}
                                    @if($bank->created_by === auth()->id())
                                        <div class="user-email"><em>You</em></div>
                                    @endif
                                </td>
                                <td>
                                    <div class="user-actions">
                                        <a href="{{ route('instructor.question_banks.show', $bank) }}" class="btn btn-icon" title="View"><i class="fa-solid fa-eye"></i></a>
                                        @if($bank->created_by === auth()->id())
                                            <a href="{{ route('instructor.question_banks.edit', $bank) }}" class="btn btn-icon" title="Edit bank &amp; questions"><i class="fa-solid fa-pen"></i></a>
                                            <form method="POST" action="{{ route('instructor.question_banks.destroy', $bank) }}" onsubmit="return confirm('Delete this question bank?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-icon btn-danger" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="user-pagination">
                {{ $questionBanks->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
