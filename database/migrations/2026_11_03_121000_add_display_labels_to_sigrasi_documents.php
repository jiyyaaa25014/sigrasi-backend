<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['temuan_audit', 'arsip_dokumen_audit'] as $tableName) {
            if (! Schema::hasColumn($tableName, 'pic_label')) {
                Schema::table($tableName, fn (Blueprint $table) => $table->string('pic_label')->nullable());
            }
        }

        if (! Schema::hasColumn('verifikasi_dokumen', 'pengunggah_label')) {
            Schema::table('verifikasi_dokumen', fn (Blueprint $table) => $table->string('pengunggah_label')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['temuan_audit', 'arsip_dokumen_audit'] as $tableName) {
            if (Schema::hasColumn($tableName, 'pic_label')) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn('pic_label'));
            }
        }

        if (Schema::hasColumn('verifikasi_dokumen', 'pengunggah_label')) {
            Schema::table('verifikasi_dokumen', fn (Blueprint $table) => $table->dropColumn('pengunggah_label'));
        }
    }
};
