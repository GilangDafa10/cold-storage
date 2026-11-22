<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', fn (Blueprint $t) => $t->boolean('auto_fill_tare')->default(false));
        Schema::table('pallet_types', function (Blueprint $t) {
            $t->decimal('tare_min_kg', 10, 2)->nullable();
            $t->decimal('tare_max_kg', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('settings', fn (Blueprint $t) => $t->dropColumn('auto_fill_tare'));
        Schema::table('pallet_types', fn (Blueprint $t) => $t->dropColumn(['tare_min_kg', 'tare_max_kg']));
    }
};
