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
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('pda_device_id')->nullable();
            $table->timestamp('pda_device_bound_at')->nullable();
            $table->unsignedInteger('pda_binding_version')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['pda_device_id', 'pda_device_bound_at', 'pda_binding_version']);
        });
    }
};
