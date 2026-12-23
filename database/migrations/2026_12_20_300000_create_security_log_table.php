<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registro di sicurezza: IP in chiaro, data e tipo di evento. Solo per sicurezza e abusi,
 * cancellato in automatico dopo admin.security_log_days (30) giorni. Mai chiavi, nomi o contenuti.
 */
return new class extends Migration
{
    public function up(): void
    {
        // La tabella può essere già stata creata da App\Services\SecurityLog::ensureTable().
        if (Schema::hasTable('security_log')) {
            return;
        }

        Schema::create('security_log', function (Blueprint $table) {
            $table->id();
            $table->string('event', 32)->index();
            $table->string('ip', 45)->index();
            $table->uuid('transfer_uuid')->nullable()->index();
            $table->unsignedSmallInteger('status')->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_log');
    }
};
