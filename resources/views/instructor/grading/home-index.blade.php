@extends('layouts.instructor')

@php $activeNav = 'gradebook'; @endphp

@section('title', 'Home-Based Assessments')

@section('content')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-house-laptop"></i> Home-Based Assessments — {{ $class->code }}</h2>
        <a href="{{ route('instructor.classes.gradebook.sheet.show', $class) }}" class="btn btn-secondary">Grade Sheet</a>
    </div>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul style="margin:0;padding-left:18px">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <div class="crud-card" style="margin-bottom:18px">
        <div class="crud-header"><h3>Create home-based / alternative assessment</h3></div>
        <form method="POST" action="{{ route('instructor.classes.grading.home.store', $class) }}" style="padding:18px">
            @csrf
            <div class="form-grid">
                <div class="form-field"><label>Title</label><input name="title" required maxlength="255"></div>
                <div class="form-field"><label>Component</label><select name="component"><option value="ww">Written Works</option><option value="pt" selected>Performance Tasks</option><option value="qa">Quarterly Assessment</option></select></div>
                <div class="form-field"><label>Item type</label><select name="item_type"><option value="assignment">Assignment</option><option value="quiz">Quiz</option><option value="project">Project</option><option value="exam">Exam</option><option value="participation">Participation</option><option value="other">Other</option></select></div>
                <div class="form-field"><label>Delivery mode</label><select name="delivery_mode"><option value="home_based">Home-based</option><option value="online">Online activity</option><option value="alternative">Alternative assessment</option></select></div>
                <div class="form-field"><label>Max points</label><input type="number" name="max_points" value="100" min="1" max="1000" step="0.01" required></div>
                <div class="form-field"><label>Due date</label><input type="date" name="due_date"></div>
            </div>
            <div class="form-field" style="margin-top:12px"><label>Instructions for students</label><textarea name="home_instructions" rows="2" maxlength="2000"></textarea></div>
            <p style="color:#94a3b8;font-size:.8rem;margin:10px 0">Home-based status never changes the grade formula or adds points. It only changes how evidence is submitted.</p>
            <button class="btn btn-primary">Create assessment</button>
        </form>
    </div>

    <div class="crud-card">
        <div class="crud-header"><h3>Home-based assessments</h3></div>
        <table class="crud-table">
            <thead><tr><th>Title</th><th>Component</th><th>Mode</th><th>Due</th><th>Submissions</th><th>Evaluated</th><th></th></tr></thead>
            <tbody>
                @forelse($items as $item)
                    <tr>
                        <td>{{ $item->title }}<div class="text-muted" style="font-size:.72rem">{{ ucfirst($item->item_type) }} · {{ $item->max_points }} pts</div></td>
                        <td>{{ strtoupper($item->component ?? '—') }}</td>
                        <td>{{ str_replace('_', ' ', ucfirst($item->delivery_mode)) }}</td>
                        <td>{{ $item->due_date?->format('M d, Y') ?? '—' }}</td>
                        <td>{{ $item->home_submissions_count }}</td>
                        <td>{{ $item->evaluated_count }}</td>
                        <td><a href="{{ route('instructor.classes.grading.home.show', [$class, $item]) }}" class="btn btn-sm btn-secondary">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" style="text-align:center;padding:20px">No home-based assessments yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
