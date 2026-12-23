<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Token di download derivato dalla chiave (audit 2026-12-20, B2): senza il link completo
 * non si consumano i download limitati. Nullable: i transfer esistenti non lo hanno.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transfers', function (Blueprint $table) {
            $table->string('download_token_hash', 64)->nullable()->after('upload_token_hash');
        });
    }

    public function down(): void
    {
        Schema::table('transfers', function (Blueprint $table) {
            $table->dropColumn('download_token_hash');
        });
    }
};
