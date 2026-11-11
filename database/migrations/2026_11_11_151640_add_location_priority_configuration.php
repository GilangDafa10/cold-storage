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
        Schema::table('products', function (Blueprint $table) {
            $table->string('storage_category', 30)->nullable();
            $table->string('halal_status', 20)->default('unknown');
        });
        Schema::table('customers', fn (Blueprint $table) => $table->string('outbound_speed', 20)->nullable());
        Schema::table('settings', function (Blueprint $table) {
            $table->unsignedInteger('large_lot_min_cages')->nullable();
            $table->json('room_storage_rules')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn(['large_lot_min_cages', 'room_storage_rules']));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('outbound_speed'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['storage_category', 'halal_status']));
    }
};
