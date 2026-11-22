<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CageAssetIdGenerator;
use App\Services\CreateInboundCage;
use App\Services\FloorLocationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ClientRackShowcaseSeeder extends Seeder
{
    public const REFERENCE = 'SHOWCASE-RAK-20261116';

    // Master_Data_WMS_Kent (1).xlsx: Lokasi_Rak rows 3–5, plus A02 level 2.
    public const LOCATIONS = ['3-A01-1', '3-A01-2', '3-A02-1', '3-A02-2'];

    /** Opt-in only; the client's grey example rows are showcase data, not a warehouse import. */
    public function run(): void
    {
        if (auth()->check()) {
            throw new RuntimeException('Jalankan seeder showcase dari console tanpa sesi pengguna.');
        }
        DB::transaction(function (): void {
            $existing = InboundOrder::where('customer_delivery_note_no', self::REFERENCE)->first();
            if ($existing) {
                if ($existing->customer?->kode !== 'CUST-001' || $existing->cages()->count() !== 2
                    || Location::whereIn('kode', self::LOCATIONS)->count() !== 4) {
                    throw new RuntimeException('Sampel showcase sudah berubah atau belum lengkap. Periksa sebelum menyiapkan ulang.');
                }

                return; // Never restore stock or undo the user's subsequent testing.
            }
            if (Customer::where('kode', 'CUST-001')->orWhere('nama', 'PT Contoh Pangan')->exists()
                || PalletType::where('nama', 'Palet plastik (untuk rak)')->exists()
                || Location::whereIn('kode', self::LOCATIONS)->orWhereIn('legacy_kode', self::LOCATIONS)->exists()) {
                throw new RuntimeException('Kode sampel berbenturan dengan data yang sudah ada; tidak ada data yang ditimpa.');
            }
            $supervisor = User::where('role', 'supervisor')->where('is_active', true)->firstOrFail();
            // Pelanggan row 3. Tax, payment terms and rates are not invented from this template.
            $customer = Customer::create(['kode' => 'CUST-001', 'nama' => 'PT Contoh Pangan',
                'npwp' => '00.000.000.0-000.000', 'alamat' => 'Jl. Contoh No. 1, Jakarta Utara',
                'pic' => 'Budi', 'outbound_speed' => 'medium']);
            // Produk row 3: Daging / Halal; 20 kg per carton.
            $product = Product::create(['customer_id' => $customer->id, 'kode' => 'RUMP-20',
                'deskripsi' => 'Rump steak beku @20 kg', 'uom' => 'dus', 'berat_per_dus' => 20,
                'storage_category' => 'meat', 'halal_status' => 'halal']);
            // Jenis_Palet row 4 has no tare; 17 kg comes from Cage_Asset row 5.
            $type = PalletType::create(['nama' => 'Palet plastik (untuk rak)', 'asset_code_prefix' => 'P', 'tare_kg' => 17]);
            $locations = collect();
            foreach ([[1, 1], [1, 2], [2, 1], [2, 2]] as [$column, $level]) {
                $locations->push(Location::create(['chamber' => '3', 'location_type' => 'rack', 'rack_code' => 'A',
                    'rack_column' => $column, 'rack_level' => $level, 'kapasitas' => 1,
                    'max_weight_kg' => 500, 'status' => 'normal', 'assigned_customer_id' => $customer->id]));
            }
            // Preserve existing physical tags, including an existing P00001 belonging to another type.
            $assets = app(CageAssetIdGenerator::class)->generateBatch($type, 2);
            Setting::whereKey(Setting::current()->id)->lockForUpdate()->firstOrFail();
            $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today(),
                'customer_delivery_note_no' => self::REFERENCE, 'supplier' => 'Contoh showcase master client',
                'status' => 'draft', 'storage_plans' => [['product_id' => $product->id, 'expected_cages' => 2, 'storage_type' => 'rack']]]);
            foreach ($assets as $index => $asset) {
                // Fixed synthetic tare; CLI fixture audit stays system, without impersonating a user.
                DB::table('cage_assets')->where('id', $asset->id)->update(['individual_tare_kg' => 17]);
                ActivityLogger::record('cage_asset.tare', 'cage_assets', $asset->id, ['cage_code' => $asset->kode,
                    'before_kg' => null, 'after_kg' => 17, 'source' => 'demo_fixture']);
                $destination = $locations[$index];
                $cage = app(CreateInboundCage::class)->handle($order, ['product_id' => $product->id,
                    'cage_asset_kode' => $asset->kode, 'gross_kg' => 217, 'tare_kg' => 17, 'jumlah_dus' => 10,
                    'lot_no' => self::REFERENCE, 'expiry_date' => today()->addDays(540)->toDateString(), 'stock_status' => 'Normal']);
                $cage->update(['planned_location_id' => $destination->id, 'planned_location_code' => $destination->kode]);
                app(FloorLocationService::class)->place($cage->id, $destination->id, $supervisor);
            }
            ActivityLogger::record('location.demo_density', 'locations', $locations->first()->id, [
                'source' => 'Master_Data_WMS_Kent (1).xlsx', 'reference' => self::REFERENCE,
                'sample_only' => true, 'locations' => self::LOCATIONS, 'assets' => $assets->pluck('kode')->all(),
                'assumptions' => ['max_weight_kg' => 500, 'extra_slot' => '3-A02-2',
                    'pallet_tare_kg' => 17, 'stock_per_pallet' => ['cartons' => 10, 'net_kg' => 200]],
            ]);
        });
    }
}
