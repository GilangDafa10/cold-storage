<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use Filament\Livewire\GlobalSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * UI redesign — topbar search bar (2026-09-02): user minta search bar
 * seperti referensi (screenshot NexaFlow). Filament SUDAH punya search
 * bar bawaan (livewire component `GlobalSearch`, tinggal render kalau
 * `filament()->isGlobalSearchEnabled()` true) -- tapi itu baru true
 * kalau MINIMAL SATU resource "boleh dicari" (`canGloballySearch()`),
 * yang butuh `$recordTitleAttribute` di-set eksplisit di tiap Resource
 * (default-nya null di semua Resource kita, belum pernah di-set
 * sebelum ini -- lihat catatan panjang di CageResource). Tanpa itu,
 * search bar-nya tidak pernah muncul sama sekali, bukan cuma "kosong".
 *
 * Test ini membuktikan search bar-nya BEKERJA sungguhan (nemu record
 * asli by keyword), bukan cuma "resource-nya keliatan searchable" --
 * dan membuktikan gating role tetap berlaku (canGloballySearch() lewat
 * canAccess() yang sudah dites terpisah di *ResourceTest masing-masing,
 * di sini cukup 1 sampel silang supaya tidak duplikat).
 */
class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function makeCage(array $overrides = []): Cage
    {
        $customer = $overrides['customer'] ?? Customer::create(['kode' => 'C'.rand(1000, 9999), 'nama' => 'PT Uji']);
        $product = $overrides['product'] ?? Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet '.rand(1000, 9999), 'tare_kg' => 20]);
        $order = $overrides['inboundOrder'] ?? InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        unset($overrides['customer'], $overrides['product'], $overrides['inboundOrder']);

        $kode = $overrides['cage_id'] ?? 'CG-'.rand(100000, 999999);
        $barcode = $overrides['barcode'] ?? $kode;
        unset($overrides['cage_id'], $overrides['barcode']);

        $cageAsset = CageAsset::create(['kode' => $kode, 'barcode' => $barcode, 'pallet_type_id' => $pallet->id]);

        $defaults = [
            'cage_asset_id' => $cageAsset->id,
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

    public function test_global_search_is_enabled_once_resources_declare_a_record_title_attribute(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->assertTrue(filament()->isGlobalSearchEnabled());
    }

    public function test_admin_can_find_cage_by_cage_id_lot_or_barcode(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $cage = $this->makeCage(['cage_id' => 'CG-260902-0001', 'barcode' => 'CG-260902-0001', 'lot_no' => 'LOT-UNIK']);

        Livewire::test(GlobalSearch::class)
            ->set('search', 'CG-260902-0001')
            ->assertSee($cage->cage_id);

        Livewire::test(GlobalSearch::class)
            ->set('search', 'LOT-UNIK')
            ->assertSee($cage->cage_id);
    }

    public function test_admin_can_find_customer_by_partial_name(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $customer = Customer::create(['kode' => 'CUST9', 'nama' => 'PT Sumber Rejeki Frozen']);
        Customer::create(['kode' => 'CUST8', 'nama' => 'CV Lain Sama Sekali']);

        Livewire::test(GlobalSearch::class)
            ->set('search', 'Sumber Rejeki')
            ->assertSee($customer->nama)
            ->assertDontSee('CV Lain Sama Sekali');
    }

    public function test_admin_can_find_invoice_by_no(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $invoice = Invoice::create([
            'customer_id' => $customer->id,
            'metode' => 'Per Palet / Periode 30 Hari',
            'periode_awal' => '2026-07-27',
            'periode_akhir' => '2026-08-26',
            'subtotal' => 100000,
            'ppn' => 0,
            'total' => 100000,
            'status' => 'draft',
        ])->fresh();

        Livewire::test(GlobalSearch::class)
            ->set('search', $invoice->no)
            ->assertSee($invoice->no);
    }

    public function test_forklift_driver_does_not_see_customer_in_search_results(): void
    {
        // Forklift Driver dibatasi "HANYA" ke layar scan (CLAUDE.md §2,
        // prd.md §4) -- Master Data/Customer di luar akses back office
        // dia, jadi search bar sendiri tidak boleh jadi jalan pintas
        // untuk lihat data yang menu-nya saja disembunyikan.
        $this->actingAs(User::factory()->forkliftDriver()->create());

        Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji Rahasia']);

        Livewire::test(GlobalSearch::class)
            ->set('search', 'Rahasia')
            ->assertDontSee('PT Uji Rahasia');
    }
}
