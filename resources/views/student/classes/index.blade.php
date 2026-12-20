@extends('layouts.student')

@php
    $feature = request('feature');
    $isVirtualFeature = $feature === 'virtual_classes';
    $isGradebookFeature = $feature === 'gradebook';
    $activeNav = $isVirtualFeature ? 'virtual_classes' : ($isGradebookFeature ? 'gradebook' : 'classes');
    $pageTitle = $isVirtualFeature ? 'Virtual Classes' : ($isGradebookFeature ? 'My Grades' : 'My Classes');
    $pageSubtitle = $isVirtualFeature
        ? 'Select any class below to open its Virtual Classroom or join an active live session.'
        : ($isGradebookFeature
            ? 'Select a class below to view your gradebook and released assessment scores.'
            : 'View your enrolled classes, virtual classrooms, and grades.');
    $pageIcon = $isVirtualFeature ? 'fa-video' : ($isGradebookFeature ? 'fa-graduation-cap' : 'fa-school');
    $virtualClassesByClass = $virtualClassesByClass ?? collect();
@endphp

@section('title', $pageTitle)

@section('content')
<div class="learning-shell">
    <x-user-page-header
        title="{{ $pageTitle }}"
        subtitle="{{ $pageSubtitle }}"
        icon="{{ $pageIcon }}"
    >
        @if($isVirtualFeature)
            <x-slot name="actions">
                <a href="{{ route('student.virtual-classes.index') }}" class="btn btn-secondary">
                    <i class="fa-solid fa-list"></i> All Virtual Sessions
                </a>
            </x-slot>
        @endif
    </x-user-page-header>

    @if($enrolledClasses->count() > 0)
        <div class="user-panel">
            <div class="user-panel-head">
                <h3>
                    <i class="fa-solid {{ $isVirtualFeature ? 'fa-video' : 'fa-user-graduate' }}"></i>
                    {{ $isVirtualFeature ? 'Your Classes — Virtual Classrooms' : 'My Enrolled Classes' }}
                </h3>
                <span class="user-status active">{{ $enrolledClasses->total() }} enrolled</span>
            </div>
            <div class="user-panel-body">
                <div class="learning-grid">
                    @foreach($enrolledClasses as $class)
                        @php
                            $classVcs = $virtualClassesByClass->get($class->id, collect());
                            $liveVc = $classVcs->first(fn ($vc) => $vc->studentCanJoin());
                            $upcomingVcCount = $classVcs->whereIn('status', [
                                \App\Models\VirtualClass::STATUS_SCHEDULED,
                                \App\Models\VirtualClass::STATUS_ONGOING,
                            ])->count();
                        @endphp
                        <div class="learning-card">
                            <div>
                                <div class="user-kicker">{{ $class->code }}@if($class->academicPeriod?->name) · {{ $class->academicPeriod->name }}@endif</div>
                                <h3>{{ $class->course?->title ?? $class->name }}</h3>
                                <p>{{ $class->instructor?->full_name ?? '—' }}@if($class->schedule) · {{ $class->schedule }}@endif</p>
                                <div style="margin-top:10px;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                    @if($liveVc)
                                        <span class="user-status active" style="background:rgba(16,185,129,.16);color:#10b981;border:1px solid rgba(16,185,129,.35);">
                                            <i class="fa-solid fa-circle" style="font-size:.5rem;"></i> Live now: {{ \Illuminate\Support\Str::limit($liveVc->title, 28) }}
                                        </span>
                                    @elseif($upcomingVcCount > 0)
                                        <span class="user-status" style="background:rgba(14,165,233,.14);color:#38bdf8;border:1px solid rgba(14,165,233,.28);">
                                            <i class="fa-solid fa-video"></i> {{ $upcomingVcCount }} {{ \Illuminate\Support\Str::plural('session', $upcomingVcCount) }} scheduled
                                        </span>
                                    @else
                                        <span style="font-size:.74rem;color:var(--dash-muted,#94a3b8);">
                                            <i class="fa-solid fa-video"></i> No scheduled virtual class yet
                                        </span>
                                    @endif
                                </div>
                            </div>
                            <div class="user-actions" style="justify-content:space-between;gap:8px;flex-wrap:wrap;margin-top:14px;">
                                <x-user-status-badge status="active" label="Enrolled" />

                                <div class="user-actions" style="gap:8px;flex-wrap:wrap;">
                                    @if($liveVc)
                                        <form action="{{ route('student.classes.virtual_classes.join', [$class, $liveVc]) }}" method="POST" style="display:inline;">
                                            @csrf
                                            <button type="submit" class="btn btn-success btn-sm">
                                                <i class="fa-solid fa-right-to-bracket"></i> Join Live
                                            </button>
                                        </form>
                                    @endif
                                    <a href="{{ route('student.classes.virtual_classes.index', $class) }}"
                                       class="btn {{ $isVirtualFeature ? 'btn-primary' : 'btn-secondary' }} btn-sm">
                                        <i class="fa-solid fa-video"></i> Virtual Class
                                    </a>
                                    <a href="{{ route('student.classes.gradebook.index', $class) }}"
                                       class="btn {{ $isGradebookFeature ? 'btn-primary' : 'btn-secondary' }} btn-sm">
                                        <i class="fa-solid fa-chart-bar"></i> View Grades
                                    </a>
                                    <a href="{{ $class->course ? route('student.courses.show', $class->course) : route('student.classes.show', $class) }}"
                                       class="btn {{ (!$isVirtualFeature && !$isGradebookFeature) ? 'btn-primary' : 'btn-secondary' }} btn-sm">
                                        <i class="fa-solid fa-book-open"></i> Open Course
                                    </a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="crud-pagination">{{ $enrolledClasses->links() }}</div>
        </div>
    @else
        <x-user-empty-state
            icon="{{ $pageIcon }}"
            title="No enrolled classes"
            description="You are not enrolled in any classes yet. Contact your administrator for enrollment."
        />
    @endif
</div>
@endsection
