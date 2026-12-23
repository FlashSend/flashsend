@php
    $tz = \App\Services\SiteStats::timezone();
    $card = 'rounded-2xl border border-white/10 bg-ink-900 p-5';
    $primary = 'rounded-lg bg-indigo-500 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-indigo-400';
    $link = 'underline hover:text-white';
@endphp
<x-admin-shell active="alerts" title="Avvisi" :reports-open="$reportsOpen" :traffic="$trafficStatus">
    <section class="{{ $card }}">
        <h2 class="font-semibold text-white">Avvisi su Telegram</h2>
        <p class="mt-2 text-sm text-slate-300">
            Quando arriva una segnalazione ricevi un messaggio entro un paio di minuti. Contiene solo il motivo e se il link è ancora attivo:
            il link, la descrizione, i dati di chi segnala e l'indirizzo di quest'area non passano mai da Telegram.
        </p>
        @if ($alerts['last_error'])
            <p class="mt-3 text-sm text-rose-300">Ultimo invio non riuscito: {{ $alerts['last_error'] }}</p>
        @endif

        @if ($alerts['state'] === 'on')
            <p class="mt-3 text-sm text-slate-300">
                <strong class="text-emerald-300">Attivi</strong> con il bot {{ '@'.$alerts['bot'] }}.
                @if ($alerts['last_sent_at']) Ultimo messaggio: {{ \Illuminate\Support\Carbon::parse($alerts['last_sent_at'])->timezone($tz)->format('d/m/Y H:i') }}. @endif
            </p>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <x-admin-action :action="route('admin.alerts.act', 'prova')" label="Manda un messaggio di prova" />
                <x-admin-action :action="route('admin.alerts.act', 'scollega')" label="Spegni gli avvisi" confirm="Spegnere gli avvisi? Il token del bot si cancella da questo server: per riattivarli dovrai incollarlo di nuovo." />
            </div>
        @elseif ($alerts['state'] === 'pairing')
            <p class="mt-3 text-sm text-slate-300">Bot riconosciuto: <strong class="text-white">{{ '@'.$alerts['bot'] }}</strong>. Manca un passaggio, da fare entro un'ora:</p>
            <ol class="mt-2 list-decimal space-y-2 pl-5 text-sm text-slate-300">
                <li><a href="{{ $alerts['pair_url'] }}" target="_blank" rel="noopener noreferrer" class="{{ $link }}">Apri la chat con il bot</a> e premi "Avvia". Usa questo link: cercando il bot a mano non funziona.</li>
                <li>Torna qui e premi il pulsante.</li>
            </ol>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <x-admin-action :action="route('admin.alerts.act', 'collega')" label="Ho premuto Avvia" primary />
                <x-admin-action :action="route('admin.alerts.act', 'scollega')" label="Annulla" confirm="Annullare? Il token del bot si cancella da questo server." />
            </div>
        @else
            <ol class="mt-3 list-decimal space-y-2 pl-5 text-sm text-slate-300">
                <li>Su Telegram apri <a href="https://t.me/BotFather" target="_blank" rel="noopener noreferrer" class="{{ $link }}">BotFather</a>, scrivi <strong class="text-white">/newbot</strong> e scegli un nome. Usa un bot nuovo, solo per questi avvisi.</li>
                <li>BotFather risponde con un token, simile a 123456:ABC… Copialo e incollalo qui. Non mandarlo a nessuno: chi lo ha può usare il bot.</li>
            </ol>
            <form method="POST" action="{{ route('admin.alerts.act', 'token') }}" class="mt-3 flex flex-wrap items-center gap-2">@csrf
                <input type="password" name="token" required maxlength="130" autocomplete="off" aria-label="Token del bot" placeholder="Token del bot" class="w-64 rounded-lg border border-white/10 bg-ink-800 px-3 py-1.5 text-sm text-white outline-none focus:border-indigo-400">
                <button class="{{ $primary }}">Collega il bot</button>
            </form>
            <p class="mt-2 text-xs text-slate-400">Il token resta su questo server, cifrato.</p>
        @endif
    </section>
</x-admin-shell>
