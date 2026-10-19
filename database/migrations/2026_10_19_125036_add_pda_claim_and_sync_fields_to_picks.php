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
            $table->uuid('pda_device_id')->nullable()->index();
            $table->foreignId('pda_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->uuid('pda_claim_token')->nullable();
            $table->timestamp('pda_claimed_at')->nullable();
            $table->char('pda_snapshot_hash', 64)->nullable();
            $table->uuid('pda_event_id')->nullable()->unique();
            $table->char('pda_payload_hash', 64)->nullable();
            $table->timestamp('pda_recorded_at')->nullable();
            $table->text('pda_release_reason')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('picks', function (Blueprint $table) {
            $table->dropForeign(['pda_user_id']);
            $table->dropUnique(['pda_event_id']);
            $table->dropIndex(['pda_device_id']);
            $table->dropColumn(['pda_device_id', 'pda_user_id', 'pda_claim_token', 'pda_claimed_at', 'pda_snapshot_hash', 'pda_event_id', 'pda_payload_hash', 'pda_recorded_at', 'pda_release_reason']);
        });
    }
};
