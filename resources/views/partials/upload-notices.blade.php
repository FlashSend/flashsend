{{-- Avvisi sotto la scelta dei file: limite di caricamenti del sito vicino, invio grande dal telefono (public/js/picker.js). --}}
<p data-space-notice x-show="spaceLow()" x-cloak role="status" class="mt-3 rounded-xl border px-3 py-2 text-xs"
   :class="spaceTooSmall() ? 'border-amber-500/30 bg-amber-500/10 text-amber-200' : 'border-white/10 bg-white/[0.03] text-slate-400'"
   x-text="spaceNotice()"></p>
<p data-phone-notice x-show="phoneNotice()" x-cloak class="mt-3 rounded-xl border border-white/10 bg-white/[0.03] px-3 py-2 text-xs text-slate-400">
    {{ __('Invio grande dal telefono: tieni aperta questa pagina e lo schermo acceso finché non finisce, meglio con il Wi-Fi.') }}
</p>
