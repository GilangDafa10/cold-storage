<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->string('quick_load_state', 8)->nullable();
            $table->index(['dispatch_user_id', 'quick_load_state']);
        });
        Schema::table('picks', function (Blueprint $table) {
            $table->uuid('quick_load_token')->nullable()->unique();
            $table->string('quick_load_hash', 64)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('outbound_orders')->whereNotNull('quick_load_state')->exists()) {
            throw new RuntimeException('Pertahankan status muatan dan riwayat permintaan cage pada Outbound Cepat.');
        }
        Schema::table('picks', function (Blueprint $table) {
            $table->dropUnique(['quick_load_token']);
            $table->dropColumn(['quick_load_token', 'quick_load_hash']);
        });
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->dropIndex(['dispatch_user_id', 'quick_load_state']);
            $table->dropColumn('quick_load_state');
        });
    }
};
