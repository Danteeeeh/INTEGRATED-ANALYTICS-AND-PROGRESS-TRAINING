@extends('layouts.admin')

@section('title', 'Grading Schemes')

@section('content')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-sliders"></i> Grading Schemes</h2>
    </div>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="crud-card">
        <div class="crud-header"><h3>Class weight configuration</h3></div>
        <div class="table-responsive">
            <table class="crud-table">
                <thead><tr><th>Class</th><th>Course</th><th>Period</th><th>Active version</th><th>WW / PT / QA</th><th>Missing policy</th><th></th></tr></thead>
                <tbody>
                    @forelse($classes as $class)
                        @php $scheme = $class->gradingSchemes->first(); @endphp
                        <tr>
                            <td>{{ $class->code }}</td>
                            <td>{{ $class->course?->title }}</td>
                            <td>{{ $class->academicPeriod?->name ?? '—' }}</td>
                            <td>{{ $scheme ? 'v'.$scheme->version : 'Not configured' }}</td>
                            <td>{{ $scheme ? $scheme->ww_weight.'% / '.$scheme->pt_weight.'% / '.$scheme->qa_weight.'%' : '30% / 50% / 20% default' }}</td>
                            <td>{{ $scheme?->missing_score_policy ?? 'incomplete' }}</td>
                            <td><a href="{{ route('admin.grading-schemes.edit', $class) }}" class="btn btn-sm btn-primary">Configure</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" style="text-align:center;padding:20px">No classes yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div style="padding:12px">{{ $classes->links() }}</div>
    </div>
@endsection
