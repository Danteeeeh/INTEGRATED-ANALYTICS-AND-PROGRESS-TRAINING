@php
    $sections = [
        ['route' => 'admin.exam-integrity.index', 'label' => 'Overview', 'icon' => 'fa-gauge-high'],
        ['route' => 'admin.exam-integrity.activity', 'label' => 'Exam Activity', 'icon' => 'fa-timeline'],
        ['route' => 'admin.exam-integrity.alerts', 'label' => 'Suspicious Activity', 'icon' => 'fa-triangle-exclamation'],
        ['route' => 'admin.exam-integrity.sessions', 'label' => 'Exam Sessions', 'icon' => 'fa-display'],
        ['route' => 'admin.exam-integrity.rules', 'label' => 'Rule Configuration', 'icon' => 'fa-sliders'],
        ['route' => 'admin.exam-integrity.investigations', 'label' => 'Investigations', 'icon' => 'fa-magnifying-glass'],
    ];
@endphp

<div class="integrity-nav">
    @foreach($sections as $section)
        <a href="{{ route($section['route']) }}"
           class="integrity-nav-link {{ request()->routeIs($section['route']) ? 'active' : '' }}">
            <i class="fa-solid {{ $section['icon'] }}" aria-hidden="true"></i>
            <span>{{ $section['label'] }}</span>
        </a>
    @endforeach
</div>

<div class="integrity-notice">
    <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
    <div>
        <strong>Deterministic monitoring — a flag is not proof of cheating.</strong>
        Rules compare event counts against configurable thresholds and store an explanation for every alert.
        Tab switches, focus changes and clipboard events are review signals only; a person must review the session
        before any academic decision is made. Clipboard contents are never recorded.
    </div>
</div>

<style>
    .integrity-nav { display:flex; flex-wrap:wrap; gap:7px; margin-bottom:14px; }
    .integrity-nav-link { display:inline-flex; align-items:center; gap:7px; padding:6px 12px; border-radius:999px; border:1px solid var(--dash-line,rgba(153,174,214,.22)); color:var(--dash-muted,#98a7c4); text-decoration:none; font-size:.7rem; font-weight:700; }
    .integrity-nav-link:hover { border-color:rgba(98,201,245,.4); color:#62c9f5; }
    .integrity-nav-link.active { background:rgba(98,201,245,.12); border-color:rgba(98,201,245,.45); color:#9ad8ff; }
    .integrity-notice { display:flex; align-items:flex-start; gap:10px; padding:12px 15px; border:1px solid rgba(251,191,36,.3); border-radius:11px; background:rgba(251,191,36,.07); color:var(--dash-muted,#98a7c4); font-size:.74rem; line-height:1.55; margin-bottom:16px; }
    .integrity-notice i { color:#fbbf24; margin-top:2px; }
    .integrity-notice strong { color:var(--dash-text,#eef4ff); }
    .integrity-filters { display:flex; flex-wrap:wrap; gap:10px; align-items:flex-end; padding:14px 16px; }
    .integrity-filters label { display:block; font-size:.68rem; color:var(--dash-muted,#98a7c4); margin-bottom:5px; text-transform:uppercase; letter-spacing:.05em; }
    .integrity-filters select, .integrity-filters input { padding:7px 10px; border-radius:8px; border:1px solid var(--dash-line,rgba(148,163,184,.35)); background:var(--dash-input,#0f172a); color:inherit; font-size:.78rem; }
    .integrity-chip { display:inline-flex; padding:2px 8px; border-radius:999px; font-size:.62rem; font-weight:800; border:1px solid transparent; }
    .integrity-chip.low { color:#34d399; background:rgba(52,211,153,.12); border-color:rgba(52,211,153,.3); }
    .integrity-chip.medium { color:#fbbf24; background:rgba(251,191,36,.12); border-color:rgba(251,191,36,.3); }
    .integrity-chip.high { color:#fb923c; background:rgba(251,146,60,.13); border-color:rgba(251,146,60,.32); }
    .integrity-chip.critical { color:#f87171; background:rgba(248,113,113,.13); border-color:rgba(248,113,113,.34); }
    .integrity-chip.open { color:#60a5fa; background:rgba(96,165,250,.12); border-color:rgba(96,165,250,.3); }
    .integrity-chip.reviewing { color:#fbbf24; background:rgba(251,191,36,.12); border-color:rgba(251,191,36,.3); }
    .integrity-chip.resolved { color:#34d399; background:rgba(52,211,153,.12); border-color:rgba(52,211,153,.3); }
    .integrity-chip.dismissed { color:#94a3b8; background:rgba(148,163,184,.12); border-color:rgba(148,163,184,.3); }
</style>
