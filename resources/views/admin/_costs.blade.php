        {{-- Costi --}}
        <section class="{{ $card }}">
            <h2 class="font-semibold text-white">Costo stimato Cloudflare R2 (questo mese)</h2>
            <p class="{{ $muted }} mt-1">Stima, non la fattura: lo spazio è calcolato come se l'occupazione di adesso restasse uguale per tutto il mese. Prezzi: {{ number_format($cost['pricing']['storage_gb_month'], 4, ',', '.') }} $/GB-mese, operazioni A {{ number_format($cost['pricing']['class_a_per_million'], 2, ',', '.') }} $ e B {{ number_format($cost['pricing']['class_b_per_million'], 2, ',', '.') }} $ per milione, con la quota gratuita mensile ({{ $cost['pricing']['free_storage_gb'] }} GB, 1 milione A, 10 milioni B).</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-4">
                <div><p class="{{ $muted }}">Spazio occupato</p><p class="tabnum text-xl font-bold text-white">{{ number_format($cost['gb'], 2, ',', '.') }} GB</p></div>
                <div><p class="{{ $muted }}">Spazio (oltre i {{ $cost['pricing']['free_storage_gb'] }} GB gratis)</p><p class="tabnum text-xl font-bold text-white">{{ \App\Services\SiteStats::money($cost['storage_cost']) }}</p><p class="{{ $muted }}">senza quota gratuita: {{ \App\Services\SiteStats::money($cost['storage_cost_no_free']) }}</p></div>
                <div><p class="{{ $muted }}">Operazioni del mese</p><p class="tabnum text-xl font-bold text-white">{{ \App\Services\SiteStats::money($cost['ops_cost']) }}</p><p class="{{ $muted }}">{{ \App\Services\SiteStats::int($cost['class_a']) }} classe A · {{ \App\Services\SiteStats::int($cost['class_b']) }} classe B</p></div>
                <div><p class="{{ $muted }}">Totale stimato</p><p class="tabnum text-2xl font-bold text-emerald-300">{{ \App\Services\SiteStats::money($cost['total']) }}</p><p class="{{ $muted }}">Il traffico in uscita su R2 è gratuito.</p></div>
            </div>
        </section>
