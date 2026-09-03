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

    public function test_berat_column_shows_estimate_before_pick_and_actual_after(): void
    {
        // Review #1 T-7: prd.md §7.2 minta kolom berat di Pick List, dulu
        // tidak ada sama sekali. Sebelum discan, berat aktual belum ada --
        // ditampilkan estimasi (dus_rencana x berat_per_dus, ditandai "≈").
        // Setelah discan (net_kg_keluar terisi lewat PartialPickService),
        // berat AKTUAL yang ditampilkan, bukan estimasi lagi.
        $this->product->update(['berat_per_dus' => 20]);

        $component = Livewire::test(PickList::class, ['outboundOrderId' => $this->order->id])
            ->call('generate');

        $pick = Pick::where('outbound_id', $this->order->id)->firstOrFail();
        // OutboundLine minta 5 dus -> estimasi = 5 x 20 kg = 100 kg.
        $this->assertSame(5, $pick->dus_rencana);
        $component->assertSee('≈ 100.00 kg');

        $pick->update(['net_kg_keluar' => 95.5]);

        Livewire::test(PickList::class, ['outboundOrderId' => $this->order->id])
            ->assertSee('95.50 kg')
            ->assertDontSee('≈ 100.00 kg');
    }

    public function test_typing_in_search_box_finds_matching_order_by_no_or_customer(): void
    {
        $other = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now(), 'no' => 'OUT-OTHER-0001', 'status' => 'draft']);

        // Belum ketik apa-apa -- tidak ada hasil sama sekali (bukan
        // nampilin semua order begitu halaman dibuka).
        $component = Livewire::test(PickList::class)
            ->assertSet('outboundOrderId', null);

        $this->assertCount(0, $component->get('searchResults'));

        // Cari lewat NAMA PELANGGAN (bukan cuma nomor order) -- keduanya
        // order match (satu customer sama untuk $this->order & $other).
        $component->set('orderSearch', 'PT Uji');
        $this->assertCount(2, $component->get('searchResults'));

        // Cari lewat nomor order spesifik -- cuma satu match.
        $component->set('orderSearch', 'OUT-OTHER');
        $results = $component->get('searchResults');
        $this->assertCount(1, $results);
        $this->assertSame($other->id, $results->first()->id);

        // Pilih dari hasil pencarian -- order aktif ke-set, search box
        // dikosongkan lagi (siap dipakai buat "Ganti Order" berikutnya).
        $component->call('selectOrder', $other->id)
            ->assertSet('outboundOrderId', $other->id)
            ->assertSet('orderSearch', '');
    }

    public function test_ganti_order_clears_selection_back_to_search(): void
    {
        Livewire::test(PickList::class, ['outboundOrderId' => $this->order->id])
            ->assertSet('outboundOrderId', $this->order->id)
            ->call('selectOrder', null)
            ->assertSet('outboundOrderId', null);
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
