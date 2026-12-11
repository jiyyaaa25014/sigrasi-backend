<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('verifikasi_dokumen') && ! Schema::hasColumn('verifikasi_dokumen', 'due_date_revisi')) {
            Schema::table('verifikasi_dokumen', function (Blueprint $table) {
                $table->date('due_date_revisi')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('verifikasi_dokumen') && Schema::hasColumn('verifikasi_dokumen', 'due_date_revisi')) {
            Schema::table('verifikasi_dokumen', function (Blueprint $table) {
                $table->dropColumn('due_date_revisi');
            });
        }
    }
};
