<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'username')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('username', 100)->nullable()->unique();
            });
        }

        foreach (DB::table('users')->whereNull('username')->get(['id', 'email']) as $user) {
            $base = strtolower((string) strstr($user->email, '@', true));
            $username = preg_replace('/[^a-z0-9_-]/', '', $base) ?: 'user';
            if (DB::table('users')->where('username', $username)->exists()) {
                $username .= '-'.$user->id;
            }
            DB::table('users')->where('id', $user->id)->update(['username' => $username]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'username')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique(['username']);
                $table->dropColumn('username');
            });
        }
    }
};
