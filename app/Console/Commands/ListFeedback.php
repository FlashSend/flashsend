<?php

namespace App\Console\Commands;

use App\Models\Feedback;
use Illuminate\Console\Command;

/** Mostra i feedback 👍/👎 lasciati dopo l'upload. */
class ListFeedback extends Command
{
    protected $signature = 'app:feedback
                            {--days=30 : Solo gli ultimi N giorni}
                            {--only-comments : Solo quelli con un commento}';

    protected $description = 'Mostra i feedback anonimi lasciati dopo l\'upload';

    public function handle(): int
    {
        $query = Feedback::query()->where('created_at', '>=', now()->subDays((int) $this->option('days')));

        $up = (clone $query)->where('positive', true)->count();
        $down = (clone $query)->where('positive', false)->count();
        $total = $up + $down;

        $this->info(sprintf(
            'Ultimi %d giorni: %d feedback, %d 👍 e %d 👎%s',
            (int) $this->option('days'), $total, $up, $down,
            $total ? sprintf(' (%d%% positivi)', round($up * 100 / $total)) : '',
        ));

        if ($this->option('only-comments')) {
            $query->whereNotNull('comment');
        }

        $rows = $query->latest()->limit(200)->get()->map(fn (Feedback $f) => [
            $f->created_at->timezone('Europe/Rome')->format('d/m H:i'),
            $f->positive ? '👍' : '👎',
            $f->context,
            $f->comment ?? '',
        ]);

        if ($rows->isNotEmpty()) {
            $this->table(['Quando', 'Voto', 'Dove', 'Commento'], $rows);
        }

        return self::SUCCESS;
    }
}
