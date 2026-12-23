{{-- Precedente / successiva. $p: paginator --}}
@if ($p->hasPages())
    <nav class="mt-4 flex items-center justify-between gap-3 text-xs text-slate-400" aria-label="Pagine">
        <span>@if ($p->previousPageUrl())<a href="{{ $p->previousPageUrl() }}" class="rounded-lg border border-white/10 px-3 py-1.5 font-semibold text-slate-300 hover:bg-white/5">← Precedenti</a>@endif</span>
        <span>Pagina {{ $p->currentPage() }}@if (method_exists($p, 'lastPage')) di {{ $p->lastPage() }}@endif</span>
        <span>@if ($p->nextPageUrl())<a href="{{ $p->nextPageUrl() }}" class="rounded-lg border border-white/10 px-3 py-1.5 font-semibold text-slate-300 hover:bg-white/5">Successive →</a>@endif</span>
    </nav>
@endif
