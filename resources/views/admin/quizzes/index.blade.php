@extends('layouts.admin')

@section('title', 'Quizzes')
@php $activeNav = 'quizzes'; @endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title">
            <i class="fa-solid fa-circle-question"></i>
            Quizzes
        </h2>
        <div class="page-actions">
            <a class="btn btn-primary" href="{{ route('admin.quizzes.create') }}">
                <i class="fa-solid fa-plus"></i> Add Quiz
            </a>
        </div>
    </div>
@endsection

@section('content')
    <section class="crud-card">
        <div class="crud-header">
            <div>
                <h3 style="margin:0;">All Quizzes ({{ $quizzes->total() }})</h3>
                <p style="margin:4px 0 0;font-size:.8rem;color:var(--dash-muted);">
                    Manage quiz assessments and review publication status across classes.
                </p>
            </div>
        </div>

        <form class="table-toolbar" method="GET" action="{{ route('admin.quizzes.index') }}">
            <input name="search" value="{{ request('search') }}" placeholder="Search quizzes..." aria-label="Search quizzes" class="form-control">
            <select name="status" aria-label="Filter status" class="form-control" style="max-width:170px;">
                <option value="">All statuses</option>
                <option value="published" @selected(request('status') === 'published')>Published</option>
                <option value="draft" @selected(request('status') === 'draft')>Draft</option>
            </select>
            <button class="btn btn-primary btn-sm" type="submit"><i class="fa-solid fa-filter"></i> Filter</button>
            <a class="btn btn-secondary btn-sm" href="{{ route('admin.quizzes.index') }}">Clear</a>
        </form>

        <div class="table-responsive">
            <table class="crud-table">
                <thead>
                    <tr>
                        <th>Title</th>
                        <th>Course</th>
                        <th>Class</th>
                        <th>Status</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($quizzes as $quiz)
                        <tr>
                            <td style="font-weight:600;">{{ $quiz->title }}</td>
                            <td>{{ $quiz->class?->course?->title ?? '—' }}</td>
                            <td>{{ $quiz->class?->code ?? '—' }}</td>
                            <td>
                                <span class="badge {{ $quiz->status === 'published' ? 'badge-active' : 'badge-secondary' }}">
                                    {{ ucfirst($quiz->status) }}
                                </span>
                            </td>
                            <td style="text-align:right;">
                                <div style="display:inline-flex;gap:6px;">
                                    <a class="btn btn-sm btn-secondary" href="{{ route('admin.quizzes.show', $quiz) }}" title="View">
                                        <i class="fa-solid fa-eye"></i> View
                                    </a>
                                    <a class="btn btn-sm btn-secondary" href="{{ route('admin.quizzes.edit', $quiz) }}" title="Edit">
                                        <i class="fa-solid fa-pen"></i> Edit
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" style="text-align:center;padding:36px 20px;color:var(--dash-muted);">
                                No quizzes found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="crud-pagination">
            {{ $quizzes->appends(request()->query())->links() }}
        </div>
    </section>
@endsection
