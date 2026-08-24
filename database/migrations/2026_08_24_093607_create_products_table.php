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
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('kode');
            $table->string('deskripsi');
            $table->string('brand')->nullable();
            $table->string('tipe')->nullable();
            $table->decimal('berat_per_dus', 10, 2)->nullable();
            $table->string('uom')->default('dus');
            $table->timestamps();

            // SKU code unik per customer, bukan global (dua customer boleh punya kode sama)
            $table->unique(['customer_id', 'kode']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
