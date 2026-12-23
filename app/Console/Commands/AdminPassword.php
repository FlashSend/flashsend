<?php

namespace App\Console\Commands;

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

        $env = [
            'ADMIN_PASSWORD_HASH' => "'".Hash::make($password)."'",
        ];
        if ($username = $this->option('username')) {
            $env['ADMIN_USERNAME'] = $username;
        }

        $path = $this->laravel->environmentFilePath();
        $content = is_file($path) ? (string) file_get_contents($path) : '';
        foreach ($env as $key => $value) {
            $line = "{$key}={$value}";
            $content = preg_match("/^{$key}=.*$/m", $content)
                ? preg_replace_callback("/^{$key}=.*$/m", fn () => $line, $content)
                : rtrim($content)."\n{$line}\n";
        }
        file_put_contents($path, $content);

        $this->call('config:clear');
        $this->info('Password admin aggiornata.');
        if ($this->option('generate')) {
            $this->warn("Password: {$password}  (salvala adesso, non verrà più mostrata)");
        }
        $this->line('Area admin: '.rtrim((string) config('app.url'), '/').'/'.config('admin.path').'/login');

        return self::SUCCESS;
    }
}
