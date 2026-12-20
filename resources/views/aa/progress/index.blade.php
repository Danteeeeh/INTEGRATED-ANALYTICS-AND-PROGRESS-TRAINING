@extends('layouts.aa')

@section('title', 'Student Progress (View-Only)')
@php
    $activeNav = 'progress';
    $pageTitle = 'LMS Student Progress — View Only';
    $pageIcon = '<i class="fa-solid fa-chart-line"></i>';
@endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title">
            <i class="fa-solid fa-chart-line"></i>
            LMS Student Progress — View Only
        </h2>
    </div>
@endsection

@section('content')
    <div style="margin-bottom:18px;padding:12px 16px;background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.35);border-radius:10px;font-size:.84rem;display:flex;align-items:center;gap:10px;color:var(--dash-text);">
        <i class="fa-solid fa-triangle-exclamation" style="color:var(--dash-status-pending);"></i>
        <span>Ito ay <strong>LMS activity progress</strong> (modules, lessons, quizzes, assignments) — hindi ito official grade. Ang final grades ay hawak pa rin sa AA system.</span>
    </div>

    <div class="crud-card">
        <div class="crud-header">
            <div>
                <h3 style="margin:0;">Average LMS progress per course</h3>
                <p style="margin:4px 0 0;font-size:.78rem;color:var(--dash-muted);">
                    Color guide: <strong style="color:var(--dash-status-active);">≥75% On Track</strong> · <strong style="color:var(--dash-status-pending);">40–74% Moderate</strong> · <strong style="color:var(--dash-accent);">&lt;40% Needs Follow-up</strong>
                </p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="crud-table">
                <thead>
                    <tr>
                        <th>Course</th>
                        <th>Code</th>
                        <th style="text-align:center;">Active Students</th>
                        <th style="text-align:center;">Avg. LMS Progress</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($progressData as $row)
                        @php
                            $pct = max(0, min(100, (int) round($row['average'])));
                            $barColor = $pct >= 75 ? '#10b981' : ($pct >= 40 ? '#f59e0b' : '#3b82f6');
                        @endphp
                        <tr>
                            <td style="font-weight:600;">{{ $row['course']->title }}</td>
                            <td>{{ $row['course']->code }}</td>
                            <td style="text-align:center;">{{ $row['students'] }}</td>
                            <td style="text-align:center;min-width:210px;">
                                <div style="display:flex;align-items:center;gap:10px;justify-content:center;">
                                    <div style="flex:1;max-width:150px;height:8px;border-radius:999px;background:var(--dash-surface-3);overflow:hidden;">
                                        <span style="display:block;height:100%;width:{{ $pct }}%;background:{{ $barColor }};border-radius:999px;"></span>
                                    </div>
                                    <strong style="min-width:38px;text-align:right;font-variant-numeric:tabular-nums;">{{ $pct }}%</strong>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" style="text-align:center;padding:28px;color:var(--dash-muted);">Walang active enrollment pa.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if(method_exists($progressData, 'links'))
            <div class="crud-pagination">{{ $progressData->links() }}</div>
        @endif
    </div>
@endsection
