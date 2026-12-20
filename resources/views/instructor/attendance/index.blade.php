@extends('layouts.instructor')

@section('title', 'Attendance — '.$class->code)
@php $activeNav = 'attendance'; @endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title">
            <i class="fa-solid fa-clipboard-user"></i>
            Attendance — {{ $class->code }}
        </h2>
        <div class="page-actions">
            <button type="button" onclick="window.print()" class="btn btn-secondary no-print">
                <i class="fa-solid fa-print"></i> Print Sheet
            </button>
            <a href="{{ route('instructor.classes.gradebook.matrix', $class) }}" class="btn btn-secondary no-print">
                <i class="fa-solid fa-table-cells"></i> Grade Matrix
            </a>
            <a href="{{ route('instructor.classes.attendance.create', $class) }}" class="btn btn-primary no-print">
                <i class="fa-solid fa-plus"></i> Record F2F Attendance
            </a>
        </div>
    </div>
@endsection

@section('content')
    <x-class-command-bar :class="$class" active="attendance" />

    <div class="crud-card">
        <div class="crud-header">
            <div>
                <h3 style="margin:0;">Attendance Records ({{ $attendanceRecords->total() }})</h3>
                <p style="margin:4px 0 0;font-size:.8rem;color:var(--dash-muted);">
                    Online (LiveKit) rows auto-record on join and feed directly into the Hybrid Gradebook Matrix.
                </p>
            </div>
        </div>

        <div class="table-toolbar">
            <form method="GET" action="{{ route('instructor.classes.attendance.index', $class) }}" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;width:100%;">
                <input type="number" name="week_number" value="{{ request('week_number') }}" min="1" placeholder="Week #" class="form-control" style="max-width:120px;">
                <select class="form-control" name="status" style="max-width:160px;">
                    <option value="">All Status</option>
                    <option value="present" @selected(request('status') === 'present')>Present</option>
                    <option value="late" @selected(request('status') === 'late')>Late</option>
                    <option value="absent" @selected(request('status') === 'absent')>Absent</option>
                    <option value="excused" @selected(request('status') === 'excused')>Excused</option>
                </select>
                <input type="date" name="attendance_date" value="{{ request('attendance_date') }}" class="form-control" style="max-width:170px;">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-filter"></i> Filter</button>
                <a href="{{ route('instructor.classes.attendance.index', $class) }}" class="btn btn-secondary btn-sm"><i class="fa-solid fa-xmark"></i> Clear</a>
            </form>
        </div>

        <div class="table-responsive">
            <table class="crud-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Week</th>
                        <th>Session</th>
                        <th>Mode</th>
                        <th>Student</th>
                        <th>Status</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($attendanceRecords as $r)
                        @php
                            $st = strtolower((string) $r->status);
                            $badgeClass = match ($st) {
                                'present' => 'badge-active',
                                'late', 'excused' => 'badge-warning',
                                'absent' => 'badge-danger',
                                default => 'badge-secondary',
                            };
                            $isOnline = ($r->modality ?? '') === 'online';
                        @endphp
                        <tr>
                            <td>{{ $r->attendance_date?->format('M d, Y') }}</td>
                            <td>{{ $r->week_number ? 'W'.$r->week_number : '—' }}</td>
                            <td>{{ $r->session_title ?? '—' }}</td>
                            <td>
                                <span class="badge {{ $isOnline ? 'badge-instructor' : 'badge-secondary' }}">
                                    {{ $isOnline ? 'Online' : 'F2F' }}
                                </span>
                            </td>
                            <td>{{ $r->student->full_name ?? '—' }}</td>
                            <td><span class="badge {{ $badgeClass }}">{{ ucfirst($r->status) }}</span></td>
                            <td style="text-align:right;">
                                <a href="{{ route('instructor.classes.attendance.show', [$class, $r]) }}" class="btn btn-secondary btn-sm">
                                    <i class="fa-solid fa-eye"></i> View
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" style="text-align:center;padding:36px 20px;color:var(--dash-muted);">
                                No attendance records yet. Start a LiveKit Virtual Class or click <strong>Record F2F Attendance</strong>.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="crud-pagination">{{ $attendanceRecords->links() }}</div>
    </div>
@endsection
