@extends('layouts.instructor')

@php $activeNav = 'grading'; @endphp

@section('title', 'Grade Sheets')

@section('content')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-table-list"></i> Grade Sheets</h2>
    </div>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="crud-card">
        <div class="crud-header"><h3>My classes</h3></div>
        <div class="table-responsive">
            <table class="crud-table">
                <thead><tr><th>Class</th><th>Course</th><th>Period</th><th>Students</th><th>Latest Status</th><th>Average</th><th></th></tr></thead>
                <tbody>
                    @forelse($classes as $class)
                        @php $sheet = $class->gradeSheets->first(); @endphp
                        <tr>
                            <td>{{ $class->code }}</td>
                            <td>{{ $class->course?->title }}</td>
                            <td>{{ $class->academicPeriod?->name ?? '—' }}</td>
                            <td>{{ $class->active_students }}</td>
                            <td>{{ $sheet?->statusLabel() ?? 'Not started' }}</td>
                            <td>{{ $sheet?->average_grade !== null ? number_format((float) $sheet->average_grade, 2) : '—' }}</td>
                            <td>
                                <a href="{{ route('instructor.classes.gradebook.scheme.edit', $class) }}" class="btn btn-sm btn-secondary">Scheme</a>
                                <a href="{{ route('instructor.classes.gradebook.sheet.show', $class) }}" class="btn btn-sm btn-primary">Grade Sheet</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" style="text-align:center;padding:20px">No classes assigned.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
