<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\CetakLabelCage;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review #1 T-8 (2026-08-31): sebelum ini tidak ada layar/menu tersendiri
 * untuk cetak ulang label cage -- tombolnya cuma ada di tabel sesi
 * Penimbangan, hilang begitu operator pindah halaman. Layar ini
 * menyediakan daftar cage yang bisa dicari & dicetak ulang labelnya kapan
 * pun (screen 11, prd.md §5.7).
 */
class CetakLabelCageTest extends TestCase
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

    public function test_back_office_user_can_access_page_and_see_cages(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $cage = $this->makeCage();

        Livewire::test(CetakLabelCage::class)
            ->assertCanSeeTableRecords([$cage]);
    }

    public function test_forklift_driver_is_blocked_from_page(): void
    {
        $driver = User::factory()->forkliftDriver()->create();

        $this->actingAs($driver)->get(CetakLabelCage::getUrl())->assertForbidden();
    }

    public function test_cetak_label_action_links_to_cage_label_route(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $cage = $this->makeCage();

        Livewire::test(CetakLabelCage::class)
            ->assertTableActionHasUrl('cetakLabel', route('cages.label', $cage), record: $cage);
    }

    public function test_customer_filter_narrows_results(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $customerA = Customer::create(['kode' => 'CA', 'nama' => 'Customer A']);
        $customerB = Customer::create(['kode' => 'CB', 'nama' => 'Customer B']);

        $cageA = $this->makeCage(['customer' => $customerA]);
        $cageB = $this->makeCage(['customer' => $customerB]);

        Livewire::test(CetakLabelCage::class)
            ->filterTable('customer_id', $customerA->id)
            ->assertCanSeeTableRecords([$cageA])
            ->assertCanNotSeeTableRecords([$cageB]);
    }

    /**
     * Kasus nyata dari T-8: label pertama rusak/lepas di chamber -25°C,
     * cage-nya sudah lama di-putaway (bukan cuma "baru dibuat sesi ini"
     * seperti satu-satunya tempat cetak label yang ada sebelum ini).
     */
    public function test_cage_from_older_inbound_order_still_findable_to_reprint(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);
        $oldOrder = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()->subDays(10), 'status' => 'selesai']);
        $oldCage = $this->makeCage(['customer' => $customer, 'inboundOrder' => $oldOrder, 'tgl_masuk' => now()->subDays(10)->toDateString()]);

        Livewire::test(CetakLabelCage::class)
            ->assertCanSeeTableRecords([$oldCage]);
    }
}
