<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\LaporanOutbound;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LaporanOutboundTest extends TestCase
{
    use RefreshDatabase;

    protected Customer $customer;

    protected Product $product;

    protected OutboundOrder $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        $this->customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $this->order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now(), 'tujuan' => 'Jakarta', 'no_kendaraan' => 'B 1234 CD']);
    }

    protected function makePick(array $overrides = []): Pick
    {
        static $seq = 0;
        $seq++;

        $palletType = PalletType::create(['nama' => "Palet {$seq}", 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);
        $cage = Cage::create([
            'cage_id' => "CG-TEST-{$seq}", 'barcode' => "CG-TEST-{$seq}", 'inbound_id' => $inbound->id,
            'product_id' => $this->product->id, 'customer_id' => $this->customer->id, 'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 0, 'pallet_type_id' => $palletType->id, 'gross_kg' => 0, 'tare_kg' => 20,
            'net_kg' => 0, 'lot_no' => 'LOT1', 'status' => CageStatus::PICKED->value, 'tgl_masuk' => now()->subDays(5),
        ]);
        $line = OutboundLine::create(['outbound_id' => $this->order->id, 'product_id' => $this->product->id, 'qty_diminta' => 20, 'uom' => 'dus']);

        return Pick::create(array_merge([
            'outbound_id' => $this->order->id,
            'outbound_line_id' => $line->id,
            'cage_id' => $cage->id,
            'dus_rencana' => 20,
            'dus_aktual' => 20,
            'net_kg_keluar' => 400,
            'picked_at' => now(), 'gateout_at' => now(),
        ], $overrides));
    }

    public function test_only_picked_rows_appear_not_pending(): void
    {
        // Seluruh baris ditetapkan sebelum pengambilan pertama (F-09).
        $pendingLine = OutboundLine::create(['outbound_id' => $this->order->id, 'product_id' => $this->product->id, 'qty_diminta' => 20, 'uom' => 'dus']);
        $this->makePick();
        // Pick belum discan (picked_at null) -- tidak boleh muncul.
        $palletType = PalletType::create(['nama' => 'Pending', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);
        $cage = Cage::create([
            'cage_id' => 'CG-PENDING', 'barcode' => 'CG-PENDING', 'inbound_id' => $inbound->id,
            'product_id' => $this->product->id, 'customer_id' => $this->customer->id, 'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 20, 'pallet_type_id' => $palletType->id, 'gross_kg' => 420, 'tare_kg' => 20,
            'net_kg' => 400, 'lot_no' => 'LOT1', 'status' => CageStatus::STORED->value, 'tgl_masuk' => now(),
        ]);
        Pick::create(['outbound_id' => $this->order->id, 'outbound_line_id' => $pendingLine->id, 'cage_id' => $cage->id, 'dus_rencana' => 20]);

        Livewire::test(LaporanOutbound::class)
            ->assertCanSeeTableRecords(Pick::whereNotNull('picked_at')->get())
            ->assertCanNotSeeTableRecords(Pick::whereNull('picked_at')->get());
    }

    public function test_customer_filter_narrows_results(): void
    {
        $mine = $this->makePick();

        $otherCustomer = Customer::create(['kode' => 'CUST2', 'nama' => 'PT Lain']);
        $otherOrder = OutboundOrder::create(['customer_id' => $otherCustomer->id, 'tanggal' => now()]);
        $otherProduct = Product::create(['customer_id' => $otherCustomer->id, 'kode' => 'SKU2', 'deskripsi' => 'Lain', 'uom' => 'dus']);
        $palletType = PalletType::create(['nama' => 'Other', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $otherCustomer->id, 'tanggal' => now()]);
        $otherCage = Cage::create([
            'cage_id' => 'CG-OTHER', 'barcode' => 'CG-OTHER', 'inbound_id' => $inbound->id,
            'product_id' => $otherProduct->id, 'customer_id' => $otherCustomer->id, 'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 0, 'pallet_type_id' => $palletType->id, 'gross_kg' => 0, 'tare_kg' => 20,
            'net_kg' => 0, 'lot_no' => 'LOT1', 'status' => CageStatus::PICKED->value, 'tgl_masuk' => now(),
        ]);
        $otherLine = OutboundLine::create(['outbound_id' => $otherOrder->id, 'product_id' => $otherProduct->id, 'qty_diminta' => 20, 'uom' => 'dus']);
        $other = Pick::create(['outbound_id' => $otherOrder->id, 'outbound_line_id' => $otherLine->id, 'cage_id' => $otherCage->id, 'dus_rencana' => 20, 'dus_aktual' => 20, 'net_kg_keluar' => 400, 'picked_at' => now(), 'gateout_at' => now()]);

        Livewire::test(LaporanOutbound::class)
            ->filterTable('customer_filter', $this->customer->id)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$other]);
    }

    public function test_fifo_comparison_and_filter_are_available_only_to_the_supervisor(): void
    {
        $planned = ['picked_at' => null, 'gateout_at' => null];
        $flagged = $this->makePick($planned);
        $normal = $this->makePick($planned);
        $pending = $this->makePick($planned);
        foreach ([$flagged, $normal] as $pick) {
            $pick->update(['picked_at' => now(), 'gateout_at' => now()]);
        }
        foreach ([$flagged, $pending] as $pick) {
            ActivityLogger::record('outbound.cepat_cage_lebih_lama', 'picks', $pick->id, [
                'selected_cage' => $pick->cage->cage_id, 'older_cage' => 'CAGE-LEBIH-LAMA',
                'selected_arrival' => '2026-11-23', 'older_arrival' => '2026-11-15',
                'selected_expiry' => null, 'older_expiry' => '2027-03-23',
            ]);
        }

        Livewire::test(LaporanOutbound::class)
            ->assertSee('CAGE-LEBIH-LAMA')
            ->assertCanSeeTableRecords([$flagged, $normal])
            ->filterTable('fifo_note', 'older')
            ->assertCanSeeTableRecords([$flagged])
            ->assertCanNotSeeTableRecords([$normal, $pending])
            ->call('removeTableFilters')
            ->searchTable('CAGE-LEBIH-LAMA')
            ->assertCanSeeTableRecords([$flagged])
            ->assertCanNotSeeTableRecords([$normal, $pending]);

        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(LaporanOutbound::class)
            ->assertDontSee('CAGE-LEBIH-LAMA')
            ->assertDontSee('Catatan FIFO')
            ->set('tableFilters.fifo_note.value', 'older')
            ->assertCanSeeTableRecords([$flagged, $normal])
            ->assertCanNotSeeTableRecords([$pending]);
    }

    public function test_export_pdf_action_returns_valid_pdf(): void
    {
        $this->makePick();

        $response = Livewire::test(LaporanOutbound::class)
            ->callTableAction('exportPdf');

        $response->assertSuccessful();
    }
}
