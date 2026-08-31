<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Resources\CageResource;
use App\Filament\Resources\CageResource\Pages\ListCages;
use App\Filament\Resources\CageResource\Pages\ViewCage;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review #1 T-2 (2026-08-31): "Belum ada halaman Cage — /admin/cages →
 * 404" adalah akar dari sebagian besar keterputusan alur yang ditemukan
 * review. CageResource ini list+detail read-only (identitas, riwayat
 * movement, tombol cetak label) — tidak menyentuh alur create/update
 * cage sama sekali (itu tetap murni Penimbangan/Scan Putaway/Pick/Gate-Out).
 */
class CageResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function makeCage(array $overrides = []): Cage
    {
        $customer = $overrides['customer'] ?? Customer::create(['kode' => 'C'.rand(1000, 9999), 'nama' => 'PT Uji']);
        $product = $overrides['product'] ?? Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet '.rand(1000, 9999), 'tare_kg' => 20]);
        $order = $overrides['inboundOrder'] ?? InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        unset($overrides['customer'], $overrides['product'], $overrides['inboundOrder']);

        $defaults = [
            'cage_id' => 'CG-'.rand(100000, 999999),
            'barcode' => 'CG-'.rand(100000, 999999),
            'inbound_id' => $order->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pallet->id,
            'gross_kg' => 220,
            'tare_kg' => 20,
            'net_kg' => 200,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED,
            'stock_status' => 'Normal',
            'tgl_masuk' => now()->toDateString(),
        ];

        return Cage::create(array_merge($defaults, $overrides));
    }

    public function test_back_office_user_can_list_and_view_cage(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $cage = $this->makeCage();

        Livewire::test(ListCages::class)->assertCanSeeTableRecords([$cage]);

        $this->get(CageResource::getUrl('view', ['record' => $cage]))->assertSuccessful();
    }

    public function test_forklift_driver_is_blocked(): void
    {
        $driver = User::factory()->forkliftDriver()->create();
        $cage = $this->makeCage();

        $this->actingAs($driver)->get(CageResource::getUrl('index'))->assertForbidden();
        $this->actingAs($driver)->get(CageResource::getUrl('view', ['record' => $cage]))->assertForbidden();
    }

    public function test_no_create_or_edit_pages_are_registered(): void
    {
        $this->assertArrayNotHasKey('create', CageResource::getPages());
        $this->assertArrayNotHasKey('edit', CageResource::getPages());
    }

    public function test_view_page_shows_movement_history_relation_manager(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $cage = $this->makeCage();
        StockMovement::create([
            'cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 10, 'net_kg' => 200,
            'tanggal' => now(), 'ref_type' => InboundOrder::class, 'ref_id' => $cage->inbound_id,
        ]);

        Livewire::test(\App\Filament\Resources\CageResource\RelationManagers\StockMovementsRelationManager::class, [
            'ownerRecord' => $cage,
            'pageClass' => ViewCage::class,
        ])->assertCanSeeTableRecords($cage->stockMovements);
    }

    /**
     * Review #1 T-2: link dari Inbound Order edit page ke daftar cage-nya
     * -- sebelumnya form Inbound Order tidak menampilkan cage sama sekali.
     */
    public function test_cages_relation_manager_shows_on_inbound_order(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $order = InboundOrder::create(['customer_id' => Customer::create(['kode' => 'C1', 'nama' => 'PT Uji'])->id, 'tanggal' => now()]);
        $cage = $this->makeCage(['inboundOrder' => $order]);

        Livewire::test(\App\Filament\Resources\InboundOrderResource\RelationManagers\CagesRelationManager::class, [
            'ownerRecord' => $order,
            'pageClass' => \App\Filament\Resources\InboundOrderResource\Pages\EditInboundOrder::class,
        ])->assertCanSeeTableRecords([$cage]);
    }
}
