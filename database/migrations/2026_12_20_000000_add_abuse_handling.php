<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gestione abusi (DSA "notice and action").
 *
 * - transfers.disabled_at / disabled_reason: link disattivato dal gestore o in automatico
 *   dopo più segnalazioni. La pagina risponde 410 e il download è bloccato.
 * - transfers.uploader_ip_hash: HMAC dell'IP di chi ha caricato il file (non l'IP in chiaro),
 *   serve solo a bloccare chi carica materiale illegale. Sparisce col record alla scadenza.
 * - abuse_reports: segnalazioni ricevute dal pulsante "Segnala".
 * - blocked_uploaders: IP (come HMAC) a cui è vietato caricare.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transfers', function (Blueprint $table) {
            $table->timestamp('disabled_at')->nullable()->after('completed_at');
            $table->string('disabled_reason', 255)->nullable()->after('disabled_at');
            $table->string('uploader_ip_hash', 64)->nullable()->index()->after('disabled_reason');
        });

        Schema::create('abuse_reports', function (Blueprint $table) {
            $table->id();
            // Niente foreign key: la segnalazione resta anche quando il transfer scade.
            $table->string('transfer_uuid', 36)->index();
            $table->string('reason', 32);
            $table->text('details')->nullable();
            $table->string('reporter_email')->nullable();
            $table->string('reporter_ip_hash', 64)->index();
            $table->string('status', 16)->default('open')->index(); // open | resolved
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['transfer_uuid', 'reporter_ip_hash']);
        });

        Schema::create('blocked_uploaders', function (Blueprint $table) {
            $table->id();
            $table->string('ip_hash', 64)->unique();
            $table->string('reason', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_uploaders');
        Schema::dropIfExists('abuse_reports');

        Schema::table('transfers', function (Blueprint $table) {
            $table->dropIndex(['uploader_ip_hash']);
            $table->dropColumn(['disabled_at', 'disabled_reason', 'uploader_ip_hash']);
        });
    }
};
