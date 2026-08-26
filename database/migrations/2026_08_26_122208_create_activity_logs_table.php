<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Skema persis sesuai prd.md §7: activity_logs (id, user_id, aksi,
     * tabel, record_id, waktu) — "log aktivitas (siapa input/scan apa,
     * kapan)", prd.md §3.1/§2. Sengaja tidak dites (append-only, tidak
     * pernah di-update) — `$timestamps = false` di model, `waktu` yang
     * jadi kolom waktu satu-satunya (bukan created_at/updated_at Eloquent
     * standar), supaya kolomnya persis seperti yang diminta prd.md, bukan
     * ditambah-tambahi sendiri.
     *
     * `record_id` sengaja BUKAN foreign key ke tabel tertentu (tidak bisa
     * constrained() ke satu tabel karena `tabel` berbeda-beda per baris,
     * mis. "cages" atau "locations") — konsisten dengan pola sama di
     * `stock_movements.ref_id` (ref_type + ref_id, juga tidak di-FK).
     */
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('aksi');
            $table->string('tabel');
            $table->unsignedBigInteger('record_id');
            $table->timestamp('waktu');

            $table->index(['tabel', 'record_id']);
            $table->index('waktu');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
