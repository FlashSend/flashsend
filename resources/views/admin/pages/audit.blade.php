@php
    $tz = \App\Services\SiteStats::timezone();
    $card = 'rounded-2xl border border-white/10 bg-ink-900 p-5';
    $outcomes = ['ok' => ['riuscita', 'emerald'], 'refused' => ['rifiutata', 'amber'], 'failed' => ['non riuscita', 'rose']];
@endphp
<x-admin-shell active="audit" title="Sicurezza e registro" :reports-open="$reportsOpen" :traffic="$trafficStatus">
    <section class="{{ $card }}">
        <h2 class="font-semibold text-white">Accesso</h2>
        <p class="mt-2 text-sm text-slate-300">
            @if (! \App\Services\Admin\AdminAccounts::isOwner())
                Il tuo accesso ha password e secondo fattore personali. Se perdi il telefono e i codici di recupero, chiedi al titolare un nuovo link.
            @elseif ($twoFactor)
                Secondo fattore attivo. Codici di recupero rimasti: <strong class="text-white">{{ $recoveryLeft }}</strong>.
            @else
                Secondo fattore non attivo.
            @endif
            La sessione scade dopo {{ config('admin.idle_minutes') }} minuti senza attività.
        </p>
        @if ($twoFactor && trim((string) config('admin.totp_secret')) === '' && \App\Services\Admin\AdminAccounts::isOwner())
            <form method="POST" action="{{ route('admin.two-factor.codes') }}" class="mt-3 flex flex-wrap items-center gap-2">@csrf
                <input name="code" required maxlength="20" autocomplete="one-time-code" aria-label="Codice dell'app" placeholder="Codice dell'app" class="w-40 rounded-lg border border-white/10 bg-ink-800 px-3 py-1.5 text-sm text-white outline-none focus:border-indigo-400">
                <button class="rounded-lg border border-white/10 px-3 py-1.5 text-xs font-semibold text-slate-300 transition hover:bg-white/5">Genera nuovi codici di recupero</button>
                <span class="text-xs text-slate-400">I vecchi smettono di valere.</span>
            </form>
        @endif
    </section>
    <section class="{{ $card }}">
        <h2 class="font-semibold text-white">Registro delle azioni</h2>
        <p class="mt-1 text-xs text-slate-400">Resta {{ config('admin.audit_log_days') }} giorni; l'IP si toglie dopo {{ \App\Services\SecurityLog::days() }}.</p>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="text-xs text-slate-400"><tr><th class="py-2 pr-4 font-medium">Quando</th><th class="py-2 pr-4 font-medium">Chi</th><th class="py-2 pr-4 font-medium">Azione</th><th class="py-2 pr-4 font-medium">Su cosa</th><th class="py-2 pr-4 font-medium">Esito</th><th class="py-2 font-medium">Dettagli</th></tr></thead>
                <tbody class="divide-y divide-white/5">
                    @forelse ($entries as $e)
                        @php [$outcome, $color] = $outcomes[$e->outcome] ?? [$e->outcome, 'slate']; @endphp
                        <tr>
                            <td class="tabnum whitespace-nowrap py-2 pr-4 text-slate-300">{{ \Illuminate\Support\Carbon::parse($e->created_at)->timezone($tz)->format('d/m/Y H:i:s') }}</td>
                            <td class="whitespace-nowrap py-2 pr-4 text-slate-300">{{ $e->actor }}<span class="block font-mono text-xs text-slate-400">{{ $e->ip }}</span></td>
                            <td class="py-2 pr-4 text-slate-100">{{ \App\Services\Admin\AuditLog::ACTIONS[$e->action] ?? $e->action }}</td>
                            <td class="py-2 pr-4 font-mono text-xs text-slate-300">
                                @if ($e->target && \Illuminate\Support\Str::isUuid($e->target))
                                    <a href="{{ route('admin.links.show', $e->target) }}" class="text-indigo-300 hover:text-indigo-200">{{ \Illuminate\Support\Str::limit($e->target, 13, '…') }}</a>
                                @else
                                    {{ $e->target ?? '–' }}
                                @endif
                            </td>
                            <td class="py-2 pr-4"><x-admin-badge :color="$color">{{ $outcome }}</x-admin-badge></td>
                            <td class="break-words py-2 text-xs text-slate-300">{{ collect(json_decode((string) $e->details, true))->map(fn ($v, $k) => $k.': '.$v)->implode(' · ') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-slate-400">Nessuna azione registrata.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin._pages', ['p' => $entries])
    </section>
</x-admin-shell>
