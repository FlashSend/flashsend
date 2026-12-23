<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Avvisi su Telegram per il titolare (App\Services\Admin\TelegramAlerts): al massimo una riga. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_alerts', function (Blueprint $table) {
            $table->id();
            $table->text('settings');                    // JSON cifrato con APP_KEY: token del bot e chat
            $table->timestamp('last_sent_at')->nullable();
            $table->string('last_error')->nullable();    // null = l'ultimo invio è riuscito
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_alerts');
    }
};
