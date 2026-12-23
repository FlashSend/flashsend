<?php

namespace App\Console\Commands;

use App\Services\Admin\TwoFactor;
use App\Support\EnvFile;
use Illuminate\Console\Command;

/**
 * Secondo fattore dell'area admin. Si attiva dal sito al primo accesso; questo comando serve
 * se perdi il telefono e i codici di recupero:
 *
 *   php artisan app:admin-totp          mostra lo stato
 *   php artisan app:admin-totp --off    lo toglie: al prossimo accesso basta la password e il
 *                                       sito chiede subito di attivarne uno nuovo
 */
class AdminTotp extends Command
{
    protected $signature = 'app:admin-totp {--off : Toglie il secondo fattore, da riattivare al prossimo accesso}';

    protected $description = 'Stato e ripristino del secondo fattore dell\'area admin';

    public function handle(TwoFactor $twoFactor): int
    {
        if (! $this->option('off')) {
            $this->info(TwoFactor::enabled()
                ? 'Secondo fattore attivo. Codici di recupero rimasti: '.$twoFactor->recoveryCodesLeft().'.'
                : 'Secondo fattore non attivo: si attiva dal sito al prossimo accesso all\'area admin.');

            return self::SUCCESS;
        }

        $twoFactor->disable();
        if (trim((string) config('admin.totp_secret')) !== '') {
            EnvFile::set('ADMIN_TOTP_SECRET', '');
            $this->call('config:clear');
        }
        $this->info('Secondo fattore tolto. Accedi subito all\'area admin per attivarne uno nuovo.');

        return self::SUCCESS;
    }
}
