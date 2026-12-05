@extends('layouts.student')

@php $activeNav = 'classes'; @endphp

@section('title', 'Home-Based Assessments')

@section('content')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-house-laptop"></i> Home-Based Assessments — {{ $class->code }}</h2>
        <a href="{{ route('student.classes.gradebook.index', $class) }}" class="btn btn-secondary">My Gradebook</a>
    </div>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul style="margin:0;padding-left:18px">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    @forelse($items as $item)
        @php $submission = $submissions->get($item->id); @endphp
        <div class="crud-card" style="margin-bottom:16px">
            <div class="crud-header"><h3>{{ $item->title }}</h3><span>{{ strtoupper($item->component) }} · {{ $item->max_points }} pts</span></div>
            <div style="padding:16px">
                <p style="margin-top:0">{{ $item->home_instructions ?: $item->description ?: 'Complete this assessment at home or online and submit your evidence.' }}</p>
                <div class="text-muted" style="font-size:.8rem;margin-bottom:10px">
                    {{ str_replace('_', ' ', ucfirst($item->delivery_mode)) }} · Due {{ $item->due_date?->format('M d, Y g:i A') ?? 'not set' }}
                </div>

                @if($submission)
                    <div class="alert alert-info" style="margin-bottom:10px">
                        Submitted {{ $submission->submitted_at?->format('M d, Y g:i A') }} · Attempt {{ $submission->attempt }} · Status: <strong>{{ ucfirst($submission->status) }}</strong>
                        @if($submission->score !== null) · Score: <strong>{{ $submission->score }}/{{ $item->max_points }}</strong>@endif
                        @if($submission->feedback)<div style="margin-top:6px">Teacher feedback: {{ $submission->feedback }}</div>@endif
                    </div>
                @endif

                @if(! $submission || $submission->status === 'returned')
                    <form method="POST" action="{{ route('student.classes.grading.home.submit', [$class, $item]) }}" enctype="multipart/form-data" style="display:grid;gap:10px">
                        @csrf
                        <textarea name="content" rows="3" placeholder="Write your answer or a short description of your work" maxlength="10000"></textarea>
                        <input type="file" name="attachments[]" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png,.zip,.txt">
                        <div><button class="btn btn-primary">Submit work</button></div>
                    </form>
                @endif
            </div>
        </div>
    @empty
        <div class="crud-card" style="padding:20px">No home-based assessments for this class yet.</div>
    @endforelse
@endsection
