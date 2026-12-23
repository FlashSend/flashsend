<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Contatori temporanei dei passaggi sulla home: vedi App\Services\Funnel. Solo totali per giorno. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('funnel_days', function (Blueprint $table) {
            $table->string('day', 10); // 2026-12-23, ora italiana
            $table->string('step', 20);
            $table->unsignedInteger('total')->default(0);
            $table->primary(['day', 'step']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('funnel_days');
    }
};
