@if($paginator->hasPages())
    @php($start = max(1, min($paginator->currentPage() - 1, $paginator->lastPage() - 2)))
    <nav class="compact-pages" aria-label="صفحات النتائج">
        <p class="muted mb-0">عرض {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} من {{ $paginator->total() }}</p>
        <div class="pagination">
            @if($paginator->onFirstPage())<span class="page-link disabled" aria-disabled="true">السابق</span>
            @else<a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">السابق</a>@endif
            @for($page = $start; $page <= min($start + 2, $paginator->lastPage()); $page++)
                @if($paginator->currentPage() === $page)
                    <span class="page-link selected" aria-current="page">{{ $page }}</span>
                @else
                    <a class="page-link" href="{{ $paginator->url($page) }}" aria-label="الصفحة {{ $page }}">{{ $page }}</a>
                @endif
            @endfor
            @if($paginator->hasMorePages())<a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next">التالي</a>
            @else<span class="page-link disabled" aria-disabled="true">التالي</span>@endif
        </div>
    </nav>
@endif

