{{-- Riepilogo di un transfer con le azioni di moderazione. $t: Transfer, $reportCount: int --}}
@php
    $state = match (true) {
        $t->isDisabled() => ['Disattivato', 'bg-rose-500/20 text-rose-300'],
        $t->isExpired() => ['Scaduto', 'bg-slate-500/20 text-slate-300'],
        ! $t->isReady() => ['Upload in corso', 'bg-amber-500/20 text-amber-300'],
        default => ['Attivo', 'bg-emerald-500/20 text-emerald-300'],
    };
    $tz = \App\Services\SiteStats::timezone();
@endphp
<div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
    <span class="rounded px-2 py-0.5 text-xs font-semibold {{ $state[1] }}">{{ $state[0] }}</span>
    <span class="font-mono text-xs text-slate-400">{{ $t->uuid }}</span>
    <span>{{ $t->humanSize() }}</span>
    <span class="text-slate-400">creato {{ $t->created_at->timezone($tz)->format('d/m H:i') }} · scade {{ $t->expires_at->timezone($tz)->format('d/m H:i') }}</span>
    <span class="text-slate-400">{{ $t->download_count }} download{{ $t->max_downloads ? ' su '.$t->max_downloads : '' }}</span>
    @if ($t->isProtected())<span class="text-slate-400">con password</span>@endif
    <span class="text-slate-400">{{ $reportCount }} segnalazion{{ $reportCount === 1 ? 'e' : 'i' }}</span>
</div>
@if ($t->isHeld())
    @php
        $minDays = (int) config('filedrop.hold_min_days');
        $hasMinimum = \App\Models\AbuseReport::where('transfer_uuid', $t->uuid)->whereIn('reason', config('filedrop.hold_min_days_reasons'))->exists();
        $until = $t->held_at->copy()->addDays($minDays);
    @endphp
    <div class="mt-3 rounded-lg bg-ink-800 p-3 text-xs text-slate-300">
        <p class="font-semibold text-amber-300">Conservato per le autorità dal {{ $t->held_at->timezone($tz)->format('d/m/Y H:i') }}</p>
        <p class="mt-1">
            @if ($t->held_object_key)
                Copia cifrata al sicuro su R2: <span class="font-mono">{{ $t->held_object_key }}</span>. Non si cancella da sola.
            @elseif ($t->held_error)
                <span class="text-rose-300">Copia non riuscita: {{ $t->held_error }}</span>
            @else
                Copia in corso, può richiedere alcuni minuti.
            @endif
        </p>
        <p class="mt-1">
            @if (! $hasMinimum)
                Nessun termine fisso: tienilo finché serve alla polizia o a chiarire il caso, poi termina la conservazione.
            @elseif ($until->isPast())
                I {{ $minDays }} giorni minimi di legge sono passati il {{ $until->timezone($tz)->format('d/m/Y') }}: chiedi alla Polizia Postale se il file serve ancora.
            @else
                Da tenere almeno fino al {{ $until->timezone($tz)->format('d/m/Y') }} ({{ $minDays }} giorni).
            @endif
            Non aprire il link e non scaricare il file.
        </p>
        <form method="POST" action="{{ route('admin.transfers.release', $t) }}" class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">@csrf
            <input type="hidden" name="back_search" value="{{ $search }}">
            <label class="flex items-center gap-1.5 text-xs text-slate-300"><input type="checkbox" name="confirm" value="1" required> il file non serve più, oppure la segnalazione era infondata</label>
            <button class="rounded-lg border border-white/10 px-3 py-1.5 text-xs font-semibold text-slate-300 transition hover:bg-white/5">Termina la conservazione ed elimina la copia</button>
        </form>
    </div>
@endif
@if ($t->isDisabled())
    <p class="mt-2 text-xs text-slate-400">Disattivato il {{ $t->disabled_at->timezone($tz)->format('d/m/Y H:i') }}: {{ $t->disabled_reason }}</p>
@endif
@if ($t->isDisabled() && ! $t->isHeld())
    <form method="POST" action="{{ route('admin.transfers.enable', $t) }}" class="mt-3">@csrf
        <input type="hidden" name="back_search" value="{{ $search }}">
        <button class="rounded-lg border border-white/10 px-3 py-1.5 text-xs font-semibold text-slate-300 transition hover:bg-white/5">Riattiva il link</button>
        <span class="ml-2 text-xs text-slate-500">Se il file è stato eliminato da R2 il download non funzionerà.</span>
    </form>
@endif
<form method="POST" action="{{ route('admin.transfers.disable', $t) }}" class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">@csrf
    <input type="hidden" name="back_search" value="{{ $search }}">
    <input name="reason" maxlength="255" placeholder="Motivo (facoltativo)" class="w-56 rounded-lg border border-white/10 bg-ink-800 px-3 py-1.5 text-xs text-white outline-none focus:border-indigo-400">
    @unless ($t->isHeld())
        <label class="flex items-center gap-1.5 text-xs text-slate-300"><input type="checkbox" name="hold" value="1" @checked($t->isReady() && ! $t->isDisabled() && \App\Models\AbuseReport::where('transfer_uuid', $t->uuid)->exists())> conserva il file per la polizia (non si cancella alla scadenza)</label>
        <label class="flex items-center gap-1.5 text-xs text-slate-300"><input type="checkbox" name="delete_file" value="1"> elimina anche il file da R2 (definitivo)</label>
    @endunless
    <label class="flex items-center gap-1.5 text-xs text-slate-300"><input type="checkbox" name="block" value="1"> blocca nuovi upload da chi l'ha caricato</label>
    <button class="rounded-lg bg-rose-500 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-rose-400">{{ $t->isDisabled() ? 'Aggiorna' : 'Disattiva il link' }}</button>
</form>
