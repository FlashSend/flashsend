@php
    $tz = \App\Services\SiteStats::timezone();
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->timezone($tz)->format('d/m/Y H:i') : '–';
    $card = 'rounded-2xl border border-white/10 bg-ink-900 p-5';
    $tab = fn (bool $on) => 'rounded-full px-3 py-1 text-xs transition '.($on ? 'bg-indigo-500 font-semibold text-white' : 'bg-white/5 text-slate-300 hover:bg-white/10');
    $resolutions = ['quarantined' => 'in quarantena', 'deleted' => 'file cancellato', 'false_positive' => 'falso positivo', 'closed' => 'chiusa senza modifiche'];
@endphp
<x-admin-shell active="reports" title="Abusi e quarantena" :reports-open="$reportsOpen" :traffic="$trafficStatus">
    <section class="{{ $card }}">
        <h2 class="font-semibold text-white">In quarantena ({{ $held->count() }})</h2>
        <p class="mt-1 text-xs text-slate-400">File cifrati conservati oltre la scadenza. Nulla li cancella finché non lo decidi tu.</p>
        @if ($held->isNotEmpty())
            <ul class="mt-3 divide-y divide-white/5 text-sm">
                @foreach ($held as $h)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <a href="{{ route('admin.links.show', $h->uuid) }}" class="break-all font-mono text-xs text-indigo-300 hover:text-indigo-200">{{ $h->uuid }}</a>
                        <span class="text-xs text-slate-300">{{ \App\Services\SiteStats::bytes($h->size_bytes) }} · dal {{ $date($h->held_at) }} · {{ $h->held_object_key ? 'copia al sicuro' : ($h->held_error ? 'copia non riuscita' : 'copia in corso') }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <nav class="flex gap-1.5" aria-label="Segnalazioni">
        <a href="{{ route('admin.reports') }}" class="{{ $tab(! $closed) }}">Da esaminare</a>
        <a href="{{ route('admin.reports', ['vista' => 'chiuse']) }}" class="{{ $tab($closed) }}">Chiuse <span class="opacity-70">{{ $closedCount }}</span></a>
    </nav>
    @if (\App\Services\Admin\AdminAccounts::isOwner() && ($alertsProblem = rescue(fn () => app(\App\Services\Admin\TelegramAlerts::class)->problem())))
        <p class="text-xs text-amber-300">{{ $alertsProblem }} <a href="{{ route('admin.alerts') }}" class="underline hover:text-white">Apri Avvisi</a></p>
    @endif
    @unless ($closed)
        <p class="text-xs text-slate-400">Raggruppate per link. Dopo {{ config('filedrop.auto_disable_after_reports') }} segnalazioni da reti diverse (IPv4 /24, IPv6 /48) per abusi su minori, malware o phishing il link si blocca da solo e il file va in quarantena. Per gli abusi su minori il file si mette al sicuro già alla prima segnalazione, ma il link resta attivo finché non decidi.</p>
    @endunless

    @forelse ($groups as $g)
        @php
            $t = $transfers[$g->transfer_uuid] ?? null;
            $list = $reports[$g->transfer_uuid];
            $act = fn (string $a) => route('admin.links.act', [$g->transfer_uuid, $a]);
        @endphp
        <article class="{{ $card }} {{ $g->urgent && ! $closed ? 'border-rose-500/40' : '' }}">
            <div class="flex flex-wrap items-center gap-2">
                @foreach ($list->countBy('reason') as $reason => $n)
                    <x-admin-badge :color="$reason === 'csam' ? 'rose' : 'amber'">{{ \App\Models\AbuseReport::REASONS[$reason] ?? $reason }}{{ $n > 1 ? ' × '.$n : '' }}</x-admin-badge>
                @endforeach
                <span class="text-xs text-slate-300">{{ $g->networks }} {{ (int) $g->networks === 1 ? 'rete' : 'reti distinte' }} · ultima {{ $date($g->last_at) }}</span>
            </div>
            <p class="mt-3 flex flex-wrap items-center gap-2">
                <a href="{{ route('admin.links.show', $g->transfer_uuid) }}" class="break-all font-mono text-xs text-indigo-300 hover:text-indigo-200">{{ $g->transfer_uuid }}</a>
                @if ($t)
                    @php [$state, $color] = $t->adminState(); @endphp
                    <x-admin-badge :color="$color">{{ $state }}</x-admin-badge>
                    <span class="text-xs text-slate-400">{{ \App\Services\SiteStats::bytes($t->size_bytes) }} · {{ $t->download_count }} download · scade {{ $date($t->expires_at) }}</span>
                    @if ($g->urgent && ! $closed && ! $t->isHeld())
                        <span class="text-xs text-slate-300">{{ $t->inQuarantine() ? 'File già al sicuro' : ($t->held_error ? 'Copia non riuscita: '.$t->held_error : 'Copia di sicurezza in corso') }}{{ $t->isAvailable() ? ', ma il link è ancora attivo' : '' }}</span>
                    @endif
                @else
                    <x-admin-badge>Non più presente</x-admin-badge>
                @endif
            </p>
            @foreach ($list->filter(fn ($r) => filled($r->details))->take(3) as $r)
                <p class="mt-3 whitespace-pre-line break-words rounded-lg bg-ink-800 p-3 text-sm text-slate-300">{{ $r->details }}</p>
            @endforeach

            @if ($closed)
                <p class="mt-3 text-xs text-slate-400">Chiusa il {{ $date($g->closed_at) }}: {{ $resolutions[$list->first()->resolution] ?? 'chiusa' }}.</p>
            @elseif (\App\Services\Admin\AdminAccounts::canWrite())
                <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-white/5 pt-4">
                    @if ($t?->isReady())
                        <x-admin-action :action="$act('quarantena')" :label="$t->isHeld() ? 'Conferma la quarantena' : 'Conferma e metti in quarantena'" primary />
                    @endif
                    @if ($t)
                        <x-admin-action :action="$act('falso-positivo')" label="Falso positivo" :confirm="$t->senderAskedDeletion() ? 'Archiviare come infondata? Il mittente aveva chiesto di eliminare il file: link e file si cancellano subito e non si può annullare.' : 'Archiviare come infondata? Se il link è bloccato torna attivo.'" />
                    @endif
                    <x-admin-action :action="$act('banna')" label="Blocca chi ha caricato (30 giorni)" confirm="Bloccare per 30 giorni i nuovi caricamenti dalla connessione che ha caricato questo file?">
                        <input type="hidden" name="days" value="30">
                    </x-admin-action>
                    <a href="{{ route('admin.links.evidence', $g->transfer_uuid) }}" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs font-semibold text-slate-300 transition hover:bg-white/5">Pacchetto per la polizia</a>
                    @if ($t)
                        @unless ($g->urgent)
                            <x-admin-action :action="$act('elimina')" label="Elimina definitivamente" danger confirm="Eliminare subito il link e il file da R2? La prova va persa e non si può annullare." />
                        @endunless
                    @else
                        <x-admin-action :action="$act('chiudi')" label="Chiudi" />
                    @endif
                </div>
            @endif
        </article>
    @empty
        <p class="{{ $card }} text-sm text-slate-300">{{ $closed ? 'Nessuna segnalazione chiusa.' : 'Nessuna segnalazione da esaminare.' }}</p>
    @endforelse
    @include('admin._pages', ['p' => $groups])
</x-admin-shell>
