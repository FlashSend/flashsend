<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Storico dei link cancellati per la pagina "Link" dell'admin: solo identificativo e date.
 * Nessun IP, nessun nome di file. Si cancella dopo filedrop.deleted_history_days giorni.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deleted_transfers', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->timestamp('uploaded_at')->nullable()->index();
            $table->timestamp('deleted_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deleted_transfers');
    }
};
