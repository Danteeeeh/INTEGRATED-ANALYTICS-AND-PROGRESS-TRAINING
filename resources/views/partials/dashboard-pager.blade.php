@if(isset($paginator) && $paginator->hasPages())
    @php
        $current = $paginator->currentPage();
        $last = $paginator->lastPage();
        $start = max(1, $current - 1);
        $end = min($last, $current + 1);
        if ($current <= 2) {
            $end = min($last, 3);
        } elseif ($current >= $last - 1) {
            $start = max(1, $last - 2);
        }
        $pages = [];
        if ($start > 1) {
            $pages[] = 1;
            if ($start > 2) {
                $pages[] = '…';
            }
        }
        for ($i = $start; $i <= $end; $i++) {
            $pages[] = $i;
        }
        if ($end < $last) {
            if ($end < $last - 1) {
                $pages[] = '…';
            }
            $pages[] = $last;
        }
        $firstItem = $paginator->firstItem() ?? 0;
        $lastItem = $paginator->lastItem() ?? 0;
        $totalItems = $paginator->total();
    @endphp
    <nav class="dash-pager" aria-label="{{ $ariaLabel ?? 'Table pagination' }}">
        <span class="dash-pager-info">Showing {{ $firstItem }}–{{ $lastItem }} of {{ $totalItems }}</span>
        <div class="dash-pager-controls">
            @if($paginator->onFirstPage())
                <span class="dash-pager-btn is-disabled" aria-disabled="true" aria-label="Previous page">
                    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                </span>
            @else
                <a class="dash-pager-btn" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous page">
                    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                </a>
            @endif

            @foreach($pages as $page)
                @if($page === '…')
                    <span class="dash-pager-ellipsis" aria-hidden="true">…</span>
                @elseif($page === $current)
                    <span class="dash-pager-btn is-active" aria-current="page">{{ $page }}</span>
                @else
                    <a class="dash-pager-btn" href="{{ $paginator->url($page) }}">{{ $page }}</a>
                @endif
            @endforeach

            @if($paginator->hasMorePages())
                <a class="dash-pager-btn" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next page">
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </a>
            @else
                <span class="dash-pager-btn is-disabled" aria-disabled="true" aria-label="Next page">
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </span>
            @endif
        </div>
    </nav>
@endif
