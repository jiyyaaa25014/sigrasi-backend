<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'is_active')) {
            Schema::table('users', fn (Blueprint $table) => $table->boolean('is_active')->default(true));
        }

        if (Schema::hasTable('unit_kerja') && ! Schema::hasColumn('unit_kerja', 'kepala_unit')) {
            Schema::table('unit_kerja', fn (Blueprint $table) => $table->string('kepala_unit')->nullable());
        }

        if (Schema::hasTable('temuan_audit') && ! Schema::hasColumn('temuan_audit', 'tanggal_verifikasi')) {
            Schema::table('temuan_audit', fn (Blueprint $table) => $table->date('tanggal_verifikasi')->nullable());
        }

        if (! Schema::hasTable('activity_logs')) {
            Schema::create('activity_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('action');
                $table->string('object');
                $table->text('detail')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('sigrasi_notifications')) {
            Schema::create('sigrasi_notifications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('title');
                $table->text('detail');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'read_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sigrasi_notifications');
        Schema::dropIfExists('activity_logs');

        if (Schema::hasColumn('users', 'is_active')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_active'));
        }

        if (Schema::hasColumn('unit_kerja', 'kepala_unit')) {
            Schema::table('unit_kerja', fn (Blueprint $table) => $table->dropColumn('kepala_unit'));
        }

        if (Schema::hasColumn('temuan_audit', 'tanggal_verifikasi')) {
            Schema::table('temuan_audit', fn (Blueprint $table) => $table->dropColumn('tanggal_verifikasi'));
        }
    }
};
