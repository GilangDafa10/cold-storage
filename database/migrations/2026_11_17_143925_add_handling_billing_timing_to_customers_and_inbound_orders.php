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
        Schema::table('customers', fn (Blueprint $table) => $table->string('handling_billing_timing')->default('first_invoice'));
        Schema::table('inbound_orders', fn (Blueprint $table) => $table->string('handling_billing_timing')->default('first_invoice'));
        DB::table('pricing_types')->insertOrIgnore([
            'nama' => 'BM-KG', 'unit' => 'KG', 'billing_basis' => 'transaction',
            'trigger' => 'handling', 'qty_basis' => 'net_kg', 'minimum_hari' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // Only future pallet charges become zero; issued invoice amounts are preserved.
        DB::table('rate_cards')->whereIn('pricing_type_id', DB::table('pricing_types')
            ->where('billing_basis', 'transaction')->whereIn('trigger', ['inbound', 'outbound'])->select('id'))
            ->update(['tarif' => 0, 'minimum' => 0]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inbound_orders', fn (Blueprint $table) => $table->dropColumn('handling_billing_timing'));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('handling_billing_timing'));
        // Keep tariff identities and invoice references; former tariff amounts cannot be inferred.
    }
};
