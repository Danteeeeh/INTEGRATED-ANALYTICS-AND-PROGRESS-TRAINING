@if ($paginator->hasPages())
    <nav class="clean-pagination" role="navigation" aria-label="{{ __('Pagination Navigation') }}">
        <div class="clean-page-info">
            @if ($paginator->firstItem())
                Showing <strong>{{ $paginator->firstItem() }}</strong>&ndash;<strong>{{ $paginator->lastItem() }}</strong>
                of <strong>{{ $paginator->total() }}</strong>
            @else
                Page <strong>{{ $paginator->currentPage() }}</strong>
            @endif
        </div>

        <ul class="clean-page-list">
            {{-- Previous Page Link --}}
            @if ($paginator->onFirstPage())
                <li class="clean-page-item is-disabled" aria-disabled="true" aria-label="@lang('pagination.previous')">
                    <span class="clean-page-btn" aria-hidden="true">
                        <i class="fa-solid fa-chevron-left"></i>
                        <span class="clean-page-text">Prev</span>
                    </span>
                </li>
            @else
                <li class="clean-page-item">
                    <a class="clean-page-btn" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="@lang('pagination.previous')">
                        <i class="fa-solid fa-chevron-left"></i>
                        <span class="clean-page-text">Prev</span>
                    </a>
                </li>
            @endif

            {{-- Pagination Elements --}}
            @if (isset($elements) && is_array($elements))
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <li class="clean-page-item is-ellipsis" aria-disabled="true">
                            <span class="clean-page-ellipsis">{{ $element }}</span>
                        </li>
                    @endif

                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page == $paginator->currentPage())
                                <li class="clean-page-item is-active" aria-current="page">
                                    <span class="clean-page-btn">{{ $page }}</span>
                                </li>
                            @else
                                <li class="clean-page-item">
                                    <a class="clean-page-btn" href="{{ $url }}">{{ $page }}</a>
                                </li>
                            @endif
                        @endforeach
                    @endif
                @endforeach
            @endif

            {{-- Next Page Link --}}
            @if ($paginator->hasMorePages())
                <li class="clean-page-item">
                    <a class="clean-page-btn" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="@lang('pagination.next')">
                        <span class="clean-page-text">Next</span>
                        <i class="fa-solid fa-chevron-right"></i>
                    </a>
                </li>
            @else
                <li class="clean-page-item is-disabled" aria-disabled="true" aria-label="@lang('pagination.next')">
                    <span class="clean-page-btn" aria-hidden="true">
                        <span class="clean-page-text">Next</span>
                        <i class="fa-solid fa-chevron-right"></i>
                    </span>
                </li>
            @endif
        </ul>
    </nav>
@endif
