@php
    use App\Services\SecurityLog;
    use App\Services\SiteStats as S;
    $tz = S::timezone();
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->timezone($tz)->format('d/m/Y H:i') : '–';
    $card = 'rounded-2xl border border-white/10 bg-ink-900 p-5';
    $act = fn (string $a) => route('admin.links.act', [$uuid, $a]);
    $open = $reports->where('status', \App\Models\AbuseReport::STATUS_OPEN);
    $hasMinimum = $reports->whereIn('reason', config('filedrop.hold_min_days_reasons'))->where('resolution', '!=', 'false_positive')->isNotEmpty();
    $resolutions = ['quarantined' => 'quarantena', 'deleted' => 'file cancellato', 'false_positive' => 'falso positivo', 'closed' => 'chiusa'];
    $facts = $t ? [
        'Caricato' => $date($t->completed_at ?? $t->created_at),
        'Scadenza' => $date($t->expires_at),
        'Dimensione' => S::bytes($t->size_bytes).' in '.S::int((int) $t->parts_count).((int) $t->parts_count === 1 ? ' parte' : ' parti'),
        'Numero di file' => 'non visibile (cifrato)',
        'Password' => $t->isProtected() ? 'sì' : 'no',
        'Download' => $t->download_count.($t->max_downloads ? ' su '.$t->max_downloads : ''),
        'Ricevuta' => $t->first_downloaded_at ? 'primo download '.$date($t->first_downloaded_at).', ultimo '.$date($t->last_downloaded_at) : 'mai scaricato',
        'Origine' => $t->request_uuid ? 'richiesta di file' : 'invio normale',
        'IP di caricamento' => $uploaderIp ? $uploaderIp.($uploaderBanned ? ' (bloccato)' : '') : 'non più disponibile',
    ] : ['Caricato' => $date($deleted?->uploaded_at), 'Cancellato' => $date($deleted?->deleted_at), 'IP di caricamento' => $uploaderIp ?: 'non più disponibile'];
@endphp
<x-admin-shell active="links" title="Dettaglio del link" :reports-open="$reportsOpen" :traffic="$trafficStatus">
    <section class="{{ $card }}">
        <div class="flex flex-wrap items-center gap-3">
            @if ($t)
                @php [$state, $color] = $t->adminState(); @endphp
                <x-admin-badge :color="$color">{{ $state }}</x-admin-badge>
            @else
                <x-admin-badge>Non più presente</x-admin-badge>
            @endif
            <span class="break-all font-mono text-sm text-slate-200">{{ $uuid }}</span>
        </div>
        <dl class="mt-5 grid gap-x-8 gap-y-3 text-sm sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($facts as $label => $value)
                <div><dt class="text-xs text-slate-400">{{ $label }}</dt><dd class="tabnum mt-0.5 break-words text-slate-100">{{ $value }}</dd></div>
            @endforeach
        </dl>
        @if (\App\Services\Admin\UploadProgress::applies($t))
            <div class="mt-4"><p class="mb-1 text-xs text-slate-400">Avanzamento dell'upload</p>@include('admin._upload-progress')</div>
        @endif
        @if ($t?->isDisabled())
            <p class="mt-4 text-sm text-slate-300">Disattivato il {{ $date($t->disabled_at) }}: {{ $t->disabled_reason }}</p>
        @endif
    </section>

    @if ($t?->isHeld())
        @php $until = $t->held_at->copy()->addDays((int) config('filedrop.hold_min_days')); @endphp
        <section class="rounded-2xl border border-amber-500/30 bg-amber-500/5 p-5 text-sm text-slate-200">
            <h2 class="font-semibold text-amber-300">In quarantena dal {{ $date($t->held_at) }}</h2>
            <p class="mt-2">
                @if ($t->held_object_key)
                    La copia cifrata è al sicuro su R2 e non si cancella da sola.
                @elseif ($t->held_error)
                    <span class="text-rose-300">Copia non riuscita: {{ $t->held_error }}</span>
                @else
                    Copia in corso, può richiedere alcuni minuti.
                @endif
                @if (! $hasMinimum)
                    Nessun termine fisso: tieni il file finché serve alla polizia o a chiarire il caso.
                @elseif ($until->isPast())
                    I {{ config('filedrop.hold_min_days') }} giorni minimi di legge sono passati: chiedi alla Polizia Postale se il file serve ancora.
                @else
                    Da tenere almeno fino al {{ $until->timezone($tz)->format('d/m/Y') }}, il minimo di legge.
                @endif
            </p>
        </section>
    @elseif ($t?->hasOpenMinorsReport())
        <section class="rounded-2xl border border-rose-500/40 bg-rose-500/5 p-5 text-sm text-slate-200">
            <h2 class="font-semibold text-rose-300">Segnalazione per abusi su minori da esaminare</h2>
            <p class="mt-2">
                {{ $t->inQuarantine() ? 'Il file cifrato è già al sicuro e non si cancella da solo.' : ($t->held_error ? 'Copia non riuscita: '.$t->held_error : 'Il file si sta spostando al sicuro, può richiedere alcuni minuti.') }}
                {{ $t->isAvailable() ? 'Il link è ancora attivo: mettilo in quarantena per bloccarlo, oppure archivia la segnalazione se è infondata.' : 'Il link non è più scaricabile.' }}
            </p>
        </section>
    @endif

    @if (\App\Services\Admin\AdminAccounts::canWrite())
    <section class="{{ $card }} space-y-4">
        <h2 class="font-semibold text-white">Azioni</h2>
        @if ($t && ! $t->isHeld())
            <form method="POST" action="{{ $act('quarantena') }}" class="flex flex-wrap items-center gap-2">@csrf
                <input name="reason" maxlength="255" aria-label="Motivo" placeholder="Motivo (facoltativo)" class="w-64 rounded-lg border border-white/10 bg-ink-800 px-3 py-1.5 text-sm text-white outline-none focus:border-indigo-400">
                @if ($t->isReady())
                    <button class="rounded-lg bg-indigo-500 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-indigo-400">Metti in quarantena</button>
                @endif
                @unless ($t->isDisabled())
                    <button formaction="{{ $act('disattiva') }}" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs font-semibold text-slate-300 transition hover:bg-white/5">Disattiva soltanto</button>
                @endunless
            </form>
            <p class="text-xs text-slate-400">La quarantena blocca il link e conserva il file cifrato oltre la scadenza. "Disattiva soltanto" blocca il link, ma il file si cancella alla scadenza.</p>
        @endif
        <div class="flex flex-wrap items-center gap-2">
            @if ($t?->isDisabled() && ! $t->isHeld())
                <x-admin-action :action="$act('riattiva')" label="Riattiva il link" />
            @endif
            @if ($reports->where('resolution', '!=', 'false_positive')->isNotEmpty())
                <x-admin-action :action="$act('falso-positivo')" label="Falso positivo"
                    :confirm="$t?->senderAskedDeletion() ? 'Archiviare le segnalazioni come infondate? Il mittente aveva chiesto di eliminare il file: link e file si cancellano subito e non si può annullare.' : 'Archiviare le segnalazioni come infondate? Se il link è bloccato o in quarantena torna attivo.'" />
            @endif
            @if ($open->isNotEmpty())
                <x-admin-action :action="$act('chiudi')" label="Chiudi le segnalazioni" />
            @endif
            @if ($t || $reports->isNotEmpty())
                <a href="{{ route('admin.links.evidence', $uuid) }}" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs font-semibold text-slate-300 transition hover:bg-white/5">Pacchetto per la polizia (ZIP)</a>
            @endif
            @if ($t?->isHeld() && $t->held_object_key)
                <a href="{{ route('admin.links.copy', $t) }}" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs font-semibold text-slate-300 transition hover:bg-white/5">Scarica la copia cifrata ({{ S::bytes($t->encryptedSizeBytes()) }})</a>
            @endif
        </div>
        @unless ($uploaderBanned)
            <x-admin-action :action="$act('banna')" label="Blocca chi ha caricato" confirm="Bloccare i nuovi caricamenti dalla connessione che ha caricato questo file?">
                <select name="days" aria-label="Durata del blocco" class="rounded-lg border border-white/10 bg-ink-800 px-3 py-1.5 text-xs text-white">
                    @foreach (\App\Services\BanList::DURATIONS as $d => $label)<option value="{{ $d }}" @selected($d === 30)>{{ $label }}</option>@endforeach
                </select>
            </x-admin-action>
        @endunless
        @if ($t)
            <div class="border-t border-white/5 pt-4">
                @if ($deleteBlocked)
                    <p class="text-xs text-amber-300">{{ $deleteBlocked }}</p>
                @else
                    <x-admin-action :action="$act('elimina')" label="Elimina definitivamente" danger
                        :confirm="$t->isHeld() ? 'Eliminare il file dalla quarantena e il link? La prova va persa e non si può annullare.' : 'Eliminare subito il link e il file da R2? Non si può annullare.'" />
                @endif
            </div>
        @endif
    </section>
    @endif

    @if ($reports->isNotEmpty())
        <section class="{{ $card }}">
            <h2 class="font-semibold text-white">Segnalazioni ({{ $reports->count() }})</h2>
            <ul class="mt-3 divide-y divide-white/5 text-sm">
                @foreach ($reports as $r)
                    <li class="py-3">
                        <p class="flex flex-wrap items-center gap-2"><strong class="text-slate-100">{{ $r->reasonLabel() }}</strong>
                            <x-admin-badge :color="$r->status === 'open' ? 'rose' : 'slate'">{{ $r->status === 'open' ? 'aperta' : ($resolutions[$r->resolution] ?? 'chiusa') }}</x-admin-badge>
                            <span class="text-xs text-slate-400">{{ $date($r->created_at) }}{{ $r->reporter_email ? ' · contatto: '.$r->reporter_email : '' }}</span></p>
                        @if ($r->details)<p class="mt-2 whitespace-pre-line break-words rounded-lg bg-ink-800 p-3 text-slate-300">{{ $r->details }}</p>@endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="{{ $card }}">
        <h2 class="font-semibold text-white">Attività</h2>
        <p class="mt-1 text-xs text-slate-400">Dal log di sicurezza: ultimi 200 eventi{{ $t?->isHeld() ? ', conservati finché dura la quarantena' : ($t?->hasOpenMinorsReport() ? ', conservati finché la segnalazione è da esaminare' : ', cancellati dopo '.SecurityLog::days().' giorni') }}.</p>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="text-xs text-slate-400"><tr><th class="py-2 pr-4 font-medium">Quando</th><th class="py-2 pr-4 font-medium">Evento</th><th class="py-2 font-medium">IP</th></tr></thead>
                <tbody class="divide-y divide-white/5">
                    @forelse ($events as $e)
                        <tr><td class="tabnum whitespace-nowrap py-2 pr-4 text-slate-300">{{ $date($e->created_at) }}</td><td class="py-2 pr-4 text-slate-100">{{ SecurityLog::EVENTS[$e->event] ?? $e->event }}</td><td class="py-2 font-mono text-xs text-slate-300">{{ $e->ip ?: '–' }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="py-4 text-slate-400">Nessun evento.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-admin-shell>
