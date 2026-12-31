{{-- Pages of a list, in Adminator's shape. --}}
<div class="pager-row">
    <span>{{ $paginator->firstItem() ?? 0 }} to {{ $paginator->lastItem() ?? 0 }}@if ($paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator) of {{ $paginator->total() }}@endif</span>
    @if ($paginator->hasPages())
        <nav class="pager" aria-label="Pages">
            <a class="pager-btn" @if ($paginator->onFirstPage()) aria-disabled="true" @else href="{{ $paginator->previousPageUrl() }}" rel="prev" @endif aria-label="Earlier"><i class="ti ti-chevron-left" aria-hidden="true"></i></a>
            @foreach ($elements ?? [] as $element)
                @if (is_string($element))<span class="muted">…</span>@else @foreach ($element as $page => $url)<a class="pager-btn {{ $page === $paginator->currentPage() ? 'is-active' : '' }}" href="{{ $url }}" @if ($page === $paginator->currentPage()) aria-current="page" @endif>{{ $page }}</a>@endforeach @endif
            @endforeach
            <a class="pager-btn" @if ($paginator->hasMorePages()) href="{{ $paginator->nextPageUrl() }}" rel="next" @else aria-disabled="true" @endif aria-label="Later"><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
        </nav>
    @endif
</div>
