<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pick_issues', function (Blueprint $table) {
            $table->id();
            $table->uuid('event_id')->unique();
            $table->string('payload_hash', 64);
            $table->foreignId('pick_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cage_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('cage_code');
            $table->string('order_no');
            $table->uuid('device_id');
            $table->text('reason');
            $table->timestamp('occurred_at');
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('resolution')->nullable();
            $table->timestamps();
            $table->index(['pick_id', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pick_issues');
    }
};
