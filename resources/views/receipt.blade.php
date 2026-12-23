{{--
    Ricevuta di download per il mittente (/ricevuta/{uuid}#t=…).
    Il token di upload è nel # e va al server solo nel corpo della richiesta di stato.
--}}
@php
    /** @var \App\Models\Transfer $transfer */
    $config = [
        'uuid' => $transfer->uuid,
        'base' => url('/api/transfers'),
        'brand' => config('filedrop.brand'),
        'size' => $transfer->humanSize(),
    ];
@endphp

<x-layout :title="__('Ricevuta di download')">
    <x-slot:nav>
        <a href="{{ route('home') }}" class="rounded-xl border border-white/10 px-3 py-1.5 text-xs font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">{{ __('Invia un file') }}</a>
    </x-slot:nav>

    <section class="mx-auto flex w-full max-w-md flex-1 flex-col justify-center px-4 py-12" x-data="receipt">
        <div class="rounded-2xl border border-white/10 bg-ink-900/80 p-8 shadow-2xl shadow-black/40">
            <p class="text-xs uppercase tracking-wider text-slate-500">{{ __('Ricevuta di download') }}</p>
            <h1 class="mt-1 truncate text-xl font-bold text-white" x-text="name">{{ __('Il tuo invio') }}</h1>
            <p class="text-sm text-slate-400">{{ $transfer->humanSize() }}</p>

            <template x-if="state === 'nokey'">
                <p role="alert" class="mt-6 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-200">{{ __('Link della ricevuta incompleto: manca la parte dopo #t=.') }}</p>
            </template>

            <div x-show="state === 'ready'" x-cloak class="mt-6 rounded-xl border p-4" :class="downloaded() ? 'border-emerald-500/30 bg-emerald-500/10' : 'border-white/10 bg-white/[0.02]'">
                <p class="font-semibold" :class="downloaded() ? 'text-emerald-300' : 'text-white'" x-text="describe(status)"></p>
                <dl class="mt-3 grid grid-cols-2 gap-2 text-sm" x-show="status && !status.gone">
                    <dt class="text-slate-500">{{ __('Prima volta') }}</dt><dd class="text-slate-200" x-text="field('first_downloaded_at')"></dd>
                    <dt class="text-slate-500">{{ __('Ultima volta') }}</dt><dd class="text-slate-200" x-text="field('last_downloaded_at')"></dd>
                    <dt class="text-slate-500">{{ __('Scade') }}</dt><dd class="text-slate-200" x-text="field('expires_at')"></dd>
                    <dt class="text-slate-500">{{ __('Limite') }}</dt><dd class="text-slate-200" x-text="limitLabel()"></dd>
                </dl>
                <p class="mt-3 text-xs text-slate-500">{{ __('Si aggiorna da sola. Qui vedi solo quante volte e quando è stato scaricato. L\'IP di chi scarica resta solo nel registro di sicurezza, cancellato dopo :days giorni.', ['days' => (int) config('admin.security_log_days')]) }}</p>
            </div>

            <p x-show="error" x-text="error" class="mt-4 text-sm text-rose-300"></p>

            <button type="button" x-show="state === 'ready' && status && !status.gone" @click="destroy()"
                    class="mt-6 w-full rounded-xl border border-white/10 px-4 py-3 text-sm font-semibold text-slate-300 transition hover:border-rose-500/40 hover:bg-rose-500/10 hover:text-rose-300">
                {{ __('Elimina subito il file') }}
            </button>
        </div>
    </section>

    @push('head-scripts')
        <script defer src="{{ asset('js/history.js') }}?v={{ filemtime(public_path('js/history.js')) }}"></script>
    @endpush

    @push('scripts')
    <script>
        window.FILEDROP_RECEIPT = @js($config);

        document.addEventListener('alpine:init', () => {
            const t = window.FlashSendI18n.t;

            Alpine.data('receipt', (cfg = window.FILEDROP_RECEIPT) => ({
                cfg,
                state: 'loading',
                token: null,
                status: null,
                error: null,
                timer: null,
                name: t('Il tuo invio'),

                downloaded() {
                    return !!(this.status && this.status.download_count);
                },
                field(key) {
                    const v = this.status ? this.status[key] : null;
                    return this.formatDate(v) || '—';
                },
                limitLabel() {
                    const max = this.status && this.status.max_downloads;
                    return max ? t(':n download', { n: max }) : t('nessuno');
                },

                async init() {
                    this.token = new URLSearchParams(window.location.hash.slice(1)).get('t');
                    if (!this.token) { this.state = 'nokey'; return; }
                    // Se l'invio è stato fatto da questo browser conosciamo anche il nome.
                    const mine = window.FlashSendHistory.sent().find((h) => h.uuid === this.cfg.uuid);
                    if (mine) this.name = mine.name;
                    this.state = 'ready';
                    await this.refresh();
                    if (this.status?.gone) return;
                    this.timer = setInterval(() => { if (document.visibilityState === 'visible') this.refresh(); }, 20000);
                },

                /** File eliminato o scaduto: non c'è più nulla da aggiornare. */
                stopIfGone() {
                    if (this.status?.gone) clearInterval(this.timer);
                },

                async refresh() {
                    try {
                        this.status = await window.FlashSendHistory.status(this.cfg.base, this.cfg.uuid, this.token);
                        this.error = null;
                        this.stopIfGone();
                    } catch (e) {
                        this.error = e.message;
                    }
                },

                async destroy() {
                    if (!window.confirm(t('Eliminare subito il file? Il link smetterà di funzionare.'))) return;
                    try {
                        await window.FlashSendHistory.destroy(this.cfg.base, this.cfg.uuid, this.token);
                        window.FlashSendHistory.removeSent(this.cfg.uuid);
                        this.status = { gone: true };
                        this.stopIfGone();
                    } catch (e) {
                        this.error = e.message;
                    }
                },

                describe(s) { return window.FlashSendHistory.describe(s); },

                formatDate(iso) {
                    return window.FlashSendI18n.date(iso);
                },
            }));
        });
    </script>
    @endpush
</x-layout>
