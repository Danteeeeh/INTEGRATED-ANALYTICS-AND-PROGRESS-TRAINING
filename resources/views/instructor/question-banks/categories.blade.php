@php
    $routePrefix = auth()->user()->isAdmin() ? 'admin.' : 'instructor.';
    $layout = auth()->user()->isAdmin() ? 'layouts.admin' : 'layouts.instructor';
@endphp
@extends($layout)

@section('title', 'Test Bank — Categories')
@php $activeNav = 'question_banks'; @endphp

@section('content')
<div class="user-page">
    <x-user-page-header
        title="Test Bank"
        subtitle="Topic categories used to group questions and to set selection quotas."
        icon="fa-tag"
        kicker="Question organization"
    >
        <x-slot name="actions">
            <a href="{{ route($routePrefix.'test_bank.index') }}" class="btn btn-secondary"><i class="fa-solid fa-list-check"></i> All Questions</a>
        </x-slot>
    </x-user-page-header>

    @include('instructor.question-banks._tabs', ['activeTab' => 'categories'])

    @if(session('success'))
        <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">
            <i class="fa-solid fa-circle-exclamation"></i>
            {{ $errors->first() }}
        </div>
    @endif

    <div class="user-panel">
        <div class="user-panel-head"><h3><i class="fa-solid fa-plus"></i> New Category</h3></div>
        <div class="user-panel-body">
            <form method="POST" action="{{ route($routePrefix.'question_banks.categories.store') }}" style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;">
                @csrf

                <label style="flex:1 1 200px;display:flex;flex-direction:column;gap:6px;margin:0;">
                    <span class="tb-cat-label">Name</span>
                    <input class="form-control" name="name" value="{{ old('name') }}" placeholder="e.g. Computer Hardware" required maxlength="120">
                </label>

                <label style="flex:1 1 240px;display:flex;flex-direction:column;gap:6px;margin:0;">
                    <span class="tb-cat-label">Course <em style="font-weight:400">(blank = shared)</em></span>
                    <select class="form-control" name="course_id">
                        <option value="">Shared across all courses</option>
                        @foreach($courses as $course)
                            <option value="{{ $course->id }}" @selected(old('course_id') == $course->id)>{{ $course->code }} — {{ $course->title }}</option>
                        @endforeach
                    </select>
                </label>

                <label style="flex:2 1 280px;display:flex;flex-direction:column;gap:6px;margin:0;">
                    <span class="tb-cat-label">Description</span>
                    <input class="form-control" name="description" value="{{ old('description') }}" placeholder="Optional — what belongs in this topic" maxlength="500">
                </label>

                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Add Category</button>
            </form>
        </div>
    </div>

    <div class="user-panel">
        <form class="tb-filter-bar" method="GET" action="{{ route($routePrefix.'question_banks.categories.index') }}">
            <div class="tb-search-field">
                <input class="form-control" name="q" value="{{ request('q') }}" placeholder="Search categories..." aria-label="Search categories">
            </div>

            <select class="form-control" name="course_id" aria-label="Filter course">
                <option value="">All Courses</option>
                @foreach($courses as $course)
                    <option value="{{ $course->id }}" @selected(request('course_id') == $course->id)>{{ $course->code }} — {{ $course->title }}</option>
                @endforeach
            </select>

            <select class="form-control" name="scope" aria-label="Filter scope">
                <option value="">All Scopes</option>
                <option value="global" @selected(request('scope') === 'global')>Shared Only</option>
                <option value="mine" @selected(request('scope') === 'mine')>Created by Me</option>
            </select>

            <div class="tb-filter-actions">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> Filter</button>
                @if(request()->hasAny(['q', 'course_id', 'scope']))
                    <a href="{{ route($routePrefix.'question_banks.categories.index') }}" class="btn btn-secondary">Reset</a>
                @endif
            </div>
        </form>

        @if($categories->isEmpty())
            <div class="user-empty tb-empty-wrap">
                <i class="fa-solid fa-tag"></i>
                <h3>No categories match these filters</h3>
                <p>Add a new category above to organize questions by topic or unit.</p>
            </div>
        @else
            <div class="tb-cat-grid">
                @foreach($categories as $category)
                    <div class="tb-cat-card">
                        <div class="tb-cat-head">
                            <strong>{{ $category->name }}</strong>
                            <span class="tb-chip tb-chip--count">
                                {{ $category->questions_count }} question(s) · {{ $category->active_questions_count }} live
                            </span>
                        </div>

                        <form method="POST" action="{{ route($routePrefix.'question_banks.categories.update', $category) }}" style="display:flex;flex-direction:column;gap:10px">
                            @csrf
                            @method('PUT')

                            <label style="display:flex;flex-direction:column;gap:5px;margin:0;">
                                <span class="tb-cat-label">Name</span>
                                <input class="form-control" name="name" value="{{ old('name', $category->name) }}" required maxlength="120">
                            </label>

                            <label style="display:flex;flex-direction:column;gap:5px;margin:0;">
                                <span class="tb-cat-label">Course <em style="font-weight:400">(blank = shared)</em></span>
                                <select class="form-control" name="course_id">
                                    <option value="">Shared across all courses</option>
                                    @foreach($courses as $course)
                                        <option value="{{ $course->id }}" @selected($category->course_id == $course->id)>{{ $course->code }} — {{ $course->title }}</option>
                                    @endforeach
                                </select>
                            </label>

                            <label style="display:flex;flex-direction:column;gap:5px;margin:0;">
                                <span class="tb-cat-label">Description</span>
                                <input class="form-control" name="description" value="{{ old('description', $category->description) }}" maxlength="500">
                            </label>

                            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-top:2px">
                                <span class="user-email">{{ $category->creator?->name ?? '—' }}{{ $category->created_by === auth()->id() ? ' (you)' : '' }}</span>
                                <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                            </div>
                        </form>

                        <div class="tb-cat-foot">
                            <a href="{{ route($routePrefix.'test_bank.index', ['category_id' => $category->id]) }}" class="btn btn-secondary btn-sm">
                                <i class="fa-solid fa-list-check"></i> View questions
                            </a>

                            <form method="POST" action="{{ route($routePrefix.'question_banks.categories.destroy', $category) }}"
                                  onsubmit="return confirm('Delete this category? Questions using it must be reassigned first.')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-icon btn-danger" title="Delete"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="user-pagination">
                {{ $categories->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
