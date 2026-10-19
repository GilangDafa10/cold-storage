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
        Schema::table('picks', function (Blueprint $table) {
            $table->timestamp('gateout_recorded_at')->nullable();
            $table->text('gateout_reason')->nullable();
            $table->index(['gateout_at', 'picked_at']);
        });
        Schema::table('settings', fn (Blueprint $table) => $table->unsignedInteger('gateout_warning_minutes')->default(120));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('picks', function (Blueprint $table) {
            $table->dropIndex(['gateout_at', 'picked_at']);
            $table->dropColumn(['gateout_recorded_at', 'gateout_reason']);
        });
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn('gateout_warning_minutes'));
    }
};
