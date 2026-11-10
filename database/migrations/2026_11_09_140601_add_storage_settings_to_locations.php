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
        Schema::table('locations', function (Blueprint $table) {
            $table->string('location_type', 12)->default('floor');
            $table->string('storage_zone', 50)->nullable();
            $table->foreignId('assigned_customer_id')->nullable()->constrained('customers')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_customer_id');
            $table->dropColumn(['location_type', 'storage_zone']);
        });
    }
};
