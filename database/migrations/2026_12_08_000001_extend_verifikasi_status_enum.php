<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("ALTER TYPE status_verifikasi ADD VALUE IF NOT EXISTS 'Approved'");
        DB::statement("ALTER TYPE status_verifikasi ADD VALUE IF NOT EXISTS 'Revisi / Ditolak'");
    }

    public function down(): void
    {
        // PostgreSQL enum values are intentionally retained on rollback to avoid
        // invalidating existing verification records.
    }
};
