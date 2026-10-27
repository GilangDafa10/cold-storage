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
        Schema::table('cages', function (Blueprint $table) {
            $table->foreignId('planned_location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->string('planned_location_code')->nullable();
            $table->uuid('intake_token')->nullable()->unique();
            $table->string('intake_payload_hash', 64)->nullable();
            $table->foreignId('intake_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['planned_location_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('cages')->whereNotNull('intake_token')->exists()) {
            throw new RuntimeException('Masih ada penerimaan dengan lokasi label. Pertahankan histori tujuan dan identitas penerimaan.');
        }
        Schema::table('cages', function (Blueprint $table) {
            $table->dropForeign(['planned_location_id']);
            $table->dropForeign(['intake_user_id']);
            $table->dropIndex(['planned_location_id', 'status']);
            $table->dropUnique(['intake_token']);
            $table->dropColumn(['planned_location_id', 'planned_location_code', 'intake_token', 'intake_payload_hash', 'intake_user_id']);
        });
    }
};
