<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Billing C5 (KB3, KB4): pricing type dipilih PER CAGE (saat Penimbangan),
// default dari customer. Satu cage ditagih di SATU pricing type (R8) --
// menutup bug D3 (cage ditagih di dua tipe sekaligus).
//
// Data lama (KB4): cage/customer diisi otomatis HANYA bila customer punya
// TEPAT SATU tipe storage (billing_basis period_based / per_event_per_day)
// di rate_cards-nya; selain itu dibiarkan NULL (cage tidak ditagih + peringatan
// sampai admin memilih). Idempoten: hanya menyentuh yang masih NULL.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cages', function (Blueprint $table) {
            $table->foreignId('pricing_type_id')->nullable()->constrained('pricing_types')->nullOnDelete();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->foreignId('default_pricing_type_id')->nullable()->constrained('pricing_types')->nullOnDelete();
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::table('cages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pricing_type_id');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_pricing_type_id');
        });
    }

    private function backfill(): void
    {
        foreach (DB::table('customers')->get(['id']) as $customer) {
            $tipe = DB::table('rate_cards')
                ->join('pricing_types', 'pricing_types.id', '=', 'rate_cards.pricing_type_id')
                ->where('rate_cards.customer_id', $customer->id)
                ->whereIn('pricing_types.billing_basis', ['period_based', 'per_event_per_day'])
                ->distinct()
                ->pluck('pricing_types.id');

            if ($tipe->count() !== 1) {
                continue;
            }

            DB::table('customers')->where('id', $customer->id)->whereNull('default_pricing_type_id')
                ->update(['default_pricing_type_id' => $tipe->first()]);
            DB::table('cages')->where('customer_id', $customer->id)->whereNull('pricing_type_id')
                ->update(['pricing_type_id' => $tipe->first()]);
        }
    }
};
