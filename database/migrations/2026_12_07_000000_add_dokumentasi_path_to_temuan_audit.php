<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('temuan_audit') && ! Schema::hasColumn('temuan_audit', 'dokumentasi_path')) {
            Schema::table('temuan_audit', function (Blueprint $table) {
                $table->string('dokumentasi_path')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('temuan_audit') && Schema::hasColumn('temuan_audit', 'dokumentasi_path')) {
            Schema::table('temuan_audit', function (Blueprint $table) {
                $table->dropColumn('dokumentasi_path');
            });
        }
    }
};
