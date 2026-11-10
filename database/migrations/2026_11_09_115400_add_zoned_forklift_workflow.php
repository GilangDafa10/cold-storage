<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('forklift_zone', 12)->nullable());
        Schema::table('outbound_orders', fn (Blueprint $t) => $t->boolean('zoned_workflow')->default(false));
        Schema::table('picks', function (Blueprint $t) {
            $t->timestamp('room_prepared_at')->nullable();
            $t->foreignId('room_prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('source_location_code')->nullable();
            $t->unsignedInteger('source_level')->nullable();
        });
        Schema::table('cages', function (Blueprint $t) {
            $t->timestamp('in_transit_at')->nullable();
            $t->foreignId('putaway_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->uuid('putaway_claim_token')->nullable();
            $t->timestamp('putaway_claimed_at')->nullable();
        });
        Schema::create('forklift_events', function (Blueprint $t) {
            $t->id();
            $t->uuid('event_id')->unique();
            $t->foreignId('pick_id')->constrained('picks')->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->uuid('device_id');
            $t->string('operation', 24);
            $t->string('payload_hash', 64);
            $t->json('receipt');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forklift_events');
        Schema::table('cages', function (Blueprint $t) {
            $t->dropConstrainedForeignId('putaway_user_id');
            $t->dropColumn(['in_transit_at', 'putaway_claim_token', 'putaway_claimed_at']);
        });
        Schema::table('picks', function (Blueprint $t) {
            $t->dropConstrainedForeignId('room_prepared_by');
            $t->dropColumn(['room_prepared_at', 'source_location_code', 'source_level']);
        });
        Schema::table('outbound_orders', fn (Blueprint $t) => $t->dropColumn('zoned_workflow'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('forklift_zone'));
    }
};
