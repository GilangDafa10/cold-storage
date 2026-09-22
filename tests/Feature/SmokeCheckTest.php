<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\Penimbangan;
use App\Filament\Pages\ScanPick;
use App\Filament\Pages\ScanPutaway;
use App\Filament\Resources\CageAssetResource\Pages\ListCageAssets;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\User;
use App\Services\CageAssetIdGenerator;
use App\Services\GateOutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Smoke test SEMENTARA (bukan bagian dari suite permanen) -- verifikasi
 * cepat layar-layar Workstream 1 (Item 1 & 2) sebelum test resmi ditulis.
 * DIHAPUS begitu test resmi untuk fitur ini sudah ada.
 */
class SmokeCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_key_pages_load_without_fatal_error(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $this->get('/cold-storage/admin/cage-assets')->assertOk();
        $this->get('/cold-storage/admin/pallet-types')->assertOk();
        $this->get('/cold-storage/admin/cages')->assertOk();
        $this->get('/cold-storage/admin/weighing')->assertOk();
        $this->get('/cold-storage/admin/scan-putaway')->assertOk();
        $this->get('/cold-storage/admin/scan-pick')->assertOk();
        $this->get('/cold-storage/admin/scan-gate-out')->assertOk();
    }

    public function test_cage_asset_generate_massal_creates_batch(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $pt = PalletType::create(['nama' => 'Test Pallet', 'letter_prefix' => 'C', 'tare_kg' => 20]);

        Livewire::test(ListCageAssets::class)
            ->callTableAction('generateMassal', data: ['pallet_type_id' => $pt->id, 'jumlah' => 3]);

        $this->assertSame(3, CageAsset::where('pallet_type_id', $pt->id)->count());
        $this->assertSame(['C-0001', 'C-0002', 'C-0003'], CageAsset::where('pallet_type_id', $pt->id)->orderBy('kode')->pluck('kode')->all());
    }

    public function test_penimbangan_creates_cage_from_available_asset(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);

        $customer = Customer::create(['kode' => 'SMOKE', 'nama' => 'PT Smoke Test']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SMK1', 'deskripsi' => 'Test', 'uom' => 'dus']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'status' => 'proses']);
        $pt = PalletType::create(['nama' => 'Smoke Pallet', 'letter_prefix' => 'D', 'tare_kg' => 20]);
        $asset = app(CageAssetIdGenerator::class)->generate($pt);
        $cageAsset = CageAsset::create(['kode' => $asset, 'barcode' => $asset, 'pallet_type_id' => $pt->id]);

        Livewire::test(Penimbangan::class)
            ->fillForm([
                'inbound_id' => $order->id,
                'product_id' => $product->id,
                'jumlah_dus' => 10,
                'cage_asset_kode' => $cageAsset->kode,
                'gross_kg' => 220,
                'lot_no' => 'LOTSMOKE',
                'stock_status' => 'Normal',
            ])
            ->call('create');

        $cage = Cage::where('cage_asset_id', $cageAsset->id)->firstOrFail();
        $this->assertSame(CageStatus::PENDING, $cage->status);
        $this->assertEquals(200, (float) $cage->net_kg);
        $this->assertSame($cageAsset->kode, $cage->cage_id);

        // Scan asset yang sama lagi harus ditolak (sudah terisi).
        Livewire::test(Penimbangan::class)
            ->fillForm([
                'inbound_id' => $order->id,
                'product_id' => $product->id,
                'jumlah_dus' => 5,
                'cage_asset_kode' => $cageAsset->kode,
                'gross_kg' => 100,
                'lot_no' => 'LOTSMOKE2',
                'stock_status' => 'Normal',
            ])
            ->call('create');

        $this->assertSame(1, Cage::where('cage_asset_id', $cageAsset->id)->count(), 'tidak boleh ada cage kedua untuk asset yang sama');
    }

    public function test_scan_putaway_resolves_cage_via_asset_barcode(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $customer = Customer::create(['kode' => 'SMOKE2', 'nama' => 'PT Smoke 2']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SMK2', 'deskripsi' => 'Test', 'uom' => 'dus']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'status' => 'proses']);
        $pt = PalletType::create(['nama' => 'Smoke Pallet 2', 'letter_prefix' => 'E', 'tare_kg' => 20]);
        $cageAsset = CageAsset::create(['kode' => 'E-0001', 'barcode' => 'E-0001', 'pallet_type_id' => $pt->id]);

        $cage = Cage::create([
            'cage_asset_id' => $cageAsset->id,
            'inbound_id' => $order->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pt->id,
            'gross_kg' => 220,
            'tare_kg' => 20,
            'net_kg' => 200,
            'lot_no' => 'LOT1',
            'status' => CageStatus::PENDING,
            'stock_status' => 'Normal',
            'tgl_masuk' => now(),
        ]);

        Livewire::test(ScanPutaway::class)
            ->call('scan', 'E-0001')
            ->assertSet('scannedCageId', $cage->id);
    }

    public function test_gate_out_service_resolves_via_asset_barcode(): void
    {
        $user = User::factory()->supervisor()->create();
        $customer = Customer::create(['kode' => 'SMOKE3', 'nama' => 'PT Smoke 3']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SMK3', 'deskripsi' => 'Test', 'uom' => 'dus']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'status' => 'proses']);
        $pt = PalletType::create(['nama' => 'Smoke Pallet 3', 'letter_prefix' => 'F', 'tare_kg' => 20]);
        $cageAsset = CageAsset::create(['kode' => 'F-0001', 'barcode' => 'F-0001', 'pallet_type_id' => $pt->id]);

        $cage = Cage::create([
            'cage_asset_id' => $cageAsset->id,
            'inbound_id' => $order->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 0,
            'pallet_type_id' => $pt->id,
            'gross_kg' => 220,
            'tare_kg' => 20,
            'net_kg' => 0,
            'lot_no' => 'LOT1',
            'status' => CageStatus::PICKED,
            'stock_status' => 'Normal',
            'tgl_masuk' => now(),
        ]);

        $outbound = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'status' => 'proses']);
        $line = OutboundLine::create(['outbound_id' => $outbound->id, 'product_id' => $product->id, 'qty_diminta' => 10, 'uom' => 'dus']);
        Pick::create([
            'outbound_id' => $outbound->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 10, 'dus_aktual' => 10,
            'net_kg_keluar' => 200, 'picked_by' => $user->id, 'picked_at' => now(),
        ]);

        $pick = app(GateOutService::class)->execute('F-0001', $user);

        $this->assertNotNull($pick->gateout_at);
        $this->assertSame(CageStatus::OUT, $cage->fresh()->status);
    }

    public function test_scan_pick_resolves_via_asset_barcode(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);

        $customer = Customer::create(['kode' => 'SMOKE4', 'nama' => 'PT Smoke 4']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SMK4', 'deskripsi' => 'Test', 'uom' => 'dus']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'status' => 'proses']);
        $pt = PalletType::create(['nama' => 'Smoke Pallet 4', 'letter_prefix' => 'G', 'tare_kg' => 20]);
        $cageAsset = CageAsset::create(['kode' => 'G-0001', 'barcode' => 'G-0001', 'pallet_type_id' => $pt->id]);

        $cage = Cage::create([
            'cage_asset_id' => $cageAsset->id,
            'inbound_id' => $order->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pt->id,
            'gross_kg' => 220,
            'tare_kg' => 20,
            'net_kg' => 200,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED,
            'stock_status' => 'Normal',
            'tgl_masuk' => now(),
        ]);

        $outbound = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'status' => 'proses']);
        $line = OutboundLine::create(['outbound_id' => $outbound->id, 'product_id' => $product->id, 'qty_diminta' => 10, 'uom' => 'dus']);
        Pick::create(['outbound_id' => $outbound->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 10]);

        Livewire::test(ScanPick::class)
            ->set('outboundOrderId', $outbound->id)
            ->call('scan', 'G-0001')
            ->assertSet('status', 'success');
    }
}
