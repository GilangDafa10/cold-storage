<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Widgets\AttentionWidget;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use App\RateCardMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AttentionWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function makeCage(array $overrides = []): Cage
    {
        $customer = $overrides['customer'] ?? Customer::create(['kode' => 'C'.rand(100000, 999999), 'nama' => 'PT Uji']);
        $product = $overrides['product'] ?? Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet '.rand(100000, 999999), 'tare_kg' => 20]);
        $order = $overrides['inboundOrder'] ?? InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        unset($overrides['customer'], $overrides['product'], $overrides['inboundOrder']);

        $defaults = [
            'cage_id' => 'CG-'.rand(1000000, 9999999),
            'barcode' => 'CG-'.rand(1000000, 9999999),
            'inbound_id' => $order->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pallet->id,
            'gross_kg' => 120,
            'tare_kg' => 20,
            'net_kg' => 100,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED,
            'stock_status' => 'Normal',
            'tgl_masuk' => now()->toDateString(),
        ];

        return Cage::create(array_merge($defaults, $overrides));
    }

    public function test_lists_hold_and_damaged_cages_excluding_normal_and_out(): void
    {
        $this->actingAs(User::factory()->create());

        $hold = $this->makeCage(['stock_status' => 'Hold']);
        $damaged = $this->makeCage(['stock_status' => 'Damaged']);
        $this->makeCage(['stock_status' => 'Normal']);
        // OUT tidak dihitung -- sudah keluar gudang, bukan urusan Perlu
        // Perhatian yang masih di gudang.
        $this->makeCage(['stock_status' => 'Hold', 'status' => CageStatus::OUT]);

        $cages = Livewire::test(AttentionWidget::class)->get('holdDamagedCages');

        $this->assertCount(2, $cages);
        $this->assertEqualsCanonicalizing(
            [$hold->id, $damaged->id],
            $cages->pluck('id')->all()
        );
    }

    public function test_lists_cages_expiring_within_seven_days_only(): void
    {
        $this->actingAs(User::factory()->create());

        $soon = $this->makeCage(['expiry_date' => now()->addDays(3)->toDateString()]);
        $this->makeCage(['expiry_date' => now()->addDays(30)->toDateString()]);
        $this->makeCage(['expiry_date' => null]);

        $cages = Livewire::test(AttentionWidget::class)->get('nearExpiryCages');

        $this->assertCount(1, $cages);
        $this->assertSame($soon->id, $cages->first()->id);
    }

    public function test_lists_oldest_unpaid_terbit_invoices_excluding_draft_and_lunas(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);

        $older = Invoice::create([
            'customer_id' => $customer->id, 'metode' => RateCardMethod::PER_PALET_PERIODE->value,
            'periode_awal' => now()->subMonths(2), 'periode_akhir' => now()->subMonth(),
            'subtotal' => 100000, 'ppn' => 0, 'total' => 100000, 'status' => 'terbit',
        ]);
        Invoice::create([
            'customer_id' => $customer->id, 'metode' => RateCardMethod::PER_PALET_PERIODE->value,
            'periode_awal' => now()->subMonth(), 'periode_akhir' => now(),
            'subtotal' => 200000, 'ppn' => 0, 'total' => 200000, 'status' => 'draft',
        ]);
        Invoice::create([
            'customer_id' => $customer->id, 'metode' => RateCardMethod::PER_PALET_PERIODE->value,
            'periode_awal' => now()->subMonth(), 'periode_akhir' => now(),
            'subtotal' => 300000, 'ppn' => 0, 'total' => 300000, 'status' => 'lunas',
        ]);

        $invoices = Livewire::test(AttentionWidget::class)->get('oldestUnpaidInvoices');

        $this->assertCount(1, $invoices);
        $this->assertSame($older->id, $invoices->first()->id);
    }

    public function test_hidden_from_roles_without_back_office_access(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());

        $this->assertFalse(AttentionWidget::canView());
    }
}
