<?php

namespace App\Console\Commands;

use App\Support\EnvFile;
use Illuminate\Console\Command;

/** Rende questo computer l'installazione principale, l'unica che può cancellare file da R2. */
class SetPrimary extends Command
{
    protected $signature = 'app:set-primary';

    protected $description = 'Rende questo computer l\'unico che può cancellare file da R2 (da usare dopo uno spostamento del sito)';

    public function handle(): int
    {
        $host = (string) gethostname();
        EnvFile::set('FILEDROP_PRIMARY_HOST', $host);
        $this->call('config:clear');
        $this->info("Installazione principale: {$host}. Le altre copie del sito devono avere questo stesso valore nel .env.");

        return self::SUCCESS;
    }
}
