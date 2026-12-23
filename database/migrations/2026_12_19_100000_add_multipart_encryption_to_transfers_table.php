<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multipart upload (fino a 30 GB) + cifratura end-to-end lato client.
 *
 * - r2_upload_id: UploadId del multipart in corso (null quando completato).
 * - is_encrypted / chunk_size_bytes: servono al browser per decifrare a blocchi.
 * - encrypted_meta: nome e MIME cifrati con la chiave del transfer (il server non li vede).
 * - original_name / mime_type diventano opzionali: per i transfer cifrati restano null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transfers', function (Blueprint $table) {
            $table->string('r2_upload_id', 1024)->nullable()->after('object_key');
            $table->boolean('is_encrypted')->default(false)->after('mime_type');
            $table->unsignedInteger('chunk_size_bytes')->nullable()->after('is_encrypted');
            $table->unsignedInteger('parts_count')->nullable()->after('chunk_size_bytes');
            $table->text('encrypted_meta')->nullable()->after('parts_count');
        });

        Schema::table('transfers', function (Blueprint $table) {
            $table->string('original_name')->nullable()->change();
            $table->string('mime_type', 191)->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('transfers', function (Blueprint $table) {
            $table->dropColumn(['r2_upload_id', 'is_encrypted', 'chunk_size_bytes', 'parts_count', 'encrypted_meta']);
        });
    }
};
