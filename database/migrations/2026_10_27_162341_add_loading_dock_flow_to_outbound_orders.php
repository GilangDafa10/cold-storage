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
            Schema::table('outbound_orders', function (Blueprint $table) {
                $table->boolean('dock_finalization')->default(false);
                $table->uuid('dispatch_token')->nullable()->unique();
                $table->string('dispatch_payload_hash', 64)->nullable();
                $table->foreignId('dispatch_user_id')->nullable()->constrained('users')->nullOnDelete();
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            if (DB::table('outbound_orders')->where('dock_finalization', true)->exists()) {
                throw new RuntimeException('Masih ada outbound dengan finalisasi loading dock. Pertahankan penanda alur dan histori.');
            }
            Schema::table('outbound_orders', function (Blueprint $table) {
                $table->dropForeign(['dispatch_user_id']);
                $table->dropUnique(['dispatch_token']);
                $table->dropColumn(['dock_finalization', 'dispatch_token', 'dispatch_payload_hash', 'dispatch_user_id']);
            });
        });
    }
};
