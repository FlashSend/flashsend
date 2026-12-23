        {{-- KPI di oggi --}}
        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="{{ $card }}">
                <p class="{{ $muted }}">Transfer creati oggi</p>
                <p class="tabnum mt-1 text-3xl font-bold text-white">{{ \App\Services\SiteStats::int($today['transfers_created']) }}</p>
                <p class="{{ $muted }} mt-1">{{ \App\Services\SiteStats::int($today['transfers_completed']) }} completati · {{ \App\Services\SiteStats::int($o['uploaders_today']) }} mittenti diversi</p>
            </div>
            <div class="{{ $card }}">
                <p class="{{ $muted }}">Caricati oggi (quota globale)</p>
                <p class="tabnum mt-1 text-3xl font-bold text-white">{{ \App\Services\SiteStats::bytes($o['quota_used_today']) }}</p>
                <div class="mt-2 h-2 overflow-hidden rounded-full bg-white/10">
                    <div class="h-full rounded-full {{ $quotaPct > 85 ? 'bg-rose-500' : 'bg-indigo-500' }}" style="width: {{ round($quotaPct, 1) }}%"></div>
                </div>
                <p class="{{ $muted }} mt-1">{{ number_format($quotaPct, 1, ',', '.') }}% di {{ $o['quota_limit'] > 0 ? \App\Services\SiteStats::bytes($o['quota_limit'], 0) : 'nessun limite' }} · max {{ \App\Services\SiteStats::bytes($o['quota_limit_per_ip'], 0) }} per IP</p>
            </div>
            <div class="{{ $card }}">
                <p class="{{ $muted }}">Download oggi</p>
                <p class="tabnum mt-1 text-3xl font-bold text-white">{{ \App\Services\SiteStats::int($today['downloads']) }}</p>
                <p class="{{ $muted }} mt-1">{{ \App\Services\SiteStats::int($sum('downloads')) }} negli ultimi {{ $days }} giorni</p>
            </div>
            <div class="{{ $card }}">
                <p class="{{ $muted }}">Link attivi adesso</p>
                <p class="tabnum mt-1 text-3xl font-bold text-white">{{ \App\Services\SiteStats::int($o['active']) }}</p>
                <p class="{{ $muted }} mt-1">{{ \App\Services\SiteStats::int($o['uploading']) }} upload in corso · {{ \App\Services\SiteStats::bytes($o['stored_bytes']) }} su R2</p>
            </div>
        </section>
