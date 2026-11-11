<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbound_orders', function (Blueprint $table) {
            $table->string('truck_plate', 50)->nullable();
            $table->string('customer_delivery_note_no')->nullable();
        });
        Schema::table('settings', fn (Blueprint $table) => $table->boolean('validate_container_numbers')->default(true));
    }

    public function down(): void
    {
        Schema::table('inbound_orders', fn (Blueprint $table) => $table->dropColumn(['truck_plate', 'customer_delivery_note_no']));
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn('validate_container_numbers'));
    }
};
