@if ($paginator->hasPages())
    <nav class="pagination">
        @if ($paginator->onFirstPage())
            <span class="muted">← Anterior</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}">← Anterior</a>
        @endif
        <span class="muted">Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}">Siguiente →</a>
        @else
            <span class="muted">Siguiente →</span>
        @endif
    </nav>
@endif
