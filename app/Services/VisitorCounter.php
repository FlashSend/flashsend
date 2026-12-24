<?php

namespace App\Services;

use App\Support\ClientIp;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Visitatori del sito: ogni giorno (ora italiana) un IP conta una volta sola.
 *
 * Privacy: l'IP non viene salvato. Resta il suo HMAC con un sale casuale diverso ogni giorno;
 * a giornata finita prune() elimina sale e hash e rimane solo il numero. Per questo chi torna
 * in un altro giorno conta di nuovo: i totali su più giorni sono somme dei singoli giorni.
 */
class VisitorCounter
{
    /** Pagine pubbliche che contano come visita (niente API, file statici, /health o area admin). */
    private const PAGES = ['home', 'transfers.show', 'transfers.receipt', 'requests.*', 'security', 'project', 'legal.*', 'seo.*'];

    /** Bot, anteprime dei link nelle chat, monitoraggi e client non interattivi (usato anche da Funnel). */
    public const BOTS = '~(?<!cu)bot\b|(?<!cu)bot[/_-]|crawl|spider|slurp|preview|facebookexternalhit|facebookcatalog|meta-external|whatsapp|embedly|monitor|uptime|pingdom|lighthouse|headless|phantomjs|curl/|wget/|python|httpx|go-http|java/|okhttp|axios|node-fetch|undici|libwww|scrapy|scan|^mozilla/5\.0$~i';

    /** Registra la visita se la risposta è una pagina pubblica. Non lancia mai eccezioni: il sito viene prima delle statistiche. */
    public function record(Request $request, Response $response): void
    {
        if (! $this->isVisit($request, $response)) {
            return;
        }

        try {
            $this->count((string) $request->ip());
        } catch (\Throwable $e) {
            // Solo il tipo di errore: il messaggio di una query può contenere i valori.
            Log::warning('Visitatori: contatore non aggiornato', ['error' => $e::class]);
        }
    }

    private function isVisit(Request $request, Response $response): bool
    {
        $agent = trim((string) $request->userAgent());

        return $request->isMethod('GET')
            && $response->getStatusCode() === 200
            && $request->routeIs(...self::PAGES)
            && $request->ip() !== null
            && $agent !== '' && ! preg_match(self::BOTS, $agent)
            // Pagine caricate in anticipo dal browser, non aperte da una persona.
            && ! str_contains(strtolower($request->header('Sec-Purpose', '').$request->header('Purpose', '')), 'prefetch');
    }

    private function count(string $ip): void
    {
        $day = SiteStats::day();
        $salt = DB::table('visitor_days')->where('day', $day)->value('salt');
        if ($salt === null) {
            DB::table('visitor_days')->insertOrIgnore(['day' => $day, 'salt' => bin2hex(random_bytes(32))]);
            $salt = DB::table('visitor_days')->where('day', $day)->value('salt'); // vince la prima richiesta
        }

        $row = ['day' => $day, 'hash' => hash_hmac('sha256', ClientIp::bucket($ip), (string) $salt)];
        if (DB::table('visitor_hashes')->where($row)->exists()) {
            return; // caso più frequente: nessuna scrittura
        }

        DB::transaction(function () use ($row, $day) {
            if (DB::table('visitor_hashes')->insertOrIgnore($row) === 1) {
                DB::table('visitor_days')->where('day', $day)->increment('visitors');
            }
        });
    }

    /** Elimina sale e hash dei giorni finiti: restano solo i totali. */
    public function prune(): void
    {
        $today = SiteStats::day();
        DB::table('visitor_hashes')->where('day', '<', $today)->delete();
        DB::table('visitor_days')->where('day', '<', $today)->whereNotNull('salt')->update(['salt' => null]);
    }

    /** @return array<string, int> visitatori per giorno, il più vecchio per primo */
    public function daily(int $days): array
    {
        $today = now(SiteStats::timezone())->startOfDay();
        $series = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $series[$today->copy()->subDays($i)->format('Y-m-d')] = 0;
        }

        $saved = DB::table('visitor_days')->where('day', '>=', array_key_first($series))->pluck('visitors', 'day');
        foreach ($saved as $day => $visitors) {
            if (isset($series[$day])) {
                $series[$day] = (int) $visitors;
            }
        }

        return $series;
    }

    /** @return array{today: int, last30: int, total: int, since: ?Carbon} */
    public function summary(): array
    {
        $month = $this->daily(30);
        $since = DB::table('visitor_days')->min('day');

        return [
            'today' => end($month),
            'last30' => array_sum($month),
            'total' => (int) DB::table('visitor_days')->sum('visitors'),
            'since' => $since ? Carbon::parse($since) : null,
        ];
    }
}
