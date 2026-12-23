{{-- Contatori anonimi dei passaggi sulla home (App\Services\Funnel). Nascosto se spenti (ADMIN_FUNNEL=false). --}}
@if (! empty($funnel))
    @php
        $F = \App\Services\Funnel::class;
        $t = $funnel['totals'];
        $base = max(1, $t['view']);
        $steps = array_diff_key($F::STEPS, array_flip($F::PROBLEMS));
    @endphp
    <div class="{{ $card }} lg:col-span-2">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-semibold text-white">Dove si fermano i visitatori (home, ultimi {{ $days }} giorni)</h2>
            @if (\App\Services\Admin\AdminAccounts::canWrite())
                <x-admin-action :action="route('admin.funnel.purge')" label="Cancella questi dati" confirm="Cancellare tutti i contatori dei passaggi? Non si possono recuperare." danger />
            @endif
        </div>
        <div class="space-y-1.5">
            @foreach ($steps as $key => $label)
                <div class="flex items-center gap-3 text-xs">
                    <span class="w-40 shrink-0 text-slate-400">{{ $label }}</span>
                    <div class="h-2 flex-1 rounded-full bg-white/5"><div class="h-full rounded-full bg-cyan-500/70" style="width: {{ min(100, round($t[$key] / $base * 100)) }}%"></div></div>
                    <span class="tabnum w-14 text-right text-white">{{ \App\Services\SiteStats::int($t[$key]) }}</span>
                    <span class="tabnum w-12 text-right">{{ $key === 'view' ? '' : round($t[$key] / $base * 100).'%' }}</span>
                </div>
            @endforeach
        </div>
        <p class="{{ $muted }} mt-3">
            Problemi: anti-bot non caricato o in errore {{ \App\Services\SiteStats::int($t['captcha_failed']) }} volte, errore durante l'invio {{ \App\Services\SiteStats::int($t['upload_error']) }}.
        </p>
        <p class="{{ $muted }} mt-2">
            Ogni passaggio conta al massimo una volta per pagina aperta, quindi chi ricarica la home conta di nuovo. Le percentuali sono sulle home aperte.
            Si salvano solo i totali del giorno: niente IP, cookie o legami tra i passaggi di una persona. Bot riconoscibili e amministratori collegati sono esclusi.
            {{ $funnel['since'] ? 'Dati dal '.\Illuminate\Support\Carbon::parse($funnel['since'])->format('d/m/Y').'.' : 'Ancora nessun dato.' }}
            Per spegnerli: ADMIN_FUNNEL=false nel .env.
        </p>
        <details class="mt-3">
            <summary class="cursor-pointer text-xs text-slate-400">Giorno per giorno</summary>
            <div class="mt-2 overflow-x-auto">
                <table class="w-full text-xs">
                    <thead><tr class="border-b border-white/5 text-left text-slate-400">
                        <th class="py-1 font-normal">Giorno</th>
                        @foreach ($F::STEPS as $label)<th class="whitespace-nowrap py-1 text-right font-normal">{{ $label }}</th>@endforeach
                    </tr></thead>
                    <tbody>
                        @foreach (array_reverse($funnel['daily'], true) as $day => $row)
                            @continue(array_sum($row) === 0)
                            <tr class="border-b border-white/5">
                                <td class="whitespace-nowrap py-1">{{ \Illuminate\Support\Carbon::parse($day)->format('d/m') }}</td>
                                @foreach ($F::STEPS as $key => $label)<td class="tabnum py-1 text-right">{{ \App\Services\SiteStats::int($row[$key]) }}</td>@endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    </div>
@endif
