<x-admin-layout title="Accesso">
    <main class="flex min-h-screen items-center justify-center px-4">
        <form method="POST" action="{{ route('admin.login.submit') }}" class="w-full max-w-sm space-y-5 rounded-2xl border border-white/10 bg-ink-900 p-7 shadow-xl">
            @csrf
            <div class="flex items-center gap-3">
                <span class="grid h-9 w-9 place-items-center rounded-lg bg-gradient-to-br from-indigo-500 to-violet-600">
                    <svg class="h-4 w-4 text-white" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z"/></svg>
                </span>
                <div>
                    <h1 class="text-lg font-bold text-white">{{ config('filedrop.brand') }} · Admin</h1>
                    <p class="text-xs text-slate-400">Area riservata</p>
                </div>
            </div>

            @if (session('status'))
                <p class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-sm text-emerald-300">{{ session('status') }}</p>
            @endif
            @if ($errors->any())
                <p class="rounded-lg border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-sm text-rose-300" role="alert">{{ $errors->first() }}</p>
            @endif

            <label class="block">
                <span class="text-sm font-medium text-slate-300">Utente</span>
                <input name="username" value="{{ old('username') }}" required autocomplete="username" autofocus
                       class="mt-1 w-full rounded-lg border border-white/10 bg-ink-800 px-3 py-2 text-white outline-none focus:border-indigo-400">
            </label>
            <label class="block">
                <span class="text-sm font-medium text-slate-300">Password</span>
                <input type="password" name="password" required autocomplete="current-password"
                       class="mt-1 w-full rounded-lg border border-white/10 bg-ink-800 px-3 py-2 text-white outline-none focus:border-indigo-400">
            </label>
            @if (\App\Http\Controllers\Admin\AdminAuthController::showCodeField())
                {{-- Obbligatorio solo se lo usa anche il titolare: con il suo 2FA spento deve poterlo lasciare vuoto. --}}
                <label class="block">
                    <span class="text-sm font-medium text-slate-300">Codice dell'app, o un codice di recupero</span>
                    <input name="code" @required(\App\Http\Controllers\Admin\AdminAuthController::totpEnabled()) maxlength="20" autocomplete="one-time-code" autocapitalize="none" spellcheck="false"
                           class="mt-1 w-full rounded-lg border border-white/10 bg-ink-800 px-3 py-2 text-white outline-none focus:border-indigo-400">
                </label>
            @endif
            <button class="w-full rounded-lg bg-indigo-500 px-4 py-2.5 font-semibold text-white transition hover:bg-indigo-400">Entra</button>
        </form>
    </main>
</x-admin-layout>
