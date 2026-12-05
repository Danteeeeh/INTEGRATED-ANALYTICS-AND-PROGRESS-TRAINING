@extends('layouts.student')

@php $activeNav = 'grades'; @endphp

@section('title', 'My Official Grades')

@section('content')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-graduation-cap"></i> My Official Grades</h2>
    </div>

    <div class="alert alert-info">
        These are the <strong>official published grades</strong> released by Academic Affairs. Preliminary gradebook scores are not official and are not shown here.
    </div>

    <div class="crud-card">
        <div class="crud-header"><h3>Published records</h3></div>
        <div class="table-responsive">
            <table class="crud-table">
                <thead><tr><th>Subject</th><th>Class</th><th>Period</th><th>WW %</th><th>PT %</th><th>QA %</th><th>Final Grade</th><th>Remarks</th><th>Published</th></tr></thead>
                <tbody>
                    @forelse($records as $record)
                        <tr>
                            <td>{{ $record->class?->course?->title }}<div class="text-muted" style="font-size:.72rem">{{ $record->class?->course?->code }}</div></td>
                            <td>{{ $record->class?->code }}</td>
                            <td>{{ $record->academicPeriod?->name ?? '—' }}</td>
                            <td>{{ $record->ww_percent !== null ? number_format($record->ww_percent, 2) : '—' }}</td>
                            <td>{{ $record->pt_percent !== null ? number_format($record->pt_percent, 2) : '—' }}</td>
                            <td>{{ $record->qa_percent !== null ? number_format($record->qa_percent, 2) : '—' }}</td>
                            <td><strong>{{ $record->final_grade !== null ? number_format($record->final_grade, 2) : '—' }}</strong></td>
                            <td>{{ ucfirst($record->remarks) }}</td>
                            <td>{{ $record->published_at?->format('M d, Y') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" style="text-align:center;padding:20px">No official grades have been published yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
