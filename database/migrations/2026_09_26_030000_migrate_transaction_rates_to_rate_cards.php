<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Billing C6: tarif transaksi lama dipindah menjadi rate_cards bertipe Transaction:
//  - rate_cards.biaya_handling (>0)  -> Inbound - Pallet + Outbound - Pallet
//    (customer & produk yang sama, tarif = biaya_handling)
//  - customers.biaya_plugin (>0)     -> Plug In - Hour   (customer, semua produk)
//  - customers.biaya_overtime (>0)   -> Overtime - Hour  (customer, semua produk)
// Kolom lama TIDAK dihapus (rollback aman), hanya berhenti dibaca. Nilai 0
// tidak dibuatkan rate card (tanpa tarif = tidak ditagih; admin yang ingin
// baris Rp 0 membuatnya sendiri). Idempoten: tidak menimpa rate card yang
// sudah ada untuk (customer, produk, tipe).
return new class extends Migration
{
    public function up(): void
    {
        $tipe = DB::table('pricing_types')->where('billing_basis', 'transaction')->pluck('id', 'trigger');

        foreach (DB::table('rate_cards')->where('biaya_handling', '>', 0)->orderBy('id')->get() as $card) {
            foreach (['inbound', 'outbound'] as $trigger) {
                $this->buatJikaBelumAda($card->customer_id, $card->product_id, $tipe[$trigger] ?? null, $card->biaya_handling);
            }
        }

        foreach (DB::table('customers')->get(['id', 'biaya_plugin', 'biaya_overtime']) as $customer) {
            if ((float) $customer->biaya_plugin > 0) {
                $this->buatJikaBelumAda($customer->id, null, $tipe['plug_in'] ?? null, $customer->biaya_plugin);
            }
            if ((float) $customer->biaya_overtime > 0) {
                $this->buatJikaBelumAda($customer->id, null, $tipe['overtime'] ?? null, $customer->biaya_overtime);
            }
        }
    }

    public function down(): void
    {
        // Rate card hasil migrasi dibiarkan (tidak bisa dibedakan dari buatan admin); kolom lama masih utuh.
    }

    private function buatJikaBelumAda(int $customerId, ?int $productId, ?int $pricingTypeId, mixed $tarif): void
    {
        if (! $pricingTypeId) {
            return;
        }

        $ada = DB::table('rate_cards')
            ->where('customer_id', $customerId)
            ->where('pricing_type_id', $pricingTypeId)
            ->where(fn ($q) => $productId ? $q->where('product_id', $productId) : $q->whereNull('product_id'))
            ->exists();

        if ($ada) {
            return;
        }

        DB::table('rate_cards')->insert([
            'customer_id' => $customerId, 'product_id' => $productId, 'pricing_type_id' => $pricingTypeId,
            'tarif' => $tarif, 'minimum' => 0, 'biaya_handling' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
};
