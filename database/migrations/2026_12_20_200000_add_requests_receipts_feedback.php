<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Funzioni "per competere":
 *
 * - file_requests: link "chiedimi un file". Il server conserva solo il titolo cifrato
 *   (la chiave è nel link) e l'hash del token della casella del richiedente.
 * - transfers.request_uuid / wrapped_key: file caricato verso una richiesta; la chiave
 *   del file è avvolta con la chiave pubblica del richiedente (solo lui può aprirla).
 * - transfers.first_downloaded_at / last_downloaded_at: ricevuta di download per il mittente.
 * - feedback: 👍/👎 dopo l'upload, con commento facoltativo. Nessun IP, nessun legame col file.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_requests', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->text('encrypted_meta');                  // titolo, messaggio, nome del richiedente (cifrati)
            $table->string('owner_token_hash', 64);          // sha256 del token della casella
            $table->unsignedInteger('uploads_count')->default(0);
            $table->unsignedInteger('max_uploads');
            $table->string('creator_ip_hash', 64)->nullable()->index();
            $table->timestamp('expires_at')->index();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('transfers', function (Blueprint $table) {
            $table->uuid('request_uuid')->nullable()->index()->after('uuid');
            $table->text('wrapped_key')->nullable()->after('encrypted_meta');
            $table->timestamp('first_downloaded_at')->nullable()->after('download_count');
            $table->timestamp('last_downloaded_at')->nullable()->after('first_downloaded_at');
        });

        Schema::create('feedback', function (Blueprint $table) {
            $table->id();
            $table->boolean('positive');
            $table->text('comment')->nullable();
            $table->string('context', 16)->default('upload'); // upload | request
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback');

        Schema::table('transfers', function (Blueprint $table) {
            $table->dropIndex(['request_uuid']);
            $table->dropColumn(['request_uuid', 'wrapped_key', 'first_downloaded_at', 'last_downloaded_at']);
        });

        Schema::dropIfExists('file_requests');
    }
};
