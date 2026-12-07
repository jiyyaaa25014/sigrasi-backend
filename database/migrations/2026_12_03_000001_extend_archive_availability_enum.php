<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TYPE status_ketersediaan ADD VALUE IF NOT EXISTS 'Perlu Diperbarui'");
        DB::statement("ALTER TYPE status_ketersediaan ADD VALUE IF NOT EXISTS 'Belum Tersedia'");
    }

    public function down(): void
    {
        // PostgreSQL enum values are kept on rollback to avoid rewriting existing rows.
    }
};
