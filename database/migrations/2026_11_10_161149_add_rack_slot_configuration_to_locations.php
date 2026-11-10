<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->string('rack_code', 1)->nullable();
            $table->unsignedInteger('rack_column')->nullable();
            $table->unsignedInteger('rack_level')->nullable();
            $table->decimal('max_weight_kg', 10, 2)->nullable();
            $table->unique(['chamber', 'rack_code', 'rack_column', 'rack_level'], 'locations_rack_slot_unique');
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropUnique('locations_rack_slot_unique');
            $table->dropColumn(['rack_code', 'rack_column', 'rack_level', 'max_weight_kg']);
        });
    }
};
