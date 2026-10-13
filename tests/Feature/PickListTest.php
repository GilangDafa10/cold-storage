<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\PickList;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\User;
use App\Services\FifoGroupingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PickListTest extends TestCase
{
    use RefreshDatabase;

    protected Customer $customer;

    protected Product $product;

    protected OutboundOrder $order;

    protected PalletType $palletType;

    protected InboundOrder $inbound;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        $this->customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $this->palletType = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $this->inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);

        $this->makeCage(['cage_id' => 'CG-TEST-1']);

        $this->order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now(), 'status' => 'draft']);
        OutboundLine::create(['outbound_id' => $this->order->id, 'product_id' => $this->product->id, 'qty_diminta' => 5, 'uom' => 'dus']);
    }

    protected function makeCage(array $overrides = []): Cage
    {
        static $seq = 0;
        $seq++;

        $kode = $overrides['cage_id'] ?? "CG-AUTO-{$seq}";
        $barcode = $overrides['barcode'] ?? $kode;
        unset($overrides['cage_id'], $overrides['barcode']);

        $cageAsset = CageAsset::create(['kode' => $kode, 'barcode' => $barcode, 'pallet_type_id' => $this->palletType->id]);
        $location = Location::create([
            'kode' => "PICK-L{$seq}",
            'chamber' => 'PICK',
            'level' => (string) $seq,
        ]);

        return Cage::create(array_merge([
            'cage_asset_id' => $cageAsset->id,
            'inbound_id' => $this->inbound->id,
            'product_id' => $this->product->id,
            'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 20,
            'pallet_type_id' => $this->palletType->id,
            'gross_kg' => 420,
            'tare_kg' => 20,
            'net_kg' => 400,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED->value,
            'tgl_masuk' => now()->subDays(5),
            'location_id' => $location->id,
            'placed_at' => now(),
        ], $overrides));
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
        $otherCage = $this->makeCage(['cage_id' => 'CG-TEST-2', 'lot_no' => 'LOT2', 'tgl_masuk' => now()->subDays(1)]);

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
        $this->assertSame('Override manual: Cage FIFO rusak, dipindah manual', $pick->fifo_selection_reason);
        $this->assertSame(app(FifoGroupingService::class)->snapshot($otherCage), $pick->only([
            'fifo_mode_snapshot',
            'fifo_group_key',
            'fifo_group_label',
        ]));
        $this->assertDatabaseHas('activity_logs', [
            'aksi' => 'outbound.override_cage',
            'tabel' => 'picks',
            'record_id' => $pick->id,
        ]);
    }

    public function test_generated_group_label_is_visible_in_pick_list(): void
    {
        $component = Livewire::test(PickList::class, ['outboundOrderId' => $this->order->id])
            ->call('generate');

        $pick = Pick::where('outbound_id', $this->order->id)->firstOrFail();

        $this->assertNotNull($pick->fifo_group_label);
        $this->assertNotNull($pick->fifo_selection_reason);
        $component->assertSee($pick->fifo_group_label);
        $component->assertSee($pick->fifo_selection_reason);
    }

    public function test_blocked_oldest_group_warning_persists_after_reload(): void
    {
        $old = Cage::firstOrFail();
        $old->update([
            'tgl_masuk' => '2026-10-05',
            'placed_at' => '2026-10-05 08:00:00',
        ]);
        $this->makeCage([
            'cage_id' => 'CG-BLOCKER',
            'tgl_masuk' => '2026-10-13',
            'placed_at' => '2026-10-13 08:00:00',
            'location_id' => $old->location_id,
        ]);

        Livewire::test(PickList::class, ['outboundOrderId' => $this->order->id])
            ->call('generate')
            ->assertSee('Kelompok yang lebih baru tidak dipilih');

        $this->assertDatabaseCount('picks', 0);
        $this->assertNotNull(OutboundLine::firstOrFail()->fifo_warning);

        Livewire::test(PickList::class, ['outboundOrderId' => $this->order->id])
            ->assertSee('Kelompok yang lebih baru tidak dipilih');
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
        $otherCage = $this->makeCage(['cage_id' => 'CG-TEST-2', 'lot_no' => 'LOT2', 'tgl_masuk' => now()->subDays(1)]);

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

    /**
     * Revisi lanjutan #5 (2026-09-23): expiry cage yang terpilih wajib
     * kelihatan di tabel Pick List -- konteks yang wajib ada supaya
     * peringatan "expiry lebih dekat" (item #2, test di bawah) masuk
     * akal (bandingkan dengan apa).
     */
    public function test_expiry_column_shows_selected_cage_expiry_date(): void
    {
        Cage::where('lot_no', 'LOT1')->update(['expiry_date' => '2026-12-25']);

        Livewire::test(PickList::class, ['outboundOrderId' => $this->order->id])
            ->call('generate')
            ->assertSee('25/12/2026');
    }

    /**
     * Revisi lanjutan #2 (2026-09-23, acceptance checklist §18): FIFO
     * pilih cage TERTUA (tgl_masuk), tapi ada cage lain (customer+SKU
     * sama) dengan expiry lebih dekat -- harus tampil peringatan kuning
     * di baris pick itu, admin boleh lanjut apa adanya atau ganti lewat
     * action Override Cage yang sudah ada.
     */
    public function test_warning_shown_when_another_cage_has_a_nearer_expiry_than_the_one_fifo_picked(): void
    {
        // Cage bawaan setUp() (CG-TEST-1, tgl_masuk 5 hari lalu) yang akan
        // dipilih FIFO -- expiry-nya JAUH.
        Cage::where('lot_no', 'LOT1')->update(['expiry_date' => now()->addDays(60)]);

        // Cage lain masuk lebih BARU (jadi bukan giliran FIFO), tapi
        // expiry-nya jauh lebih DEKAT -- ini yang harus memicu peringatan.
        $this->makeCage(['cage_id' => 'CG-NEAR-EXPIRY', 'tgl_masuk' => now()->subDay(), 'expiry_date' => now()->addDays(3)]);

        Livewire::test(PickList::class, ['outboundOrderId' => $this->order->id])
            ->call('generate')
            ->assertSee('CG-NEAR-EXPIRY expiry lebih dekat');
    }

    public function test_no_warning_when_fifo_already_picked_the_nearest_expiry_cage(): void
    {
        Cage::where('lot_no', 'LOT1')->update(['expiry_date' => now()->addDays(3)]);
        $this->makeCage(['cage_id' => 'CG-FAR-EXPIRY', 'tgl_masuk' => now()->subDay(), 'expiry_date' => now()->addDays(60)]);

        Livewire::test(PickList::class, ['outboundOrderId' => $this->order->id])
            ->call('generate')
            ->assertDontSee('expiry lebih dekat');
    }

    /**
     * Revisi lanjutan #3 (2026-09-23): cage yang sudah lewat expiry
     * SENGAJA tetap muncul di dropdown Override (satu-satunya jalan
     * resmi cage kedaluwarsa boleh keluar), tapi ditandai jelas supaya
     * admin tidak salah pilih tanpa sadar konsekuensinya.
     */
    public function test_override_dropdown_marks_expired_cage_clearly(): void
    {
        $expired = $this->makeCage(['cage_id' => 'CG-EXPIRED', 'expiry_date' => now()->subDay()]);

        $component = Livewire::test(PickList::class, ['outboundOrderId' => $this->order->id]);
        $component->call('generate');

        $pick = Pick::where('outbound_id', $this->order->id)->firstOrFail();

        // Modal-nya benar-benar dirender -- label opsi harus menandai
        // jelas kalau cage itu sudah expired, bukan cuma tanggal polos.
        $component->mountTableAction('override', $pick)
            ->assertSee('⚠ EXPIRED');

        // Override dulu ke cage EXPIRED (satu-satunya jalan resmi
        // mengeluarkannya) -- harus tetap BERHASIL, bukan ditolak sistem.
        $component->setTableActionData([
            'cage_id' => $expired->id,
            'alasan_override' => 'Stock lain habis, keluarkan yang sudah expired atas persetujuan QC',
        ])->callMountedTableAction();

        $pick->refresh();
        $this->assertSame($expired->id, $pick->cage_id);
    }
}
