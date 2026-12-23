<x-admin-layout title="Secondo fattore">
    @push('head-scripts')
        <script defer src="{{ asset('js/vendor/qrcode-generator-2.0.4.js') }}"></script>
    @endpush
    <main class="flex min-h-screen items-center justify-center px-4 py-8">
        <div class="w-full max-w-md space-y-5 rounded-2xl border border-white/10 bg-ink-900 p-7 shadow-xl">
            <div>
                <h1 class="text-lg font-bold text-white">Attiva il secondo fattore</h1>
                <p class="mt-1 text-sm text-slate-300">Per usare l'area admin serve anche un codice dal telefono. Apri un'app di autenticazione (Google Authenticator, Microsoft Authenticator, Aegis…) e scansiona il codice.</p>
            </div>
            <div data-qr="{{ $uri }}" class="mx-auto w-56 overflow-hidden rounded-xl bg-white" role="img" aria-label="Codice QR per l'app di autenticazione"></div>
            <p class="text-xs text-slate-400">Non riesci a scansionarlo? Inserisci questa chiave a mano:<br><span class="break-all font-mono text-sm text-slate-200">{{ $secret }}</span></p>
            @if ($errors->any())
                <p class="rounded-lg border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-sm text-rose-300" role="alert">{{ $errors->first() }}</p>
            @endif
            <form method="POST" action="{{ route('admin.two-factor.confirm') }}" class="space-y-4">@csrf
                <label class="block text-sm font-medium text-slate-300">Codice a 6 cifre
                    <input name="code" required autofocus inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" class="mt-1 w-full rounded-lg border border-white/10 bg-ink-800 px-3 py-2 text-white outline-none focus:border-indigo-400">
                </label>
                <button class="w-full rounded-lg bg-indigo-500 px-4 py-2.5 font-semibold text-white transition hover:bg-indigo-400">Attiva</button>
            </form>
            <form method="POST" action="{{ route('admin.logout') }}">@csrf<button class="text-sm text-slate-400 hover:text-white">Esci</button></form>
        </div>
    </main>
</x-admin-layout>
