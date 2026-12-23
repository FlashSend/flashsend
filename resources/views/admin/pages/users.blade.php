@php
    $tz = \App\Services\SiteStats::timezone();
    $card = 'rounded-2xl border border-white/10 bg-ink-900 p-5';
    $field = 'mt-1 block rounded-lg border border-white/10 bg-ink-800 px-3 py-1.5 text-sm text-white outline-none focus:border-indigo-400';
    $btn = 'rounded-lg border border-white/10 px-3 py-1.5 text-xs font-semibold text-slate-200 transition hover:bg-white/5';
@endphp
<x-admin-shell active="users" title="Amministratori" :reports-open="$reportsOpen" :traffic="$trafficStatus">
    @if ($invite)
        <section class="rounded-2xl border border-amber-400/40 bg-amber-500/10 p-5" role="alert">
            <h2 class="font-semibold text-amber-200">Link di accesso per {{ $invite['username'] }}</h2>
            <p class="mt-1 text-sm text-amber-100">Mandalo solo a {{ $invite['username'] }}, in privato. Con questo link sceglie la sua password e attiva il codice sul telefono. Vale una volta sola e scade tra {{ $invite['hours'] }} ore. <strong>Non lo vedrai più</strong>: se si perde, crea un nuovo link.</p>
            <input readonly value="{{ $invite['url'] }}" aria-label="Link di accesso" class="mt-3 w-full rounded-lg border border-white/10 bg-ink-800 px-3 py-2 font-mono text-xs text-white">
        </section>
    @endif

    <section class="{{ $card }}">
        <h2 class="font-semibold text-white">Aggiungi un amministratore</h2>
        <form method="POST" action="{{ route('admin.users.store') }}" class="mt-3 flex flex-wrap items-end gap-3 text-xs text-slate-300">@csrf
            <label>Nome utente<input name="username" value="{{ old('username') }}" required minlength="3" maxlength="40" pattern="[A-Za-z0-9._\-]+" placeholder="es. collega" class="{{ $field }} w-56"></label>
            <label>Permessi<select name="role" class="{{ $field }}">
                @foreach ($roles as $key => $label)<option value="{{ $key }}" @selected(old('role', 'full') === $key)>{{ $label }}</option>@endforeach
            </select></label>
            <button class="rounded-lg bg-indigo-500 px-4 py-2 font-semibold text-white transition hover:bg-indigo-400">Crea e genera il link</button>
        </form>
        <p class="mt-3 text-xs text-slate-400">
            <strong class="text-slate-300">Completo</strong>: può fare tutto quello che fai tu (vede gli IP completi, blocca, cancella file, scarica i pacchetti per le autorità), tranne gestire gli amministratori.
            <strong class="text-slate-300">Solo consultazione</strong>: vede le pagine ma non può cambiare nulla né scaricare file.
            Ogni azione viene registrata con il suo nome in <a href="{{ route('admin.audit') }}" class="underline hover:text-white">Sicurezza e registro</a>.
        </p>
    </section>

    <section class="{{ $card }}">
        <h2 class="font-semibold text-white">Account</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="text-xs text-slate-400"><tr><th class="py-2 pr-4 font-medium">Nome</th><th class="py-2 pr-4 font-medium">Permessi</th><th class="py-2 pr-4 font-medium">Stato</th><th class="py-2 pr-4 font-medium">Ultimo accesso</th><th class="py-2"><span class="sr-only">Azioni</span></th></tr></thead>
                <tbody class="divide-y divide-white/5">
                    <tr>
                        <td class="py-3 pr-4 text-white">{{ config('admin.username') }}</td>
                        <td class="py-3 pr-4 text-slate-300">Titolare</td>
                        <td class="py-3 pr-4 text-emerald-300">Attivo</td>
                        <td class="py-3 pr-4 text-slate-400">–</td>
                        <td class="py-3 text-right text-xs text-slate-500">Nel file .env</td>
                    </tr>
                    @foreach ($users as $u)
                        @php
                            [$state, $color] = match (true) {
                                $u->disabled_at !== null => ['Accesso tolto', 'text-rose-300'],
                                $u->password_hash === null && $u->setup_expires_at && now()->lt($u->setup_expires_at) => ['In attesa: link valido fino al '.\Illuminate\Support\Carbon::parse($u->setup_expires_at)->timezone($tz)->format('d/m H:i'), 'text-amber-300'],
                                $u->password_hash === null => ['Link scaduto', 'text-amber-300'],
                                default => ['Attivo', 'text-emerald-300'],
                            };
                        @endphp
                        <tr>
                            <td class="py-3 pr-4 text-white">{{ $u->username }}</td>
                            <td class="py-3 pr-4">
                                <form method="POST" action="{{ route('admin.users.act', [$u->id, 'permessi']) }}" class="flex items-center gap-2">@csrf
                                    <select name="role" aria-label="Permessi di {{ $u->username }}" class="rounded-lg border border-white/10 bg-ink-800 px-2 py-1 text-xs text-white">
                                        @foreach ($roles as $key => $label)<option value="{{ $key }}" @selected($u->role === $key)>{{ $label }}</option>@endforeach
                                    </select>
                                    <button class="text-xs text-indigo-300 hover:text-indigo-200">Salva</button>
                                </form>
                            </td>
                            <td class="py-3 pr-4 {{ $color }}">{{ $state }}</td>
                            <td class="tabnum whitespace-nowrap py-3 pr-4 text-slate-400">{{ $u->last_login_at ? \Illuminate\Support\Carbon::parse($u->last_login_at)->timezone($tz)->format('d/m/Y H:i') : 'mai' }}</td>
                            <td class="py-3">
                                <div class="flex flex-wrap justify-end gap-2">
                                    <form method="POST" action="{{ route('admin.users.act', [$u->id, 'nuovo-link']) }}" data-confirm="Creare un nuovo link per {{ $u->username }}? La sua password e il suo codice di adesso smettono di funzionare.">@csrf
                                        <button class="{{ $btn }}">Nuovo link</button>
                                    </form>
                                    @if ($u->disabled_at)
                                        <form method="POST" action="{{ route('admin.users.act', [$u->id, 'riattiva']) }}">@csrf<button class="{{ $btn }}">Ridai accesso</button></form>
                                    @else
                                        <form method="POST" action="{{ route('admin.users.act', [$u->id, 'disattiva']) }}" data-confirm="Togliere l'accesso a {{ $u->username }}? Esce subito da tutte le sessioni. Potrai ridarglielo.">@csrf
                                            <button class="{{ $btn }} text-rose-300">Togli accesso</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('admin.users.act', [$u->id, 'elimina']) }}" data-danger data-confirm="Eliminare l'account {{ $u->username }}? Le sue azioni restano nel registro.">@csrf
                                        <button class="rounded-lg bg-rose-500 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-rose-400">Elimina</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</x-admin-shell>
