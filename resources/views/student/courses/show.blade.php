@extends('layouts.student')

@section('title', $course->name ?? 'Course Details')
@php
    $activeNav = 'courses';
    $pageTitle = $course->name ?? 'Course Details';
    $pageIcon = '<i class="fa-solid fa-book"></i>';
    $modulesCount = $modulesCount ?? 0;
    $assignmentsCount = $assignmentsCount ?? 0;
    $quizzesCount = $quizzesCount ?? 0;
    $examsCount = $examsCount ?? 0;
    $announcementsCount = $announcementsCount ?? 0;
    $modulesProgress = max(0, min(100, (int) ($modulesProgress ?? 0)));
    $assignmentsProgress = max(0, min(100, (int) ($assignmentsProgress ?? 0)));
    $quizzesProgress = max(0, min(100, (int) ($quizzesProgress ?? 0)));
    $examsProgress = max(0, min(100, (int) ($examsProgress ?? 0)));
    $overallProgress = (int) round(($modulesProgress + $assignmentsProgress + $quizzesProgress + $examsProgress) / 4);
    $courseTitle = $course->name ?? $course->title ?? 'Course Details';
    $courseDescription = trim((string) ($course->description ?? ''));
    $courseClass = $courseClass ?? null;
    $releasedGradesCount = (int) ($releasedGradesCount ?? 0);
    $currentLmsGrade = $currentLmsGrade ?? null;
    $virtualClassesCount = (int) ($virtualClassesCount ?? 0);
    $upcomingVirtualClassesCount = (int) ($upcomingVirtualClassesCount ?? 0);
    $liveVirtualClass = $liveVirtualClass ?? null;
    $virtualClassUrl = $courseClass
        ? route('student.classes.virtual_classes.index', $courseClass)
        : route('student.classes.index', ['feature' => 'virtual_classes']);
    $contentAlerts = $contentAlerts ?? [
        'modules' => ['count' => 0, 'latest_title' => null],
        'assignments' => ['count' => 0, 'latest_title' => null],
        'quizzes' => ['count' => 0, 'latest_title' => null],
        'exams' => ['count' => 0, 'latest_title' => null],
        'virtual_classes' => ['count' => 0, 'latest_title' => null],
    ];
    $modulesAlert = $contentAlerts['modules'] ?? ['count' => 0, 'latest_title' => null];
    $assignmentsAlert = $contentAlerts['assignments'] ?? ['count' => 0, 'latest_title' => null];
    $quizzesAlert = $contentAlerts['quizzes'] ?? ['count' => 0, 'latest_title' => null];
    $examsAlert = $contentAlerts['exams'] ?? ['count' => 0, 'latest_title' => null];
    $virtualClassesAlert = $contentAlerts['virtual_classes'] ?? ['count' => 0, 'latest_title' => null];
@endphp

@section('content')
<div class="learning-shell course-detail-page">
    {{-- ═══ COURSE HERO ═══ --}}
    <section class="course-detail-hero" style="--course-progress: {{ $overallProgress }}%" aria-labelledby="course-detail-title">
        <div class="course-detail-hero-main">
            <div class="course-detail-identity">
                <span class="course-detail-mark" aria-hidden="true"><i class="fa-solid fa-book-open"></i></span>
                <div>
                    <span class="course-detail-kicker">Course workspace</span>
                    <span class="course-detail-code">{{ $course->code ?? 'COURSE' }}</span>
                </div>
            </div>
            <h1 id="course-detail-title">{{ $courseTitle }}</h1>
            <p>{{ $courseDescription !== '' ? $courseDescription : 'Build your progress through modules, assignments, and quizzes.' }}</p>
            <div class="course-detail-meta" aria-label="Course summary">
                @if($courseClass)
                    <span><i class="fa-solid fa-chalkboard-user" aria-hidden="true"></i> {{ $courseClass->code }}</span>
                    @if($courseClass->instructor?->full_name)
                        <span><i class="fa-solid fa-user-tie" aria-hidden="true"></i> {{ $courseClass->instructor->full_name }}</span>
                    @endif
                    @if($courseClass->schedule)
                        <span><i class="fa-solid fa-calendar-week" aria-hidden="true"></i> {{ $courseClass->schedule }}</span>
                    @endif
                    @if($courseClass->room)
                        <span><i class="fa-solid fa-door-open" aria-hidden="true"></i> {{ $courseClass->room }}</span>
                    @endif
                @endif
                @if($course->credits)
                    <span><i class="fa-solid fa-award" aria-hidden="true"></i> {{ $course->credits }} credits</span>
                @endif
                <span><i class="fa-solid fa-layer-group" aria-hidden="true"></i> {{ $modulesCount }} modules</span>
                <span><i class="fa-solid fa-bullhorn" aria-hidden="true"></i> {{ $announcementsCount }} announcements</span>
            </div>
        </div>
        <div class="course-detail-hero-side">
            <div class="course-progress-orbit" role="img" aria-label="Overall course progress: {{ $overallProgress }} percent">
                <div class="course-progress-orbit-inner">
                    <strong>{{ $overallProgress }}%</strong>
                    <span>overall progress</span>
                </div>
            </div>
            <a href="{{ route('student.courses.index') }}" class="course-detail-back">
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> My Courses
            </a>
        </div>
    </section>

    {{-- ═══ OVERVIEW STATS ═══ --}}
    <div class="user-stat-grid course-detail-stat-grid">
        <x-user-stat-card label="Modules" value="{{ $modulesCount }}" icon="fa-layer-group" trend="{{ $modulesProgress }}%" footer="Learning content" />
        <x-user-stat-card label="Assignments" value="{{ $assignmentsCount }}" icon="fa-file-pen" trend="{{ $assignmentsProgress }}%" footer="Submitted progress" />
        <x-user-stat-card label="Quizzes" value="{{ $quizzesCount }}" icon="fa-circle-question" trend="{{ $quizzesProgress }}%" footer="Practice assessments" />
        <x-user-stat-card label="Exams" value="{{ $examsCount }}" icon="fa-graduation-cap" trend="{{ $examsProgress }}%" footer="Major assessments" />
    </div>

    {{-- ═══ COURSE PROGRESS ═══ --}}
    <section class="user-panel course-progress-panel" aria-labelledby="course-progress-title">
        <div class="user-panel-head">
            <div>
                <span class="course-section-eyebrow">Keep moving</span>
                <h3 id="course-progress-title"><i class="fa-solid fa-chart-line" aria-hidden="true"></i> Your Progress</h3>
            </div>
            <span class="course-progress-total">{{ $overallProgress }}&percnt; overall</span>
        </div>
        <div class="user-panel-body">
            <div class="course-progress-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr));">
                <div class="course-progress-item">
                    <div class="course-progress-label"><span>Modules</span><strong>{{ $modulesProgress }}%</strong></div>
                    <div class="learning-progress" role="progressbar" aria-label="Modules progress" aria-valuenow="{{ $modulesProgress }}" aria-valuemin="0" aria-valuemax="100"><span style="width: {{ $modulesProgress }}%"></span></div>
                    <small>Work through the learning content</small>
                </div>
                <div class="course-progress-item course-progress-item-amber">
                    <div class="course-progress-label"><span>Assignments</span><strong>{{ $assignmentsProgress }}%</strong></div>
                    <div class="learning-progress" role="progressbar" aria-label="Assignments progress" aria-valuenow="{{ $assignmentsProgress }}" aria-valuemin="0" aria-valuemax="100"><span style="width: {{ $assignmentsProgress }}%"></span></div>
                    <small>Submit your course tasks</small>
                </div>
                <div class="course-progress-item course-progress-item-violet">
                    <div class="course-progress-label"><span>Quizzes</span><strong>{{ $quizzesProgress }}%</strong></div>
                    <div class="learning-progress" role="progressbar" aria-label="Quizzes progress" aria-valuenow="{{ $quizzesProgress }}" aria-valuemin="0" aria-valuemax="100"><span style="width: {{ $quizzesProgress }}%"></span></div>
                    <small>Practice assessments</small>
                </div>
                <div class="course-progress-item course-progress-item-rose">
                    <div class="course-progress-label"><span>Exams</span><strong>{{ $examsProgress }}%</strong></div>
                    <div class="learning-progress" role="progressbar" aria-label="Exams progress" aria-valuenow="{{ $examsProgress }}" aria-valuemin="0" aria-valuemax="100"><span style="width: {{ $examsProgress }}%"></span></div>
                    <small>Major assessments</small>
                </div>
            </div>
        </div>
    </section>

    {{-- ═══ COURSE CONTENT NAVIGATION ═══ --}}
    <div class="course-content-heading">
        <div>
            <span class="course-section-eyebrow">Learning paths</span>
            <h2>Continue your course</h2>
        </div>
        <span class="course-content-heading-note">Choose what to work on next</span>
    </div>

    <div class="course-content-grid" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
        <a href="{{ route('student.courses.modules.index', $course) }}" class="course-content-card course-content-card-green {{ $modulesAlert['count'] > 0 ? 'has-new-notif' : '' }}" aria-label="Open modules, {{ $modulesProgress }} percent complete">
            <div class="course-content-card-top">
                <span class="course-content-icon"><i class="fa-solid fa-layer-group" aria-hidden="true"></i></span>
                @if($modulesAlert['count'] > 0)
                    <span class="course-card-notif-badge"><span class="course-card-notif-dot" aria-hidden="true"></span> {{ $modulesAlert['count'] }} New</span>
                @endif
            </div>
            <span class="course-content-copy">
                <span class="course-content-label">Content</span>
                <strong>Modules</strong>
                <small>{{ $modulesCount }} modules to work through.</small>
                @if($modulesAlert['count'] > 0 && $modulesAlert['latest_title'])
                    <span class="course-card-new-note"><i class="fa-solid fa-bell" aria-hidden="true"></i> New: {{ \Illuminate\Support\Str::limit($modulesAlert['latest_title'], 44) }}</span>
                @endif
            </span>
            <span class="course-content-footer"><span>{{ $modulesProgress }}&percnt; done</span><span class="course-content-arrow"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span></span>
        </a>

        <a href="{{ route('student.courses.assignments.index', $course) }}" class="course-content-card course-content-card-amber {{ $assignmentsAlert['count'] > 0 ? 'has-new-notif' : '' }}" aria-label="Open assignments, {{ $assignmentsProgress }} percent submitted">
            <div class="course-content-card-top">
                <span class="course-content-icon"><i class="fa-solid fa-file-pen" aria-hidden="true"></i></span>
                @if($assignmentsAlert['count'] > 0)
                    <span class="course-card-notif-badge"><span class="course-card-notif-dot" aria-hidden="true"></span> {{ $assignmentsAlert['count'] }} New</span>
                @endif
            </div>
            <span class="course-content-copy">
                <span class="course-content-label">Tasks</span>
                <strong>Assignments</strong>
                <small>{{ $assignmentsCount }} assignments with due dates.</small>
                @if($assignmentsAlert['count'] > 0 && $assignmentsAlert['latest_title'])
                    <span class="course-card-new-note"><i class="fa-solid fa-bell" aria-hidden="true"></i> New: {{ \Illuminate\Support\Str::limit($assignmentsAlert['latest_title'], 44) }}</span>
                @endif
            </span>
            <span class="course-content-footer"><span>{{ $assignmentsProgress }}&percnt; submitted</span><span class="course-content-arrow"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span></span>
        </a>

        <a href="{{ route('student.courses.quizzes.index', $course) }}" class="course-content-card course-content-card-violet {{ $quizzesAlert['count'] > 0 ? 'has-new-notif' : '' }}" aria-label="Open quizzes, {{ $quizzesProgress }} percent attempted">
            <div class="course-content-card-top">
                <span class="course-content-icon"><i class="fa-solid fa-circle-question" aria-hidden="true"></i></span>
                @if($quizzesAlert['count'] > 0)
                    <span class="course-card-notif-badge"><span class="course-card-notif-dot" aria-hidden="true"></span> {{ $quizzesAlert['count'] }} New</span>
                @endif
            </div>
            <span class="course-content-copy">
                <span class="course-content-label">Practice</span>
                <strong>Quizzes</strong>
                <small>{{ $quizzesCount }} quizzes to test your knowledge.</small>
                @if($quizzesAlert['count'] > 0 && $quizzesAlert['latest_title'])
                    <span class="course-card-new-note"><i class="fa-solid fa-bell" aria-hidden="true"></i> New: {{ \Illuminate\Support\Str::limit($quizzesAlert['latest_title'], 44) }}</span>
                @endif
            </span>
            <span class="course-content-footer"><span>{{ $quizzesProgress }}&percnt; attempted</span><span class="course-content-arrow"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span></span>
        </a>

        <a href="{{ route('student.courses.exams.index', $course) }}" class="course-content-card course-content-card-rose {{ $examsAlert['count'] > 0 ? 'has-new-notif' : '' }}" aria-label="Open exams, {{ $examsProgress }} percent completed">
            <div class="course-content-card-top">
                <span class="course-content-icon"><i class="fa-solid fa-graduation-cap" aria-hidden="true"></i></span>
                @if($examsAlert['count'] > 0)
                    <span class="course-card-notif-badge"><span class="course-card-notif-dot" aria-hidden="true"></span> {{ $examsAlert['count'] }} New</span>
                @endif
            </div>
            <span class="course-content-copy">
                <span class="course-content-label">Major</span>
                <strong>Exams</strong>
                <small>{{ $examsCount }} exams - midterm, final, etc.</small>
                @if($examsAlert['count'] > 0 && $examsAlert['latest_title'])
                    <span class="course-card-new-note"><i class="fa-solid fa-bell" aria-hidden="true"></i> New: {{ \Illuminate\Support\Str::limit($examsAlert['latest_title'], 44) }}</span>
                @endif
            </span>
            <span class="course-content-footer"><span>{{ $examsProgress }}&percnt; completed</span><span class="course-content-arrow"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span></span>
        </a>

        <a href="{{ $virtualClassUrl }}" class="course-content-card course-content-card-cyan {{ ($virtualClassesAlert['count'] > 0 || $liveVirtualClass) ? 'has-new-notif' : '' }}" aria-label="Open virtual classes">
            <div class="course-content-card-top">
                <span class="course-content-icon"><i class="fa-solid fa-video" aria-hidden="true"></i></span>
                @if($liveVirtualClass)
                    <span class="course-card-notif-badge"><span class="course-card-notif-dot" aria-hidden="true"></span> Live Now</span>
                @elseif($virtualClassesAlert['count'] > 0)
                    <span class="course-card-notif-badge"><span class="course-card-notif-dot" aria-hidden="true"></span> {{ $virtualClassesAlert['count'] }} New</span>
                @endif
            </div>
            <span class="course-content-copy">
                <span class="course-content-label">{{ $liveVirtualClass ? 'Live Now' : 'Classroom' }}</span>
                <strong>Virtual Classes</strong>
                <small>
                    @if($liveVirtualClass)
                        Live session ongoing: {{ $liveVirtualClass->title }}
                    @elseif($upcomingVirtualClassesCount > 0)
                        {{ $upcomingVirtualClassesCount }} upcoming {{ \Illuminate\Support\Str::plural('session', $upcomingVirtualClassesCount) }} ready to view.
                    @else
                        {{ $virtualClassesCount }} virtual {{ \Illuminate\Support\Str::plural('session', $virtualClassesCount) }} in this course.
                    @endif
                </small>
                @if(!$liveVirtualClass && $virtualClassesAlert['count'] > 0 && $virtualClassesAlert['latest_title'])
                    <span class="course-card-new-note"><i class="fa-solid fa-bell" aria-hidden="true"></i> New: {{ \Illuminate\Support\Str::limit($virtualClassesAlert['latest_title'], 44) }}</span>
                @endif
            </span>
            <span class="course-content-footer">
                <span>{{ $liveVirtualClass ? 'Join live room' : 'Open virtual class' }}</span>
                <span class="course-content-arrow"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
            </span>
        </a>

        <a href="{{ $courseClass ? route('student.classes.gradebook.index', $courseClass) : route('student.classes.index', ['feature' => 'gradebook']) }}" class="course-content-card course-content-card-indigo" aria-label="Open class gradebook">
            <div class="course-content-card-top">
                <span class="course-content-icon"><i class="fa-solid fa-chart-bar" aria-hidden="true"></i></span>
            </div>
            <span class="course-content-copy">
                <span class="course-content-label">Scores</span>
                <strong>Gradebook</strong>
                <small>
                    @if($releasedGradesCount > 0)
                        {{ $releasedGradesCount }} released {{ \Illuminate\Support\Str::plural('item', $releasedGradesCount) }} · {{ number_format($currentLmsGrade, 1) }}% LMS avg.
                    @else
                        Review your released assessment scores and instructor feedback.
                    @endif
                </small>
            </span>
            <span class="course-content-footer">
                <span>{{ $currentLmsGrade !== null ? number_format($currentLmsGrade, 1).'% LMS avg' : 'View released scores' }}</span>
                <span class="course-content-arrow"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
            </span>
        </a>
    </div>

    {{-- ═══ INCOMPLETE ITEMS ═══ --}}
    @if(($incompleteAssignments ?? collect())->isNotEmpty() || ($incompleteQuizzes ?? collect())->isNotEmpty())
        <section class="user-panel course-incomplete-panel" aria-labelledby="course-incomplete-title">
            <div class="user-panel-head">
                <div>
                    <span class="course-section-eyebrow">Pending tasks</span>
                    <h3 id="course-incomplete-title"><i class="fa-solid fa-clock" aria-hidden="true"></i> Incomplete Items</h3>
                </div>
            </div>
            <div class="user-panel-body">
                @forelse(($incompleteAssignments ?? []) as $assignment)
                    <a href="{{ $assignment->class_id ? route('student.courses.assignments.show', [$course, $assignment]) : '#' }}" class="course-announcement-row">
                        <span class="course-announcement-icon" style="color: #d97706; background: rgba(245, 158, 11, 0.12);"><i class="fa-solid fa-file-pen" aria-hidden="true"></i></span>
                        <span class="course-announcement-copy">
                            <strong>{{ $assignment->title }}</strong>
                            <small>Assignment • Due {{ $assignment->due_date?->format('M d, Y') }}</small>
                        </span>
                        <span class="user-status pending">Pending</span>
                        <i class="fa-solid fa-chevron-right course-announcement-arrow" aria-hidden="true"></i>
                    </a>
                @empty
                @endforelse
                @forelse(($incompleteQuizzes ?? []) as $quiz)
                    <a href="{{ $quiz->class_id ? route('student.courses.quizzes.show', [$course, $quiz]) : '#' }}" class="course-announcement-row">
                        <span class="course-announcement-icon" style="color: #7c3aed; background: rgba(124, 58, 237, 0.12);"><i class="fa-solid fa-circle-question" aria-hidden="true"></i></span>
                        <span class="course-announcement-copy">
                            <strong>{{ $quiz->title }}</strong>
                            <small>Quiz • Available until {{ $quiz->availability_until?->format('M d, Y') ?? 'No deadline' }}</small>
                        </span>
                        <span class="user-status pending">Not taken</span>
                        <i class="fa-solid fa-chevron-right course-announcement-arrow" aria-hidden="true"></i>
                    </a>
                @empty
                @endforelse
            </div>
        </section>
    @endif

    {{-- ═══ ANNOUNCEMENTS ═══ --}}
    <section class="user-panel course-announcements-panel" aria-labelledby="course-announcements-title">
        <div class="user-panel-head">
            <div>
                <span class="course-section-eyebrow">Stay up to date</span>
                <h3 id="course-announcements-title"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i> Recent Announcements</h3>
            </div>
            <a href="{{ route('student.courses.announcements.index', $course) }}" class="btn btn-secondary btn-sm">View All</a>
        </div>
        <div class="user-panel-body">
            @forelse($recentAnnouncements ?? [] as $ann)
                @php $announcementDate = $ann->publish_at ?? $ann->created_at; @endphp
                <a href="{{ route('student.courses.announcements.show', [$course, $ann]) }}" class="course-announcement-row">
                    <span class="course-announcement-icon"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i></span>
                    <span class="course-announcement-copy"><strong>{{ $ann->title }}</strong><small>{{ optional($announcementDate)->format('M d, Y') }}</small></span>
                    @if(($ann->unread ?? false))
                        <span class="user-status pending">New</span>
                    @else
                        <span class="course-announcement-read">Read</span>
                    @endif
                    <i class="fa-solid fa-chevron-right course-announcement-arrow" aria-hidden="true"></i>
                </a>
            @empty
                <x-user-empty-state icon="fa-bullhorn" title="No recent announcements" description="Announcements for this course will appear here." />
            @endforelse
        </div>
    </section>
</div>

@push('styles')
<style>
    .course-detail-page { --course-green:#059669; --course-green-soft:rgba(16,185,129,.12); --course-amber:#d97706; --course-amber-soft:rgba(245,158,11,.13); --course-violet:#7c3aed; --course-violet-soft:rgba(124,58,237,.12); --course-rose:#db2777; --course-rose-soft:rgba(219,39,119,.11); --course-cyan:#0ea5e9; --course-cyan-soft:rgba(14,165,233,.14); --course-indigo:#3b82f6; --course-indigo-soft:rgba(59,130,246,.14); }
    .course-detail-hero { position:relative; display:flex; justify-content:space-between; gap:24px; overflow:hidden; padding:28px; border:1px solid rgba(98,201,245,.22); border-radius:20px; background:linear-gradient(135deg,rgba(16,43,103,.98),rgba(20,67,104,.96) 56%,rgba(4,120,87,.90)); box-shadow:0 22px 52px rgba(3,8,20,.26); color:#fff; }
    .course-detail-hero::after { content:""; position:absolute; right:-8%; bottom:-70%; width:46%; height:220%; border-radius:50%; background:radial-gradient(circle,rgba(110,231,183,.22),transparent 65%); pointer-events:none; }
    .course-detail-hero-main { position:relative; z-index:1; min-width:0; }
    .course-detail-identity { display:flex; align-items:center; gap:11px; margin-bottom:18px; }
    .course-detail-mark { display:grid; place-items:center; width:42px; height:42px; border:1px solid rgba(255,255,255,.22); border-radius:13px; color:#6ee7b7; background:rgba(255,255,255,.10); font-size:1.05rem; }
    .course-detail-kicker,.course-detail-code { display:block; text-transform:uppercase; letter-spacing:.12em; font-size:.64rem; font-weight:800; }
    .course-detail-kicker { color:#a7f3d0; }
    .course-detail-code { margin-top:3px; color:rgba(255,255,255,.62); }
    .course-detail-hero h1 { max-width:760px; margin:0; color:#fff; font-size:clamp(1.65rem,3vw,2.7rem); line-height:1.06; letter-spacing:-.045em; }
    .course-detail-hero p { max-width:700px; margin:11px 0 0; color:rgba(238,244,255,.80); font-size:.88rem; line-height:1.65; }
    .course-detail-meta { display:flex; flex-wrap:wrap; gap:9px 16px; margin-top:18px; color:rgba(219,234,254,.88); font-size:.72rem; }
    .course-detail-meta i { margin-right:5px; color:#a7f3d0; }
    .course-detail-hero-side { position:relative; z-index:1; display:flex; flex:0 0 auto; flex-direction:column; align-items:center; justify-content:center; gap:14px; min-width:150px; }
    .course-progress-orbit { display:grid; place-items:center; width:132px; height:132px; border-radius:50%; background:conic-gradient(#6ee7b7 var(--course-progress),rgba(255,255,255,.16) 0); box-shadow:0 0 0 1px rgba(255,255,255,.16),0 14px 28px rgba(3,8,20,.18); }
    .course-progress-orbit-inner { display:grid; place-items:center; align-content:center; width:102px; height:102px; border-radius:50%; background:#123465; text-align:center; }
    .course-progress-orbit-inner strong { color:#fff; font-size:1.35rem; letter-spacing:-.04em; }
    .course-progress-orbit-inner span { margin-top:3px; color:rgba(238,244,255,.66); font-size:.58rem; text-transform:uppercase; letter-spacing:.08em; }
    .course-detail-back { color:rgba(255,255,255,.86); font-size:.72rem; font-weight:750; text-decoration:none; }
    .course-detail-back:hover,.course-detail-back:focus-visible { color:#fff; text-decoration:underline; }
    .course-detail-stat-grid { grid-template-columns:repeat(4,minmax(0,1fr)); }
    .course-section-eyebrow { display:block; margin-bottom:3px; color:var(--user-accent-strong); font-size:.62rem; font-weight:850; letter-spacing:.12em; text-transform:uppercase; }
    .course-progress-total { color:var(--user-accent-strong); font-size:.72rem; font-weight:850; }
    .course-progress-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:15px; }
    .course-progress-item { padding:14px; border:1px solid rgba(5,150,105,.18); border-radius:13px; background:linear-gradient(145deg,rgba(16,185,129,.08),transparent); }
    .course-progress-item-amber { border-color:rgba(217,119,6,.18); background:linear-gradient(145deg,rgba(245,158,11,.08),transparent); }
    .course-progress-item-violet { border-color:rgba(124,58,237,.18); background:linear-gradient(145deg,rgba(124,58,237,.08),transparent); }
    .course-progress-label { display:flex; justify-content:space-between; gap:10px; margin-bottom:10px; color:var(--dash-text); font-size:.75rem; font-weight:800; }
    .course-progress-label strong { color:var(--user-accent-strong); }
    .course-progress-item small { display:block; margin-top:8px; color:var(--dash-muted); font-size:.68rem; }
    .course-content-heading { display:flex; align-items:flex-end; justify-content:space-between; gap:12px; margin-top:2px; }
    .course-content-heading h2 { margin:0; color:var(--dash-text); font-size:1.05rem; letter-spacing:-.02em; }
    .course-content-heading-note { color:var(--dash-muted); font-size:.7rem; }
    .course-content-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:12px; }
    .course-content-card { display:flex; min-width:0; flex-direction:column; gap:13px; padding:16px; border:1px solid var(--dash-line); border-radius:16px; background:var(--dash-surface); box-shadow:0 10px 24px rgba(3,8,20,.10); color:var(--dash-text); text-decoration:none; transition:transform .18s ease,border-color .18s ease,box-shadow .18s ease; }
    .course-content-card:hover { transform:translateY(-3px); border-color:var(--user-accent); box-shadow:0 16px 32px rgba(3,8,20,.16); }
    .course-content-card:focus-visible { outline:3px solid var(--user-accent); outline-offset:3px; }
    .course-content-card-green { --card-accent:var(--course-green); --card-soft:var(--course-green-soft); }
    .course-content-card-amber { --card-accent:var(--course-amber); --card-soft:var(--course-amber-soft); }
    .course-content-card-violet { --card-accent:var(--course-violet); --card-soft:var(--course-violet-soft); }
    .course-content-card-rose { --card-accent:var(--course-rose); --card-soft:var(--course-rose-soft); }
    .course-content-card-cyan { --card-accent:var(--course-cyan); --card-soft:var(--course-cyan-soft); }
    .course-content-card-indigo { --card-accent:var(--course-indigo); --card-soft:var(--course-indigo-soft); }
    .course-content-card-top { display:flex; align-items:center; justify-content:space-between; gap:10px; }
    .course-content-card.has-new-notif { border-color:var(--card-accent); box-shadow:0 0 0 1px var(--card-soft), 0 14px 30px rgba(3,8,20,.16); }
    .course-card-notif-badge { display:inline-flex; align-items:center; gap:6px; padding:4px 10px; border-radius:999px; font-size:.64rem; font-weight:800; letter-spacing:.04em; text-transform:uppercase; color:#fff; background:var(--card-accent); box-shadow:0 4px 12px rgba(0,0,0,.18); }
    .course-card-notif-dot { width:7px; height:7px; border-radius:50%; background:#fff; animation:courseNotifPulse 1.4s ease-in-out infinite; }
    .course-card-new-note { display:inline-flex; align-items:center; gap:6px; margin-top:6px; padding:5px 9px; border-radius:8px; font-size:.68rem; font-weight:700; color:var(--card-accent); background:var(--card-soft); width:fit-content; max-width:100%; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    @keyframes courseNotifPulse { 0%,100% { opacity:1; transform:scale(1); } 50% { opacity:.45; transform:scale(.75); } }
    .course-content-icon { display:grid; place-items:center; width:38px; height:38px; border-radius:12px; color:var(--card-accent); background:var(--card-soft); }
    .course-content-copy { display:flex; min-width:0; flex:1; flex-direction:column; }
    .course-content-label { color:var(--card-accent); font-size:.61rem; font-weight:850; letter-spacing:.11em; text-transform:uppercase; }
    .course-content-copy strong { margin-top:4px; font-size:.92rem; }
    .course-content-copy small { min-height:2.6em; margin-top:7px; color:var(--dash-muted); font-size:.70rem; line-height:1.45; }
    .course-content-footer { display:flex; align-items:center; justify-content:space-between; gap:10px; color:var(--dash-muted); font-size:.68rem; }
    .course-content-arrow { display:grid; place-items:center; width:26px; height:26px; border-radius:8px; color:var(--card-accent); background:var(--card-soft); }
    .course-announcements-panel .user-panel-body { padding:10px 15px 15px; }
    .course-announcement-row { display:flex; align-items:center; gap:11px; min-width:0; padding:12px 7px; border-bottom:1px solid var(--dash-line); color:var(--dash-text); text-decoration:none; }
    .course-announcement-row:last-child { border-bottom:0; }
    .course-announcement-row:hover { background:rgba(16,185,129,.045); }
    .course-announcement-row:focus-visible { outline:3px solid var(--user-accent); outline-offset:2px; border-radius:9px; }
    .course-announcement-icon { display:grid; flex:0 0 auto; place-items:center; width:32px; height:32px; border-radius:10px; color:var(--user-accent-strong); background:var(--user-accent-soft); font-size:.75rem; }
    .course-announcement-copy { display:flex; min-width:0; flex:1; flex-direction:column; gap:3px; }
    .course-announcement-copy strong { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-size:.77rem; }
    .course-announcement-copy small,.course-announcement-read { color:var(--dash-muted); font-size:.65rem; }
    .course-announcement-arrow { color:var(--dash-muted); font-size:.68rem; }
    @media (max-width:1100px) { .course-detail-stat-grid,.course-content-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } }
    @media (max-width:760px) { .course-detail-hero { flex-direction:column; padding:21px; } .course-detail-hero-side { flex-direction:row; justify-content:space-between; width:100%; } .course-progress-grid { grid-template-columns:1fr; } .course-content-heading { align-items:flex-start; flex-direction:column; } }
    @media (max-width:480px) { .course-detail-hero h1 { font-size:1.55rem; } .course-detail-hero-side { align-items:flex-start; } .course-progress-orbit { width:106px; height:106px; } .course-progress-orbit-inner { width:82px; height:82px; } .course-progress-orbit-inner strong { font-size:1.1rem; } .course-detail-stat-grid,.course-content-grid { grid-template-columns:1fr; } .course-announcement-row { align-items:flex-start; flex-wrap:wrap; } .course-announcement-copy { flex-basis:calc(100% - 45px); } }
</style>
@endpush
@endsection
