<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Visitatori diversi al giorno: vedi App\Services\VisitorCounter. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visitor_days', function (Blueprint $table) {
            $table->string('day', 10)->primary(); // 2026-12-22, ora italiana
            $table->unsignedInteger('visitors')->default(0);
            $table->string('salt', 64)->nullable(); // casuale, eliminato a fine giornata
        });

        // Solo per il giorno in corso: serve a non contare due volte lo stesso IP.
        Schema::create('visitor_hashes', function (Blueprint $table) {
            $table->string('day', 10);
            $table->string('hash', 64);
            $table->primary(['day', 'hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visitor_hashes');
        Schema::dropIfExists('visitor_days');
    }
};
