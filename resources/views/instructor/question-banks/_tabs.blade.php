{{--
    Test Bank tab bar (§1) + shared Test Bank UI polish (Dark & Light mode).

    Expects:
      $activeTab   = 'questions'|'banks'|'categories'|'statistics'
      $routePrefix = 'instructor.' (default) | 'admin.'
--}}
@php($activeTab = $activeTab ?? 'banks')
@php($routePrefix = $routePrefix ?? (auth()->user()?->isAdmin() ? 'admin.' : 'instructor.'))

@once
@push('styles')
<style>
    /* ── Unified Test Bank Tab Bar (Dark + Light theme-aware) ── */
    .tb-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        margin: 0;
        padding: 6px;
        background: var(--dash-surface);
        border: 1px solid var(--dash-line);
        border-radius: 13px;
        box-shadow: 0 8px 22px rgba(3, 8, 20, .14);
    }
    body.light-mode .tb-tabs {
        box-shadow: 0 6px 18px rgba(31, 52, 88, .08);
    }
    .tb-tabs a {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 9px 15px;
        border-radius: 9px;
        font-size: .82rem;
        font-weight: 700;
        color: var(--dash-muted);
        text-decoration: none;
        transition: background .16s ease, color .16s ease, box-shadow .16s ease;
        white-space: nowrap;
    }
    .tb-tabs a:hover {
        background: rgba(77, 143, 240, .12);
        color: var(--dash-text);
    }
    .tb-tabs a.is-active {
        background: linear-gradient(135deg, #2449c6, #173aa8);
        color: #ffffff;
        box-shadow: 0 6px 16px rgba(36, 73, 198, .34);
    }
    .tb-tabs a.is-active i {
        color: #93c5fd;
    }
    .tb-tabs .tb-count {
        font-size: .7rem;
        font-weight: 800;
        padding: 2px 7px;
        border-radius: 999px;
        background: rgba(255, 255, 255, .20);
        color: #ffffff;
    }
    .tb-tabs a:not(.is-active) .tb-count {
        background: rgba(148, 163, 184, .16);
        color: var(--dash-muted);
    }

    /* ── Responsive filter toolbar inside Test Bank panels ── */
    .tb-filter-bar {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(155px, 1fr));
        gap: 10px;
        padding: 14px 16px;
        border-bottom: 1px solid var(--dash-line);
        background: var(--dash-surface-raised);
        align-items: center;
    }
    .tb-filter-bar .tb-search-field {
        grid-column: span 2;
        min-width: 0;
    }
    .tb-filter-bar .form-control {
        width: 100%;
        min-height: 36px;
        font-size: .8rem;
    }
    .tb-filter-actions {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .tb-filter-actions .btn {
        min-height: 36px;
    }
    @media (max-width: 720px) {
        .tb-filter-bar { grid-template-columns: 1fr 1fr; }
        .tb-filter-bar .tb-search-field { grid-column: 1 / -1; }
    }
    @media (max-width: 480px) {
        .tb-filter-bar { grid-template-columns: 1fr; }
    }

    /* ── Clean badges for difficulty, type, counts, and insights ── */
    .tb-chip {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 3px 9px;
        border-radius: 999px;
        font-size: .7rem;
        font-weight: 750;
        white-space: nowrap;
    }
    .tb-chip--type {
        background: rgba(77, 143, 240, .14);
        color: var(--dash-status-info, #93c5fd);
    }
    .tb-chip--easy {
        background: rgba(16, 185, 129, .15);
        color: var(--dash-status-active, #6ee7b7);
    }
    .tb-chip--medium {
        background: rgba(251, 191, 36, .15);
        color: var(--dash-warning, #fbbf24);
    }
    .tb-chip--hard {
        background: rgba(244, 63, 94, .15);
        color: var(--dash-status-danger, #fda4af);
    }
    .tb-chip--muted {
        background: rgba(148, 163, 184, .14);
        color: var(--dash-status-inactive, #cbd5e1);
    }
    .tb-chip--count {
        background: rgba(98, 201, 245, .14);
        color: var(--dash-cyan, #62c9f5);
        font-variant-numeric: tabular-nums;
    }
    .tb-chip--shared {
        background: rgba(167, 139, 250, .16);
        color: #c4b5fd;
    }
    body.light-mode .tb-chip--shared {
        background: #f3e8ff;
        color: #6d28d9;
    }

    /* ── Category cards grid (Dark + Light safe) ── */
    .tb-cat-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
        gap: 16px;
        padding: 16px;
    }
    .tb-cat-card {
        display: flex;
        flex-direction: column;
        gap: 12px;
        padding: 16px;
        border: 1px solid var(--dash-line);
        border-radius: 13px;
        background: var(--dash-surface-raised);
        color: var(--dash-text);
        transition: border-color .16s ease, box-shadow .16s ease;
    }
    .tb-cat-card:hover {
        border-color: rgba(98, 201, 245, .36);
        box-shadow: 0 10px 24px rgba(3, 8, 20, .16);
    }
    body.light-mode .tb-cat-card:hover {
        box-shadow: 0 10px 24px rgba(31, 52, 88, .10);
    }
    .tb-cat-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
    }
    .tb-cat-head strong {
        font-size: .95rem;
        font-weight: 800;
        color: var(--dash-text);
    }
    .tb-cat-label {
        font-size: .74rem;
        font-weight: 700;
        color: var(--dash-muted);
    }
    .tb-cat-foot {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        border-top: 1px solid var(--dash-line);
        padding-top: 11px;
    }

    /* ── Advisory banner & table container padding ── */
    .tb-advisory {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 11px 16px;
        margin: 0;
        font-size: .78rem;
        color: var(--dash-muted);
        border-bottom: 1px solid var(--dash-line);
        background: rgba(77, 143, 240, .05);
    }
    .tb-advisory i {
        color: var(--dash-cyan, #62c9f5);
    }
    .tb-insight-msg {
        font-size: .78rem;
        color: var(--dash-muted);
        margin-top: 6px;
        line-height: 1.45;
    }
    .tb-empty-wrap {
        padding: 36px 20px;
    }
</style>
@endpush
@endonce

<nav class="tb-tabs" aria-label="Test Bank sections">
    <a href="{{ route($routePrefix.'test_bank.index') }}" class="{{ $activeTab === 'questions' ? 'is-active' : '' }}">
        <i class="fa-solid fa-list-check"></i> Questions
    </a>
    <a href="{{ route($routePrefix.'question_banks.index') }}" class="{{ $activeTab === 'banks' ? 'is-active' : '' }}">
        <i class="fa-solid fa-database"></i> Banks
    </a>
    <a href="{{ route($routePrefix.'question_banks.categories.index') }}" class="{{ $activeTab === 'categories' ? 'is-active' : '' }}">
        <i class="fa-solid fa-tag"></i> Categories
    </a>
    <a href="{{ route($routePrefix.'question_banks.statistics.index') }}" class="{{ $activeTab === 'statistics' ? 'is-active' : '' }}">
        <i class="fa-solid fa-chart-column"></i> Question Statistics
    </a>
</nav>
