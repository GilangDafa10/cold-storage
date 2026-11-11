<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('putaway_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('event_id')->unique();
            $table->foreignId('cage_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('device_id');
            $table->string('payload_hash', 64);
            $table->timestamp('occurred_at');
            $table->json('receipt');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('putaway_events');
    }
};
