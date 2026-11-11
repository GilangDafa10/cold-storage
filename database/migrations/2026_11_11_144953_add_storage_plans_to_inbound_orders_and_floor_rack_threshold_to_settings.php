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
        Schema::table('settings', fn (Blueprint $table) => $table->unsignedInteger('floor_rack_threshold')->default(3));
        Schema::table('inbound_orders', fn (Blueprint $table) => $table->json('storage_plans')->nullable());
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inbound_orders', fn (Blueprint $table) => $table->dropColumn('storage_plans'));
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn('floor_rack_threshold'));
    }
};
