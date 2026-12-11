<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('temuan_audit')) {
            return;
        }

        $hasLocation = Schema::hasColumn('temuan_audit', 'lokasi_spesifik');
        $hasRecommendation = Schema::hasColumn('temuan_audit', 'rekomendasi_spi');

        if (! $hasLocation || ! $hasRecommendation) {
            Schema::table('temuan_audit', function (Blueprint $table) use ($hasLocation, $hasRecommendation) {
            if (! $hasLocation) {
                $table->string('lokasi_spesifik', 500)->nullable();
            }
            if (! $hasRecommendation) {
                $table->text('rekomendasi_spi')->nullable();
            }
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('temuan_audit')) {
            return;
        }

        $columns = array_values(array_filter(['lokasi_spesifik', 'rekomendasi_spi'], fn ($column) => Schema::hasColumn('temuan_audit', $column)));
        if ($columns) {
            Schema::table('temuan_audit', fn (Blueprint $table) => $table->dropColumn($columns));
        }
    }
};
