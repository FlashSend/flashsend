<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conservazione per le autorità: held_at dice da quando il file va tenuto,
 * held_object_key dove sta la copia cifrata che R2 non cancella alla scadenza.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transfers', function (Blueprint $table) {
            $table->timestamp('held_at')->nullable()->index()->after('disabled_reason');
            $table->string('held_object_key')->nullable()->after('held_at');
            $table->string('held_error')->nullable()->after('held_object_key');
        });
    }

    public function down(): void
    {
        Schema::table('transfers', function (Blueprint $table) {
            $table->dropIndex(['held_at']);
            $table->dropColumn(['held_at', 'held_object_key', 'held_error']);
        });
    }
};
