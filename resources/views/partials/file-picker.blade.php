{{--
    Scelta di file e cartelle (drag & drop, "sfoglia", "scegli una cartella").
    Richiede nel componente Alpine i campi e metodi di window.FlashSendPicker (public/js/picker.js).
--}}
<label for="file-input"
       class="group relative flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed px-6 py-8 text-center transition"
       :class="dragging ? 'border-cyan-400 bg-cyan-400/5' : (items.length ? 'border-indigo-500/50 bg-indigo-500/5' : 'border-white/15 hover:border-indigo-400/60 hover:bg-white/[0.02]')"
       @dragenter.prevent="dragEnter()"
       @dragover.prevent="noop()"
       @dragleave.prevent="dragLeave()"
       @drop.prevent="onDrop($event)">
    <input id="file-input" x-ref="input" type="file" multiple class="sr-only" @change="pickFiles($event)">
    <input x-ref="folderInput" type="file" webkitdirectory multiple class="sr-only" tabindex="-1" aria-hidden="true" @change="pickFiles($event)">

    <template x-if="!items.length">
        <div>
            <span class="mx-auto grid h-12 w-12 place-items-center rounded-xl border border-white/10 bg-white/5 text-slate-300 transition group-hover:text-indigo-300">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V8m0 0-3 3m3-3 3 3M6.5 19a4.5 4.5 0 0 1-.42-8.98 6 6 0 0 1 11.84 0A4.5 4.5 0 0 1 17.5 19h-11Z"/></svg>
            </span>
            <p class="mt-4 font-semibold text-white">{{ __('Trascina qui file o cartelle oppure') }} <span class="text-indigo-400 underline decoration-indigo-400/40 underline-offset-4">{{ __('sfoglia') }}</span></p>
            <p class="mt-1 text-xs text-slate-500">
                {{ __('Più file in un solo link, fino a') }} <span x-text="formatBytes(cfg.maxSize)"></span> {{ __('in totale') }} ·
                <button type="button" class="text-indigo-300 underline underline-offset-2 hover:text-white" @click.prevent.stop="openFolderPicker()">{{ __('scegli una cartella') }}</button>
            </p>
        </div>
    </template>

    <template x-if="items.length">
        <div class="w-full text-left">
            <div class="flex w-full items-center gap-4">
                <span class="grid h-12 w-12 shrink-0 place-items-center rounded-xl bg-gradient-to-br from-indigo-500/20 to-violet-500/20 text-[10px] font-bold uppercase text-indigo-200" x-text="labelExt()"></span>
                <div class="min-w-0 flex-1">
                    <p class="truncate font-semibold text-white" x-text="label()"></p>
                    <p class="text-sm text-slate-400">
                        <span x-text="formatBytes(totalSize())"></span><span x-show="items.length > 1" x-text="filesCountLabel()"></span>
                    </p>
                </div>
                <button type="button" class="rounded-lg p-2 text-slate-400 hover:bg-white/5 hover:text-white" @click.prevent.stop="clearFiles()" aria-label="{{ __('Rimuovi tutti i file') }}">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <ul x-show="items.length > 1" class="mt-4 max-h-44 space-y-1 overflow-y-auto pr-1 text-sm" @click.prevent.stop="noop()">
                <template x-for="(it, i) in items" :key="it.path + i">
                    <li class="flex items-center gap-3 rounded-lg px-2 py-1 hover:bg-white/[0.03]">
                        <span class="min-w-0 flex-1 truncate text-slate-300" :title="it.path" x-text="it.path"></span>
                        <span class="shrink-0 tabular-nums text-xs text-slate-500" x-text="formatBytes(it.file.size)"></span>
                        <button type="button" class="shrink-0 rounded p-1 text-slate-500 hover:text-rose-300" @click.prevent.stop="removeItem(i)" :aria-label="removeLabel(it)">
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                        </button>
                    </li>
                </template>
            </ul>

            <p class="mt-3 text-center text-xs text-slate-500">
                <span class="text-indigo-300 underline underline-offset-2">{{ __('Aggiungi altri file') }}</span> ·
                <button type="button" class="text-indigo-300 underline underline-offset-2 hover:text-white" @click.prevent.stop="openFolderPicker()">{{ __('aggiungi una cartella') }}</button>
            </p>
        </div>
    </template>
</label>
