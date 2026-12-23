<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Contatori anonimi dei passaggi sulla home, visibili solo nell'area admin (temporanei).
 * Servono a capire dove si ferma chi apre il sito senza inviare nulla.
 *
 * Si salva solo un totale per giorno e passaggio: niente IP, identificativi o cookie, niente che
 * leghi tra loro i passaggi di una persona, mai chiave, nome o dimensione dei file.
 * Si spengono del tutto con ADMIN_FUNNEL=false; i dati si cancellano dall'admin o con app:funnel-purge.
 */
class Funnel
{
    /** Passaggi ammessi, nell'ordine dell'imbuto. Gli ultimi due sono problemi, non passaggi. */
    public const STEPS = [
        'view' => 'Home aperta',
        'file_chosen' => 'File scelto',
        'captcha_loaded' => 'Anti-bot caricato',
        'captcha_passed' => 'Anti-bot superato',
        'upload_started' => 'Invio partito',
        'upload_done' => 'Invio completato',
        'link_copied' => 'Link copiato o condiviso',
        'captcha_failed' => 'Anti-bot non caricato o in errore',
        'upload_error' => 'Errore durante l\'invio',
    ];

    public const PROBLEMS = ['captcha_failed', 'upload_error'];

    public static function enabled(): bool
    {
        return (bool) config('admin.funnel', true);
    }

    /** Indirizzo a cui la home manda i passaggi, o null: spenti, oppure è un amministratore collegato. */
    public static function endpointFor(Request $request): ?string
    {
        if (! self::enabled() || ($request->hasSession() && $request->session()->has('admin.user'))) {
            return null;
        }

        return route('api.funnel');
    }

    /** Conta il passaggio se la richiesta viene dalla nostra pagina. Non lancia mai eccezioni. */
    public function record(Request $request, string $step): void
    {
        if (! array_key_exists($step, self::STEPS) || ! $this->fromOurPage($request)) {
            return;
        }

        $agent = trim((string) $request->userAgent());
        if ($agent === '' || preg_match(VisitorCounter::BOTS, $agent)) {
            return;
        }

        try {
            $row = ['day' => SiteStats::day(), 'step' => $step];
            DB::table('funnel_days')->insertOrIgnore($row + ['total' => 0]);
            DB::table('funnel_days')->where($row)->increment('total');
        } catch (\Throwable $e) {
            Log::warning('Passaggi: contatore non aggiornato', ['error' => $e::class]);
        }
    }

    /** Solo la nostra origine: Sec-Fetch-Site se il browser lo manda, altrimenti Origin. */
    public function fromOurPage(Request $request): bool
    {
        $site = $request->headers->get('Sec-Fetch-Site');
        if ($site !== null) {
            return $site === 'same-origin';
        }

        $origin = $request->headers->get('Origin');

        return $origin !== null && rtrim($origin, '/') === $request->getSchemeAndHttpHost();
    }

    /**
     * Totali del periodo e serie per giorno.
     *
     * @return array{totals: array<string,int>, daily: array<string, array<string,int>>}
     */
    public function report(int $days): array
    {
        $today = now(SiteStats::timezone())->startOfDay();
        $daily = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $daily[$today->copy()->subDays($i)->format('Y-m-d')] = array_fill_keys(array_keys(self::STEPS), 0);
        }
        $totals = array_fill_keys(array_keys(self::STEPS), 0);

        if (Schema::hasTable('funnel_days')) {
            $rows = DB::table('funnel_days')->where('day', '>=', array_key_first($daily))->get();
            foreach ($rows as $r) {
                if (isset($daily[$r->day][$r->step])) {
                    $daily[$r->day][$r->step] = (int) $r->total;
                    $totals[$r->step] += (int) $r->total;
                }
            }
        }

        return ['totals' => $totals, 'daily' => $daily];
    }

    public function since(): ?string
    {
        return Schema::hasTable('funnel_days') ? DB::table('funnel_days')->min('day') : null;
    }

    /** Cancella tutti i dati dei passaggi. @return int righe eliminate */
    public function purge(): int
    {
        return Schema::hasTable('funnel_days') ? DB::table('funnel_days')->delete() : 0;
    }
}
