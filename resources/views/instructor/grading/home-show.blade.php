@extends('layouts.instructor')

@php $activeNav = 'gradebook'; @endphp

@section('title', 'Evaluate Home-Based Assessment')

@section('content')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-house-laptop"></i> {{ $gradeItem->title }} — {{ $class->code }}</h2>
        <a href="{{ route('instructor.classes.grading.home.index', $class) }}" class="btn btn-secondary">Back</a>
    </div>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul style="margin:0;padding-left:18px">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <div class="crud-card" style="margin-bottom:18px;padding:16px">
        <strong>{{ $gradeItem->title }}</strong> · {{ strtoupper($gradeItem->component) }} · {{ $gradeItem->max_points }} points · {{ str_replace('_', ' ', ucfirst($gradeItem->delivery_mode)) }}
        @if($gradeItem->home_instructions)<p style="margin:8px 0 0;color:#94a3b8">{{ $gradeItem->home_instructions }}</p>@endif
    </div>

    <div class="crud-card">
        <div class="crud-header"><h3>Submissions</h3></div>
        <div class="table-responsive">
            <table class="crud-table">
                <thead><tr><th>Student</th><th>Submitted</th><th>Attempt</th><th>Content</th><th>Attachments</th><th>Status</th><th>Evaluate</th></tr></thead>
                <tbody>
                    @forelse($submissions as $submission)
                        <tr>
                            <td>{{ $submission->student?->name }}</td>
                            <td>{{ $submission->submitted_at?->format('M d, Y g:i A') ?? '—' }}</td>
                            <td>{{ $submission->attempt }}</td>
                            <td style="max-width:260px">{{ \Illuminate\Support\Str::limit($submission->content, 120) ?: '—' }}</td>
                            <td>
                                @foreach($submission->attachments ?? [] as $attachment)
                                    @if(is_array($attachment) && isset($attachment['path']))
                                        <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($attachment['path']) }}" target="_blank" rel="noopener">{{ $attachment['name'] ?? 'File' }}</a><br>
                                    @endif
                                @endforeach
                            </td>
                            <td>{{ ucfirst($submission->status) }}@if($submission->score !== null)<div class="text-muted">{{ $submission->score }}/{{ $gradeItem->max_points }}</div>@endif</td>
                            <td>
                                <form method="POST" action="{{ route('instructor.classes.grading.home.evaluate', [$class, $submission]) }}" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
                                    @csrf
                                    <input type="number" name="score" min="0" max="{{ $gradeItem->max_points }}" step="0.01" value="{{ $submission->score }}" required style="width:90px">
                                    <select name="status"><option value="evaluated">Evaluated</option><option value="returned">Return</option></select>
                                    <input name="feedback" value="{{ $submission->feedback }}" placeholder="Feedback" style="min-width:150px">
                                    <button class="btn btn-sm btn-primary">Save</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" style="text-align:center;padding:20px">No student submissions yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
