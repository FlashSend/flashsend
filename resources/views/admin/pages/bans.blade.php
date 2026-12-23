@php
    $canWrite = \App\Services\Admin\AdminAccounts::canWrite();
    $tz = \App\Services\SiteStats::timezone();
    $card = 'rounded-2xl border border-white/10 bg-ink-900 p-5';
    $field = 'mt-1 block rounded-lg border border-white/10 bg-ink-800 px-3 py-1.5 text-sm text-white outline-none focus:border-indigo-400';
@endphp
<x-admin-shell active="bans" title="IP bloccati" :reports-open="$reportsOpen" :traffic="$trafficStatus">
    @if ($canWrite)
    <section class="{{ $card }}">
        <h2 class="font-semibold text-white">Aggiungi un blocco</h2>
        <form method="POST" action="{{ route('admin.bans.store') }}" class="mt-3 flex flex-wrap items-end gap-3 text-xs text-slate-300">@csrf
            <label>IP o rete<input name="network" value="{{ old('network') }}" required maxlength="50" placeholder="203.0.113.7 o 203.0.113.0/24" class="{{ $field }} w-64"></label>
            <label>Motivo<input name="reason" value="{{ old('reason') }}" maxlength="255" placeholder="Facoltativo" class="{{ $field }} w-64"></label>
            <label>Durata<select name="days" class="{{ $field }}">
                @foreach (\App\Services\BanList::DURATIONS as $d => $label)<option value="{{ $d }}" @selected((int) old('days', 30) === $d)>{{ $label }}</option>@endforeach
            </select></label>
            <button class="rounded-lg bg-indigo-500 px-4 py-2 font-semibold text-white transition hover:bg-indigo-400">Blocca</button>
        </form>
        <p class="mt-3 text-xs text-slate-400">Impedisce i nuovi caricamenti, non i download. Un indirizzo IPv6 viene bloccato con tutta la sua rete /64.</p>
    </section>
    @endif
    <section class="{{ $card }}">
        <h2 class="font-semibold text-white">Blocchi attivi ({{ $bans->total() }})</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="text-xs text-slate-400"><tr><th class="py-2 pr-4 font-medium">IP o rete</th><th class="py-2 pr-4 font-medium">Motivo</th><th class="py-2 pr-4 font-medium">Dal</th><th class="py-2 pr-4 font-medium">Scade</th><th class="py-2"><span class="sr-only">Azioni</span></th></tr></thead>
                <tbody class="divide-y divide-white/5">
                    @forelse ($bans as $ban)
                        <tr>
                            <td class="py-2 pr-4 font-mono text-xs text-slate-100">{{ $ban->network ?? 'IP non visibile (solo hash)' }}</td>
                            <td class="py-2 pr-4 text-slate-300">{{ $ban->reason ?: '–' }}</td>
                            <td class="tabnum whitespace-nowrap py-2 pr-4 text-slate-300">{{ $ban->created_at?->timezone($tz)->format('d/m/Y H:i') }}</td>
                            <td class="tabnum whitespace-nowrap py-2 pr-4 text-slate-300">{{ $ban->expires_at?->timezone($tz)->format('d/m/Y H:i') ?? 'mai' }}</td>
                            <td class="py-2">@if ($canWrite)<x-admin-action :action="route('admin.bans.destroy', $ban)" label="Sblocca" class="justify-end" />@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-6 text-slate-400">Nessun blocco attivo.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin._pages', ['p' => $bans])
    </section>
</x-admin-shell>
