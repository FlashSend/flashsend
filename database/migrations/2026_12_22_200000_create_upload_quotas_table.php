<?php

use App\Support\LinkKey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Limiti giornalieri in una tabella dedicata, così prenotazione e controllo del tetto sono
 * una sola istruzione SQL. Riporta i contatori di oggi, che erano nella cache.
 * Toglie inoltre eventuali chiavi incollate in passato in segnalazioni e feedback.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('upload_quotas', function (Blueprint $table) {
            $table->string('key', 120)->primary();
            $table->unsignedBigInteger('bytes')->default(0);
            $table->timestamp('created_at')->index();
        });

        if (config('cache.default') === 'database') {
            $day = now(config('filedrop.quota_timezone'))->format('Y-m-d');
            foreach (DB::table('cache')->where('key', 'like', "%upload-quota:{$day}:%")->get() as $row) {
                DB::table('upload_quotas')->insertOrIgnore([
                    'key' => substr($row->key, strpos($row->key, 'upload-quota:') + strlen('upload-quota:')),
                    'bytes' => max(0, (int) @unserialize($row->value, ['allowed_classes' => false])),
                    'created_at' => now(),
                ]);
            }
        }

        foreach (['abuse_reports' => 'details', 'feedback' => 'comment'] as $table => $column) {
            foreach (DB::table($table)->whereNotNull($column)->get(['id', $column]) as $row) {
                $clean = LinkKey::strip($row->$column);
                if ($clean !== $row->$column) {
                    DB::table($table)->where('id', $row->id)->update([$column => $clean]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('upload_quotas');
    }
};
