<x-admin-layout title="Codici di recupero">
    <main class="flex min-h-screen items-center justify-center px-4 py-8">
        <div class="w-full max-w-md space-y-5 rounded-2xl border border-white/10 bg-ink-900 p-7 shadow-xl">
            <div>
                <h1 class="text-lg font-bold text-white">Salva i codici di recupero</h1>
                <p class="mt-1 text-sm text-slate-300">Servono per entrare se perdi il telefono. Ognuno vale una volta sola. Conservali fuori dal telefono: <strong class="text-white">non li vedrai più</strong>.</p>
            </div>
            <ul class="grid grid-cols-2 gap-2 rounded-lg bg-ink-800 p-4 font-mono text-sm text-white">
                @foreach ($codes as $code)<li>{{ $code }}</li>@endforeach
            </ul>
            <a href="{{ $next ?? route('admin.dashboard') }}" class="block w-full rounded-lg bg-indigo-500 px-4 py-2.5 text-center font-semibold text-white transition hover:bg-indigo-400">Li ho salvati, continua</a>
        </div>
    </main>
</x-admin-layout>
