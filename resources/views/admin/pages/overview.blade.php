@php
    $gb = 1024 ** 3;
    $card = 'rounded-2xl border border-white/10 bg-ink-900 p-5';
@endphp
<x-admin-shell active="overview" title="Panoramica" :reports-open="$reportsOpen" :traffic="$trafficStatus">
    <div data-live="{{ route('admin.live') }}" class="space-y-6">
        @include('admin._overview')
    </div>

    @if (\App\Services\Admin\AdminAccounts::canWrite())
    <section class="grid gap-4 lg:grid-cols-2 lg:items-start">
        <div class="{{ $card }} space-y-4">
            <div>
                <h2 class="font-semibold text-white">Gestisci il tetto {{ \App\Services\TrafficCap::countsDownloads() ? 'del traffico' : 'dei caricamenti' }}</h2>
                <p class="mt-1 text-xs text-slate-400">Il tetto temporaneo vale fino al prossimo azzeramento ({{ $trafficStatus['resets_at']->format('d/m/Y H:i') }}), poi torna {{ \App\Services\SiteStats::bytes($trafficStatus['base_limit'], 0) }}.</p>
            </div>
            <form method="POST" action="{{ route('admin.traffic.limit') }}" class="flex flex-wrap items-end gap-2">@csrf
                <label class="text-xs text-slate-300">Tetto temporaneo in GB
                    <input type="number" name="gb" min="1" max="102400" placeholder="{{ round($trafficStatus['limit'] / $gb) }}" class="mt-1 block w-40 rounded-lg border border-white/10 bg-ink-800 px-3 py-1.5 text-sm text-white outline-none focus:border-indigo-400">
                </label>
                <button class="rounded-lg bg-indigo-500 px-3 py-2 text-xs font-semibold text-white transition hover:bg-indigo-400">Applica</button>
                <span class="text-xs text-slate-400">Vuoto = tetto normale</span>
            </form>
            <x-admin-action :action="route('admin.traffic.reset')" label="Azzera il contatore" danger
                confirm="Azzerare il contatore? Il sito potrà accettare di nuovo l'intero tetto prima del prossimo azzeramento automatico." />
        </div>

        <div class="{{ $card }} space-y-4">
            <div>
                <h2 class="font-semibold text-white">Pulizia di R2</h2>
                <p class="mt-1 text-xs text-slate-400">I file scaduti si cancellano già da soli ogni ora. Gli orfani sono file su R2 che il database non conosce, più vecchi di 24 ore. La quarantena non si tocca mai.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <x-admin-action :action="route('admin.storage', 'controlla')" label="Controlla R2" primary />
                <x-admin-action :action="route('admin.storage', 'scaduti')" label="Pulisci gli scaduti" />
                <x-admin-action :action="route('admin.storage', 'orfani')" label="Elimina gli orfani" danger
                    confirm="Eliminare da R2 i file orfani e gli upload abbandonati? Non si può annullare. Prima conviene usare &quot;Controlla R2&quot; e leggere quanti sono." />
            </div>
        </div>
    </section>
    @endif
</x-admin-shell>
