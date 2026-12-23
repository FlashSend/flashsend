<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Più conteggi (o somme) con condizioni diverse sulla stessa tabella, in una sola query.
 * SUM(CASE WHEN … THEN … ELSE 0 END) funziona allo stesso modo su SQLite, MySQL e PostgreSQL.
 */
final class ConditionalTotals
{
    /**
     * Condizioni e colonne finiscono nell'SQL così come sono: solo testo scritto nel codice, i valori vanno in $bindings.
     *
     * @param  array<string, array{0:string, 1:array<int, mixed>, 2?:string}>  $totals  nome => [condizione, valori, colonna da sommare]
     * @return array<string, int>
     */
    public static function of(Builder $query, array $totals): array
    {
        $select = [];
        $bindings = [];
        foreach (array_values($totals) as $i => $total) {
            $select[] = 'SUM(CASE WHEN '.$total[0].' THEN '.($total[2] ?? '1')." ELSE 0 END) AS t{$i}";
            array_push($bindings, ...$total[1]);
        }

        $row = (array) $query->toBase()->selectRaw(implode(', ', $select), $bindings)->first();

        // Senza righe SUM vale NULL.
        return array_combine(array_keys($totals), array_map(fn (int $i) => (int) ($row["t{$i}"] ?? 0), array_keys(array_values($totals))));
    }
}
