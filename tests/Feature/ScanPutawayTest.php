<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\ScanPutaway;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Setting;
use App\Models\Product;
use App\Models\User;
use App\Services\CageLookupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ScanPutawayTest extends TestCase
{
    use RefreshDatabase;

    protected Cage $cage;

    protected Location $suggested;

    protected Location $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        // Lokasi disarankan = urutan kanonik pertama (chamber A sebelum B).
        $this->suggested = Location::create(['kode' => 'A-01-1', 'chamber' => 'A', 'baris' => '01', 'level' => '1']);
        $this->other = Location::create(['kode' => 'B-01-1', 'chamber' => 'B', 'baris' => '01', 'level' => '1']);

        $cageAsset = CageAsset::create(['kode' => 'CG-TEST-0001', 'barcode' => 'CG-TEST-0001', 'pallet_type_id' => $pallet->id]);

        $this->cage = Cage::create([
            'cage_asset_id' => $cageAsset->id, 'inbound_id' => $order->id,
            'product_id' => $product->id, 'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'pallet_type_id' => $pallet->id,
            'gross_kg' => 220, 'tare_kg' => 20, 'net_kg' => 200, 'lot_no' => 'LOT1',
            'status' => CageStatus::PENDING, 'stock_status' => 'Normal', 'tgl_masuk' => now()->toDateString(),
        ]);
    }

    public function test_empty_scan_explains_what_to_enter(): void
    {
        Livewire::test(ScanPutaway::class)->call('scan', '   ')
            ->assertSet('status', 'error')->assertSet('step', 'cage')
            ->assertSee('Pindai atau ketik kode cage terlebih dahulu.')
            ->assertDispatched('scan-fed-back', status: 'error');
    }

    public function test_scan_validation_is_visible_and_acknowledged_for_scanner_and_queue(): void
    {
        $this->mock(CageLookupService::class, function ($mock) {
            $mock->shouldReceive('closedReceiptMessage')->andThrow(
                ValidationException::withMessages(['barcode' => 'Data cage berubah. Perbarui antrean.'])
            );
        });
        foreach (['scan', 'selectCage'] as $action) {
            Livewire::test(ScanPutaway::class)->call($action, 'CG-TEST-0001')
                ->assertSet('status', 'error')->assertSet('step', 'cage')
                ->assertSee('Data cage berubah. Perbarui antrean.')
                ->assertDispatched('scan-fed-back', status: 'error');
        }
        $this->assertSame(CageStatus::PENDING, $this->cage->fresh()->status);
    }

    public function test_scan_cage_then_matching_suggested_location_waits_for_explicit_save(): void
    {
        $component = Livewire::test(ScanPutaway::class)
            ->call('scan', 'CG-TEST-0001')
            ->assertSet('step', 'location')
            ->call('scan', $this->suggested->kode)
            ->assertSet('step', 'confirm');

        $this->assertSame(CageStatus::PENDING, $this->cage->fresh()->status);
        $this->assertNull($this->cage->fresh()->location_id);
        $this->assertDatabaseMissing('activity_logs', ['aksi' => 'putaway.scan']);

        $component->call('savePutaway')->assertSet('step', 'cage'); // reset setelah sukses

        $this->cage->refresh();
        $this->assertEquals(CageStatus::STORED, $this->cage->status);
        $this->assertEquals($this->suggested->id, $this->cage->location_id);
        $this->assertNotNull($this->cage->placed_at);
    }

    public function test_scan_cage_then_different_location_requires_reason(): void
    {
        Livewire::test(ScanPutaway::class)
            ->call('scan', 'CG-TEST-0001')
            ->call('scan', $this->other->kode)
            ->assertSet('step', 'confirm');

        $this->cage->refresh();
        $this->assertEquals(CageStatus::PENDING, $this->cage->status, 'Belum boleh STORED sebelum alasan diisi');
    }

    public function test_confirm_reason_without_selecting_one_is_rejected(): void
    {
        Livewire::test(ScanPutaway::class)
            ->call('scan', 'CG-TEST-0001')
            ->call('scan', $this->other->kode)
            ->call('savePutaway')
            ->assertSet('step', 'confirm'); // tetap di step ini, belum tersimpan

        $this->cage->refresh();
        $this->assertEquals(CageStatus::PENDING, $this->cage->status);
    }

    public function test_confirm_reason_with_selection_stores_to_override_location(): void
    {
        Livewire::test(ScanPutaway::class)
            ->call('scan', 'CG-TEST-0001')
            ->call('scan', $this->other->kode)
            ->set('reason', 'lokasi_penuh')
            ->call('savePutaway');

        $this->cage->refresh();
        $this->assertEquals(CageStatus::STORED, $this->cage->status);
        $this->assertEquals($this->other->id, $this->cage->location_id);
    }

    /**
     * Review 2 Y1 + Y10 (2026-09-07): tabel "Berhasil Di-Putaway Sesi
     * Ini" dulu (a) tampilkan kode alasan mentah ("lokasi_penuh", bukan
     * "Lokasi penuh"), (b) Cage ID teks biasa, tidak bisa diklik ke
     * detail cage-nya.
     */
    public function test_recent_putaway_table_shows_human_reason_label_and_cage_drawer_action(): void
    {
        $component = Livewire::test(ScanPutaway::class)
            ->call('scan', 'CG-TEST-0001')
            ->call('scan', $this->other->kode)
            ->set('reason', 'lokasi_penuh')
            ->call('savePutaway');

        $html = $component->html();
        $this->assertStringContainsString('Lokasi penuh', $html);
        $this->assertStringNotContainsString('>lokasi_penuh<', $html);
        $this->assertStringContainsString('open-record-drawer', $html);
        $this->assertStringContainsString("kind: 'cage', id: {$this->cage->id}", $html);
    }

    public function test_scanning_unknown_cage_barcode_shows_error_and_stays_on_cage_step(): void
    {
        Livewire::test(ScanPutaway::class)
            ->call('scan', 'BARCODE-TIDAK-ADA')
            ->assertSet('step', 'cage')
            ->assertSet('status', 'error');
    }

    public function test_operator_can_rescan_each_label_after_an_unknown_barcode(): void
    {
        Livewire::test(ScanPutaway::class)
            ->call('scan', 'CAGE-INCONNU')
            ->assertSee('Barcode cage tidak ditemukan.')
            ->assertSet('step', 'cage')
            ->call('scan', $this->cage->receipt_number)
            ->assertSet('step', 'location')
            ->call('scan', 'LOKASI-TIDAK-ADA')
            ->assertSee('Barcode lokasi tidak ditemukan.')
            ->assertSet('step', 'location')
            ->assertSet('scannedCageId', $this->cage->id)
            ->call('scan', $this->suggested->kode)
            ->assertSet('step', 'confirm');

        $this->assertSame(CageStatus::PENDING, $this->cage->fresh()->status);
    }

    public function test_double_scan_same_cage_after_stored_is_rejected_idempotently(): void
    {
        // Putaway pertama sukses.
        Livewire::test(ScanPutaway::class)
            ->call('scan', 'CG-TEST-0001')
            ->call('scan', $this->suggested->kode)->call('savePutaway');

        $this->cage->refresh();
        $this->assertEquals(CageStatus::STORED, $this->cage->status);

        // Scan ulang cage yang sama di sesi baru — harus ditolak, bukan
        // diproses ulang.
        Livewire::test(ScanPutaway::class)
            ->call('scan', 'CG-TEST-0001')
            ->assertSet('step', 'cage')
            ->assertSet('status', 'error');
    }

    public function test_cancelling_confirmation_and_saving_without_a_selected_location_do_not_write(): void
    {
        $component = Livewire::test(ScanPutaway::class)
            ->call('savePutaway')
            ->call('scan', 'CG-TEST-0001')
            ->call('scan', $this->suggested->kode)
            ->call('cancelReason')->assertSet('step', 'location')
            ->call('savePutaway');

        $this->assertSame(CageStatus::PENDING, $this->cage->fresh()->status);
        $this->assertNull($this->cage->fresh()->location_id);
        $this->assertDatabaseMissing('activity_logs', ['aksi' => 'putaway.scan']);
    }

    public function test_save_rechecks_a_destination_blocked_after_selection(): void
    {
        $component = Livewire::test(ScanPutaway::class)
            ->call('scan', 'CG-TEST-0001')->call('scan', $this->suggested->kode);
        $this->suggested->update(['status' => 'blocked']);

        $component->call('savePutaway')->assertSet('status', 'error');
        $this->assertSame(CageStatus::PENDING, $this->cage->fresh()->status);
        $this->assertDatabaseMissing('activity_logs', ['aksi' => 'putaway.scan']);
    }

    public function test_invalid_override_reason_is_rejected(): void
    {
        Livewire::test(ScanPutaway::class)
            ->call('scan', 'CG-TEST-0001')->call('scan', $this->other->kode)
            ->set('reason', 'unknown-reason')->call('savePutaway')
            ->assertSet('step', 'confirm')->assertSet('status', 'error');

        $this->assertSame(CageStatus::PENDING, $this->cage->fresh()->status);
    }

    public function test_full_location_is_rejected(): void
    {
        Setting::current()->update(['max_stack_height' => 1]);

        // Isi lokasi disarankan dengan cage lain yang sudah STORED di sana.
        $otherCageAsset = CageAsset::create(['kode' => 'CG-TEST-0002', 'barcode' => 'CG-TEST-0002', 'pallet_type_id' => $this->cage->pallet_type_id]);
        Cage::create([
            'cage_asset_id' => $otherCageAsset->id, 'inbound_id' => $this->cage->inbound_id,
            'product_id' => $this->cage->product_id, 'customer_id' => $this->cage->customer_id,
            'jumlah_dus_awal' => 5, 'jumlah_dus_sisa' => 5, 'pallet_type_id' => $this->cage->pallet_type_id,
            'gross_kg' => 100, 'tare_kg' => 20, 'net_kg' => 80, 'lot_no' => 'LOT2',
            'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => now()->toDateString(),
            'location_id' => $this->suggested->id,
        ]);

        Livewire::test(ScanPutaway::class)
            ->call('scan', 'CG-TEST-0001')
            ->call('scan', $this->suggested->kode)
            ->assertSet('status', 'error');

        $this->cage->refresh();
        $this->assertEquals(CageStatus::PENDING, $this->cage->status);
    }

    /**
     * Review #1 D-7 (2026-08-31): status Inbound Order otomatis jadi
     * 'selesai' begitu semua cage-nya sudah di-putaway (tidak ada lagi yang
     * PENDING) -- lihat App\Models\InboundOrder::syncStatusFromCages().
     */
    public function test_putaway_marks_inbound_order_as_selesai_once_all_cages_stored(): void
    {
        $order = $this->cage->inboundOrder;
        $order->update(['status' => 'proses']);

        Livewire::test(ScanPutaway::class)
            ->call('scan', 'CG-TEST-0001')
            ->call('scan', $this->suggested->kode)->call('savePutaway');

        $this->assertEquals('selesai', $order->fresh()->status);
    }

    public function test_recent_history_only_shows_own_putaways_from_today_and_the_previous_two_days(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 22)->setTime(12, 0));
        $userId = auth()->id();
        $otherUser = User::factory()->create();
        foreach ([
            ['old', today()->subDays(2)->subSecond(), $userId, 'putaway.scan', 'cages'],
            ['boundary', today()->subDays(2), $userId, 'putaway.scan', 'cages'],
            ['latest-a', now(), $userId, 'putaway.scan', 'cages'],
            ['latest-b', now(), $userId, 'putaway.scan', 'cages'],
            ['future', now()->addSecond(), $userId, 'putaway.scan', 'cages'],
            ['other-user', now(), $otherUser->id, 'putaway.scan', 'cages'],
            ['other-action', now(), $userId, 'pick.scan', 'cages'],
            ['other-table', now(), $userId, 'putaway.scan', 'picks'],
        ] as [$code, $time, $actor, $action, $table]) {
            ActivityLog::create(['user_id' => $actor, 'aksi' => $action, 'tabel' => $table,
                'record_id' => $this->cage->id, 'waktu' => $time,
                'metadata' => ['cage_code' => $code, 'location_code' => '1-02-03']]);
        }
        $page = Livewire::test(ScanPutaway::class)
            ->assertSee('Riwayat peletakan Anda dalam 3 hari terakhir.');
        $this->assertSame(['latest-b', 'latest-a', 'boundary'], $page->instance()->recentPutaways->pluck('cage_code')->all());
        $this->assertSame('1-02-03', $page->instance()->recentPutaways->first()['location_code']);
    }

    public function test_recent_history_does_not_silently_drop_entries_within_the_three_day_window(): void
    {
        foreach (range(1, 55) as $index) {
            ActivityLog::create(['user_id' => auth()->id(), 'aksi' => 'putaway.scan', 'tabel' => 'cages',
                'record_id' => $this->cage->id, 'waktu' => now()->subMinutes($index),
                'metadata' => ['cage_code' => 'RECENT-'.$index]]);
        }
        $this->assertCount(55, Livewire::test(ScanPutaway::class)->instance()->recentPutaways);
    }

    public function test_recent_history_has_a_clear_empty_state(): void
    {
        Livewire::test(ScanPutaway::class)->assertSee('Riwayat Peletakan Saya')
            ->assertSee('Belum ada peletakan Anda dalam 3 hari terakhir.');
    }
}
