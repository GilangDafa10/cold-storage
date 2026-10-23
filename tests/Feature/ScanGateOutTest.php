<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\ScanGateOut;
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
use App\Models\User;
use App\Services\GateOutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ScanGateOutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    protected function makePickedCage(): Cage
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $palletType = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'A-01-1', 'chamber' => 'A']);
        $cageAsset = CageAsset::create(['kode' => 'CG-TEST-1', 'barcode' => 'CG-TEST-1', 'pallet_type_id' => $palletType->id]);

        $cage = Cage::create([
            'cage_asset_id' => $cageAsset->id,
            'inbound_id' => $inbound->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 0,
            'pallet_type_id' => $palletType->id,
            'gross_kg' => 0,
            'tare_kg' => 20,
            'net_kg' => 0,
            'lot_no' => 'LOT1',
            'status' => CageStatus::PICKED->value,
            'location_id' => $location->id,
            'tgl_masuk' => now()->subDays(5),
        ]);

        $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $product->id, 'qty_diminta' => 20, 'uom' => 'dus']);
        Pick::create([
            'outbound_id' => $order->id,
            'outbound_line_id' => $line->id,
            'cage_id' => $cage->id,
            'dus_rencana' => 20,
            'dus_aktual' => 20,
            'net_kg_keluar' => 400,
            'picked_by' => auth()->id(),
            'picked_at' => now(),
        ]);

        return $cage;
    }

    public function test_scan_picked_cage_completes_gate_out(): void
    {
        $cage = $this->makePickedCage();

        Livewire::test(ScanGateOut::class)
            ->call('scan', 'CG-TEST-1')->call('confirmExit')
            ->assertSet('status', 'success');

        $cage->refresh();
        $this->assertSame(CageStatus::OUT, $cage->status);
        $this->assertNull($cage->location_id);
    }

    public function test_gate_receipt_shows_server_time_and_next_scan_keeps_the_departure_saved(): void
    {
        $this->actingAs(User::factory()->create(['role' => \App\UserRole::GATE_SECURITY]));
        $cage = $this->makePickedCage();
        $pick = Pick::where('cage_id', $cage->id)->firstOrFail();
        $pick->update(['picked_at' => now()->subHours(3)]);

        $component = Livewire::test(ScanGateOut::class)
            ->assertSee('Menunggu 3 jam')->assertSee('Perlu diperiksa')
            ->call('scan', 'CG-TEST-1')->assertSet('step', 'confirm')
            ->assertSee('Kode cage')->assertSee('Jumlah keluar');
        $this->assertNull($pick->fresh()->gateout_at);

        $component->call('confirmExit')->assertSet('status', 'success')
            ->assertSee('Berhasil keluar')->assertSee('Waktu server')
            ->assertSee('Scan Berikutnya')->assertSee($pick->fresh()->gateout_at->format('d/m/Y H:i:s'));
        $exitTime = $pick->fresh()->gateout_at->toISOString();
        $component->call('cancelScan')->assertSet('status', 'idle')->assertSet('step', 'cage')
            ->assertDontSee('Scan Berikutnya')->assertSee('Identifikasi cage keluar');
        $this->assertSame($exitTime, $pick->fresh()->gateout_at->toISOString());
        $this->assertSame(1, ActivityLog::where('aksi', 'outbound.gate_out')->count());
    }

    public function test_scan_and_cancel_do_not_record_exit_and_confirmation_uses_current_server_time(): void
    {
        $cage = $this->makePickedCage();
        $pick = Pick::where('cage_id', $cage->id)->firstOrFail();
        $component = Livewire::test(ScanGateOut::class)
            ->call('scan', 'CG-TEST-1')->assertSet('step', 'confirm')
            ->assertSee('Ringkasan keluar gudang')->assertSee('Konfirmasi Keluar Sekarang');
        $this->assertNull($pick->fresh()->gateout_at);
        $this->assertSame(CageStatus::PICKED, $cage->fresh()->status);
        $component->call('cancelScan')->assertSet('step', 'cage');
        $this->assertNull($pick->fresh()->gateout_at);

        $component->call('scan', 'CG-TEST-1');
        $this->travel(5)->minutes();
        $component->call('confirmExit')->call('confirmExit')->assertSet('step', 'cage');
        $this->assertEqualsWithDelta(now()->getTimestamp(), $pick->fresh()->gateout_at->getTimestamp(), 1);
        $this->assertSame(1, ActivityLog::where('aksi', 'outbound.gate_out')->count());
        $this->travelBack();
    }

    public function test_exit_confirmation_rechecks_a_pick_completed_by_another_operator(): void
    {
        $cage = $this->makePickedCage();
        $component = Livewire::test(ScanGateOut::class)->call('scan', 'CG-TEST-1');
        $pick = Pick::where('cage_id', $cage->id)->firstOrFail();
        app(GateOutService::class)->execute('CG-TEST-1', auth()->user());
        $exit = $pick->fresh()->gateout_at->toISOString();
        $component->call('confirmExit')->assertSet('status', 'error');
        $this->assertSame($exit, $pick->fresh()->gateout_at->toISOString());
        $this->assertSame(1, ActivityLog::where('aksi', 'outbound.gate_out')->count());
    }

    public function test_confirmation_reports_a_pick_time_ahead_of_server_without_recording_exit(): void
    {
        $cage = $this->makePickedCage();
        $pick = Pick::where('cage_id', $cage->id)->firstOrFail();
        $pick->update(['picked_at' => now()->addHour()]);
        Livewire::test(ScanGateOut::class)->call('scan', 'CG-TEST-1')
            ->call('confirmExit')->assertSet('status', 'error')
            ->assertSee('Waktu keluar tidak boleh sebelum waktu pengambilan');
        $this->assertNull($pick->fresh()->gateout_at);
        $this->assertSame(CageStatus::PICKED, $cage->fresh()->status);
    }

    protected function makePartiallyPickedCage(): Cage
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $palletType = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'A-01-1', 'chamber' => 'A']);

        // Sisa 10 dus MASIH tersimpan di A-01-1 -- 15 dus lainnya sudah
        // dipick & mau naik truk (kasus persis R2: CG-260820-0001 di
        // review, ambil 15 dari 25 dus).
        $cageAsset = CageAsset::create(['kode' => 'CG-TEST-1', 'barcode' => 'CG-TEST-1', 'pallet_type_id' => $palletType->id]);

        $cage = Cage::create([
            'cage_asset_id' => $cageAsset->id,
            'inbound_id' => $inbound->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_awal' => 25,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $palletType->id,
            'gross_kg' => 220,
            'tare_kg' => 20,
            'net_kg' => 200,
            'lot_no' => 'LOT1',
            'status' => CageStatus::PARTIAL->value,
            'location_id' => $location->id,
            'tgl_masuk' => now()->subDays(5),
        ]);

        $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $product->id, 'qty_diminta' => 15, 'uom' => 'dus']);
        Pick::create([
            'outbound_id' => $order->id,
            'outbound_line_id' => $line->id,
            'cage_id' => $cage->id,
            'dus_rencana' => 15,
            'dus_aktual' => 15,
            'net_kg_keluar' => 300,
            'gross_kg_sisa' => 220,
            'net_kg_sisa' => 200,
            'picked_by' => auth()->id(),
            'picked_at' => now(),
        ]);

        return $cage;
    }

    public function test_scan_partially_picked_cage_completes_gate_out_for_that_pick_without_emptying_cage(): void
    {
        // Review 2 R2 (2026-09-07, keputusan user -- opsi minimal): cage
        // yang statusnya PARTIAL (masih ada sisa stock di gudang) harus
        // tetap bisa gate-out untuk porsi yang SUDAH dipick, tanpa
        // menganggap seluruh cage keluar.
        $cage = $this->makePartiallyPickedCage();

        Livewire::test(ScanGateOut::class)
            ->call('scan', 'CG-TEST-1')->call('confirmExit')
            ->assertSet('status', 'success');

        $cage->refresh();
        $this->assertSame(CageStatus::PARTIAL, $cage->status, 'cage TIDAK boleh jadi OUT -- sisa 10 dus masih fisik di gudang');
        $this->assertNotNull($cage->location_id, 'lokasi cage TIDAK boleh dikosongkan -- sisa stock masih di sana');

        $pick = Pick::where('cage_id', $cage->id)->firstOrFail();
        $this->assertNotNull($pick->gateout_at, 'baris pick yang naik truk tetap harus tercatat gate-out');
    }

    public function test_scan_unknown_barcode_shows_error(): void
    {
        Livewire::test(ScanGateOut::class)
            ->call('scan', 'TIDAK-ADA')->call('confirmExit')
            ->assertSet('status', 'error');
    }

    public function test_scan_cage_not_yet_picked_is_rejected(): void
    {
        $cage = $this->makePickedCage();
        $cage->update(['status' => CageStatus::STORED->value]);

        Livewire::test(ScanGateOut::class)
            ->call('scan', 'CG-TEST-1')->call('confirmExit')
            ->assertSet('status', 'error');

        $this->assertSame(CageStatus::STORED, $cage->fresh()->status);
    }

    public function test_double_scan_same_cage_is_rejected_idempotently(): void
    {
        $this->makePickedCage();

        $component = Livewire::test(ScanGateOut::class);
        $component->call('scan', 'CG-TEST-1')->call('confirmExit')->assertSet('status', 'success');
        $component->call('scan', 'CG-TEST-1')->call('confirmExit')->assertSet('status', 'error');
        $component->assertSet('message', 'Cage ini sudah dikonfirmasi keluar gudang sebelumnya (kemungkinan pindai ganda) — tidak diproses ulang.');
    }

    /**
     * Review 3 P8 (2026-09-08): pesan SALAH kalau cage PARTIAL di-scan
     * dobel -- beda dari cage PICKED di atas (status-nya sendiri langsung
     * jadi OUT saat gate-out pertama, jadi scan kedua otomatis kena
     * pengecekan status paling atas -> 'already-out'), cage PARTIAL
     * status-nya SENGAJA TIDAK PERNAH berubah jadi OUT (sisa stok masih
     * fisik di gudang) -- sebelum fix ini, scan kedua salah dianggap
     * 'not-ready' ("belum dipick sepenuhnya, atau statusnya tidak
     * sesuai"), padahal cage-nya justru SUDAH gate-out barusan. Petugas
     * gate yang baca pesan itu akan salah paham ada masalah pick list,
     * telepon admin padahal tidak ada yang salah.
     */
    public function test_double_scan_partially_picked_cage_shows_already_out_not_not_ready(): void
    {
        $this->makePartiallyPickedCage();

        $component = Livewire::test(ScanGateOut::class);
        $component->call('scan', 'CG-TEST-1')->call('confirmExit')->assertSet('status', 'success');

        $component->call('scan', 'CG-TEST-1')->call('confirmExit')->assertSet('status', 'error');
        $component->assertSet(
            'message',
            'Cage ini sudah dikonfirmasi keluar gudang sebelumnya (kemungkinan pindai ganda) — tidak diproses ulang.',
        );
    }

    /**
     * Review 3 S15 (2026-09-08): "Scan Gate-Out tidak punya daftar
     * antrian" -- Scan Putaway punya "Menunggu Putaway (n)" dan Scan
     * Pick punya "Pick List — Menunggu Discan (n)", Gate-Out cuma kotak
     * scan kosong, tidak konsisten. pendingGateOuts() baru menampilkan
     * Pick yang sudah di-scan (picked_at terisi) tapi belum gate-out
     * (gateout_at kosong) -- SAMA PERSIS kondisi yang dicek
     * GateOutService::execute() sendiri.
     */
    public function test_pending_gate_outs_lists_picked_but_not_yet_gated_out(): void
    {
        $cage = $this->makePickedCage();

        $pending = Livewire::test(ScanGateOut::class)->get('pendingGateOuts');

        $this->assertCount(1, $pending);
        $this->assertSame($cage->id, $pending->first()->cage->id);
    }

    public function test_pending_gate_outs_excludes_cage_right_after_it_gates_out(): void
    {
        $this->makePickedCage();

        $component = Livewire::test(ScanGateOut::class);
        $this->assertCount(1, $component->get('pendingGateOuts'));

        $component->call('scan', 'CG-TEST-1')->call('confirmExit')->assertSet('status', 'success');

        $this->assertCount(0, $component->get('pendingGateOuts'), 'Cage yang baru saja gate-out harus langsung hilang dari antrian.');
    }

    public function test_pending_gate_outs_excludes_cage_not_yet_picked(): void
    {
        $cage = $this->makePickedCage();
        $cage->update(['status' => CageStatus::STORED->value]);
        Pick::where('cage_id', $cage->id)->update(['picked_at' => null]);

        $pending = Livewire::test(ScanGateOut::class)->get('pendingGateOuts');

        $this->assertCount(0, $pending);
    }
}
