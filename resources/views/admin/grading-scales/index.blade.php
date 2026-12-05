@extends('layouts.admin')

@section('title', 'Grading Scales')

@section('content')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-scale-balanced"></i> Grading Scales</h2>
        <a href="{{ route('admin.grading-scales.create') }}" class="btn btn-primary"><i class="fa-solid fa-plus"></i> New Scale</a>
    </div>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

    <div class="crud-card">
        <div class="crud-header"><h3>Configured scales</h3></div>
        <div class="table-responsive">
            <table class="crud-table">
                <thead>
                    <tr>
                        <th>Name</th><th>Code</th><th>Passing</th><th>Decimals</th>
                        <th>Transmutation</th><th>Schemes</th><th>Active</th><th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($scales as $scale)
                        <tr>
                            <td>{{ $scale->name }}</td>
                            <td><code>{{ $scale->code }}</code></td>
                            <td>{{ number_format($scale->passing_grade, 2) }}</td>
                            <td>{{ $scale->decimal_places }}</td>
                            <td>{{ $scale->transmutation ? count($scale->transmutation).' row(s)' : 'Percentage only' }}</td>
                            <td>{{ $scale->schemes_count }}</td>
                            <td>{{ $scale->is_active ? 'Yes' : 'No' }}</td>
                            <td>
                                <a href="{{ route('admin.grading-scales.edit', $scale) }}" class="btn btn-sm btn-secondary">Edit</a>
                                <form method="POST" action="{{ route('admin.grading-scales.destroy', $scale) }}" style="display:inline" onsubmit="return confirm('Delete this grading scale?')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-sm btn-danger">Delete</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" style="text-align:center;padding:20px">No grading scales configured. The default percentage scale is 75 passing.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div style="padding:12px">{{ $scales->links() }}</div>
    </div>
@endsection
