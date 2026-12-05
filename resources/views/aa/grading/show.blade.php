@extends('layouts.aa')

@php $activeNav = 'grading'; @endphp

@section('title', 'Review Grade Sheet')

@section('content')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-stamp"></i> {{ $sheet->class?->code }} — {{ $sheet->class?->course?->title }}</h2>
        <a href="{{ route('aa.grading.index') }}" class="btn btn-secondary">Back</a>
    </div>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul style="margin:0;padding-left:18px">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <div class="crud-card" style="margin-bottom:18px;padding:16px;display:flex;gap:26px;flex-wrap:wrap">
        <div><div class="text-muted" style="font-size:.7rem;text-transform:uppercase">Status</div><strong>{{ $sheet->statusLabel() }}</strong></div>
        <div><div class="text-muted" style="font-size:.7rem;text-transform:uppercase">Instructor</div><strong>{{ $sheet->instructor?->name ?? '—' }}</strong></div>
        <div><div class="text-muted" style="font-size:.7rem;text-transform:uppercase">Period</div><strong>{{ $sheet->academicPeriod?->name ?? '—' }}</strong></div>
        <div><div class="text-muted" style="font-size:.7rem;text-transform:uppercase">Scheme</div><strong>v{{ $sheet->scheme?->version }} · WW {{ $sheet->scheme?->ww_weight }}% · PT {{ $sheet->scheme?->pt_weight }}% · QA {{ $sheet->scheme?->qa_weight }}%</strong></div>
        <div><div class="text-muted" style="font-size:.7rem;text-transform:uppercase">Average</div><strong>{{ $sheet->average_grade !== null ? number_format((float) $sheet->average_grade, 2) : '—' }}</strong></div>
    </div>

    <div class="crud-card" style="margin-bottom:18px">
        <div style="padding:16px;display:flex;gap:10px;flex-wrap:wrap;align-items:center">
            @if($sheet->status === 'submitted_for_review')
                <form method="POST" action="{{ route('aa.grading.start-review', $sheet) }}">@csrf<button class="btn btn-primary">Start Academic Review</button></form>
            @endif
            @if($sheet->status === 'under_academic_review')
                <form method="POST" action="{{ route('aa.grading.approve', $sheet) }}">@csrf<input name="review_notes" placeholder="Approval note (optional)" style="min-width:240px"><button class="btn btn-primary">Approve</button></form>
            @endif
            @if(in_array($sheet->status, ['under_academic_review', 'approved'], true))
                <form method="POST" action="{{ route('aa.grading.return', $sheet) }}" style="display:flex;gap:8px;align-items:center">@csrf<input name="review_notes" placeholder="Reason for return (required)" required style="min-width:260px"><button class="btn btn-secondary">Return for Correction</button></form>
            @endif
            @if($sheet->status === 'approved')
                <form method="POST" action="{{ route('aa.grading.publish', $sheet) }}">@csrf<button class="btn btn-primary" onclick="return confirm('Publish official grades? Teachers will no longer be able to overwrite them.')">Publish Official Grades</button></form>
            @endif
            @if($sheet->status === 'published')
                <form method="POST" action="{{ route('aa.grading.lock', $sheet) }}">@csrf<button class="btn btn-secondary" onclick="return confirm('Lock this grading period?')">Lock Grading Period</button></form>
            @endif
            @if($sheet->status === 'locked')
                <div class="alert alert-info" style="margin:0">Period locked. Any further change requires an authorized adjustment below and is revision-tracked.</div>
            @endif
        </div>
    </div>

    <div class="crud-card">
        <div class="crud-header"><h3>Grade records</h3><span>{{ $records->count() }}</span></div>
        <div class="table-responsive">
            <table class="crud-table">
                <thead><tr><th>Student</th><th>WW %</th><th>PT %</th><th>QA %</th><th>Initial</th><th>Final</th><th>Remarks</th><th>Official</th><th>Revision</th><th>Adjust</th></tr></thead>
                <tbody>
                    @forelse($records as $record)
                        <tr>
                            <td>{{ $record->student?->name }}<div class="text-muted" style="font-size:.72rem">{{ $record->student?->identifier }}</div></td>
                            <td>{{ $record->ww_percent !== null ? number_format($record->ww_percent, 2) : '—' }}</td>
                            <td>{{ $record->pt_percent !== null ? number_format($record->pt_percent, 2) : '—' }}</td>
                            <td>{{ $record->qa_percent !== null ? number_format($record->qa_percent, 2) : '—' }}</td>
                            <td>{{ $record->initial_grade !== null ? number_format($record->initial_grade, 2) : '—' }}</td>
                            <td><strong>{{ $record->final_grade !== null ? number_format($record->final_grade, 2) : '—' }}</strong></td>
                            <td>{{ ucfirst($record->remarks) }}</td>
                            <td>{{ $record->is_official ? 'Yes' : 'No' }}</td>
                            <td>{{ $record->revision }}</td>
                            <td>
                                @if($record->is_official)
                                    <form method="POST" action="{{ route('aa.grading.adjust', $record) }}" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
                                        @csrf
                                        <input type="number" name="final_grade" value="{{ $record->final_grade }}" min="0" max="100" step="0.01" required style="width:90px">
                                        <input name="reason" placeholder="Reason" required style="min-width:150px">
                                        <button class="btn btn-sm btn-secondary">Adjust</button>
                                    </form>
                                @else
                                    <span class="text-muted">Not official yet</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" style="text-align:center;padding:20px">No student records.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="crud-card" style="margin-top:18px">
        <div class="crud-header"><h3>Workflow audit</h3></div>
        <ul style="padding:16px 24px;margin:0">
            @forelse($sheet->events->sortByDesc('created_at') as $event)
                <li style="margin-bottom:8px"><strong>{{ ucfirst(str_replace('_', ' ', $event->to_status)) }}</strong> — {{ $event->actor?->name ?? 'System' }}, {{ $event->created_at?->format('M d, Y g:i A') }}@if($event->reason)<div class="text-muted" style="font-size:.8rem">{{ $event->reason }}</div>@endif</li>
            @empty
                <li class="text-muted">No workflow events yet.</li>
            @endforelse
        </ul>
    </div>
@endsection
