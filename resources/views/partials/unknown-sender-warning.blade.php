{{-- Avviso mostrato prima di ogni download: il gestore non può controllare i file (sono cifrati). --}}
<div class="flex gap-3 rounded-xl border border-amber-500/25 bg-amber-500/[0.07] px-4 py-3 text-left text-xs leading-relaxed text-amber-100/90" role="note">
    <svg class="mt-0.5 h-4 w-4 shrink-0 text-amber-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
    <p>
        <strong class="font-semibold text-amber-200">{{ __('Non sappiamo chi ti ha inviato questo file.') }}</strong>
        {{ __('È cifrato, quindi nessuno lo ha controllato: aprilo solo se ti fidi del mittente e fai attenzione a programmi (.exe, .apk, .bat), macro e archivi protetti da password.') }}
    </p>
</div>
