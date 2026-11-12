<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->unsignedInteger('speed_history_days')->default(90);
            $table->decimal('speed_fast_monthly', 8, 2)->default(4);
            $table->decimal('speed_slow_monthly', 8, 2)->default(1);
            $table->unsignedInteger('speed_fast_days')->default(30);
            $table->unsignedInteger('speed_slow_days')->default(90);
        });
    }

    public function down(): void
    {
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn([
            'speed_history_days', 'speed_fast_monthly', 'speed_slow_monthly', 'speed_fast_days', 'speed_slow_days',
        ]));
    }
};
