@extends('layouts.instructor')

@php $activeNav = 'gradebook'; @endphp

@section('title', 'Grade Sheet')

@section('content')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-table-list"></i> Grade Sheet — {{ $class->code }}</h2>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a href="{{ route('instructor.classes.grading.f2f.index', $class) }}" class="btn btn-primary"><i class="fa-solid fa-chalkboard-user"></i> F2F Manual Grading</a>
            <a href="{{ route('instructor.classes.gradebook.scheme.edit', $class) }}" class="btn btn-secondary">Grading Scheme</a>
            <a href="{{ route('instructor.classes.grading.home.index', $class) }}" class="btn btn-secondary">Home-Based Assessments</a>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul style="margin:0;padding-left:18px">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <div class="crud-card" style="margin-bottom:18px">
        <div style="padding:16px;display:flex;gap:24px;flex-wrap:wrap;align-items:center">
            <div><div class="text-muted" style="font-size:.7rem;text-transform:uppercase">Status</div><strong>{{ $sheet->statusLabel() }}</strong></div>
            <div><div class="text-muted" style="font-size:.7rem;text-transform:uppercase">Scheme</div><strong>v{{ $scheme?->version }} · WW {{ $scheme?->ww_weight }}% · PT {{ $scheme?->pt_weight }}% · QA {{ $scheme?->qa_weight }}%</strong></div>
            <div><div class="text-muted" style="font-size:.7rem;text-transform:uppercase">Class average</div><strong>{{ $sheet->average_grade !== null ? number_format((float) $sheet->average_grade, 2) : '—' }}</strong></div>
            <div><div class="text-muted" style="font-size:.7rem;text-transform:uppercase">Incomplete</div><strong>{{ $sheet->incomplete_students }}</strong></div>
        </div>
    </div>

    <div class="crud-card" style="margin-bottom:18px">
        <div style="padding:16px;display:flex;gap:10px;flex-wrap:wrap;align-items:center">
            @if($sheet->teacherCanEdit())
                @if($sheet->status === 'draft')
                    <form method="POST" action="{{ route('instructor.classes.gradebook.sheet.start', $class) }}">
                        @csrf
                        <button class="btn btn-secondary"><i class="fa-solid fa-play"></i> Start Assessment Period</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('instructor.classes.gradebook.sheet.compute', $class) }}">
                    @csrf
                    <button class="btn btn-primary"><i class="fa-solid fa-calculator"></i> Compute Preliminary Grades</button>
                </form>
                @if($records->count() > 0 && in_array($sheet->status, ['computed', 'returned_for_correction'], true))
                    <form method="POST" action="{{ route('instructor.classes.gradebook.sheet.submit', $class) }}" style="display:flex;gap:8px;align-items:center">
                        @csrf
                        <input name="notes" placeholder="Note for AA (optional)" maxlength="2000" style="min-width:260px">
                        <button class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> Submit for AA Review</button>
                    </form>
                @endif
            @else
                <div class="alert alert-info" style="margin:0">This sheet is frozen for academic review or publication. Teachers cannot overwrite it.</div>
            @endif
        </div>
        <p style="margin:0;padding:0 16px 14px;color:#94a3b8;font-size:.8rem">
            Computed values are <strong>preliminary</strong>. Only Academic Affairs can approve, publish, or lock official grades.
        </p>
    </div>

    <div class="crud-card">
        <div class="crud-header"><h3>Students</h3><span>{{ $records->count() }} record(s)</span></div>
        <div class="table-responsive">
            <table class="crud-table">
                <thead>
                    <tr>
                        <th>Student</th><th>F2F %</th><th>Online %</th><th>WW %</th><th>PT %</th><th>QA %</th>
                        <th>Initial</th><th>Final</th><th>Remarks</th><th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($records as $record)
                        @php
                            $modality = $record->calculation_payload['modality_breakdown'] ?? [];
                            $f2fPct = $modality['f2f']['percent'] ?? null;
                            $onlinePct = $modality['online']['percent'] ?? null;
                        @endphp
                        <tr>
                            <td>{{ $record->student?->name }}<div class="text-muted" style="font-size:.72rem">{{ $record->student?->identifier }}</div></td>
                            <td>{{ $f2fPct !== null ? number_format((float) $f2fPct, 2).'%' : '—' }}</td>
                            <td>{{ $onlinePct !== null ? number_format((float) $onlinePct, 2).'%' : '—' }}</td>
                            <td>{{ $record->ww_percent !== null ? number_format($record->ww_percent, 2) : '—' }}</td>
                            <td>{{ $record->pt_percent !== null ? number_format($record->pt_percent, 2) : '—' }}</td>
                            <td>{{ $record->qa_percent !== null ? number_format($record->qa_percent, 2) : '—' }}</td>
                            <td>{{ $record->initial_grade !== null ? number_format($record->initial_grade, 2) : '—' }}</td>
                            <td><strong>{{ $record->final_grade !== null ? number_format($record->final_grade, 2) : '—' }}</strong></td>
                            <td>{{ ucfirst($record->remarks) }}</td>
                            <td>{{ ucfirst($record->status) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="10" style="text-align:center;padding:20px">No records yet. Compute after encoding scores.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($sheet->events->isNotEmpty())
        <div class="crud-card" style="margin-top:18px">
            <div class="crud-header"><h3>Workflow history</h3></div>
            <ul style="padding:16px 24px;margin:0">
                @foreach($sheet->events->sortByDesc('created_at') as $event)
                    <li style="margin-bottom:8px">
                        <strong>{{ ucfirst(str_replace('_', ' ', $event->to_status)) }}</strong>
                        — {{ $event->actor?->name ?? 'System' }}, {{ $event->created_at?->format('M d, Y g:i A') }}
                        @if($event->reason)<div class="text-muted" style="font-size:.8rem">{{ $event->reason }}</div>@endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
@endsection
