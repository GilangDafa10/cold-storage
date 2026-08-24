<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            // kode = kunci lookup barcode scan putaway, wajib unik
            $table->string('kode')->unique();
            $table->string('chamber');
            $table->string('baris')->nullable();
            $table->string('level')->nullable();
            // default kapasitas 1 cage/lokasi kecuali dikonfigurasi lain (AGENTS-developer-A.md §4.7)
            $table->unsignedInteger('kapasitas')->default(1);
            $table->string('status')->default('aktif');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};
