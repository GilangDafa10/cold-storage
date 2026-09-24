<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Billing C6: basis 'transaction' (qty x tarif per kejadian) dengan 4 pemicu
// bawaan: inbound / outbound / plug_in / overtime. Admin boleh menambah tipe
// Transaction sendiri dengan memilih salah satu pemicu. Idempoten.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pricing_types', function (Blueprint $table) {
            $table->string('trigger')->nullable()->after('billing_basis');
        });

        $seed = [
            ['Inbound - Pallet', 'Pallet', 'inbound'],
            ['Outbound - Pallet', 'Pallet', 'outbound'],
            ['Plug In - Hour', 'Hour', 'plug_in'],
            ['Overtime - Hour', 'Hour', 'overtime'],
        ];

        foreach ($seed as [$nama, $unit, $trigger]) {
            if (DB::table('pricing_types')->where('nama', $nama)->exists()) {
                continue;
            }

            DB::table('pricing_types')->insert([
                'nama' => $nama, 'unit' => $unit, 'billing_basis' => 'transaction', 'trigger' => $trigger,
                'qty_basis' => 'flat', 'minimum_hari' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('pricing_types')->where('billing_basis', 'transaction')->whereNotIn('id', DB::table('rate_cards')->select('pricing_type_id'))->delete();

        Schema::table('pricing_types', function (Blueprint $table) {
            $table->dropColumn('trigger');
        });
    }
};
