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
        Schema::table('cage_assets', function (Blueprint $table) {
            $table->foreignId('owner_customer_id')->nullable()->constrained('customers')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cage_assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_customer_id');
        });
    }
};
