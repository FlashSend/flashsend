<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfers', function (Blueprint $table) {
            // UUID come chiave primaria e chiave di route (/t/{uuid}):
            // non enumerabile, a differenza di un id auto-incrementale.
            $table->uuid('uuid')->primary();

            $table->string('original_name');
            $table->string('object_key')->unique();          // chiave dell'oggetto su R2
            $table->unsignedBigInteger('size_bytes');
            $table->string('mime_type', 191)->default('application/octet-stream');

            $table->string('password_hash')->nullable();     // bcrypt/argon, null = link pubblico
            $table->string('upload_token_hash', 64);         // sha256 del token che autorizza complete/cancel

            $table->string('status', 16)->default('pending')->index(); // pending | ready
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->index();

            $table->unsignedInteger('download_count')->default(0);
            $table->unsignedInteger('max_downloads')->nullable(); // null = illimitati

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transfers');
    }
};
