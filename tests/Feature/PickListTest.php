<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\PickList;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PickListTest extends TestCase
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
        $palletType = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);

        Cage::create([
            'cage_id' => 'CG-TEST-1',
            'barcode' => 'CG-TEST-1',
            'inbound_id' => $inbound->id,
            'product_id' => $this->product->id,
            'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 20,
            'pallet_type_id' => $palletType->id,
            'gross_kg' => 420,
            'tare_kg' => 20,
            'net_kg' => 400,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED->value,
            'tgl_masuk' => now()->subDays(5),
        ]);

        $this->order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now(), 'status' => 'draft']);
        OutboundLine::create(['outbound_id' => $this->order->id, 'product_id' => $this->product->id, 'qty_diminta' => 5, 'uom' => 'dus']);
    }

    public function test_generate_creates_picks_and_advances_order_status(): void
    {
        Livewire::test(PickList::class, ['outboundOrderId' => $this->order->id])
            ->call('generate');

        $this->assertSame(1, Pick::where('outbound_id', $this->order->id)->count());
        $this->assertSame('proses', $this->order->fresh()->status);
    }

    public function test_override_replaces_cage_with_reason(): void
    {
        $otherCage = Cage::create([
            'cage_id' => 'CG-TEST-2',
            'barcode' => 'CG-TEST-2',
            'inbound_id' => InboundOrder::first()->id,
            'product_id' => $this->product->id,
            'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 20,
            'pallet_type_id' => PalletType::first()->id,
            'gross_kg' => 420,
            'tare_kg' => 20,
            'net_kg' => 400,
            'lot_no' => 'LOT2',
            'status' => CageStatus::STORED->value,
            'tgl_masuk' => now()->subDays(1),
        ]);

        $component = Livewire::test(PickList::class, ['outboundOrderId' => $this->order->id]);
        $component->call('generate');

        $pick = Pick::where('outbound_id', $this->order->id)->firstOrFail();
        $this->assertNotSame($otherCage->id, $pick->cage_id);

        $component->callTableAction('override', $pick, data: [
            'cage_id' => $otherCage->id,
            'alasan_override' => 'Cage FIFO rusak, dipindah manual',
        ]);

        $pick->refresh();
        $this->assertSame($otherCage->id, $pick->cage_id);
        $this->assertSame('Cage FIFO rusak, dipindah manual', $pick->alasan_override);
    }

    public function test_override_without_reason_is_rejected(): void
    {
        $otherCage = Cage::create([
            'cage_id' => 'CG-TEST-2',
            'barcode' => 'CG-TEST-2',
            'inbound_id' => InboundOrder::first()->id,
            'product_id' => $this->product->id,
            'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 20,
            'pallet_type_id' => PalletType::first()->id,
            'gross_kg' => 420,
            'tare_kg' => 20,
            'net_kg' => 400,
            'lot_no' => 'LOT2',
            'status' => CageStatus::STORED->value,
            'tgl_masuk' => now()->subDays(1),
        ]);

        $component = Livewire::test(PickList::class, ['outboundOrderId' => $this->order->id]);
        $component->call('generate');

        $pick = Pick::where('outbound_id', $this->order->id)->firstOrFail();

        $component->callTableAction('override', $pick, data: [
            'cage_id' => $otherCage->id,
            'alasan_override' => '',
        ])->assertHasTableActionErrors(['alasan_override' => 'required']);

        $pick->refresh();
        $this->assertNull($pick->alasan_override);
    }
}
