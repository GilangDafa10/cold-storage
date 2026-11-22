<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CageAssetIdGenerator;
use App\Services\CreateInboundCage;
use App\Services\FloorLocationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RoomMapLevelDemoSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            // A fixed demo order marker makes repeated runs harmless.
            if (InboundOrder::where('asn_no', 'DEMO-PETA-LEVEL')->exists()) {
                $this->command?->info('Data DEMO-PETA-LEVEL sudah tersedia; tidak membuat duplikat.');

                return;
            }
            $operator = User::whereIn('role', ['supervisor', 'admin'])->where('is_active', true)->orderBy('id')->firstOrFail();
            $customer = Customer::firstOrCreate(['kode' => 'DEMO-PETA'], ['nama' => 'DEMO — Visual Tumpukan Cage']);
            $product = Product::firstOrCreate(['customer_id' => $customer->id, 'kode' => 'DEMO-LEVEL'], ['deskripsi' => 'Data demo tampilan cage Level 1, 2, 3', 'uom' => 'dus', 'berat_per_dus' => 10]);
            $pallet = PalletType::where('nama', 'DEMO — Cage Peta 3D')->first();
            if (! $pallet) {
                $used = PalletType::orderBy('id')->lockForUpdate()->pluck('letter_prefix')->all();
                $prefix = collect(str_split('ZYXVUTSRPNMLKJHGFEDCBA'))->first(fn ($letter) => ! in_array($letter, $used, true));
                if (! $prefix) {
                    throw new RuntimeException('Tidak ada kode huruf palet yang tersedia untuk demo.');
                }
                $pallet = PalletType::create(['nama' => 'DEMO — Cage Peta 3D', 'letter_prefix' => $prefix, 'tare_kg' => 20]);
            }
            // New demo position only: never alter capacity or contents of existing positions.
            $existing = Location::orderBy('id')->lockForUpdate()->get();
            $column = collect(range(1, 99))->first(function ($column) use ($existing) {
                $code = Location::composeKode('1', 2, $column);

                return ! $existing->contains(fn ($location) => $location->kode === $code || $location->legacy_kode === $code || ($location->chamber === '1' && (int) $location->baris === 2 && $location->kolom === $column));
            });
            if (! $column) {
                throw new RuntimeException('Baris 02 Kamar 1 sudah penuh koordinat.');
            }
            $location = Location::create(['kode' => Location::composeKode('1', 2, $column), 'chamber' => '1', 'baris' => '02', 'kolom' => $column, 'kapasitas' => 3, 'status' => 'normal']);
            ActivityLogger::record('location.map', 'locations', $location->id);
            $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today(), 'supplier' => 'DEMO — Visual Peta Kamar', 'container_no' => 'DEMO-LEVEL', 'asn_no' => 'DEMO-PETA-LEVEL', 'estimasi_jumlah' => 3]);
            ActivityLogger::record('inbound.buat_order', 'inbound_orders', $order->id);
            $assets = app(CageAssetIdGenerator::class)->generateBatch($pallet, 3);
            foreach ($assets as $index => $asset) {
                // Fixed synthetic tare; CLI fixture audit stays system, without impersonating a user.
                DB::table('cage_assets')->where('id', $asset->id)->update(['individual_tare_kg' => 20]);
                ActivityLogger::record('cage_asset.tare', 'cage_assets', $asset->id, ['cage_code' => $asset->kode,
                    'before_kg' => null, 'after_kg' => 20, 'source' => 'demo_fixture']);
                $cage = app(CreateInboundCage::class)->handle($order, [
                    'product_id' => $product->id,
                    'cage_asset_kode' => $asset->kode,
                    'jumlah_dus' => 10,
                    'gross_kg' => 120, 'tare_kg' => 20,
                    'lot_no' => 'DEMO-LEVEL-'.($index + 1),
                    'expiry_date' => today()->addYear()->toDateString(),
                    'stock_status' => 'Normal',
                ]);
                app(FloorLocationService::class)->place($cage->id, $location->id, $operator);
            }
            $this->command?->info("Demo dibuat di {$location->kode}: 3 cage pada Level 1, 2, dan 3.");
        });
    }
}
