@extends('layouts.aa')

@php $activeNav = 'grading'; @endphp

@section('title', 'Grading Review')

@section('content')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-stamp"></i> Academic Affairs Grading Dashboard</h2>
        <a href="{{ route('aa.grading.export') }}" class="btn btn-secondary"><i class="fa-solid fa-file-export"></i> Export Official Grades</a>
    </div>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="stats-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:18px">
        <div class="crud-card" style="padding:16px"><div class="text-muted" style="font-size:.7rem;text-transform:uppercase">Sheets</div><strong style="font-size:1.6rem">{{ $stats['total'] }}</strong></div>
        <div class="crud-card" style="padding:16px"><div class="text-muted" style="font-size:.7rem;text-transform:uppercase">Awaiting review</div><strong style="font-size:1.6rem">{{ $stats['awaiting_review'] }}</strong></div>
        <div class="crud-card" style="padding:16px"><div class="text-muted" style="font-size:.7rem;text-transform:uppercase">Approved</div><strong style="font-size:1.6rem">{{ $stats['approved'] }}</strong></div>
        <div class="crud-card" style="padding:16px"><div class="text-muted" style="font-size:.7rem;text-transform:uppercase">Published / locked</div><strong style="font-size:1.6rem">{{ $stats['published'] }}</strong></div>
        <div class="crud-card" style="padding:16px"><div class="text-muted" style="font-size:.7rem;text-transform:uppercase">Returned</div><strong style="font-size:1.6rem">{{ $stats['returned'] }}</strong></div>
        <div class="crud-card" style="padding:16px"><div class="text-muted" style="font-size:.7rem;text-transform:uppercase">Incomplete records</div><strong style="font-size:1.6rem">{{ $stats['incomplete_records'] }}</strong></div>
        <div class="crud-card" style="padding:16px"><div class="text-muted" style="font-size:.7rem;text-transform:uppercase">Official average</div><strong style="font-size:1.6rem">{{ number_format($stats['average_official'], 2) }}</strong></div>
    </div>

    <div class="crud-card" style="margin-bottom:18px">
        <div class="crud-header"><h3>Filters</h3></div>
        <form method="GET" action="{{ route('aa.grading.index') }}" style="padding:16px;display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;align-items:end">
            <div class="form-field"><label>Status</label><select name="status"><option value="">All statuses</option>@foreach($statuses as $value => $label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="form-field"><label>Academic period</label><select name="academic_period_id"><option value="">All periods</option>@foreach($periods as $period)<option value="{{ $period->id }}" @selected((string) request('academic_period_id') === (string) $period->id)>{{ $period->name }}</option>@endforeach</select></div>
            <div class="form-field"><label>Class</label><select name="class_id"><option value="">All classes</option>@foreach($classes as $class)<option value="{{ $class->id }}" @selected((string) request('class_id') === (string) $class->id)>{{ $class->code }} — {{ $class->course?->code }}</option>@endforeach</select></div>
            <div><button class="btn btn-primary">Apply</button> <a href="{{ route('aa.grading.index') }}" class="btn btn-secondary">Reset</a></div>
        </form>
    </div>

    <div class="crud-card">
        <div class="crud-header"><h3>Grade sheets</h3></div>
        <div class="table-responsive">
            <table class="crud-table">
                <thead><tr><th>Class</th><th>Course</th><th>Instructor</th><th>Period</th><th>Status</th><th>Students</th><th>Official</th><th>Incomplete</th><th>Average</th><th></th></tr></thead>
                <tbody>
                    @forelse($sheets as $sheet)
                        <tr>
                            <td>{{ $sheet->class?->code }}</td>
                            <td>{{ $sheet->class?->course?->title }}</td>
                            <td>{{ $sheet->instructor?->name ?? '—' }}</td>
                            <td>{{ $sheet->academicPeriod?->name ?? '—' }}</td>
                            <td><span class="badge">{{ $sheet->statusLabel() }}</span></td>
                            <td>{{ $sheet->records_count }}</td>
                            <td>{{ $sheet->official_count }}</td>
                            <td>{{ $sheet->incomplete_count }}</td>
                            <td>{{ $sheet->average_grade !== null ? number_format((float) $sheet->average_grade, 2) : '—' }}</td>
                            <td><a href="{{ route('aa.grading.show', $sheet) }}" class="btn btn-sm btn-primary">Review</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="10" style="text-align:center;padding:20px">No grade sheets match the filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div style="padding:12px">{{ $sheets->links() }}</div>
    </div>
@endsection
