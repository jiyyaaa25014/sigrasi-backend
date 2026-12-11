<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('arsip_dokumen_audit') && ! Schema::hasColumn('arsip_dokumen_audit', 'uploaded_by_id')) {
            Schema::table('arsip_dokumen_audit', function (Blueprint $table) {
                $table->foreignId('uploaded_by_id')->nullable()->constrained('users')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('arsip_dokumen_unit_kerja')) {
            Schema::create('arsip_dokumen_unit_kerja', function (Blueprint $table) {
                $table->foreignId('arsip_dokumen_audit_id')->constrained('arsip_dokumen_audit')->cascadeOnDelete();
                $table->foreignId('unit_kerja_id')->constrained('unit_kerja')->cascadeOnDelete();
                $table->primary(['arsip_dokumen_audit_id', 'unit_kerja_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('arsip_dokumen_unit_kerja');
        if (Schema::hasTable('arsip_dokumen_audit') && Schema::hasColumn('arsip_dokumen_audit', 'uploaded_by_id')) {
            Schema::table('arsip_dokumen_audit', function (Blueprint $table) {
                $table->dropConstrainedForeignId('uploaded_by_id');
            });
        }
    }
};
