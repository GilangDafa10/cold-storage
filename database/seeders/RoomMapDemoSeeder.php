<?php

namespace Database\Seeders;

use App\Models\CageAsset;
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
use App\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Additive map demo; existing locations, stock and customers are never reused. */
class RoomMapDemoSeeder extends Seeder
{
    public const CUSTOMER_CODE = 'DEMO-PETA-MAP';

    public const ASN = 'DEMO-PETA-MAP-V1';

    public function run(): void
    {
        $previousUser = Auth::guard('web')->user();

        try {
            DB::transaction(function () {
                if (DB::getDriverName() === 'pgsql') {
                    DB::select('SELECT pg_advisory_xact_lock(20261020, 8101)');
                }

                // The order and its entire dataset commit together, so a repeat is a no-op.
                if ($order = InboundOrder::where('asn_no', self::ASN)->first()) {
                    if ($order->customer?->kode !== self::CUSTOMER_CODE) {
                        throw new RuntimeException('ASN demo peta sudah dipakai pelanggan lain.');
                    }
                    $this->command?->info('Dummy peta sudah ada; tidak ditambahkan ulang.');

                    return;
                }
                if (Customer::where('kode', self::CUSTOMER_CODE)->exists()) {
                    throw new RuntimeException('Kode pelanggan demo peta sudah dipakai tanpa dataset lengkap.');
                }

                $actor = User::where('role', UserRole::SUPERVISOR)->where('is_active', true)->firstOrFail();
                Auth::guard('web')->setUser($actor);
                $locations = $this->createLocations();
                $types = $this->createPalletTypes();
                $customer = Customer::create([
                    'kode' => self::CUSTOMER_CODE, 'nama' => '[DEMO PETA] Simulasi Penyimpanan',
                    'alamat' => 'Data simulasi peta gudang', 'pic' => 'PIC Demo Peta',
                ]);
                $product = Product::create([
                    'customer_id' => $customer->id, 'kode' => 'DEMO-PETA-SKU',
                    'deskripsi' => '[DEMO PETA] Fillet Beku', 'brand' => 'Demo Peta',
                    'tipe' => 'Frozen', 'berat_per_dus' => 10, 'uom' => 'dus',
                    'pallet_denomination' => 40,
                ]);
                $order = InboundOrder::create([
                    'no' => self::ASN, 'customer_id' => $customer->id, 'tanggal' => today(),
                    'supplier' => '[DEMO PETA] Pemasok Simulasi', 'asn_no' => self::ASN,
                    'container_no' => 'DEMO-PETA-CNTR', 'estimasi_jumlah' => 150, 'status' => 'proses',
                ]);
                ActivityLogger::record('inbound.buat_order', 'inbound_orders', $order->id);

                // Seven occupied floor points; the first contains three physical metal cages.
                $placements = [
                    ['1-01-01', 'metal', 3], ['1-01-02', 'wood', 1],
                    ['2-01-01', 'wood', 1], ['2-01-02', 'plastic', 1], ['2-01-03', 'wood', 1],
                    ['3-01-01', 'wood', 1], ['4-01-01', 'plastic', 1],
                ];
                $sequence = 0;
                foreach ($placements as [$locationCode, $shape, $count]) {
                    foreach (app(CageAssetIdGenerator::class)->generateBatch($types[$shape], $count) as $asset) {
                        $asset->update(['nomor_lama' => 'DEMO-PETA-'.$asset->kode]);
                        $quantity = $count === 3 ? 10 : 20;
                        $cage = app(CreateInboundCage::class)->handle($order, [
                            'product_id' => $product->id, 'cage_asset_kode' => $asset->kode,
                            'jumlah_dus' => $quantity, 'gross_kg' => $quantity * 10 + (float) $types[$shape]->tare_kg, 'tare_kg' => $types[$shape]->tare_kg,
                            'lot_no' => sprintf('DEMO-PETA-LOT-%02d', ++$sequence),
                            'expiry_date' => today()->addYear(), 'stock_status' => 'Normal',
                        ]);
                        app(FloorLocationService::class)->place($cage->id, $locations[$locationCode]->id, $actor);
                    }
                }
                $this->command?->info('Dummy peta tersimpan: 23 lokasi, 7 terisi, 9 cage; tumpukan 3 level dan 3 jenis palet.');
            });
        } finally {
            $previousUser ? Auth::guard('web')->setUser($previousUser) : Auth::guard('web')->forgetUser();
        }
    }

    private function createLocations(): array
    {
        $locations = [];
        foreach ([1 => [5, 1], 2 => [5], 3 => [2, 2], 4 => [2, 2, 2, 2]] as $room => $rows) {
            foreach ($rows as $rowIndex => $columns) {
                $row = $rowIndex + 1;
                for ($column = 1; $column <= $columns; $column++) {
                    $code = Location::composeKode((string) $room, $row, $column);
                    if (Location::where(fn ($query) => $query->where('kode', $code)->orWhere('legacy_kode', $code))
                        ->orWhere(fn ($query) => $query->where('chamber', (string) $room)->whereIn('baris', [(string) $row, sprintf('%02d', $row)])->where('kolom', $column))->exists()) {
                        throw new RuntimeException("Lokasi {$code} sudah dipakai; seeding dibatalkan tanpa mengubah data lama.");
                    }
                    $locations[$code] = Location::create([
                        'kode' => $code, 'chamber' => (string) $room, 'baris' => sprintf('%02d', $row),
                        'kolom' => $column, 'kapasitas' => 3, 'status' => 'normal',
                    ]);
                }
            }
        }

        return $locations;
    }

    private function createPalletTypes(): array
    {
        $used = PalletType::whereNotNull('letter_prefix')->pluck('letter_prefix')->all();
        // Also avoid codes orphaned from an old pallet prefix assignment.
        $used = array_merge($used, CageAsset::pluck('kode')->map(fn ($code) => substr($code, 0, 1))->all());
        $free = array_values(array_diff(str_split('ZYXVUTSRPNMLKJHGFEDCBA'), $used));
        if (count($free) < 3) {
            throw new RuntimeException('Perlu tiga prefix palet kosong untuk dummy peta.');
        }
        $types = [];
        foreach ([['wood', 'Palet Kayu', 20], ['plastic', 'Palet Plastik', 15], ['metal', 'Cage Besi', 60]] as $index => [$shape, $name, $tare]) {
            $types[$shape] = PalletType::create([
                'nama' => '[DEMO PETA] '.$name, 'letter_prefix' => $free[$index], 'asset_code_prefix' => $shape === 'metal' ? 'C' : 'P', 'tare_kg' => $tare,
            ]);
        }

        return $types;
    }
}
