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
        Schema::table('settings', fn (Blueprint $table) => $table->unsignedSmallInteger('fifo_tolerance_days')->default(7));
        // Replace the previous weekly default without rewriting historical picks.
        DB::table('customers')->where('fifo_mode', 'calendar_week')->update(['fifo_mode' => 'arrival_window']);
        DB::table('products')->where('fifo_mode', 'calendar_week')->update(['fifo_mode' => 'arrival_window']);
        Schema::withoutForeignKeyConstraints(fn () => Schema::table('customers', fn (Blueprint $table) => $table->string('fifo_mode')->default('arrival_window')->change()));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('customers')->where('fifo_mode', 'arrival_window')->update(['fifo_mode' => 'calendar_week']);
        DB::table('products')->where('fifo_mode', 'arrival_window')->update(['fifo_mode' => 'calendar_week']);
        Schema::withoutForeignKeyConstraints(fn () => Schema::table('customers', fn (Blueprint $table) => $table->string('fifo_mode')->default('calendar_week')->change()));
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn('fifo_tolerance_days'));
    }
};
