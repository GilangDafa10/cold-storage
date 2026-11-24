<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('pda_last_active_at')->nullable();
        });
        // Give existing operators the full grace period when this rule is enabled.
        DB::table('users')->where('role', 'forklift_driver')->update(['pda_last_active_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('pda_last_active_at');
        });
    }
};
