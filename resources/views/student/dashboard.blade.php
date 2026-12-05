@extends('layouts.student')

@section('title', 'Student Dashboard')
@php
    $activeNav = 'dashboard';
    $pageTitle = 'Student Dashboard';
    $pageIcon = '<i class="fa-solid fa-user-graduate"></i>';
    $stats ??= [];
    $continue = $stats['continue_learning'] ?? null;
    $progressData = $stats['course_progress'] ?? [];
    $firstClassId = $stats['my_enrollments']?->first()?->class_id;
    $overdueCount = ($stats['overdue_assignments_total'] ?? ($stats['overdue_assignments'] ?? collect())->count())
        + ($stats['overdue_quizzes_total'] ?? ($stats['overdue_quizzes'] ?? collect())->count())
        + ($stats['overdue_exams_total'] ?? ($stats['overdue_exams'] ?? collect())->count());
    $overdueShown = min(count($stats['overdue_assignments'] ?? []), 2) + min(count($stats['overdue_quizzes'] ?? []), 2) + min(count($stats['overdue_exams'] ?? []), 2);
    $todoShown = min(count($stats['upcoming_assignments'] ?? []), 2) + min(count($stats['upcoming_quizzes'] ?? []), 2) + min(count($stats['upcoming_exams'] ?? []), 2);
    $todoTotal = $stats['upcoming_tasks_total'] ?? (count($stats['upcoming_assignments'] ?? []) + count($stats['upcoming_quizzes'] ?? []) + count($stats['upcoming_exams'] ?? []));
    // Plain array for the progress chart — Eloquent models are not JSON-serialised directly.
    // Courses with nothing published yet are left out: a 0% bar would read as
    // a failing student when there is simply no content to complete.
    // The axis shows the course code, because two courses can share a long
    // title (or both be truncated to the same 28 characters); the full title
    // stays in the bar's tooltip.
    $progressChartData = collect($progressData)
        ->filter(fn ($item) => $item['has_content'] ?? true)
        ->map(fn ($item) => [
            'code' => $item['course']?->code,
            'title' => $item['course']?->title ?? 'Course',
            'progress' => round($item['progress'] ?? 0, 1),
        ])->values();
    $progressLookup = collect($progressData)->pluck('progress', 'course.id');
    $contentLookup = collect($progressData)->pluck('has_content', 'course.id');

    // Compact calendar items: assignments, quizzes, exams and virtual classes
    // merged and sorted by their real date. Display-only computation over the
    // same collections the dashboard already renders.
    $calendarItems = collect()
        ->merge(($stats['upcoming_assignments'] ?? collect())->map(fn ($item) => [
            'date' => $item->due_date,
            'title' => $item->title,
            'type' => 'Assignment',
            'url' => $item->class_id ? route('student.courses.assignments.show', [$item->class->course, $item]) : '#',
        ]))
        ->merge(($stats['upcoming_quizzes'] ?? collect())->map(fn ($item) => [
            'date' => ($item->availability_from && $item->availability_from->isFuture() ? $item->availability_from : ($item->availability_until ?? $item->availability_from)),
            'title' => $item->title,
            'type' => 'Quiz',
            'url' => $item->class_id ? route('student.courses.quizzes.show', [$item->class->course, $item]) : '#',
        ]))
        ->merge(($stats['upcoming_exams'] ?? collect())->map(fn ($item) => [
            'date' => ($item->starts_at && $item->starts_at->isFuture() ? $item->starts_at : ($item->ends_at ?? $item->starts_at)),
            'title' => $item->title,
            'type' => 'Exam',
            'url' => $item->class_id ? route('student.courses.exams.show', [$item->class->course, $item]) : '#',
        ]))
        ->merge(($stats['upcoming_virtual_classes'] ?? collect())->map(fn ($item) => [
            'date' => \Carbon\Carbon::parse($item->meeting_date->format('Y-m-d').' '.$item->start_time),
            'title' => $item->title,
            'type' => 'Virtual Class',
            'url' => $item->class_id ? route('student.classes.virtual_classes.show', ['class' => $item->class_id, 'virtualClass' => $item->id]) : '#',
        ]))
        ->filter(fn ($item) => $item['date'])
        ->sortBy('date')
        ->take(8);
@endphp

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title">
            <i class="fa-solid fa-user-graduate"></i>
            Student Dashboard
        </h2>
    </div>
@endsection

@section('content')
<div class="learning-shell">
    {{-- ═══ HERO ═══ --}}
    <x-user-page-header
        title="Good day, {{ auth()->user()->name ?? 'Student' }}"
        subtitle="Pick up where you left off — here's what needs your attention today."
        icon="fa-graduation-cap"
        kicker="Student learning space"
    >
        <x-slot name="meta">
            <span class="live-dot"></span>
            <span>{{ now()->format('l, F j, Y') }}</span>
            @if($stats['current_period'] ?? null)
                <span>·</span>
                <span>{{ $stats['current_period']->name ?? '' }}</span>
            @endif
            @if(auth()->user()->section)
                <span>·</span>
                <span>{{ auth()->user()->section->name }}@if(auth()->user()->section->code) ({{ auth()->user()->section->code }})@endif</span>
            @endif
            @if(auth()->user()->program)
                <span>·</span>
                <span>{{ auth()->user()->program->name }}</span>
            @endif
            @if(auth()->user()->department)
                <span>·</span>
                <span>{{ auth()->user()->department->name }}</span>
            @endif
        </x-slot>
        <x-slot name="actions">
            <a href="{{ route('student.courses.index') }}" class="btn btn-secondary"><i class="fa-solid fa-book-open"></i> My courses</a>
            <a href="{{ route('student.incomplete') }}" class="btn btn-secondary"><i class="fa-solid fa-clock"></i> Incomplete Items</a>
            <a href="{{ route('student.calendar') }}" class="btn btn-secondary"><i class="fa-solid fa-calendar"></i> Calendar</a>
            <a href="{{ $firstClassId ? route('student.classes.gradebook.index', $firstClassId) : route('student.courses.index') }}" class="btn btn-secondary"><i class="fa-solid fa-graduation-cap"></i> My grades</a>
            <button onclick="refreshDashboard()" class="btn btn-secondary"><i class="fa-solid fa-sync-alt"></i> Refresh</button>
        </x-slot>
    </x-user-page-header>

    {{-- ═══ SEARCH BAR ═══ --}}
    <section class="dash-search">
        <div class="search-container">
            <div class="search-input-wrapper">
                <i class="fa-solid fa-search search-icon"></i>
                <input type="text" id="globalSearch" placeholder="Search your courses, assignments, quizzes, exams..." class="search-input">
                <select id="searchType" class="search-type">
                    <option value="all">All</option>
                    <option value="courses">Courses</option>
                    <option value="assignments">Assignments</option>
                    <option value="quizzes">Quizzes</option>
                    <option value="exams">Exams</option>
                </select>
            </div>
            <div id="searchResults" class="search-results hidden"></div>
        </div>
    </section>

    {{-- ═══ QUICK ACTIONS ═══ --}}
    <div class="dash-quick">
        <div class="qa-grid">
            <a href="{{ route('student.courses.index') }}" class="qa-card">
                <i class="fa-solid fa-book-open"></i>
                <div><span class="qa-label">My courses</span><span class="qa-sub"> enrolled subjects from AA</span></div>
            </a>
            <a href="{{ route('student.calendar') }}" class="qa-card">
                <i class="fa-solid fa-calendar"></i>
                <div><span class="qa-label">Calendar</span><span class="qa-sub">Schedules & deadlines</span></div>
            </a>
            <a href="{{ $firstClassId ? route('student.classes.gradebook.index', $firstClassId) : route('student.courses.index') }}" class="qa-card">
                <i class="fa-solid fa-building-columns"></i>
                <div><span class="qa-label">My classes</span><span class="qa-sub">{{ $stats['active_enrollments'] ?? 0 }} active</span></div>
            </a>
            <a href="{{ $firstClassId ? route('student.classes.gradebook.index', $firstClassId) : route('student.courses.index') }}" class="qa-card">
                <i class="fa-solid fa-file-lines"></i>
                <div><span class="qa-label">My grades</span><span class="qa-sub">{{ $stats['total_grades'] ?? 0 }} released</span></div>
            </a>
        </div>
    </div>

    {{-- ═══ STAT TILES ═══ --}}
    @php
        $overall = (float)($stats['overall_progress'] ?? 0);
        $upcomingTasksCount = $stats['upcoming_tasks_total'] ?? (($stats['upcoming_assignments'] ?? collect())->count()
            + ($stats['upcoming_quizzes'] ?? collect())->count()
            + ($stats['upcoming_exams'] ?? collect())->count());
    @endphp
    <div class="dash-cards-grid">
        <x-user-stat-card
            label="Enrolled Courses"
            value="{{ $stats['my_courses'] ?? 0 }}"
            icon="fa-book"
            valueId="stat-courses-value"
            trend="{{ (($stats['active_enrollments'] ?? 0) > 0 ? 'Active' : 'New') }}"
            footer="{{ $stats['completed_enrollments'] ?? 0 }} completed"
        />
        <x-user-stat-card
            label="Pending Assignments"
            value="{{ ($stats['upcoming_assignments'] ?? collect())->count() }}"
            icon="fa-file-pen"
            trend="Due soon"
        >
            <x-slot name="footer"><span id="stat-tasks-value">{{ $upcomingTasksCount }}</span> tasks due this week</x-slot>
        </x-user-stat-card>
        <x-user-stat-card
            label="Upcoming Quizzes"
            value="{{ ($stats['upcoming_quizzes'] ?? collect())->count() }}"
            icon="fa-circle-question"
            trend="Next 7 days"
            footer="{{ $stats['total_quizzes'] ?? 0 }} quizzes total"
        />
        <x-user-stat-card
            label="Completed Activities"
            value="{{ $stats['completed_activities'] ?? 0 }}"
            icon="fa-circle-check"
            trend="LMS activity"
            footer="{{ $stats['total_grades'] ?? 0 }} grades released"
        />
        <x-user-stat-card
            label="Overall Progress"
            value="{{ round($overall) }}%"
            icon="fa-chart-line"
            trend="Live"
        >
            <x-slot name="footer"><i class="fa-solid fa-fire" style="color:var(--dash-warning)"></i> <span id="stat-streak-value">{{ $stats['learning_streak'] ?? 0 }}</span>-day streak</x-slot>
        </x-user-stat-card>
        <x-user-stat-card
            label="Average Grade"
            value="{{ number_format($stats['average_grade'] ?? 0, 1) }}%"
            icon="fa-star"
            trend="{{ ($stats['average_grade_is_final'] ?? false) ? 'GPA '.number_format($stats['gpa'] ?? 0, 2) : 'LMS score' }}"
            footer="{{ ($stats['highest_grade'] ?? 0) > 0
                ? 'Best '.number_format($stats['highest_grade'], 1).'%'
                : (($stats['average_grade'] ?? 0) > 0 ? 'LMS average — official grade from AA' : 'No grades yet') }}"
        />
        <x-user-stat-card
            label="Upcoming Tasks"
            value="{{ $upcomingTasksCount }}"
            icon="fa-bell"
            trend="{{ $overdueCount > 0 ? 'Due soon' : 'On track' }}"
        >
            <x-slot name="footer"><i class="fa-solid fa-triangle-exclamation" style="color:var(--dash-status-danger)"></i> <span id="stat-overdue-value">{{ $overdueCount }}</span> overdue</x-slot>
        </x-user-stat-card>
    </div>

    {{-- ═══ MAIN + SIDE LAYOUT ═══ --}}
    <div class="dash-split">
        <div class="dash-split-main">
    {{-- ═══ MY COURSES (Canvas zone 1) — enrolled subjects, synced from AA ═══ --}}
    <section class="dash-panel">
        <div class="dash-panel-head">
            <h4><i class="fa-solid fa-book-open"></i> My courses</h4>
            @include('partials.dashboard-panel-cap', [
                'count' => count($stats['my_enrollments'] ?? []),
                'shown' => 4,
                'total' => count($stats['my_enrollments'] ?? []),
                'href' => route('student.courses.index'),
                'viewAllUrl' => route('student.courses.index'),
                'viewAllOnlyWhenCapped' => true,
            ])
        </div>
        <div class="course-card-grid">
            @forelse(collect($stats['my_enrollments'] ?? [])->take(4) as $enrollment)
                @php
                    $course = $enrollment->class?->course;
                    $courseProgress = $progressLookup[$course->id ?? 0] ?? 0;
                    $hasCourseContent = $contentLookup[$course->id ?? 0] ?? true;
                    // Canvas-style per-course color: deterministic from the course id.
                    $palette = ['#4d8ff0', '#62c9f5', '#a78bfa', '#34d399', '#fbbf24', '#fb7185', '#22d3ee', '#f472b6'];
                    $courseColor = $palette[($course->id ?? 0) % count($palette)];
                    $sectionName = $enrollment->class?->section?->name ?? auth()->user()->section?->name;
                @endphp
                <a class="course-card" href="{{ $course?->id ? route('student.courses.show', $course->id) : '#' }}" style="border-top:3px solid {{ $courseColor }};">
                    <div class="course-card-top">
                        <span class="course-card-code" style="color:{{ $courseColor }};">{{ $course?->code ?? 'COURSE' }}</span>
                        <span class="dash-meta-chip {{ $enrollment->status === 'active' ? 'm-green' : 'm-gray' }}">{{ ucfirst($enrollment->status) }}</span>
                    </div>
                    <p class="course-card-title">{{ $course?->title ?? 'Course' }}</p>
                    <p class="course-card-instructor">
                        <i class="fa-solid fa-chalkboard-user"></i>
                        {{ $enrollment->class?->instructor?->name ?? 'Instructor TBA' }}
                        @if($sectionName)
                            <span class="course-card-class">· {{ $sectionName }}</span>
                        @endif
                    </p>
                    <div class="course-card-progress">
                        @if($hasCourseContent)
                            <div class="dash-progress"><span style="width: {{ $courseProgress }}%"></span></div>
                            <span class="dash-progress-label">{{ round($courseProgress) }}%</span>
                        @else
                            <div class="dash-progress"><span style="width: 0%"></span></div>
                            <span class="dash-progress-label">No content yet</span>
                        @endif
                    </div>
                    <div class="course-card-foot">
                        <span class="course-card-count"><i class="fa-solid fa-layer-group"></i> {{ $enrollment->class?->code ?? 'Class section' }}</span>
                        <span class="btn btn-secondary btn-sm">Open Course <i class="fa-solid fa-arrow-right"></i></span>
                    </div>
                </a>
            @empty
                <div class="empty-state">
                    <i class="fa-solid fa-book-open"></i>
                    No enrolled courses yet — subjects synced from AA will appear here.
                </div>
            @endforelse
        </div>
    </section>

    {{-- ═══ AI-ASSISTED PERFORMANCE ASSESSMENT ═══ --}}
    @php
        $assessment = $stats['performance_assessment'] ?? null;
        $assessmentStatus = $assessment['status'] ?? 'insufficient_data';
    @endphp
    @if($assessment)
        <section class="student-assessment student-assessment-{{ $assessmentStatus }}" aria-labelledby="student-assessment-title">
            <div class="student-assessment-header">
                <div class="student-assessment-title-wrap">
                    <span class="student-assessment-icon" aria-hidden="true"><i class="fa-solid fa-wand-magic-sparkles"></i></span>
                    <div>
                        <span class="student-assessment-eyebrow">AI-assisted learning check-in</span>
                        <h2 id="student-assessment-title">Your performance assessment</h2>
                        <p>{{ $assessment['summary'] }}</p>
                    </div>
                </div>
                <div class="student-assessment-status" aria-label="Assessment status: {{ $assessment['label'] }}">
                    <strong>{{ $assessment['label'] }}</strong>
                    <span>{{ $assessment['confidence'] }}&percnt; data coverage</span>
                </div>
            </div>

            <div class="student-assessment-body">
                <div class="student-assessment-score">
                    <div class="student-risk-meter" style="--risk-score: {{ $assessment['risk_score'] }}%" role="img" aria-label="Risk score {{ $assessment['risk_score'] }} out of 100">
                        <span><strong>{{ $assessment['risk_score'] }}</strong><small>risk score</small></span>
                    </div>
                    <div>
                        <strong>{{ $assessmentStatus === 'at_risk' ? 'A little support can help' : ($assessmentStatus === 'on_track' ? 'You are building momentum' : 'Let’s build your baseline') }}</strong>
                        <p>Signals are based on your recent course activity and are meant to guide your next step—not label your ability.</p>
                    </div>
                </div>

                <div class="student-assessment-signals" aria-label="Performance signals">
                    @foreach($assessment['signals'] as $signal)
                        <div class="student-signal student-signal-{{ $signal['status'] }}">
                            <span class="student-signal-dot" aria-hidden="true"></span>
                            <div><strong>{{ $signal['label'] }}</strong><span>{{ $signal['value'] }}</span><small>{{ $signal['detail'] }}</small></div>
                        </div>
                    @endforeach
                </div>

                <div class="student-assessment-columns">
                    <div>
                        <h3><i class="fa-solid fa-magnifying-glass-chart" aria-hidden="true"></i> What we noticed</h3>
                        <ul class="student-assessment-list">
                            @foreach($assessment['reasons'] as $reason)
                                <li><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>{{ $reason }}</span></li>
                            @endforeach
                        </ul>
                    </div>
                    <div>
                        <h3><i class="fa-solid fa-route" aria-hidden="true"></i> Recommended next steps</h3>
                        <div class="student-recommendations">
                            @foreach($assessment['recommendations'] as $recommendation)
                                <div class="student-recommendation">
                                    <span><i class="fa-solid {{ $recommendation['icon'] }}" aria-hidden="true"></i></span>
                                    <div><strong>{{ $recommendation['title'] }}</strong><small>{{ $recommendation['detail'] }}</small></div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
                <div class="student-assessment-cta" style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:16px;padding:14px 16px;border:1px solid var(--assessment-border);border-radius:12px;background:linear-gradient(110deg,var(--assessment-soft),transparent 72%)">
                    <div>
                        <strong>Turn these signals into a plan</strong>
                        <p style="margin:2px 0 0;font-size:.8rem;color:var(--dash-muted, #9aa9c7)">Generate a personalized learning plan with concrete next steps and targets.</p>
                    </div>
                    <div style="display:flex;gap:8px;flex:0 0 auto">
                        <a href="{{ route('student.learning-plans.index') }}" class="btn btn-secondary btn-sm"><i class="fa-solid fa-route"></i> My Plans</a>
                        <form method="POST" action="{{ route('student.learning-plans.generate') }}">
                            @csrf
                            <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-wand-magic-sparkles"></i> Create Plan</button>
                        </form>
                    </div>
                </div>
            </div>
        </section>
    @endif

    {{-- ═══ TRAIN YOUR AI — deterministic rule-based readiness ═══ --}}
    @php
        $aiPanel = $stats['ai_trainer'] ?? null;
        $aiPrediction = $aiPanel['prediction'] ?? null;
        $aiDrivers = collect($aiPrediction['drivers'] ?? [])->where('available', true)->take(3);
        $aiRecommendation = collect($aiPrediction['recommendations'] ?? [])->first();
        $aiReadiness = (float) ($aiPrediction['readiness_percent'] ?? 0);
        $aiCoverage = (int) ($aiPrediction['data_coverage'] ?? 0);
        $aiStatus = $aiPrediction['status'] ?? 'insufficient_data';
    @endphp
    @if($aiPrediction)
        <section class="train-ai-panel train-ai-{{ $aiStatus }}" aria-labelledby="train-ai-title">
            <div class="train-ai-head">
                <div class="train-ai-copy">
                    <span class="train-ai-eyebrow"><i class="fa-solid fa-microchip" aria-hidden="true"></i> Rule-based personal AI · no ML training</span>
                    <h2 id="train-ai-title">Train Your AI</h2>
                    <p>{{ $aiPrediction['summary'] }}</p>
                </div>
                <div class="train-ai-score" role="img" aria-label="{{ $aiStatus === 'insufficient_data' ? 'Not enough signals to score readiness yet' : 'Readiness '.$aiReadiness.' percent' }}">
                    <strong>{{ $aiStatus === 'insufficient_data' ? '—' : number_format($aiReadiness, 1).'%' }}</strong>
                    <span>{{ $aiPrediction['label'] }}</span>
                    <small>{{ $aiCoverage }}% signal coverage · live LMS data</small>
                </div>
            </div>
            <div class="train-ai-body">
                <div class="train-ai-bars" aria-label="Top rule drivers">
                    @forelse($aiDrivers as $driver)
                        <div class="train-ai-bar">
                            <span>{{ $driver['label'] }}</span>
                            <div class="train-ai-track"><i style="width: {{ max(0, min(100, (float) $driver['ratio_percent'])) }}%"></i></div>
                            <b>{{ number_format((float) $driver['awarded'], 1) }}/{{ number_format((float) $driver['weight'], 0) }}</b>
                        </div>
                    @empty
                        <p class="train-ai-empty">No LMS signals yet. Add a check-in or complete a lesson, quiz, or assignment to activate the rules.</p>
                    @endforelse
                </div>
                <div class="train-ai-foot">
                    <div class="train-ai-tip">
                        <i class="fa-solid {{ $aiRecommendation['icon'] ?? 'fa-lightbulb' }}" aria-hidden="true"></i>
                        <div>
                            <strong>{{ $aiRecommendation['title'] ?? 'Add your first check-in' }}</strong>
                            <span>{{ $aiRecommendation['detail'] ?? 'Record a study snapshot so the rules have more evidence.' }}</span>
                        </div>
                    </div>
                    <div class="train-ai-actions">
                        <a href="{{ route('student.ai-trainer.index') }}" class="btn btn-primary btn-sm"><i class="fa-solid fa-sliders"></i> Open workspace</a>
                        <a href="{{ route('student.assistant.index') }}" class="btn btn-secondary btn-sm"><i class="fa-solid fa-robot"></i> Ask assistant</a>
                    </div>
                </div>
            </div>
        </section>
    @endif

    {{-- ═══ OVERDUE WARNING ═══ --}}
    @if($overdueCount > 0)
        <div class="overdue-strip">
            <div class="overdue-head">
                <span class="overdue-icon"><i class="fa-solid fa-triangle-exclamation"></i></span>
                <div>
                    <h4>{{ $overdueCount }} overdue item{{ $overdueCount > 1 ? 's' : '' }}</h4>
                    <p>Complete these to avoid grade penalties.</p>
                </div>
                @include('partials.dashboard-panel-cap', [
                    'shown' => $overdueShown,
                    'total' => $overdueCount,
                    'href' => route('student.incomplete'),
                    'hintClass' => 'overdue-cap-note',
                ])
            </div>
            <ul class="overdue-list">
                @foreach(collect($stats['overdue_assignments'] ?? [])->take(2) as $assignment)
                    <li>
                        <a href="{{ $assignment->class?->id ? route('student.courses.assignments.show', [$assignment->class->course, $assignment]) : '#' }}">
                            <span class="od-name">{{ $assignment->title }}</span>
                            <span class="od-meta">{{ $assignment->class?->course?->title ?? '' }} · due {{ $assignment->due_date?->diffForHumans() }}</span>
                        </a>
                    </li>
                @endforeach
                @foreach(collect($stats['overdue_quizzes'] ?? [])->take(2) as $quiz)
                    <li>
                        <a href="{{ $quiz->class?->id ? route('student.courses.quizzes.show', [$quiz->class->course, $quiz]) : '#' }}">
                            <span class="od-name">{{ $quiz->title }}</span>
                            <span class="od-meta">{{ $quiz->class?->course?->title ?? '' }} · due {{ $quiz->availability_until?->diffForHumans() }}</span>
                        </a>
                    </li>
                @endforeach
                @foreach(collect($stats['overdue_exams'] ?? [])->take(2) as $exam)
                    <li>
                        <a href="{{ $exam->class?->id ? route('student.courses.exams.show', [$exam->class->course, $exam]) : '#' }}">
                            <span class="od-name">{{ $exam->title }}</span>
                            <span class="od-meta">{{ $exam->class?->course?->title ?? '' }} · due {{ $exam->ends_at?->diffForHumans() }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- ═══ CONTINUE LEARNING + UPCOMING ═══ --}}
    @if($continue && isset($continue['course']))
        <div class="continue-strip">
            <div class="continue-card">
                <div class="cc-icon"><i class="fa-solid fa-book-open"></i></div>
                <div class="cc-body">
                    <span class="cc-kicker">Continue learning</span>
                    <h4 class="cc-title">{{ $continue['course']->title }}</h4>
                    <p class="cc-sub">{{ $continue['course']->code ?? '' }} · last accessed {{ $continue['last_accessed'] ? $continue['last_accessed']->diffForHumans() : 'recently' }}</p>
                </div>
                <div class="cc-progress">
                    <div class="dash-progress"><span style="width: {{ $continue['progress'] ?? 0 }}%"></span></div>
                    <div class="dash-progress-label">{{ round($continue['progress'] ?? 0) }}&percnt; complete</div>
                </div>
            </div>
        </div>
    @endif

            {{-- ═══ MY PROGRESS (Canvas zone 2) — graph ng progress per course ═══ --}}
            <section class="dash-panel">
                <div class="dash-panel-head">
                    <h4><i class="fa-solid fa-chart-column"></i> My progress</h4>
                    <span class="panel-count">{{ round($overall) }}% overall</span>
                </div>
                <div style="padding:14px">
                    <div id="progressChart" class="chart-container" data-chart-label="Completion percentage per course"></div>
                    <p style="margin:12px 0 0;font-size:.78rem;color:var(--dash-muted,#98a7c4);">
                        <i class="fa-solid fa-circle-info"></i>
                        <strong>Paano kino-compute:</strong> ang progress ay batay sa aktwal mong aktibidad sa LMS — natapos na lessons, modules, quizzes, at assignments sa bawat course. LMS activity lang ito; ang official grade ay hawak ng AA.
                    </p>
                </div>
            </section>
        </div>

        <div class="dash-split-side">
            {{-- ═══ TO-DO LIST (Canvas zone 3) — assignments, quizzes & exams due ═══ --}}
            <section class="dash-panel">
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-list-check"></i> To-do list</h4>
                @include('partials.dashboard-panel-cap', [
                    'count' => $todoTotal,
                    'shown' => $todoShown,
                    'total' => $todoTotal,
                    'href' => route('student.incomplete'),
                    'viewAllUrl' => route('student.incomplete'),
                ])
            </div>
            <ul class="dash-list">
                @forelse(collect($stats['upcoming_assignments'] ?? [])->take(2) as $assignment)
                    <li class="dash-list-item">
                        <a class="dash-list-link" href="{{ $assignment->class_id ? route('student.courses.assignments.show', [$assignment->class->course, $assignment]) : '#' }}">
                            <span class="dash-list-icon"><i class="fa-solid fa-tasks"></i></span>
                            <div class="dash-list-body">
                                <p class="dash-list-title">{{ $assignment->title }}</p>
                                <p class="dash-list-sub">{{ $assignment->class?->course?->title ?? '' }}</p>
                            </div>
                            <div class="dash-list-meta">
                                <span class="dash-meta-chip m-amber">Due {{ $assignment->due_date?->format('M j') }}</span>
                                <span class="dash-list-date">{{ $assignment->due_date?->diffForHumans() }}</span>
                            </div>
                        </a>
                    </li>
                @empty
                    <li class="dash-list-empty"><i class="fa-solid fa-calendar-check"></i> No upcoming assignments</li>
                @endforelse
                @forelse(collect($stats['upcoming_quizzes'] ?? [])->take(2) as $quiz)
                    <li class="dash-list-item">
                        <a class="dash-list-link" href="{{ $quiz->class_id ? route('student.courses.quizzes.show', [$quiz->class->course, $quiz]) : '#' }}">
                            <span class="dash-list-icon i-violet"><i class="fa-solid fa-question-circle"></i></span>
                            <div class="dash-list-body">
                                <p class="dash-list-title">{{ $quiz->title }}</p>
                                <p class="dash-list-sub">Quiz · {{ $quiz->class?->course?->title ?? '' }}</p>
                            </div>
                            <div class="dash-list-meta">
                                @if($quiz->availability_from && $quiz->availability_from->isFuture())
                                    <span class="dash-meta-chip m-blue">Opens {{ $quiz->availability_from->format('M j') }}</span>
                                    <span class="dash-list-date">{{ $quiz->availability_from->diffForHumans() }}</span>
                                @elseif($quiz->availability_until)
                                    <span class="dash-meta-chip m-amber">Due {{ $quiz->availability_until->format('M j') }}</span>
                                    <span class="dash-list-date">{{ $quiz->availability_until->diffForHumans() }}</span>
                                @else
                                    <span class="dash-meta-chip m-blue">Available</span>
                                @endif
                            </div>
                        </a>
                    </li>
                @empty
                    <li class="dash-list-empty"><i class="fa-solid fa-calendar-check"></i> No upcoming quizzes</li>
                @endforelse
                @forelse(collect($stats['upcoming_exams'] ?? [])->take(2) as $exam)
                    <li class="dash-list-item">
                        <a class="dash-list-link" href="{{ $exam->class_id ? route('student.courses.exams.show', [$exam->class->course, $exam]) : '#' }}">
                            <span class="dash-list-icon i-rose"><i class="fa-solid fa-graduation-cap"></i></span>
                            <div class="dash-list-body">
                                <p class="dash-list-title">{{ $exam->title }}</p>
                                <p class="dash-list-sub">Exam · {{ $exam->class?->course?->title ?? '' }}</p>
                            </div>
                            <div class="dash-list-meta">
                                @if($exam->starts_at && $exam->starts_at->isFuture())
                                    <span class="dash-meta-chip m-rose">Starts {{ $exam->starts_at->format('M j') }}</span>
                                    <span class="dash-list-date">{{ $exam->starts_at->diffForHumans() }}</span>
                                @elseif($exam->ends_at)
                                    <span class="dash-meta-chip m-amber">Ends {{ $exam->ends_at->format('M j') }}</span>
                                    <span class="dash-list-date">{{ $exam->ends_at->diffForHumans() }}</span>
                                @else
                                    <span class="dash-meta-chip m-rose">Available</span>
                                @endif
                            </div>
                        </a>
                    </li>
                @empty
                    <li class="dash-list-empty"><i class="fa-solid fa-calendar-check"></i> No upcoming exams</li>
                @endforelse
            @if(($stats['upcoming_assignments'] ?? [])->isEmpty() && ($stats['upcoming_quizzes'] ?? [])->isEmpty() && ($stats['upcoming_exams'] ?? [])->isEmpty())
                    <li class="dash-list-empty"><i class="fa-solid fa-mug-hot"></i> All caught up — nothing due soon</li>
                @endif
            </ul>
        </section>

            {{-- ═══ UPCOMING DEADLINES (compact calendar) ═══ --}}
            <section class="dash-panel">
                <div class="dash-panel-head">
                    <h4><i class="fa-solid fa-calendar-days"></i> Upcoming deadlines</h4>
                    @include('partials.dashboard-panel-cap', [
                        'shown' => 4,
                        'total' => count($calendarItems),
                        'href' => route('student.calendar'),
                        'viewAllUrl' => route('student.calendar'),
                        'viewAllLabel' => 'Calendar',
                    ])
                </div>
                <ul class="dash-cal">
                    @forelse(collect($calendarItems)->take(4) as $item)
                        <li>
                            <a href="{{ $item['url'] }}">
                                <span class="dash-cal-date">
                                    <span class="dc-d">{{ $item['date']->format('j') }}</span>
                                    <span class="dc-m">{{ $item['date']->format('M') }}</span>
                                </span>
                                <span class="dash-cal-body">
                                    <span class="dash-cal-title">{{ $item['title'] }}</span>
                                    <span class="dash-cal-meta">{{ $item['type'] }} · {{ $item['date']->format('g:i A') }}</span>
                                </span>
                            </a>
                        </li>
                    @empty
                        <li class="dash-list-empty"><i class="fa-solid fa-calendar-check"></i> Nothing scheduled in the next days</li>
                    @endforelse
                </ul>
            </section>

            {{-- ═══ UPCOMING VIRTUAL CLASSES ═══ --}}
            <section class="dash-panel">
                <div class="dash-panel-head">
                    <h4><i class="fa-solid fa-video"></i> Upcoming virtual classes</h4>
                    @include('partials.dashboard-panel-cap', [
                        'count' => $stats['total_virtual_classes'] ?? 0,
                        'shown' => 3,
                        'total' => count($stats['upcoming_virtual_classes'] ?? []),
                        'href' => route('student.virtual-classes.index'),
                    ])
                </div>
                <ul class="dash-list">
                    @forelse(collect($stats['upcoming_virtual_classes'] ?? [])->take(3) as $vc)
                        <li class="dash-list-item">
                            <a class="dash-list-link" href="{{ $vc->class_id ? route('student.classes.virtual_classes.show', ['class' => $vc->class_id, 'virtualClass' => $vc->id]) : '#' }}">
                                <span class="dash-list-icon i-violet"><i class="fa-solid fa-video"></i></span>
                                <div class="dash-list-body">
                                    <p class="dash-list-title">
                                        {{ $vc->title }}
                                        @if($vc->isLiveNow())
                                            <span class="dash-meta-chip m-green">Live now</span>
                                        @endif
                                    </p>
                                    <p class="dash-list-sub">{{ $vc->class?->course?->title ?? '' }}</p>
                                </div>
                                <div class="dash-list-meta">
                                    <span class="dash-meta-chip m-blue">{{ \Carbon\Carbon::parse($vc->meeting_date->format('Y-m-d').' '.$vc->start_time)->format('M j, g:i A') }}</span>
                                    <span class="dash-list-date">{{ \Carbon\Carbon::parse($vc->meeting_date->format('Y-m-d').' '.$vc->start_time)->diffForHumans() }}</span>
                                </div>
                            </a>
                            @if($vc->canStudentJoin())
                                <form method="POST" action="{{ route('student.classes.virtual_classes.join', ['class' => $vc->class_id, 'virtualClass' => $vc->id]) }}" style="display:inline;margin-left:8px">
                                    @csrf
                                    <button type="submit" class="dash-join-btn" style="display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:8px;background:#16a34a;color:#fff;border:0;font-size:.72rem;font-weight:800;cursor:pointer"><i class="fa-solid fa-right-to-bracket"></i> Join now</button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="dash-list-empty"><i class="fa-solid fa-video"></i> No upcoming virtual classes</li>
                    @endforelse
                </ul>
            </section>

            {{-- ═══ RECENT ANNOUNCEMENTS ═══ --}}
            <section class="dash-panel">
                <div class="dash-panel-head">
                    <h4><i class="fa-solid fa-bullhorn"></i> Announcements</h4>
                    @include('partials.dashboard-panel-cap', [
                        'count' => $stats['total_announcements'] ?? 0,
                        'shown' => 3,
                        'total' => $stats['total_announcements'] ?? 0,
                        'href' => route('student.announcements.index'),
                    ])
                </div>
                <ul class="announce-feed">
                    @forelse(collect($stats['announcements'] ?? [])->take(3) as $announcement)
                        <li class="announce-item">
                            <div class="announce-date">
                                <span class="ad-day">{{ $announcement->publish_at?->format('j') }}</span>
                                <span class="ad-mon">{{ $announcement->publish_at?->format('M') }}</span>
                            </div>
                            <div class="announce-body">
                                <p class="announce-title">{{ $announcement->title }}</p>
                                <p>{{ Str::limit($announcement->body ?? $announcement->content ?? '', 90) }}</p>
                            </div>
                        </li>
                    @empty
                        <li class="dash-list-empty"><i class="fa-solid fa-bullhorn"></i> No announcements yet</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>

    {{-- ═══ UPCOMING ACTIVITIES ═══ --}}
    <section class="dash-panel">
        <div class="dash-panel-head">
            <h4><i class="fa-solid fa-calendar-days"></i> Upcoming activities</h4>
            @include('partials.dashboard-panel-cap', [
                'count' => $stats['upcoming_activities_total'] ?? ($stats['upcoming_activities'] ?? collect())->count(),
                'shown' => 5,
                'total' => $stats['upcoming_activities_total'] ?? 0,
                'href' => route('student.calendar'),
                'viewAllUrl' => route('student.calendar'),
                'viewAllLabel' => 'Calendar',
            ])
        </div>
        <div style="padding:14px">
            @if(isset($stats['upcoming_activities']) && $stats['upcoming_activities']->isNotEmpty())
                <div class="activity-list">
                    @foreach(collect($stats['upcoming_activities'])->take(5) as $activity)
                        <div class="activity-item">
                            <i class="fa-solid {{ $activity['type'] === 'Assignment' ? 'fa-file-pen' : ($activity['type'] === 'Quiz' ? 'fa-circle-question' : ($activity['type'] === 'Exam' ? 'fa-graduation-cap' : 'fa-video')) }}" aria-hidden="true"></i>
                            <div class="activity-copy"><strong>{{ $activity['title'] }}</strong><small>{{ $activity['type'] }} · {{ $activity['date'] }}</small></div>
                            @if(!empty($activity['url']))<a href="{{ $activity['url'] }}">Open <i class="fa-solid fa-arrow-right"></i></a>@endif
                        </div>
                    @endforeach
                </div>
            @else
                <div class="empty-state"><i class="fa-solid fa-calendar-check"></i>No upcoming activities</div>
            @endif
        </div>
    </section>

    {{-- ═══ MY ACHIEVEMENTS ═══ --}}
    <div class="dash-grid">
        <section class="dash-panel">
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-award"></i> My achievements</h4>
                <span class="panel-count">{{ ($stats['total_certificates'] ?? 0) + ($stats['total_badges'] ?? 0) }}</span>
            </div>
            <div style="padding:14px">
                <div class="achieve-row">
                    <div class="achieve-tile">
                        <span class="at-icon"><i class="fa-solid fa-certificate"></i></span>
                        <span class="at-count">{{ $stats['total_certificates'] ?? 0 }}</span>
                        <span class="at-label">Certificates</span>
                    </div>
                    <div class="achieve-tile">
                        <span class="at-icon badge"><i class="fa-solid fa-medal"></i></span>
                        <span class="at-count">{{ $stats['total_badges'] ?? 0 }}</span>
                        <span class="at-label">Badges</span>
                    </div>
                    <div class="achieve-tile">
                        <span class="at-icon" style="background:radial-gradient(circle at 30% 25%,#22d3ee,#0e7490);box-shadow:0 8px 20px rgba(34,211,238,.28)"><i class="fa-solid fa-video"></i></span>
                        <span class="at-count">{{ $stats['total_virtual_classes'] ?? 0 }}</span>
                        <span class="at-label">Virtual Classes</span>
                    </div>
                </div>
                @if(($stats['badges'] ?? collect())->isNotEmpty())
                    <div class="earned-badges">
                        <span class="earned-badges-title"><i class="fa-solid fa-medal"></i> Recently earned</span>
                        <div class="earned-badges-row">
                            @foreach(($stats['badges'] ?? []) as $badgeAward)
                                <span class="earned-badge" title="{{ $badgeAward->badge?->description ?? '' }}">
                                    <i class="fa-solid {{ $badgeAward->badge?->icon ?: 'fa-award' }}"></i>
                                    {{ $badgeAward->badge?->name ?? 'Badge' }}
                                </span>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </section>
    </div>

    {{-- ═══ RECENT GRADES ═══ --}}
    <div class="dash-grid">
        <section class="dash-panel">
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-graduation-cap"></i> Recent grades</h4>
                {{-- The list holds the five newest grades; the badge counts the
                     list, like the quiz/exam panels, instead of printing the
                     all-time total beside five rows. --}}
                <span class="panel-count">{{ ($stats['recent_grades'] ?? collect())->count() }}</span>
            </div>
            <ul class="dash-list">
                @forelse(($stats['recent_grades'] ?? []) as $grade)
                    <li class="dash-list-item">
                        <a class="dash-list-link" href="{{ $grade->item?->class_id ? route('student.classes.gradebook.index', $grade->item->class_id) : '#' }}">
                            <span class="dash-list-icon i-amber"><i class="fa-solid fa-file-lines"></i></span>
                            <div class="dash-list-body">
                                <p class="dash-list-title">{{ $grade->item?->title ?? 'Grade' }}</p>
                                <p class="dash-list-sub">{{ $grade->item?->class?->course?->title ?? '' }}</p>
                            </div>
                            <div class="dash-list-meta">
                                <span class="dash-meta-chip {{ ($grade->score_percent ?? 0) >= 75 ? 'm-green' : 'm-rose' }}">{{ number_format($grade->score_percent ?? 0, 1) }}%</span>
                                <span class="dash-list-date">{{ $grade->graded_at?->diffForHumans() }}</span>
                            </div>
                        </a>
                    </li>
                @empty
                    <li class="dash-list-empty"><i class="fa-solid fa-file-lines"></i> No grades released yet</li>
                @endforelse
            </ul>
        </section>
    </div>

    {{-- ═══ RECENT QUIZ ATTEMPTS + EXAM ATTEMPTS + FEEDBACK ═══ --}}
    <div class="dash-grid">
        <section class="dash-panel">
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-question-circle"></i> Recent quiz attempts</h4>
                <span class="panel-count">{{ ($stats['recent_quiz_attempts'] ?? collect())->count() }}</span>
            </div>
            <ul class="dash-list">
                @forelse(($stats['recent_quiz_attempts'] ?? []) as $attempt)
                    <li class="dash-list-item">
                        @php
                            $quizCourse = $attempt->quiz?->class?->course;
                            $attemptHref = $attempt->quiz && $attempt->quiz->class_id
                                ? route('student.courses.quizzes.attempts.show', ['course' => $attempt->quiz->class->course_id, 'quiz' => $attempt->quiz_id, 'attempt' => $attempt->id])
                                : '#';
                        @endphp
                        <a class="dash-list-link" href="{{ $attemptHref }}">
                            <span class="dash-list-icon i-violet"><i class="fa-solid fa-clipboard-check"></i></span>
                            <div class="dash-list-body">
                                <p class="dash-list-title">{{ $attempt->quiz?->title ?? 'Quiz' }}</p>
                                <p class="dash-list-sub">{{ $quizCourse?->title ?? '' }} · Attempt {{ $attempt->attempt_number ?? 1 }}</p>
                            </div>
                            <div class="dash-list-meta">
                                @if(isset($attempt->is_passed))
                                    <span class="dash-meta-chip {{ $attempt->is_passed ? 'm-green' : 'm-rose' }}">{{ $attempt->is_passed ? 'Passed' : 'Retake' }}</span>
                                @endif
                                <span class="dash-list-date">{{ $attempt->created_at?->diffForHumans() }}</span>
                            </div>
                        </a>
                    </li>
                @empty
                    <li class="dash-list-empty"><i class="fa-solid fa-clipboard-check"></i> No quiz attempts yet</li>
                @endforelse
            </ul>
        </section>

        <section class="dash-panel">
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-graduation-cap"></i> Recent exam attempts</h4>
                <span class="panel-count">{{ ($stats['recent_exam_attempts'] ?? collect())->count() }}</span>
            </div>
            <ul class="dash-list">
                @forelse(($stats['recent_exam_attempts'] ?? []) as $attempt)
                    <li class="dash-list-item">
                        @php
                            $examCourse = $attempt->exam?->class?->course;
                            $attemptHref = $attempt->exam && $attempt->exam->class_id
                                ? route('student.courses.exams.attempts.show', ['course' => $attempt->exam->class->course_id, 'exam' => $attempt->exam_id, 'attempt' => $attempt->id])
                                : '#';
                        @endphp
                        <a class="dash-list-link" href="{{ $attemptHref }}">
                            <span class="dash-list-icon i-rose"><i class="fa-solid fa-file-signature"></i></span>
                            <div class="dash-list-body">
                                <p class="dash-list-title">{{ $attempt->exam?->title ?? 'Exam' }}</p>
                                <p class="dash-list-sub">{{ $examCourse?->title ?? '' }} · Attempt {{ $attempt->attempt_number ?? 1 }}</p>
                            </div>
                            <div class="dash-list-meta">
                                @if($attempt->exam?->show_score && isset($attempt->is_passed))
                                    <span class="dash-meta-chip {{ $attempt->is_passed ? 'm-green' : 'm-rose' }}">{{ $attempt->is_passed ? 'Passed' : 'Retake' }}</span>
                                @endif
                                <span class="dash-list-date">{{ $attempt->created_at?->diffForHumans() }}</span>
                            </div>
                        </a>
                    </li>
                @empty
                    <li class="dash-list-empty"><i class="fa-solid fa-file-signature"></i> No exam attempts yet</li>
                @endforelse
            </ul>
        </section>

        <section class="dash-panel">
            <div class="dash-panel-head">
                <h4><i class="fa-solid fa-comment-dots"></i> Recent feedback</h4>
                <span class="panel-count">{{ ($stats['recent_feedback'] ?? collect())->count() }}</span>
            </div>
            <ul class="dash-list">
                @forelse(($stats['recent_feedback'] ?? []) as $feedback)
                    <li class="dash-list-item">
                        @php
                            $feedbackGradable = $feedback->gradable;
                            $feedbackHref = '#';
                            if ($feedbackGradable instanceof \App\Models\Grade && $feedbackGradable->item?->class_id) {
                                $feedbackHref = route('student.classes.gradebook.index', $feedbackGradable->item->class_id);
                            } elseif ($feedbackGradable instanceof \App\Models\AssignmentSubmission && $feedbackGradable->assignment?->class?->course_id) {
                                $feedbackHref = route('student.courses.assignments.submissions.show', ['course' => $feedbackGradable->assignment->class->course_id, 'assignment' => $feedbackGradable->assignment_id, 'submission' => $feedbackGradable->id]);
                            } elseif ($feedbackGradable instanceof \App\Models\QuizAttempt && $feedbackGradable->quiz?->class?->course_id) {
                                $feedbackHref = route('student.courses.quizzes.attempts.show', ['course' => $feedbackGradable->quiz->class->course_id, 'quiz' => $feedbackGradable->quiz_id, 'attempt' => $feedbackGradable->id]);
                            } elseif ($feedbackGradable instanceof \App\Models\ExamAttempt && $feedbackGradable->exam?->class?->course_id) {
                                $feedbackHref = route('student.courses.exams.attempts.show', ['course' => $feedbackGradable->exam->class->course_id, 'exam' => $feedbackGradable->exam_id, 'attempt' => $feedbackGradable->id]);
                            } elseif ($feedbackGradable instanceof \App\Models\Quiz && $feedbackGradable->class?->course_id) {
                                $feedbackHref = route('student.courses.quizzes.show', ['course' => $feedbackGradable->class->course_id, 'quiz' => $feedbackGradable->id]);
                            }
                        @endphp
                        <a class="dash-list-link" href="{{ $feedbackHref }}">
                            <span class="dash-list-icon i-green"><i class="fa-solid fa-comment-dots"></i></span>
                            <div class="dash-list-body">
                                <p class="dash-list-title">{{ Str::limit($feedback->body ?? 'Feedback', 60) }}</p>
                                <p class="dash-list-sub">{{ $feedback->author?->name ?? 'Instructor' }} · {{ $feedback->created_at?->diffForHumans() }}</p>
                            </div>
                            <div class="dash-list-meta">
                                @if(($feedback->rating ?? 0) > 0)
                                    <span class="dash-meta-chip m-amber"><i class="fa-solid fa-star"></i> {{ $feedback->rating }}/5</span>
                                @endif
                            </div>
                        </a>
                    </li>
                @empty
                    <li class="dash-list-empty"><i class="fa-solid fa-comment-dots"></i> No feedback yet</li>
                @endforelse
            </ul>
        </section>
    </div>

    {{-- ═══ ANALYTICS OVERVIEW ═══ --}}
    <section class="dash-analytics">
        <div class="dash-panel-head">
            <h4><i class="fa-solid fa-chart-pie"></i> My Performance Analytics</h4>
            <div class="analytics-controls">
                <select id="analyticsClass" class="analytics-select" title="Limit results to one class">
                    <option value="">All my classes</option>
                    {{-- Section-scoped on purpose: a class outside the student's
                         section is not offered, because selecting it could only
                         produce the "not part of your section" notice. --}}
                    @foreach ($stats['analytics_enrollments'] ?? [] as $enrollment)
                        @continue(! $enrollment->class)
                        <option value="{{ $enrollment->class_id }}">
                            {{ $enrollment->class->course?->code ?? $enrollment->class->code ?? 'Class' }} — {{ $enrollment->class->course?->title ?? 'Class' }}
                        </option>
                    @endforeach
                </select>
                <select id="analyticsType" class="analytics-select">
                    <option value="grades" selected>Grades</option>
                    <option value="quizzes">Quiz Performance</option>
                    <option value="exams">Exam Performance</option>
                    <option value="progress">Course Progress</option>
                </select>
                <button onclick="loadAnalytics()" class="analytics-btn"><i class="fa-solid fa-sync-alt"></i> Load</button>
            </div>
        </div>
        @php
            // Classes kept out of the page by the section scope. They are gone
            // from the course cards and the counts too, so this note is the
            // only place that names them — otherwise the enrolment would
            // simply vanish without a word.
            $hiddenAnalyticsClasses = $stats['analytics_hidden_classes'] ?? collect();
        @endphp
        @if($hiddenAnalyticsClasses->isNotEmpty())
            <p class="analytics-scope-note" id="analyticsScopeNote">
                <i class="fa-solid fa-circle-info"></i>
                <span>
                    {{ $hiddenAnalyticsClasses->count() === 1 ? 'One of your classes is' : 'Some of your classes are' }}
                    outside your section, so {{ $hiddenAnalyticsClasses->count() === 1 ? 'it is' : 'they are' }}
                    not shown on this dashboard: <strong>{{ $hiddenAnalyticsClasses->implode(', ') }}</strong>.
                </span>
            </p>
        @endif
        <div class="analytics-content">
            <div id="analytics-toast" class="analytics-toast"></div>
            <div class="analytics-grid">
                <div class="analytics-card analytics-card-wide">
                    <div class="chart-card-head">
                        <div>
                            <h5><i class="fa-solid fa-chart-line"></i> <span id="analyticsTitle">Grade Trend</span></h5>
                            <p class="chart-card-sub" id="analyticsSubtitle">Released scores over time · LMS only, official grade stays with AA</p>
                        </div>
                    </div>
                    <div id="analyticsChart" class="chart-container" data-chart-label="Selected learning analytics">
                        <div class="chart-placeholder"><i class="fa-solid fa-chart-bar"></i><p>Loading analytics…</p></div>
                    </div>
                </div>
                <div class="analytics-card">
                    <h5><i class="fa-solid fa-clipboard-check"></i> Summary</h5>
                    <div id="analyticsSummary" class="analytics-summary">
                        <div class="chart-placeholder"><i class="fa-solid fa-chart-simple"></i><p>Select a metric above</p></div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ═══ STUDENT FUNCTIONALITY ═══ --}}
    @vite('resources/js/charts.js')
    <script>
        // Palette-safe chart text colours. These are the exact values the
        // --dash-* tokens already hold for each theme (dark default / light
        // mode), so charts stay readable after the theme flip without
        // introducing any new colour.
        const isLightTheme = document.body.classList.contains('light-mode');
        const CHART_TICK = isLightTheme ? '#5f708c' : '#98a7c4';
        const CHART_TEXT = isLightTheme ? '#16233c' : '#c7d4ec';
        const CHART_GRID = isLightTheme ? 'rgba(31,52,88,.12)' : 'rgba(153,174,214,.12)';
        function chartPalette() { return LMSCharts.palette(); }

        // My Progress chart — per-course completion bars (Canvas zone 2).
        // Server-rendered data; no extra request needed to draw it.
        document.addEventListener('DOMContentLoaded', function () {
            const container = document.getElementById('progressChart');
            if (!container || typeof Chart === 'undefined') return;

            const progressData = @json($progressChartData);
            if (!progressData.length) {
                container.innerHTML = '<div class="chart-placeholder"><i class="fa-solid fa-book-open"></i><p>Enroll in a course to see your progress</p></div>';
                return;
            }

            const palette = chartPalette();
            container.innerHTML = '<canvas id="progressChartCanvas"></canvas>';
            new Chart(document.getElementById('progressChartCanvas'), {
                type: 'bar',
                data: {
                    labels: progressData.map(d => d.code || d.title),
                    datasets: [{
                        label: 'Completion',
                        data: progressData.map(d => d.progress),
                        backgroundColor: progressData.map(d =>
                            d.progress >= 75 ? LMSCharts.alpha(palette.green, .85)
                            : d.progress >= 40 ? LMSCharts.alpha(palette.amber, .85)
                            : LMSCharts.alpha(palette.brand, .7)),
                        borderRadius: 6,
                    }],
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        x: {
                            beginAtZero: true,
                            max: 100,
                            ticks: { color: CHART_TICK, callback: value => value + '%' },
                            grid: { color: CHART_GRID },
                        },
                        y: {
                            ticks: { color: CHART_TICK },
                            grid: { display: false },
                        },
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                // The axis carries the code only; the tooltip
                                // names the course in full.
                                title: ctx => progressData[ctx[0].dataIndex].title,
                                label: ctx => ctx.parsed.x + '% complete',
                            },
                        },
                    },
                },
            });
        });

        // Real-time dashboard refresh
        async function refreshDashboard() {
            const refreshBtn = document.querySelector('[onclick="refreshDashboard()"]');
            const originalContent = refreshBtn.innerHTML;
            refreshBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Refreshing...';
            refreshBtn.disabled = true;
            try {
                await fetch('{{ route('student.dashboard.clear-cache') }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Content-Type': 'application/json',
                    },
                });
                window.location.reload();
            } catch (error) {
                console.error('Error refreshing dashboard:', error);
                refreshBtn.innerHTML = originalContent;
                refreshBtn.disabled = false;
                if (typeof LMS !== 'undefined' && LMS.toast) {
                    LMS.toast('Error refreshing dashboard. Please try again.', 'error');
                } else {
                    alert('Error refreshing dashboard. Please try again.');
                }
            }
        }

        // Auto-refresh stats every 30s
        setInterval(async () => {
            try {
                const response = await fetch('{{ route('student.dashboard.real-time-stats') }}');
                if (!response.ok) throw new Error('Bad status: ' + response.status);
                const data = await response.json();
                if (data.success) {
                    const s = data.data;
                    const tasksEl = document.getElementById('stat-tasks-value');
                    if (tasksEl && s.upcoming_tasks !== undefined) tasksEl.textContent = s.upcoming_tasks;
                    const overdueEl = document.getElementById('stat-overdue-value');
                    if (overdueEl && s.overdue_count !== undefined) overdueEl.textContent = s.overdue_count;
                    const streakEl = document.getElementById('stat-streak-value');
                    if (streakEl && s.learning_streak !== undefined) streakEl.textContent = s.learning_streak;
                }
            } catch (error) {
                console.error('Error fetching real-time stats:', error);
            }
        }, 30000);

        // Search
        const searchInput = document.getElementById('globalSearch');
        const searchType = document.getElementById('searchType');
        const searchResults = document.getElementById('searchResults');
        let searchTimeout;

        searchInput.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            const query = this.value.trim();
            if (query.length < 2) {
                searchResults.classList.add('hidden');
                return;
            }
            searchResults.innerHTML = '<div class="search-loading"><i class="fa-solid fa-spinner fa-spin"></i> Searching...</div>';
            searchResults.classList.remove('hidden');
            searchTimeout = setTimeout(() => performSearch(query), 300);
        });

        async function performSearch(query) {
            const type = searchType.value;
            try {
                const response = await fetch(`{{ route('student.dashboard.search') }}?query=${encodeURIComponent(query)}&type=${type}`);
                const data = await response.json();
                if (data.success) {
                    if (data.data.length > 0) {
                        displaySearchResults(data.data, type);
                    } else {
                        searchResults.innerHTML = '<div class="search-no-results">No results found</div>';
                        searchResults.classList.remove('hidden');
                    }
                } else {
                    throw new Error(data.error || 'Search failed');
                }
            } catch (error) {
                console.error('Search error:', error);
                searchResults.innerHTML = '<div class="search-no-results">Error: ' + error.message + '</div>';
                searchResults.classList.remove('hidden');
            }
        }

        function typeBadge(result, type) {
            if (type !== 'all') return '';
            let inferred = 'courses';
            if (result.due_date) inferred = 'assignments';
            else if (result.availability_from) inferred = 'quizzes';
            else if (result.starts_at) inferred = 'exams';
            const map = {
                'courses': ['Course', 'fa-book', 'type-course'],
                'assignments': ['Assignment', 'fa-tasks', 'type-assignment'],
                'quizzes': ['Quiz', 'fa-question-circle', 'type-quiz'],
                'exams': ['Exam', 'fa-graduation-cap', 'type-exam'],
            };
            const [label, icon, cls] = map[inferred];
            return `<span class="type-badge ${cls}"><i class="fa-solid ${icon}"></i> ${label}</span>`;
        }

        function displaySearchResults(results, type) {
            if (results.length === 0) {
                searchResults.innerHTML = '<div class="search-no-results">No results found</div>';
                searchResults.classList.remove('hidden');
                return;
            }
            let html = '<div class="search-results-list">';
            results.forEach(result => {
                let href = '#';
                if (type === 'courses' || (result.title && result.code && !result.due_date)) {
                    href = result.id ? `{{ url('student/courses') }}/${result.id}` : '#';
                } else if (type === 'assignments' || result.due_date) {
                    href = result.id ? `{{ url('student/courses') }}` : '#';
                } else if (type === 'quizzes' || result.availability_from) {
                    href = result.id ? `{{ url('student/courses') }}` : '#';
                } else if (type === 'exams' || result.starts_at) {
                    href = result.id ? `{{ url('student/courses') }}` : '#';
                }
                html += `
                    <a href="${href}" class="search-result-item">
                        <div class="search-result-title">${result.title} ${typeBadge(result, type)}</div>
                        <div class="search-result-details">
                            ${result.code ? `<span>${result.code}</span>` : ''}
                            ${result.course_title ? `<span>${result.course_title}</span>` : ''}
                            ${result.class_code ? `<span>${result.class_code}</span>` : ''}
                            ${result.due_date ? `<span>Due ${result.due_date}</span>` : ''}
                            ${result.availability_from ? `<span>Opens ${result.availability_from}</span>` : ''}
                            ${result.starts_at ? `<span>Starts ${result.starts_at}</span>` : ''}
                        </div>
                    </a>
                `;
            });
            html += '</div>';
            searchResults.innerHTML = html;
            searchResults.classList.remove('hidden');
        }

        document.addEventListener('click', (e) => {
            if (!e.target.closest('.search-container')) searchResults.classList.add('hidden');
        });

        // Analytics
        let chartInstances = {};
        function destroyChart(id) {
            if (chartInstances[id]) { chartInstances[id].destroy(); delete chartInstances[id]; }
        }

        // A series with nothing in it used to be drawn as a 0% bar labelled
        // "No data", which reads as a failed score rather than missing work.
        // Say what is missing instead, and repeat the reason the endpoint sent
        // when the class itself is outside the student's section.
        function analyticsHasData(type, data) {
            if (type === 'progress') return (data.progress || []).length > 0;

            return (data.scores || []).length > 0;
        }

        function analyticsEmptyMessage(type, notice) {
            if (notice) return notice;

            const messages = {
                grades: 'No released grades for you in this selection yet.',
                quizzes: 'No finished quiz attempts in this selection yet.',
                exams: 'No finished exam attempts in this selection yet.',
                progress: 'No published content to chart in this selection yet.',
            };

            return messages[type] || 'Nothing to chart yet.';
        }

        // Built through the DOM so the message stays text, whatever it says.
        function analyticsEmptyHtml(message) {
            const box = document.createElement('div');
            box.className = 'chart-placeholder analytics-empty';
            const icon = document.createElement('i');
            icon.className = 'fa-solid fa-circle-info';
            const text = document.createElement('p');
            text.textContent = message;
            box.append(icon, text);

            return box.outerHTML;
        }

        async function loadAnalytics() {
            const type = document.getElementById('analyticsType').value;
            const classId = document.getElementById('analyticsClass').value;
            const button = document.querySelector('#analyticsType').closest('.analytics-controls').querySelector('.analytics-btn');
            button.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Loading...';
            button.disabled = true;
            try {
                // Scope to a single class when one is chosen, otherwise the
                // chart averages every enrolled class together.
                const params = new URLSearchParams({ type });
                if (classId) params.set('class_id', classId);

                const response = await fetch(`{{ route('student.dashboard.analytics') }}?${params.toString()}`);
                const data = await response.json();
                if (data.success) {
                    displayAnalytics(data.data, type, data.notice);
                    const toast = document.getElementById('analytics-toast');
                    if (toast) {
                        toast.textContent = `${type.charAt(0).toUpperCase() + type.slice(1)} analytics loaded`;
                        toast.classList.add('show');
                        setTimeout(() => toast.classList.remove('show'), 3000);
                    }
                } else {
                    throw new Error(data.error || 'Failed to load analytics');
                }
            } catch (error) {
                console.error('Analytics error:', error);
                if (typeof LMS !== 'undefined' && LMS.toast) {
                    LMS.toast('Error loading analytics: ' + error.message, 'error');
                } else {
                    alert('Error loading analytics: ' + error.message);
                }
            } finally {
                button.innerHTML = '<i class="fa-solid fa-sync-alt"></i> Load';
                button.disabled = false;
            }
        }

        function displayAnalytics(data, type, notice) {
            const title = document.getElementById('analyticsTitle');
            const container = document.getElementById('analyticsChart');
            const summary = document.getElementById('analyticsSummary');
            const palette = chartPalette();
            destroyChart('analyticsChart');

            const hasData = analyticsHasData(type, data);
            const emptyMessage = hasData ? null : analyticsEmptyMessage(type, notice);

            // The card header must describe the metric that is actually on
            // screen; a stale "released scores" subtitle under a quiz chart
            // reads as a data error.
            const SUBTITLES = {
                grades: 'Released scores over time · LMS only, official grade stays with AA',
                quizzes: 'Submitted quiz attempts · percentage score, LMS only',
                exams: 'Submitted exams · percentage score, LMS only',
                progress: 'Average completion across published course content',
            };
            const subtitle = document.getElementById('analyticsSubtitle');
            if (subtitle) subtitle.textContent = SUBTITLES[type] || 'Learning analytics from your LMS activity';

            if (type === 'grades') {
                title.textContent = 'Grade Trend';
                container.innerHTML = hasData
                    ? '<canvas id="analyticsCanvas"></canvas>'
                    : analyticsEmptyHtml(emptyMessage);
                chartInstances['analyticsChart'] = hasData ? new Chart(document.getElementById('analyticsCanvas'), {
                    type: 'bar',
                    data: {
                        // Grade Trend is a time series: plot it against the
                        // date it was released, not the (possibly repeated)
                        // grade-item name. The name stays in the tooltip.
                        labels: (data.dates && data.dates.length === data.scores.length) ? data.dates : data.labels,
                        datasets: [{
                            label: 'Score %',
                            data: data.scores,
                            backgroundColor: LMSCharts.alpha(palette.green, 0.6),
                            borderColor: palette.green,
                            borderWidth: 1.5,
                            borderRadius: 6,
                            maxBarThickness: 46
                        }]
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: { callbacks: { label: (c) => ` ${data.labels[c.dataIndex]} — ${c.parsed.y}%` } }
                        },
                        scales: {
                            y: { beginAtZero: true, max: 100, ticks: { color: CHART_TICK, callback: (v) => v + '%' }, grid: { color: CHART_GRID } },
                            x: {
                                grid: { display: false },
                                ticks: {
                                    color: CHART_TEXT,
                                    maxRotation: 0,
                                    autoSkip: true,
                                    // Many grades can share one release date; keep the bars but
                                    // show only a handful of date labels so the axis stays legible.
                                    maxTicksLimit: 8,
                                },
                            }
                        }
                    }
                }) : null;
                summary.innerHTML = `
                    <div class="summary-item"><span class="summary-label">Average</span><span class="summary-value">${data.average}%</span></div>
                    <div class="summary-item"><span class="summary-label">Total Grades</span><span class="summary-value">${data.total_grades}</span></div>
                `;
            } else if (type === 'quizzes') {
                title.textContent = 'Quiz Performance';
                container.innerHTML = hasData
                    ? '<canvas id="analyticsCanvas"></canvas>'
                    : analyticsEmptyHtml(emptyMessage);
                chartInstances['analyticsChart'] = hasData ? new Chart(document.getElementById('analyticsCanvas'), {
                    type: 'bar',
                    data: {
                        labels: data.labels,
                        datasets: [{
                            label: 'Score %',
                            data: data.scores,
                            backgroundColor: LMSCharts.alpha(palette.purple, 0.55),
                            borderColor: palette.purple,
                            borderWidth: 1.5,
                            borderRadius: 6,
                            maxBarThickness: 46
                        }]
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: { callbacks: { label: (c) => ` ${c.parsed.y}%` } }
                        },
                        scales: {
                            y: { beginAtZero: true, max: 100, ticks: { color: CHART_TICK, callback: (v) => v + '%' }, grid: { color: CHART_GRID } },
                            x: { grid: { display: false }, ticks: { color: CHART_TEXT, maxRotation: 30 } }
                        }
                    }
                }) : null;
                summary.innerHTML = `
                    <div class="summary-item"><span class="summary-label">Attempts</span><span class="summary-value">${data.total_attempts}</span></div>
                    <div class="summary-item"><span class="summary-label">Best Score</span><span class="summary-value">${data.best_score}%</span></div>
                `;
            } else if (type === 'exams') {
                title.textContent = 'Exam Performance';
                container.innerHTML = hasData
                    ? '<canvas id="analyticsCanvas"></canvas>'
                    : analyticsEmptyHtml(emptyMessage);
                chartInstances['analyticsChart'] = hasData ? new Chart(document.getElementById('analyticsCanvas'), {
                    type: 'bar',
                    data: {
                        labels: data.labels,
                        datasets: [{
                            label: 'Score %',
                            data: data.scores,
                            backgroundColor: LMSCharts.alpha(palette.magenta, 0.55),
                            borderColor: palette.magenta,
                            borderWidth: 1.5,
                            borderRadius: 6,
                            maxBarThickness: 46
                        }]
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: { callbacks: { label: (c) => ` ${c.parsed.y}%` } }
                        },
                        scales: {
                            y: { beginAtZero: true, max: 100, ticks: { color: CHART_TICK, callback: (v) => v + '%' }, grid: { color: CHART_GRID } },
                            x: { grid: { display: false }, ticks: { color: CHART_TEXT, maxRotation: 30 } }
                        }
                    }
                }) : null;
                summary.innerHTML = `
                    <div class="summary-item"><span class="summary-label">Attempts</span><span class="summary-value">${data.total_attempts}</span></div>
                    <div class="summary-item"><span class="summary-label">Best Score</span><span class="summary-value">${data.best_score}%</span></div>
                `;
            } else if (type === 'progress') {
                title.textContent = 'Course Progress';
                container.innerHTML = hasData
                    ? '<canvas id="analyticsCanvas"></canvas>'
                    : analyticsEmptyHtml(emptyMessage);
                chartInstances['analyticsChart'] = hasData ? new Chart(document.getElementById('analyticsCanvas'), {
                    type: 'bar',
                    data: {
                        labels: data.labels,
                        datasets: [{
                            label: 'Progress %',
                            data: data.progress,
                            backgroundColor: LMSCharts.alpha(palette.cyan, 0.55),
                            borderColor: palette.cyan,
                            borderWidth: 1.5,
                            borderRadius: 6,
                            maxBarThickness: 46
                        }]
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false, indexAxis: 'y',
                        plugins: {
                            legend: { display: false },
                            tooltip: { callbacks: { label: (c) => ` ${c.parsed.x}%` } }
                        },
                        scales: {
                            x: { beginAtZero: true, max: 100, ticks: { color: CHART_TICK, callback: (v) => v + '%' }, grid: { color: CHART_GRID } },
                            y: { grid: { display: false }, ticks: { color: CHART_TEXT } }
                        }
                    }
                }) : null;
                summary.innerHTML = `
                    <div class="summary-item"><span class="summary-label">Average progress</span><span class="summary-value">${data.overall}%</span></div>
                    <div class="summary-item"><span class="summary-label">Courses counted</span><span class="summary-value">${data.total_courses}</span></div>
                `;
            }
        }

        // Auto-load grades analytics
        document.addEventListener('DOMContentLoaded', function() {
            const button = document.querySelector('.analytics-btn');
            if (button) { button.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Loading...'; button.disabled = true; }
            fetch(`{{ route('student.dashboard.analytics') }}?type=grades`)
                .then(r => r.json())
                .then(data => { if (data.success) displayAnalytics(data.data, 'grades', data.notice); })
                .catch(err => console.error('Initial analytics error:', err))
                .finally(() => {
                    if (button) { button.innerHTML = '<i class="fa-solid fa-sync-alt"></i> Load'; button.disabled = false; }
                });
        });
    </script>

    <style>
        /* Quick action row */
        /* .learning-shell is a grid with a 16px gap, so blocks no longer stack
           their own margins on top of it — every section rides the same rhythm. */
        .dash-quick { margin-bottom: 0; }
        .qa-card { position: relative; overflow: hidden; }
        .qa-card::after { content:""; position:absolute; right:-18px; bottom:-24px; width:64px; height:64px; border-radius:50%; background:radial-gradient(circle,rgba(98,201,245,.16),transparent 70%); pointer-events:none; }
        .qa-card:nth-child(2) i { color:var(--dash-status-active); background:rgba(16,185,129,.13); }
        .qa-card:nth-child(3) i { color:var(--dash-status-pending); background:rgba(251,191,36,.13); }
        .qa-card:nth-child(4) i { color:var(--dash-status-danger); background:rgba(244,63,94,.13); }

        /* Stat tiles are rendered by x-user-stat-card (`.user-stat-card`) and the
           hero by x-user-page-header (`.user-hero`) — both fully styled by
           user-ui-system.css. The old .dash-stat / .dash-hero rules targeted
           earlier markup and were dead on this page. */

        /* Panel-head accent underline */
        .dash-panel-head { position:relative; }
        .dash-panel-head::after {
            content:""; position:absolute; left:18px; right:auto; bottom:-1px;
            width:52px; height:2px; border-radius:2px;
            background:linear-gradient(90deg,#4d8ff0,#62c9f5);
        }
        .dash-panel-head h4 { position:relative; }

        /* Friendlier empty states */
        .dash-list-empty { padding:34px 14px; }
        .dash-list-empty i { font-size:1.6rem; }

        /* Earned badges list */
        .earned-badges { margin-top: 14px; padding-top: 12px; border-top: 1px solid rgba(153,174,214,.1); }
        .earned-badges-title { display: flex; align-items: center; gap: 6px; color: var(--dash-muted, #98a7c4); font-size: .66rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
        .earned-badges-title i { color: var(--dash-warning); }
        .earned-badges-row { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
        .earned-badge {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 5px 11px; border-radius: 999px;
            background: rgba(139,92,246,.12); border: 1px solid rgba(139,92,246,.22);
            color: var(--dash-accent); font-size: .7rem; font-weight: 700;
        }
        .earned-badge i { font-size: .72rem; }

        /* Search */
        .dash-search { margin: 0; }
        .search-container { position: relative; max-width: 800px; margin: 0 auto; }
        .search-input-wrapper {
            position: relative; display: flex; align-items: center;
            background: var(--dash-surface, #151c2c);
            border: 1px solid var(--dash-line, rgba(153,174,214,.18));
            border-radius: 12px; padding: 12px 16px;
            box-shadow: 0 2px 8px rgba(3,8,20,.25);
            transition: border-color .2s, box-shadow .2s;
        }
        .search-input-wrapper:focus-within { border-color: rgba(98,201,245,.45); box-shadow: 0 0 0 3px rgba(77,143,240,.15); }
        .search-icon { color: var(--dash-muted, #98a7c4); margin-right: 12px; }
        .search-input { flex: 1; border: none; outline: none; font-size: 16px; padding: 8px 0; background: transparent; color: var(--dash-text, #eef4ff); }
        .search-input::placeholder { color: #7f91b0; }
        .search-type {
            border: 1px solid var(--dash-line, rgba(153,174,214,.18));
            background: var(--dash-bg, #101625); color: var(--dash-text, #eef4ff);
            padding: 8px 12px; border-radius: 8px; margin-left: 12px; cursor: pointer; font-size: 14px;
        }
        .search-results {
            position: absolute; top: 100%; left: 0; right: 0;
            background: var(--dash-surface-raised, #1b2437);
            border: 1px solid var(--dash-line, rgba(153,174,214,.18));
            border-radius: 12px; margin-top: 8px;
            box-shadow: 0 12px 32px rgba(3,8,20,.45);
            max-height: 400px; overflow-y: auto; z-index: 100;
        }
        .search-results.hidden { display: none; }
        .search-results-list { padding: 8px 0; }
        .search-result-item {
            display: block; padding: 12px 16px; border-bottom: 1px solid rgba(153,174,214,.08);
            cursor: pointer; transition: background-color 0.2s; text-decoration: none; color: inherit;
        }
        .search-result-item:hover { background-color: rgba(77,143,240,.1); }
        .search-result-title { font-weight: 600; color: var(--dash-text, #eef4ff); margin-bottom: 4px; }
        .search-result-details { font-size: 14px; color: var(--dash-muted, #98a7c4); display: flex; gap: 12px; flex-wrap: wrap; }
        .search-no-results, .search-loading { padding: 20px; text-align: center; color: var(--dash-muted, #98a7c4); }
        .type-badge {
            display: inline-flex; align-items: center; gap: 5px; padding: 2px 9px; border-radius: 999px;
            font-size: 11px; font-weight: 750; letter-spacing: .03em; margin-left: 8px; vertical-align: middle;
        }
        .type-badge.type-course { background: rgba(59,130,246,.14); color: var(--dash-status-info); }
        .type-badge.type-assignment { background: rgba(251,191,36,.13); color: var(--dash-status-pending); }
        .type-badge.type-quiz { background: rgba(139,92,246,.14); color: var(--dash-accent); }
        .type-badge.type-exam { background: rgba(244,63,94,.13); color: var(--dash-status-danger); }

        /* Clickable dash-list items */
        .dash-list-link {
            display: flex; align-items: center; gap: 12px; flex: 1;
            min-width: 0; text-decoration: none; color: inherit;
        }
        .dash-list-item:hover .dash-list-link .dash-list-title { color: var(--bcp-cyan-400, #62c9f5); }

        /* Overdue strip */
        .overdue-strip {
            margin: 0; padding: 16px 18px;
            background: rgba(244,63,94,.08);
            border: 1px solid rgba(244,63,94,.25);
            border-radius: 14px;
        }
        .overdue-head { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; }
        .overdue-icon {
            width: 40px; height: 40px; display: grid; place-items: center;
            background: rgba(244,63,94,.15); color: var(--dash-status-danger); border-radius: 10px; font-size: 18px;
        }
        .overdue-head h4 { margin: 0; color: var(--dash-status-danger); font-size: .9rem; font-weight: 800; }
        .overdue-head p { margin: 2px 0 0; color: var(--dash-muted, #98a7c4); font-size: .78rem; }
        .overdue-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 6px; }
        .overdue-list a {
            display: flex; justify-content: space-between; align-items: center; gap: 12px;
            padding: 8px 12px; border-radius: 8px; background: rgba(244,63,94,.06);
            text-decoration: none; color: inherit; transition: background .16s;
        }
        .overdue-list a:hover { background: rgba(244,63,94,.12); }
        .od-name { font-size: .82rem; font-weight: 700; color: var(--dash-text, #eef4ff); }
        .od-meta { font-size: .72rem; color: var(--dash-status-danger); font-weight: 600; }

        /* AI-assisted performance assessment */
        .student-assessment {
            margin: 0;
            overflow: hidden;
            border: 1px solid var(--dash-line, rgba(153,174,214,.18));
            border-radius: 18px;
            background: var(--dash-surface, #151c2c);
            box-shadow: 0 14px 34px rgba(3,8,20,.16);
        }
        .student-assessment-on_track { --assessment-accent:var(--dash-status-active); --assessment-soft:rgba(52,211,153,.12); --assessment-border:rgba(52,211,153,.28); }
        .student-assessment-at_risk { --assessment-accent:var(--dash-warning); --assessment-soft:rgba(251,191,36,.12); --assessment-border:rgba(251,191,36,.30); }
        .student-assessment-insufficient_data { --assessment-accent:var(--dash-cyan); --assessment-soft:rgba(98,201,245,.12); --assessment-border:rgba(98,201,245,.28); }
        .student-assessment-header {
            display:flex; align-items:flex-start; justify-content:space-between; gap:18px;
            padding:20px 22px; border-bottom:1px solid var(--assessment-border);
            background:linear-gradient(110deg,var(--assessment-soft),transparent 68%);
        }
        .student-assessment-title-wrap { display:flex; align-items:flex-start; gap:12px; min-width:0; }
        .student-assessment-icon {
            display:grid; flex:0 0 auto; place-items:center; width:38px; height:38px;
            border:1px solid var(--assessment-border); border-radius:12px;
            color:var(--assessment-accent); background:var(--assessment-soft);
        }
        .student-assessment-eyebrow { display:block; color:var(--assessment-accent); font-size:.62rem; font-weight:850; letter-spacing:.11em; text-transform:uppercase; }
        .student-assessment h2 { margin:3px 0 0; color:var(--dash-text,#eef4ff); font-size:1.03rem; letter-spacing:-.02em; }
        .student-assessment-header p { max-width:680px; margin:6px 0 0; color:var(--dash-muted,#98a7c4); font-size:.76rem; line-height:1.5; }
        .student-assessment-status { display:flex; flex:0 0 auto; flex-direction:column; align-items:flex-end; gap:4px; text-align:right; }
        .student-assessment-status strong { color:var(--assessment-accent); font-size:.72rem; letter-spacing:.09em; }
        .student-assessment-status span { color:var(--dash-muted,#98a7c4); font-size:.65rem; }
        .student-assessment-body { padding:18px 22px 22px; }
        .student-assessment-score { display:flex; align-items:center; gap:16px; padding:14px; border:1px solid var(--assessment-border); border-radius:14px; background:var(--assessment-soft); }
        .student-risk-meter {
            display:grid; flex:0 0 auto; place-items:center; width:76px; height:76px; border-radius:50%;
            background:conic-gradient(var(--assessment-accent) var(--risk-score),rgba(153,174,214,.16) 0);
        }
        .student-risk-meter > span { display:grid; place-items:center; align-content:center; width:58px; height:58px; border-radius:50%; background:var(--dash-surface,#151c2c); text-align:center; }
        .student-risk-meter strong { color:var(--dash-text,#eef4ff); font-size:1.15rem; line-height:1; }
        .student-risk-meter small { margin-top:3px; color:var(--dash-muted,#98a7c4); font-size:.52rem; text-transform:uppercase; letter-spacing:.05em; }
        .student-assessment-score > div:last-child { min-width:0; }
        .student-assessment-score > div:last-child strong { color:var(--dash-text,#eef4ff); font-size:.83rem; }
        .student-assessment-score > div:last-child p { margin:5px 0 0; color:var(--dash-muted,#98a7c4); font-size:.7rem; line-height:1.45; }
        .student-assessment-signals { display:grid; grid-template-columns:repeat(5,minmax(0,1fr)); gap:9px; margin-top:14px; }
        .student-signal { display:flex; align-items:flex-start; gap:8px; min-width:0; padding:11px; border:1px solid var(--dash-line,rgba(153,174,214,.18)); border-radius:11px; background:rgba(77,143,240,.035); }
        .student-signal-dot { flex:0 0 auto; width:7px; height:7px; margin-top:4px; border-radius:50%; background:var(--dash-muted,#98a7c4); box-shadow:0 0 0 3px rgba(153,174,214,.10); }
        .student-signal-good .student-signal-dot { background:var(--dash-status-active); box-shadow:0 0 0 3px rgba(52,211,153,.14); }
        .student-signal-watch .student-signal-dot { background:var(--dash-warning); box-shadow:0 0 0 3px rgba(251,191,36,.14); }
        .student-signal-risk .student-signal-dot { background:var(--dash-status-danger); box-shadow:0 0 0 3px rgba(251,113,133,.14); }
        .student-signal div { display:flex; min-width:0; flex-direction:column; gap:3px; }
        .student-signal strong { color:var(--dash-muted,#98a7c4); font-size:.61rem; line-height:1.25; text-transform:uppercase; letter-spacing:.04em; }
        .student-signal span { color:var(--dash-text,#eef4ff); font-size:.83rem; font-weight:800; }
        .student-signal small { color:var(--dash-muted,#98a7c4); font-size:.61rem; line-height:1.3; }
        .student-assessment-columns { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:18px; margin-top:18px; }
        .student-assessment-columns h3 { display:flex; align-items:center; gap:7px; margin:0 0 10px; color:var(--dash-text,#eef4ff); font-size:.78rem; }
        .student-assessment-columns h3 i { color:var(--assessment-accent); }
        .student-assessment-list { display:flex; flex-direction:column; gap:8px; margin:0; padding:0; list-style:none; }
        .student-assessment-list li { display:flex; align-items:flex-start; gap:8px; color:var(--dash-muted,#98a7c4); font-size:.7rem; line-height:1.45; }
        .student-assessment-list li i { flex:0 0 auto; margin-top:2px; color:var(--assessment-accent); }
        .student-recommendations { display:flex; flex-direction:column; gap:8px; }
        .student-recommendation { display:flex; align-items:flex-start; gap:9px; padding:9px 10px; border:1px solid var(--dash-line,rgba(153,174,214,.18)); border-radius:10px; background:rgba(77,143,240,.035); }
        .student-recommendation > span { display:grid; flex:0 0 auto; place-items:center; width:26px; height:26px; border-radius:8px; color:var(--assessment-accent); background:var(--assessment-soft); font-size:.68rem; }
        .student-recommendation > div { display:flex; min-width:0; flex-direction:column; gap:3px; }
        .student-recommendation strong { color:var(--dash-text,#eef4ff); font-size:.7rem; }
        .student-recommendation small { color:var(--dash-muted,#98a7c4); font-size:.64rem; line-height:1.35; }
        body.light-mode .student-assessment { box-shadow:0 14px 34px rgba(31,52,88,.10); }
        body.light-mode .student-signal,.light-mode .student-recommendation { background:rgba(36,73,198,.035); }
        .student-assessment:focus-within { border-color:var(--assessment-accent); }

        /* Train Your AI — deterministic readiness panel */
        .train-ai-panel {
            margin:0; overflow:hidden;
            border:1px solid var(--dash-line, rgba(153,174,214,.18));
            border-radius:18px;
            background:linear-gradient(130deg, rgba(77,143,240,.11), transparent 58%), var(--dash-surface, #151c2c);
            box-shadow:0 14px 34px rgba(3,8,20,.16);
        }
        .train-ai-on_track { --ai-accent:#34d399; }
        .train-ai-watch { --ai-accent:#fbbf24; }
        .train-ai-at_risk { --ai-accent:#fb7185; }
        .train-ai-insufficient_data { --ai-accent:#62c9f5; }
        .train-ai-head { display:flex; align-items:flex-start; justify-content:space-between; gap:18px; padding:18px 22px; border-bottom:1px solid var(--dash-line, rgba(153,174,214,.18)); }
        .train-ai-copy { min-width:0; }
        .train-ai-eyebrow { display:inline-flex; align-items:center; gap:6px; color:var(--ai-accent, #62c9f5); font-size:.6rem; font-weight:850; letter-spacing:.11em; text-transform:uppercase; }
        .train-ai-copy h2 { margin:4px 0 0; color:var(--dash-text, #eef4ff); font-size:1.05rem; letter-spacing:-.02em; }
        .train-ai-copy p { max-width:720px; margin:6px 0 0; color:var(--dash-muted, #98a7c4); font-size:.76rem; line-height:1.55; }
        .train-ai-score { display:flex; flex:0 0 auto; flex-direction:column; align-items:flex-end; gap:2px; text-align:right; }
        .train-ai-score strong { color:var(--ai-accent, #62c9f5); font-size:1.6rem; line-height:1; }
        .train-ai-score span { color:var(--dash-text, #eef4ff); font-size:.64rem; font-weight:850; letter-spacing:.07em; }
        .train-ai-score small { color:var(--dash-muted, #98a7c4); font-size:.6rem; }
        .train-ai-body { padding:14px 22px 18px; }
        .train-ai-bars { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:10px; }
        .train-ai-bar { display:grid; grid-template-columns:1fr auto; gap:3px 8px; padding:9px 10px; border:1px solid var(--dash-line, rgba(153,174,214,.18)); border-radius:10px; background:rgba(77,143,240,.035); }
        .train-ai-bar > span { min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; color:var(--dash-muted, #98a7c4); font-size:.62rem; font-weight:750; }
        .train-ai-bar > b { color:var(--dash-text, #eef4ff); font-size:.62rem; white-space:nowrap; }
        .train-ai-track { grid-column:1 / -1; height:5px; overflow:hidden; border-radius:999px; background:rgba(153,174,214,.14); }
        .train-ai-track i { display:block; height:100%; border-radius:inherit; background:var(--ai-accent, #62c9f5); }
        .train-ai-empty { grid-column:1 / -1; margin:0; padding:10px 2px; color:var(--dash-muted, #98a7c4); font-size:.68rem; line-height:1.5; }
        .train-ai-foot { display:flex; align-items:center; justify-content:space-between; gap:14px; margin-top:12px; }
        .train-ai-tip { display:flex; align-items:flex-start; gap:9px; min-width:0; }
        .train-ai-tip > i { margin-top:2px; color:var(--ai-accent, #62c9f5); }
        .train-ai-tip div { display:flex; min-width:0; flex-direction:column; gap:2px; }
        .train-ai-tip strong { color:var(--dash-text, #eef4ff); font-size:.7rem; }
        .train-ai-tip span { color:var(--dash-muted, #98a7c4); font-size:.64rem; line-height:1.4; }
        .train-ai-actions { display:flex; flex:0 0 auto; gap:7px; }
        body.light-mode .train-ai-panel { box-shadow:0 14px 34px rgba(31,52,88,.10); }
        @media (max-width:900px) { .train-ai-bars { grid-template-columns:1fr; } }
        @media (max-width:720px) {
            .train-ai-head, .train-ai-foot { align-items:flex-start; flex-direction:column; }
            .train-ai-score { align-items:flex-start; text-align:left; }
            .train-ai-actions { flex-wrap:wrap; }
        }

        /* Analytics shell, cards, charts and KPI tiles live in resources/css/charts.css. */
        .analytics-controls { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
        .analytics-scope-note {
            display: flex; align-items: flex-start; gap: 9px; margin: 0 0 4px;
            padding: 10px 14px; border-radius: 10px; font-size: .8rem; line-height: 1.55;
            background: rgba(77,143,240,.08); border: 1px solid rgba(77,143,240,.28);
            color: var(--dash-muted, #98a7c4);
        }
        .analytics-scope-note i { color: var(--bcp-cyan-400, #62c9f5); margin-top: 3px; }
        .analytics-scope-note strong { color: var(--dash-text, #eef4ff); }


        /* Course cards (.course-card-grid / .course-card) now live in the shared
           dashboard-layout.css so Faculty and Student render identically. */

        @media (max-width: 900px) {
            .student-assessment-signals { grid-template-columns:repeat(3,minmax(0,1fr)); }
        }
        @media (max-width: 640px) {
            .analytics-grid { grid-template-columns: 1fr; }
            .dash-analytics { padding: 16px; }
            .overdue-list a { flex-direction: column; align-items: flex-start; gap: 4px; }
            .qa-grid { grid-template-columns: 1fr; }
            .continue-card { flex-wrap: wrap; }
            .continue-card .cc-progress { width: 100%; }
            .student-assessment-header { flex-direction:column; }
            .student-assessment-status { align-items:flex-start; text-align:left; }
            .student-assessment-body { padding:14px; }
            .student-assessment-signals { grid-template-columns:repeat(2,minmax(0,1fr)); }
            .student-assessment-columns { grid-template-columns:1fr; gap:14px; }
        }
        @media (max-width: 420px) {
            .student-assessment-title-wrap { gap:9px; }
            .student-assessment-header { padding:16px; }
            .student-assessment-score { align-items:flex-start; flex-direction:column; }
            .student-assessment-signals { grid-template-columns:1fr; }
        }
    </style>
</div>
@endsection
