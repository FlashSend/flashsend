<?php

namespace App\Console\Commands;

use App\Services\Funnel;
use Illuminate\Console\Command;

class FunnelPurge extends Command
{
    protected $signature = 'app:funnel-purge {--force : Senza chiedere conferma}';

    protected $description = 'Cancella tutti i contatori dei passaggi sulla home (dati solo dell\'area admin)';

    public function handle(Funnel $funnel): int
    {
        if (! $this->option('force') && ! $this->confirm('Cancellare tutti i contatori dei passaggi?')) {
            return self::FAILURE;
        }
        $this->info('Righe eliminate: '.$funnel->purge());
        $this->line('Per spegnerli del tutto: ADMIN_FUNNEL=false nel .env, poi php artisan optimize.');

        return self::SUCCESS;
    }
}
