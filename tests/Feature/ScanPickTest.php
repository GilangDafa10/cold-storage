<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\ScanPick;
use App\Models\ActivityLog;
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
use App\Models\StockMovement;
use App\Models\User;
use App\Services\FifoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScanPickTest extends TestCase
{
    use RefreshDatabase;

    protected Customer $customer;

    protected OutboundOrder $order;

    protected Cage $cage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        $this->customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $palletType = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'A-01-1', 'chamber' => 'A']);

        $cageAsset = CageAsset::create(['kode' => 'CG-TEST-1', 'barcode' => 'CG-TEST-1', 'pallet_type_id' => $palletType->id]);

        $this->cage = Cage::create([
            'cage_asset_id' => $cageAsset->id,
            'inbound_id' => $inbound->id,
            'product_id' => $product->id,
            'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 20,
            'pallet_type_id' => $palletType->id,
            'gross_kg' => 420,
            'tare_kg' => 20,
            'net_kg' => 400,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED->value,
            'location_id' => $location->id,
            'tgl_masuk' => now()->subDays(5),
        ]);

        $this->order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now(), 'status' => 'proses']);
        OutboundLine::create(['outbound_id' => $this->order->id, 'product_id' => $product->id, 'qty_diminta' => 12, 'uom' => 'dus']);
        app(FifoService::class)->generatePickList($this->order->fresh());
    }

    /**
     * Review 2 O6 (2026-09-07): pick list dulu baru kelihatan SETELAH
     * scan satu cage (order harus "aktif" dulu) -- sekarang harus
     * kelihatan SEBELUM scan apa pun (spec §7.4), TAPI tanpa nama
     * customer/no. order (redesign 2026-09-03, lihat docblock ScanPick).
     */
    public function test_pending_picks_queue_shows_before_any_scan_without_customer_or_order_no(): void
    {
        $component = Livewire::test(ScanPick::class);

        $queue = $component->get('pendingPicksQueue');

        $this->assertCount(1, $queue);
        $this->assertSame('CG-TEST-1', $queue->first()->cage->cage_id);

        $html = $component->html();
        $this->assertStringContainsString('CG-TEST-1', $html);
        $this->assertStringContainsString('Pick List — Menunggu Pengambilan', $html);
        // Nama customer TIDAK boleh bocor ke driver sebelum scan.
        $this->assertStringNotContainsString('PT Uji', $html);
        $this->assertStringNotContainsString($this->order->no, $html);
    }

    public function test_pending_picks_queue_excludes_already_picked_rows(): void
    {
        // qty_diminta (12) < jumlah_dus_sisa cage (20) -- setup() ini
        // selalu partial, harus lewat reweigh dulu supaya benar-benar
        // finalize (lihat test_scan_matching_cage_then_partial_dus_requires_reweigh).
        Livewire::test(ScanPick::class)
            ->call('scan', 'CG-TEST-1')
            ->call('confirmDus')->call('savePick')
            ->set('grossBaru', 176)
            ->call('confirmReweigh')->call('savePick');

        $queue = Livewire::test(ScanPick::class)->get('pendingPicksQueue');

        $this->assertCount(0, $queue);
    }

    public function test_scan_wrong_barcode_shows_error_and_blocks(): void
    {
        // TIDAK pre-select outboundOrderId -- redesign 2026-09-03, scan
        // adalah entry point pertama, tidak ada lagi dropdown pilih order.
        Livewire::test(ScanPick::class)
            ->call('scan', 'BARCODE-TIDAK-ADA')
            ->assertSet('status', 'error')
            ->assertSet('step', 'cage');

        $this->assertNull(Pick::first()->picked_at);
    }

    public function test_partial_review_and_edit_do_not_change_stock_before_explicit_save(): void
    {
        $pick = Pick::where('cage_id', $this->cage->id)->firstOrFail();
        $component = Livewire::test(ScanPick::class)->call('scan', 'CG-TEST-1')
            ->call('confirmDus')->set('grossBaru', 190)->call('confirmReweigh')
            ->assertSet('step', 'confirm')->assertSee('Ringkasan pengambilan');
        $this->assertNull($pick->fresh()->picked_at);
        $this->assertSame(20, $this->cage->fresh()->jumlah_dus_sisa);
        $this->assertDatabaseCount('stock_movements', 0);
        $component->call('editQuantity')->assertSet('step', 'confirm-dus')
            ->assertSet('grossBaru', null)->call('confirmDus')->set('grossBaru', 190)
            ->call('confirmReweigh')->call('savePick')->call('savePick');
        $this->assertNotNull($pick->fresh()->picked_at);
        $this->assertSame(8, $this->cage->fresh()->jumlah_dus_sisa);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_full_pick_requires_final_confirmation_and_cancel_leaves_stock_unchanged(): void
    {
        $pick = Pick::where('cage_id', $this->cage->id)->firstOrFail();
        $component = Livewire::test(ScanPick::class)->call('scan', 'CG-TEST-1')
            ->set('dusAktual', 20)->call('confirmDus')->assertSet('step', 'confirm');
        $this->assertNull($pick->fresh()->picked_at);
        $component->call('cancelScan')->assertSet('step', 'cage');
        $this->assertSame(20, $this->cage->fresh()->jumlah_dus_sisa);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_scan_matching_cage_auto_resolves_order_without_preselecting(): void
    {
        // Order minta 12, cage punya 20 -- driver ambil semua 20 (bukan
        // cuma 12 rencana) supaya tidak perlu bolak-balik. `outboundOrderId`
        // SENGAJA tidak di-mount -- ini inti redesign: scan cage duluan,
        // sistem yang mencocokkan ke order yang benar sendiri.
        Livewire::test(ScanPick::class)
            ->call('scan', 'CG-TEST-1')
            ->assertSet('step', 'confirm-dus')
            ->assertSet('outboundOrderId', $this->order->id)
            ->set('dusAktual', 20)
            ->call('confirmDus')->call('savePick')
            ->assertSet('status', 'success');

        $pick = Pick::where('cage_id', $this->cage->id)->firstOrFail();
        $this->assertSame(20, $pick->dus_aktual);
        $this->assertNotNull($pick->picked_at);

        $this->cage->refresh();
        $this->assertSame(CageStatus::PICKED, $this->cage->status);
        $this->assertSame(0, $this->cage->jumlah_dus_sisa);
    }

    public function test_scan_matching_cage_then_partial_dus_requires_reweigh(): void
    {
        Livewire::test(ScanPick::class, ['outboundOrderId' => $this->order->id])
            ->call('scan', 'CG-TEST-1')
            ->set('dusAktual', 12)
            ->call('confirmDus')->call('savePick')
            ->assertSet('step', 'reweigh')
            ->set('grossBaru', 190)
            ->call('confirmReweigh')->call('savePick')
            ->assertSet('status', 'success')
            ->assertSet('step', 'cage');

        $pick = Pick::where('cage_id', $this->cage->id)->firstOrFail();
        $this->assertSame(12, $pick->dus_aktual);
        $this->assertEquals(230.00, $pick->net_kg_keluar); // 400 - (190-20)

        $this->cage->refresh();
        $this->assertSame(CageStatus::PARTIAL, $this->cage->status);
        $this->assertSame(8, $this->cage->jumlah_dus_sisa);
        $this->assertSame('CG-TEST-1', $this->cage->cage_id);
    }

    public function test_reweigh_without_value_is_rejected(): void
    {
        Livewire::test(ScanPick::class, ['outboundOrderId' => $this->order->id])
            ->call('scan', 'CG-TEST-1')
            ->set('dusAktual', 12)
            ->call('confirmDus')->call('savePick')
            ->assertSet('step', 'reweigh')
            ->set('grossBaru', null)
            ->call('confirmReweigh')->call('savePick')
            ->assertSet('status', 'error')
            ->assertSet('step', 'reweigh');

        $this->assertNull(Pick::where('cage_id', $this->cage->id)->first()->picked_at);
    }

    public static function invalidReweighInputs(): array
    {
        return [
            'missing' => [null, 'wajib diisi'],
            'negative' => [-1.0, 'angka valid'],
            'zero gross' => [0.0, 'masih ada dus tersisa'],
            'below tare' => [10.0, 'masih ada dus tersisa'],
            'equal to tare' => [20.0, 'masih ada dus tersisa'],
            'rounds to zero net' => [20.004, 'masih ada dus tersisa'],
            'unchanged weight' => [420.0, 'lebih kecil dari berat sebelum pengambilan'],
            'rounds to unchanged weight' => [419.999, 'lebih kecil dari berat sebelum pengambilan'],
            'increased weight' => [450.0, 'lebih kecil dari berat sebelum pengambilan'],
        ];
    }

    #[DataProvider('invalidReweighInputs')]
    public function test_reweigh_error_preserves_form_and_allows_correction_without_rescanning(?float $gross, string $message): void
    {
        $pick = Pick::where('cage_id', $this->cage->id)->firstOrFail();
        $cageBefore = $this->cage->fresh()->getAttributes();
        $pickBefore = $pick->getAttributes();
        $orderBefore = $this->order->fresh()->getAttributes();
        $movementCount = StockMovement::count();
        $logCount = ActivityLog::count();

        $component = Livewire::test(ScanPick::class)
            ->call('scan', 'CG-TEST-1')
            ->call('confirmDus')->call('savePick')
            ->assertSet('step', 'reweigh')
            ->set('grossBaru', $gross)
            ->call('confirmReweigh');
        if ($component->get('step') === 'confirm') {
            $component->call('savePick');
        }
        $component->assertSet('status', 'error')
            ->assertSet('step', 'reweigh')
            ->assertSet('scannedPickId', $pick->id)
            ->assertSet('dusAktual', 12)
            ->assertSet('grossBaru', $gross)
            ->assertSee($message)
            ->assertDispatched('scan-fed-back', status: 'error');

        $this->assertSame($cageBefore, $this->cage->fresh()->getAttributes());
        $this->assertSame($pickBefore, $pick->fresh()->getAttributes());
        $this->assertSame($orderBefore, $this->order->fresh()->getAttributes());
        $this->assertSame($movementCount, StockMovement::count());
        $this->assertSame($logCount, ActivityLog::count());
        $this->assertTrue($component->get('recentPicks')->isEmpty());

        $component->set('grossBaru', 190)->call('confirmReweigh')->call('savePick')
            ->assertSet('status', 'success')->assertSet('step', 'cage')
            ->assertSet('scannedPickId', null);
        $this->assertSame(8, $this->cage->fresh()->jumlah_dus_sisa);
        $this->assertEquals(230, $pick->fresh()->net_kg_keluar);
        $this->assertSame($movementCount + 1, StockMovement::count());

        // Pengulangan request setelah sukses tidak boleh membuat movement kedua.
        $component->call('confirmReweigh')->call('savePick');
        $this->assertSame($movementCount + 1, StockMovement::count());
    }

    public function test_cancel_reweigh_after_weight_error_returns_to_quantity_confirmation(): void
    {
        Livewire::test(ScanPick::class)
            ->call('scan', 'CG-TEST-1')->call('confirmDus')->call('savePick')
            ->set('grossBaru', 450)->call('confirmReweigh')->call('savePick')
            ->assertSet('step', 'reweigh')
            ->call('cancelReweigh')
            ->assertSet('step', 'confirm-dus')
            ->assertSet('grossBaru', null)
            ->assertSet('message', null);

        $this->assertNull(Pick::firstOrFail()->picked_at);
        $this->assertSame(20, $this->cage->fresh()->jumlah_dus_sisa);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_reweigh_rechecks_latest_weight_and_invalidates_only_weight_input(): void
    {
        $pick = Pick::firstOrFail();
        $component = Livewire::test(ScanPick::class)
            ->call('scan', 'CG-TEST-1')->call('confirmDus')->call('savePick');

        $this->cage->update(['gross_kg' => 170, 'net_kg' => 150]);
        $component->set('grossBaru', 190)->call('confirmReweigh')->call('savePick')
            ->assertSet('status', 'error')->assertSet('step', 'reweigh')
            ->assertSet('scannedPickId', $pick->id)
            ->assertSee('lebih kecil dari berat sebelum pengambilan');
        $this->assertNull($pick->fresh()->picked_at);
        $this->assertEquals(150, $this->cage->fresh()->net_kg);
        $this->assertDatabaseCount('stock_movements', 0);

        $component->set('grossBaru', 100)->call('confirmReweigh')->call('savePick')->assertSet('status', 'success');
        $this->assertEquals(70, $pick->fresh()->net_kg_keluar);
        $this->assertEquals(80, $this->cage->fresh()->net_kg);
    }

    public function test_dus_aktual_exceeding_sisa_is_rejected_before_reaching_service(): void
    {
        Livewire::test(ScanPick::class, ['outboundOrderId' => $this->order->id])
            ->call('scan', 'CG-TEST-1')
            ->set('dusAktual', 999)
            ->call('confirmDus')->call('savePick')
            ->assertSet('status', 'error')
            ->assertSet('step', 'confirm-dus');
    }

    public function test_scan_falls_back_to_global_search_when_active_order_has_no_match(): void
    {
        // `outboundOrderId` sudah "aktif" dari sesi sebelumnya (mis. abis
        // scan cage lain punya order berbeda), tapi cage yang discan
        // sekarang bukan bagian dari order itu -- HARUS tetap ketemu lewat
        // pencarian global, bukan ditolak begitu saja seperti desain lama
        // (yang mengunci ke satu order lewat dropdown). Ini pola utama
        // redesign: tidak ada order yang "mengunci" scan berikutnya.
        $otherOrder = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now(), 'status' => 'proses']);

        Livewire::test(ScanPick::class, ['outboundOrderId' => $otherOrder->id])
            ->call('scan', 'CG-TEST-1')
            ->assertSet('status', 'success')
            ->assertSet('step', 'confirm-dus')
            ->assertSet('outboundOrderId', $this->order->id);
    }

    public function test_scan_matching_multiple_pending_orders_requires_disambiguation(): void
    {
        // FifoService saat ini tidak mengecualikan cage yang sudah
        // "dijanjikan" ke pick list order lain yang belum discan -- jadi
        // cage yang sama bisa nyangkut di dua order sekaligus. Redesign
        // TIDAK auto-pilih salah satu (risiko salah FIFO/billing) dan
        // TIDAK balik ke dropdown daftar-semua-order -- cuma nomor order
        // dari yang benar-benar match yang ditampilkan.
        $secondOrder = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now(), 'no' => 'OUT-SECOND', 'status' => 'proses']);
        $secondLine = OutboundLine::create(['outbound_id' => $secondOrder->id, 'product_id' => $this->cage->product_id, 'qty_diminta' => 5, 'uom' => 'dus']);
        $secondPick = Pick::create(['outbound_id' => $secondOrder->id, 'outbound_line_id' => $secondLine->id, 'cage_id' => $this->cage->id, 'dus_rencana' => 5]);

        $component = Livewire::test(ScanPick::class)
            ->call('scan', 'CG-TEST-1')
            ->assertSet('step', 'disambiguate')
            ->assertSet('status', 'idle');

        $orderNumbers = collect($component->get('ambiguousPicks'))->pluck('order_no')->all();
        $this->assertContains($this->order->no, $orderNumbers);
        $this->assertContains('OUT-SECOND', $orderNumbers);

        // Pilih kandidat order kedua -- resolve ke pick yang benar, bukan
        // yang pertama ditemukan (Pick::first() dsb).
        $component
            ->call('chooseAmbiguousPick', $secondPick->id)
            ->assertSet('step', 'confirm-dus')
            ->assertSet('status', 'success')
            ->assertSet('outboundOrderId', $secondOrder->id)
            ->assertSet('scannedPickId', $secondPick->id);
    }

    public static function nonNormalConfirmationCases(): array
    {
        return [
            'Hold full' => ['Hold', true],
            'Hold partial' => ['Hold', false],
            'Damaged full' => ['Damaged', true],
            'Damaged partial' => ['Damaged', false],
        ];
    }

    #[DataProvider('nonNormalConfirmationCases')]
    public function test_stock_status_changed_after_scan_rejects_confirmation_and_retains_pending_pick(string $stockStatus, bool $fullPick): void
    {
        $pick = Pick::where('cage_id', $this->cage->id)->firstOrFail();
        $component = Livewire::test(ScanPick::class)
            ->call('scan', 'CG-TEST-1')
            ->assertSet('step', 'confirm-dus')
            ->set('dusAktual', $fullPick ? 20 : 12);

        if (! $fullPick) {
            $component->call('confirmDus')->call('savePick')->assertSet('step', 'reweigh');
        }

        $this->cage->update(['stock_status' => $stockStatus]);
        $cageBefore = $this->cage->fresh()->getAttributes();
        $pickBefore = $pick->getAttributes();
        $orderBefore = $this->order->fresh()->getAttributes();
        $movementCount = StockMovement::count();
        $logCount = ActivityLog::count();

        if ($fullPick) {
            $component->call('confirmDus');
        } else {
            $component->set('grossBaru', 190)->call('confirmReweigh');
        }
        if ($component->get('step') === 'confirm') {
            $component->call('savePick');
        }

        $component
            ->assertSet('status', 'error')
            ->assertSet('step', 'cage')
            ->assertSet('scannedPickId', null)
            ->assertSet('message', 'Pengambilan ditolak karena stok cage tidak berstatus Normal (Hold/Damaged). Hubungi admin untuk meninjau pick list.')
            ->assertDispatched('scan-fed-back', status: 'error');

        $this->assertSame($cageBefore, $this->cage->fresh()->getAttributes());
        $this->assertSame($pickBefore, $pick->fresh()->getAttributes());
        $this->assertSame($orderBefore, $this->order->fresh()->getAttributes());
        $this->assertSame($movementCount, StockMovement::count());
        $this->assertSame($logCount, ActivityLog::count());
        $this->assertTrue($component->get('recentPicks')->isEmpty());
        $this->assertSame([$pick->id], $component->get('pendingPicksQueue')->pluck('id')->all());
    }
}
