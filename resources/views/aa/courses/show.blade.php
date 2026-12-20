@extends('layouts.aa')

@section('title', 'Course — View Only')
@php
    $activeNav = 'courses';
    $pageTitle = $course->title;
    $pageIcon = '<i class="fa-solid fa-book"></i>';
@endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title">
            <i class="fa-solid fa-book"></i>
            {{ $course->title }} <span style="opacity:.6;font-weight:400;">({{ $course->code }})</span>
        </h2>
    </div>
@endsection

@section('content')
    <div class="crud-card">
        <div class="crud-header">
            <h3>Classes</h3>
            <a href="{{ route('aa.courses.index') }}" class="btn btn-secondary">Back to courses</a>
        </div>
        <div class="table-responsive">
        <table class="crud-table">
            <thead>
                <tr>
                    <th>Class Code</th>
                    <th>Section</th>
                    <th>Instructor</th>
                    <th>Online / F2F Schedule</th>
                    <th style="text-align:center;">Enrolled Students</th>
                    <th style="text-align:center;">Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($classes as $class)
                    <tr>
                        <td>
                            {{ $class->code }}
                            @if($class->is_registrar_synced)
                                <span style="display:inline-block;margin-left:6px;padding:2px 6px;border-radius:999px;font-size:11px;background:rgba(59,130,246,.15);color:#60a5fa;">Registrar</span>
                            @endif
                        </td>
                        <td>{{ $class->section?->name ?? '—' }}</td>
                        <td>{{ $class->instructor?->name ?? 'TBA' }}</td>
                        <td style="font-size:13px;line-height:1.4;">
                            @if($class->online_schedule)
                                <div><strong>Online:</strong> {{ $class->online_schedule }}</div>
                            @endif
                            @if($class->f2f_schedule)
                                <div><strong>F2F:</strong> {{ $class->f2f_schedule }}</div>
                            @endif
                            @if(!$class->online_schedule && !$class->f2f_schedule)
                                <span>{{ $class->schedule ?: 'TBA' }}</span>
                            @endif
                        </td>
                        <td style="text-align:center;">{{ $class->enrollments_count }}</td>
                        <td style="text-align:center;"><span style="text-transform:capitalize;">{{ $class->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="text-align:center;padding:20px;color:#64748b;">Walang class pa ang course na ito.</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>

    <div class="crud-card" style="margin-top:20px;">
        <div class="crud-header">
            <div>
                <h3 style="margin:0;">Teacher-Uploaded Modules (AA Inspection — View Only)</h3>
                <p style="margin:4px 0 0;font-size:13px;color:var(--dash-muted);">Direct na nag-u-upload ang Faculty ng modules at lessons sa LMS; view-only inspection ito para sa Academic Affairs.</p>
            </div>
        </div>
        <div class="table-responsive">
        <table class="crud-table">
            <thead>
                <tr>
                    <th style="width:90px;">Week</th>
                    <th>Module Title</th>
                    <th>Uploaded By</th>
                    <th style="text-align:center;">Lessons</th>
                    <th style="text-align:center;">Source</th>
                    <th style="text-align:center;">AA Inspection</th>
                </tr>
            </thead>
            <tbody>
                @forelse($modules as $module)
                    @php
                        $reviewStatus = $module->aa_review_status ?? 'pending';
                        $badgeColor = match ($reviewStatus) {
                            'reviewed' => 'background:rgba(16,185,129,.14);color:var(--dash-status-active);',
                            'flagged' => 'background:rgba(239,68,68,.14);color:var(--dash-status-danger);',
                            default => 'background:rgba(245,158,11,.14);color:var(--dash-status-pending);',
                        };
                    @endphp
                    <tr>
                        <td>{{ $module->week_number ? 'Week '.$module->week_number : '—' }}</td>
                        <td>
                            <strong>{{ $module->title }}</strong>
                            @if($module->aa_review_notes)
                                <div style="font-size:12px;color:var(--dash-muted);margin-top:2px;">{{ $module->aa_review_notes }}</div>
                            @endif
                        </td>
                        <td>{{ $module->creator?->name ?? 'Faculty' }}</td>
                        <td style="text-align:center;">{{ $module->lessons_count }}</td>
                        <td style="text-align:center;">{{ $module->is_from_curriculum ? 'Curriculum' : 'Faculty Direct' }}</td>
                        <td style="text-align:center;">
                            <span style="display:inline-block;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:600;text-transform:capitalize;{{ $badgeColor }}">
                                {{ $reviewStatus }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="text-align:center;padding:20px;color:#64748b;">Wala pang naka-upload na module ang Faculty para sa course na ito.</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>
@endsection
