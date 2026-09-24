<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Revisi P2-4 (spek 3): login dengan username + password. Username diisi
// dari bagian sebelum "@" pada email (huruf kecil, karakter selain
// a-z 0-9 . _ - dibuang; bentrok diberi akhiran angka) supaya akun existing
// tidak terkunci. Email jadi opsional (tidak lagi dipakai login).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique()->after('name');
        });

        $taken = [];
        foreach (DB::table('users')->orderBy('id')->get(['id', 'email']) as $user) {
            $base = strtolower(explode('@', (string) $user->email)[0]);
            $base = preg_replace('/[^a-z0-9._-]/', '', $base) ?: 'user'.$user->id;
            $name = $base;
            for ($i = 2; isset($taken[$name]); $i++) {
                $name = $base.$i;
            }
            $taken[$name] = true;
            DB::table('users')->where('id', $user->id)->update(['username' => $name]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable(false)->change();
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable(false)->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
