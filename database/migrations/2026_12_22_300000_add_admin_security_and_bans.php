<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Area admin: secondo fattore, registro delle azioni, ban con rete e scadenza,
 * esito delle segnalazioni, feedback letti. Traffico totale del sito per periodo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_two_factor', function (Blueprint $table) {
            $table->id();
            $table->text('secret');           // cifrato con APP_KEY
            $table->text('recovery_codes');   // JSON di hash, si consumano
            $table->timestamps();
        });

        Schema::create('admin_audit_log', function (Blueprint $table) {
            $table->id();
            $table->string('actor', 100);
            $table->string('ip', 45)->nullable(); // svuotato dopo SECURITY_LOG_DAYS
            $table->string('action', 40)->index();
            $table->string('target', 100)->nullable()->index();
            $table->string('outcome', 10)->default('ok'); // ok | refused | failed
            $table->text('details')->nullable();
            $table->timestamp('created_at')->index();
        });

        Schema::table('blocked_uploaders', function (Blueprint $table) {
            $table->string('network', 50)->nullable()->after('ip_hash'); // IP o CIDR in chiaro, null per i vecchi blocchi
            $table->timestamp('expires_at')->nullable()->index()->after('reason');
        });

        Schema::table('abuse_reports', function (Blueprint $table) {
            $table->string('resolution', 20)->nullable()->after('status'); // quarantined | deleted | false_positive | closed
        });

        Schema::table('feedback', function (Blueprint $table) {
            $table->timestamp('handled_at')->nullable()->after('context');
        });

        Schema::create('traffic_counters', function (Blueprint $table) {
            $table->string('period', 10)->primary(); // 2026-12-22 oppure 2026-12
            $table->unsignedBigInteger('upload_bytes')->default(0);
            $table->unsignedBigInteger('download_bytes')->default(0);
            $table->unsignedBigInteger('limit_override')->nullable(); // vale solo per questo periodo
            $table->unsignedInteger('resets')->default(0);
            $table->timestamp('refused_at')->nullable(); // prima richiesta rifiutata per il tetto
            $table->timestamp('created_at');
        });

        // Riporta i caricamenti di oggi dal vecchio contatore globale.
        $today = now(config('filedrop.quota_timezone'))->format('Y-m-d');
        $old = DB::table('upload_quotas')->where('key', $today.':global')->value('bytes');
        if ($old) {
            DB::table('traffic_counters')->insert([
                'period' => \App\Services\TrafficCap::period(), 'upload_bytes' => $old, 'created_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('feedback', fn (Blueprint $table) => $table->dropColumn('handled_at'));
        Schema::table('abuse_reports', fn (Blueprint $table) => $table->dropColumn('resolution'));
        Schema::table('blocked_uploaders', function (Blueprint $table) {
            $table->dropIndex(['expires_at']);
            $table->dropColumn(['network', 'expires_at']);
        });
        Schema::dropIfExists('traffic_counters');
        Schema::dropIfExists('admin_audit_log');
        Schema::dropIfExists('admin_two_factor');
    }
};
