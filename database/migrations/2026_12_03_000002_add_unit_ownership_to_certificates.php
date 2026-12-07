<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sertifikat_iso', 'unit_kerja_id')) {
            Schema::table('sertifikat_iso', fn (Blueprint $table) => $table->foreignId('unit_kerja_id')->nullable()->constrained('unit_kerja')->nullOnDelete());
        }

        if (! Schema::hasColumn('sertifikat_iso', 'uploaded_by')) {
            Schema::table('sertifikat_iso', fn (Blueprint $table) => $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sertifikat_iso', 'uploaded_by')) {
            Schema::table('sertifikat_iso', fn (Blueprint $table) => $table->dropConstrainedForeignId('uploaded_by'));
        }

        if (Schema::hasColumn('sertifikat_iso', 'unit_kerja_id')) {
            Schema::table('sertifikat_iso', fn (Blueprint $table) => $table->dropConstrainedForeignId('unit_kerja_id'));
        }
    }
};
