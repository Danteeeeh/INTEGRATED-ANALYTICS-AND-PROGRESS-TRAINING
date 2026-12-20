@extends('layouts.aa')

@section('title', 'Courses (View-Only)')
@php
    $activeNav = 'courses';
    $pageTitle = 'Courses — View Only';
    $pageIcon = '<i class="fa-solid fa-book"></i>';
    $currentFilter = $filter ?? request('filter', 'all');
@endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title">
            <i class="fa-solid fa-book"></i>
            Courses — Inspection Queue
        </h2>
    </div>
@endsection

@section('content')
    <div class="crud-card">
        <div class="crud-header" style="flex-wrap:wrap;gap:12px;">
            <div>
                <h3 style="margin:0;">All courses (View Only)</h3>
                <p style="margin:4px 0 0;font-size:.8rem;color:var(--dash-muted);">
                    Use filter pills to spot courses needing attention without opening every course one by one.
                </p>
            </div>
            <div style="display:flex;gap:6px;flex-wrap:wrap;">
                @foreach([
                    'all' => 'All Courses',
                    'pending' => 'Pending Review',
                    'missing' => 'Missing Modules',
                    'flagged' => 'Flagged',
                ] as $fKey => $fLabel)
                    <a href="{{ route('aa.courses.index', array_filter(['filter' => $fKey === 'all' ? null : $fKey, 'search' => request('search')])) }}"
                       class="btn btn-sm {{ $currentFilter === $fKey ? 'btn-primary' : 'btn-secondary' }}">
                        {{ $fLabel }}
                    </a>
                @endforeach
            </div>
        </div>

        <form class="table-toolbar" method="GET" action="{{ route('aa.courses.index') }}">
            @if($currentFilter !== 'all')
                <input type="hidden" name="filter" value="{{ $currentFilter }}">
            @endif
            <input name="search" value="{{ request('search') }}" placeholder="Search course title or code..." aria-label="Search courses">
            <button type="submit" class="btn btn-secondary"><i class="fa-solid fa-filter"></i> Filter</button>
            <a href="{{ route('aa.courses.index') }}" class="btn btn-secondary">Clear</a>
        </form>

        <div class="table-responsive">
            <table class="crud-table">
                <thead>
                    <tr>
                        <th>Course</th>
                        <th>Code</th>
                        <th style="text-align:center;">Classes</th>
                        <th style="text-align:center;">Faculty Modules</th>
                        <th style="text-align:center;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($courses as $course)
                        <tr>
                            <td><a href="{{ route('aa.courses.show', $course) }}" style="font-weight:600;color:var(--dash-accent);text-decoration:none;">{{ $course->title }}</a></td>
                            <td>{{ $course->code }}</td>
                            <td style="text-align:center;">{{ $course->classes_count }}</td>
                            <td style="text-align:center;">
                                @if(($course->modules_count ?? 0) === 0)
                                    <span class="badge badge-danger">No Modules</span>
                                @elseif(($course->flagged_modules_count ?? 0) > 0)
                                    <span class="badge badge-danger">{{ $course->flagged_modules_count }} Flagged</span>
                                @elseif(($course->pending_modules_count ?? 0) > 0)
                                    <span class="badge badge-warning">{{ $course->pending_modules_count }} Pending / {{ $course->modules_count }} Total</span>
                                @else
                                    <span class="badge badge-active">{{ $course->modules_count }} Uploaded</span>
                                @endif
                            </td>
                            <td style="text-align:center;"><span style="text-transform:capitalize;">{{ $course->status }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" style="text-align:center;padding:30px;color:var(--dash-muted);">Walang course na tugma sa filter na ito.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="crud-pagination">
            {{ $courses->links() }}
        </div>
    </div>
@endsection
