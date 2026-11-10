<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->string('block', 1)->nullable();
            $table->unsignedInteger('position_number')->nullable();
            $table->unsignedInteger('lane')->nullable();
            $table->unsignedInteger('depth')->nullable();
            $table->unique(['chamber', 'block', 'lane', 'depth'], 'locations_lane_position_unique');
            $table->unique(['chamber', 'block', 'position_number'], 'locations_block_number_unique');
        });
        Schema::table('settings', function (Blueprint $table) {
            $table->decimal('inbound_weight_tolerance_percent', 5, 2)->default(10);
        });
        Schema::table('cages', function (Blueprint $table) {
            $table->text('inbound_weight_variance_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cages', fn (Blueprint $table) => $table->dropColumn('inbound_weight_variance_reason'));
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn('inbound_weight_tolerance_percent'));
        Schema::table('locations', function (Blueprint $table) {
            $table->dropUnique('locations_lane_position_unique');
            $table->dropUnique('locations_block_number_unique');
            $table->dropColumn(['block', 'position_number', 'lane', 'depth']);
        });
    }
};
