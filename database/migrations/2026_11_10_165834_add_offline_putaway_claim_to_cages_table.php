<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cages', function (Blueprint $table) {
            $table->uuid('putaway_device_id')->nullable();
            $table->string('putaway_snapshot_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cages', fn (Blueprint $table) => $table->dropColumn(['putaway_device_id', 'putaway_snapshot_hash']));
    }
};
