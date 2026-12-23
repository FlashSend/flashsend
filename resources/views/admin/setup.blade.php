<x-admin-layout title="Attiva il tuo accesso">
    @push('head-scripts')
        <script defer src="{{ asset('js/vendor/qrcode-generator-2.0.4.js') }}"></script>
    @endpush
    <main class="flex min-h-screen items-center justify-center px-4 py-8">
        <form method="POST" action="{{ route('admin.setup.submit', $token) }}" class="w-full max-w-md space-y-5 rounded-2xl border border-white/10 bg-ink-900 p-7 shadow-xl">@csrf
            <div>
                <h1 class="text-lg font-bold text-white">Ciao {{ $username }}, attiva il tuo accesso</h1>
                <p class="mt-1 text-sm text-slate-300">Scegli la tua password e collega il telefono. La password la conosci solo tu: nessuno, nemmeno il titolare del sito, può vederla.</p>
            </div>
            @if ($errors->any())
                <p class="rounded-lg border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-sm text-rose-300" role="alert">{{ $errors->first() }}</p>
            @endif

            <fieldset class="space-y-3">
                <legend class="text-sm font-semibold text-white">1. Password</legend>
                <input type="text" name="username" value="{{ $username }}" autocomplete="username" readonly hidden>
                <label class="block text-sm font-medium text-slate-300">Nuova password (almeno 12 caratteri, con lettere e numeri)
                    <input type="password" name="password" required minlength="12" maxlength="200" autocomplete="new-password" class="mt-1 w-full rounded-lg border border-white/10 bg-ink-800 px-3 py-2 text-white outline-none focus:border-indigo-400">
                </label>
                <label class="block text-sm font-medium text-slate-300">Ripeti la password
                    <input type="password" name="password_confirmation" required minlength="12" maxlength="200" autocomplete="new-password" class="mt-1 w-full rounded-lg border border-white/10 bg-ink-800 px-3 py-2 text-white outline-none focus:border-indigo-400">
                </label>
            </fieldset>

            <fieldset class="space-y-3">
                <legend class="text-sm font-semibold text-white">2. Codice sul telefono</legend>
                <p class="text-sm text-slate-300">Apri un'app di autenticazione (Google Authenticator, Microsoft Authenticator, Aegis…) e scansiona il codice.</p>
                <div data-qr="{{ $uri }}" class="mx-auto w-56 overflow-hidden rounded-xl bg-white" role="img" aria-label="Codice QR per l'app di autenticazione"></div>
                <p class="text-xs text-slate-400">Non riesci a scansionarlo? Inserisci questa chiave a mano:<br><span class="break-all font-mono text-sm text-slate-200">{{ $secret }}</span></p>
                <label class="block text-sm font-medium text-slate-300">Codice a 6 cifre
                    <input name="code" required inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" class="mt-1 w-full rounded-lg border border-white/10 bg-ink-800 px-3 py-2 text-white outline-none focus:border-indigo-400">
                </label>
            </fieldset>

            <button class="w-full rounded-lg bg-indigo-500 px-4 py-2.5 font-semibold text-white transition hover:bg-indigo-400">Attiva l'accesso</button>
            <p class="text-xs text-slate-500">Questo link vale una volta sola e scade il {{ \Illuminate\Support\Carbon::parse($expires)->timezone(\App\Services\SiteStats::timezone())->format('d/m/Y \a\l\l\e H:i') }}.</p>
        </form>
    </main>
</x-admin-layout>
