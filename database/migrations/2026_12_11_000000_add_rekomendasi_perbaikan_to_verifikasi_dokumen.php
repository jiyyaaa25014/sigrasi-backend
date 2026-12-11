<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('verifikasi_dokumen') && ! Schema::hasColumn('verifikasi_dokumen', 'rekomendasi_perbaikan')) {
            Schema::table('verifikasi_dokumen', function (Blueprint $table) {
                $table->text('rekomendasi_perbaikan')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('verifikasi_dokumen') && Schema::hasColumn('verifikasi_dokumen', 'rekomendasi_perbaikan')) {
            Schema::table('verifikasi_dokumen', function (Blueprint $table) {
                $table->dropColumn('rekomendasi_perbaikan');
            });
        }
    }
};
