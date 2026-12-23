<?php

namespace App\Console\Commands;

use App\Support\EnvFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Imposta (o cambia) la password dell'area admin.
 *
 *   php artisan app:admin-password             (chiede la nuova password)
 *   php artisan app:admin-password --generate  (ne genera una casuale e la mostra una volta)
 *
 * Scrive nel .env solo l'hash bcrypt (ADMIN_PASSWORD_HASH). Le sessioni admin aperte decadono.
 */
class AdminPassword extends Command
{
    protected $signature = 'app:admin-password
                            {--generate : Genera una password casuale}
                            {--username= : Cambia anche il nome utente (ADMIN_USERNAME)}';

    protected $description = 'Imposta la password dell\'area admin (salva solo l\'hash nel .env)';

    public function handle(): int
    {
        // Finisce nel .env: spazi, # o virgolette cambierebbero il valore letto. Stesse regole degli altri amministratori.
        $username = $this->option('username');
        if ($username !== null && ! preg_match('/^[a-z0-9._-]{3,40}$/iD', $username)) {
            $this->error('Nome utente non valido: da 3 a 40 caratteri, solo lettere, numeri, punto, trattino e trattino basso.');

            return self::FAILURE;
        }

        if ($this->option('generate')) {
            $password = Str::password(24, symbols: false);
        } else {
            $password = (string) $this->secret('Nuova password (almeno 12 caratteri)');
            if (mb_strlen($password) < 12) {
                $this->error('Password troppo corta: almeno 12 caratteri.');

                return self::FAILURE;
            }
            if ($password !== (string) $this->secret('Ripeti la password')) {
                $this->error('Le due password non coincidono.');

                return self::FAILURE;
            }
        }

        EnvFile::set('ADMIN_PASSWORD_HASH', Hash::make($password));
        if ($username !== null) {
            EnvFile::set('ADMIN_USERNAME', $username);
        }

        $this->call('config:clear');
        $this->info('Password admin aggiornata.');
        if ($this->option('generate')) {
            $this->warn("Password: {$password}  (salvala adesso, non verrà più mostrata)");
        }
        $this->line('Area admin: '.rtrim((string) config('app.url'), '/').'/'.config('admin.path').'/login');

        return self::SUCCESS;
    }
}
