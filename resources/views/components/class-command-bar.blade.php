@props(['class', 'active' => 'overview'])

@php
    $items = [
        [
            'key' => 'overview',
            'label' => 'Overview',
            'icon' => 'fa-solid fa-house',
            'url' => route('instructor.classes.show', $class),
        ],
        [
            'key' => 'modules',
            'label' => 'Modules',
            'icon' => 'fa-solid fa-layer-group',
            'url' => route('instructor.courses.modules.index', $class->course_id),
        ],
        [
            'key' => 'activities',
            'label' => 'Assignments',
            'icon' => 'fa-solid fa-file-pen',
            'url' => route('instructor.courses.assignments.index', $class->course_id),
        ],
        [
            'key' => 'quizzes',
            'label' => 'Quizzes',
            'icon' => 'fa-solid fa-list-check',
            'url' => route('instructor.courses.quizzes.index', $class->course_id),
        ],
        [
            'key' => 'virtual',
            'label' => 'Virtual Class',
            'icon' => 'fa-solid fa-video',
            'url' => route('instructor.classes.virtual_classes.index', $class),
        ],
        [
            'key' => 'matrix',
            'label' => 'Grade Matrix',
            'icon' => 'fa-solid fa-table-cells',
            'url' => route('instructor.classes.gradebook.matrix', $class),
        ],
        [
            'key' => 'attendance',
            'label' => 'Attendance',
            'icon' => 'fa-solid fa-user-check',
            'url' => route('instructor.classes.attendance.index', $class),
        ],
        [
            'key' => 'gradebook',
            'label' => 'Grade Tools',
            'icon' => 'fa-solid fa-chart-bar',
            'url' => route('instructor.classes.gradebook.index', $class),
        ],
    ];
@endphp

<nav class="class-cmd-bar" aria-label="Class quick navigation"
     style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;padding:6px;border-radius:12px;background:var(--dash-surface);border:1px solid var(--dash-line);margin-bottom:16px;overflow-x:auto;">
    @foreach($items as $item)
        @php $isActive = $active === $item['key']; @endphp
        <a href="{{ $item['url'] }}"
           style="display:inline-flex;align-items:center;gap:7px;padding:7px 13px;border-radius:8px;font-size:0.78rem;font-weight:600;text-decoration:none;white-space:nowrap;transition:all .14s ease;{{ $isActive ? 'background:#2563eb;color:#ffffff;box-shadow:0 2px 8px rgba(37,99,235,.32);' : 'color:var(--dash-muted);background:transparent;' }}">
            <i class="{{ $item['icon'] }}" style="font-size:0.8em;"></i>
            <span>{{ $item['label'] }}</span>
        </a>
    @endforeach
</nav>
