<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Altri amministratori oltre al titolare (che resta nel .env).
 * Ognuno ha la sua password (hash) e il suo secondo fattore (cifrato con APP_KEY).
 * La password la sceglie la persona stessa da un link monouso: nessuno la conosce.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_users', function (Blueprint $table) {
            $table->id();
            $table->string('username', 40)->unique();
            $table->string('role', 20)->default('full');       // vedi config admin.roles
            $table->string('password_hash')->nullable();        // null finché non usa il link
            $table->text('totp_secret')->nullable();            // cifrato con APP_KEY
            $table->text('recovery_codes')->nullable();         // JSON di hash, si consumano
            $table->string('setup_token_hash', 64)->nullable()->unique();
            $table->timestamp('setup_expires_at')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->string('created_by', 100)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_users');
    }
};
