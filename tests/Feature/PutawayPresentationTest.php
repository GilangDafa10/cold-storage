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
use App\Models\Product;
use App\Models\User;
use App\Services\PdaDeviceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PutawayPresentationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->forkliftDriver()->create());
        app(PdaDeviceService::class)->run(auth()->user(), (string) Str::uuid(), fn () => null);
    }

    private function fixture(): array
    {
        $customer = Customer::create(['kode' => 'UI-P', 'nama' => 'Pelanggan UI']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU-UI', 'deskripsi' => 'Produk UI', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet UI', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $asset = CageAsset::create(['kode' => 'UI-P-001', 'barcode' => 'UI-P-001', 'pallet_type_id' => $pallet->id]);
        $cage = Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $order->id,
            'customer_id' => $customer->id, 'product_id' => $product->id,
            'pallet_type_id' => $pallet->id, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10,
            'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'lot_no' => 'UI-P',
            'status' => CageStatus::PENDING, 'stock_status' => 'Normal', 'tgl_masuk' => now()->toDateString(),
        ]);
        $suggested = Location::create(['kode' => 'A-01-1', 'chamber' => 'A', 'baris' => '01', 'level' => '1']);
        $other = Location::create(['kode' => 'B-01-1', 'chamber' => 'B', 'baris' => '01', 'level' => '1']);

        return [$cage, $suggested, $other];
    }

    public function test_driver_sees_the_new_layout_without_back_office_tabs(): void
    {
        [$cage] = $this->fixture();

        $this->get(ScanPutaway::getUrl())->assertOk()
            ->assertSee('wms-putaway-screen', false)
            ->assertSee('wms-putaway-workspace', false)
            ->assertSee('Pindai barcode/QR cage')
            ->assertSee('Menunggu Peletakan (1)')
            ->assertSee($cage->cage_id)->assertSee('SKU-UI');

        Livewire::test(ScanPutaway::class)
            ->assertDontSee('Inbound Order &amp; Penimbangan', false)
            ->assertDontSee('Daftar Cage');
    }

    public function test_scanning_cage_shows_summary_and_original_location_controls_without_saving(): void
    {
        [$cage, $suggested] = $this->fixture();

        Livewire::test(ScanPutaway::class)
            ->call('scan', $cage->cage_id)
            ->assertSet('step', 'location')
            ->assertSee('Cage '.$cage->cage_id)
            ->assertSee('10 dus')->assertSee($suggested->kode)
            ->assertSee('Pindai / ketik barcode/QR lokasi')
            ->assertSee('Atau pilih lokasi tersedia')
            ->assertSee('Kamar')
            ->assertSee('Memilih lokasi belum menyimpan peletakan.');

        $this->assertSame(CageStatus::PENDING, $cage->fresh()->status);
        $this->assertNull($cage->fresh()->location_id);
    }

    public function test_reason_error_is_visible_and_cancelling_keeps_the_scanned_cage(): void
    {
        [$cage, , $other] = $this->fixture();

        Livewire::test(ScanPutaway::class)
            ->call('scan', $cage->cage_id)->call('scan', $other->kode)
            ->assertSet('step', 'confirm')
            ->assertSee('Ringkasan peletakan')
            ->assertSee('Alasan perubahan lokasi')
            ->assertDontSeeHtml('id="barcode-scan-input"')
            ->call('savePutaway')
            ->assertSee('Alasan perubahan lokasi wajib dipilih sebelum menyimpan.')
            ->call('cancelReason')
            ->assertSet('step', 'location')->assertSet('scannedCageId', $cage->id)
            ->assertSee('Pindai / ketik barcode/QR lokasi');

        $this->assertSame(CageStatus::PENDING, $cage->fresh()->status);
    }

    public function test_success_preserves_recent_history_and_cage_drawer_action(): void
    {
        [$cage, $suggested] = $this->fixture();

        Livewire::test(ScanPutaway::class)
            ->call('scan', $cage->cage_id)->call('pickLocation', $suggested->id)->call('savePutaway')
            ->assertSet('step', 'cage')->assertSet('status', 'success')
            ->assertSee('Riwayat Peletakan Saya')
            ->assertSeeHtml('open-record-drawer')->assertSeeHtml("kind: 'cage', id: {$cage->id}")
            ->assertSee('Tidak ada cage yang menunggu peletakan.');

        $this->assertSame(CageStatus::STORED, $cage->fresh()->status);
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'putaway.scan', 'record_id' => $cage->id]);
    }

    public function test_empty_queue_and_scan_errors_keep_the_primary_scan_input_available(): void
    {
        Livewire::test(ScanPutaway::class)
            ->assertSee('Tidak ada cage yang menunggu peletakan.')
            ->call('scan', 'UI-NOT-FOUND')
            ->assertSet('step', 'cage')->assertSee('Barcode cage tidak ditemukan.')
            ->assertSeeHtml('id="barcode-scan-input"');
    }

    public function test_history_survives_a_new_page_and_keeps_location_and_reason_snapshot(): void
    {
        [$cage, $suggested, $other] = $this->fixture();
        Livewire::test(ScanPutaway::class)->call('scan', $cage->cage_id)
            ->call('scan', $other->kode)->set('reason', 'lainnya')->call('savePutaway');
        $log = ActivityLog::where('aksi', 'putaway.scan')->sole();
        $this->assertSame($other->kode, $log->metadata['location_code']);
        $this->assertSame('lainnya', $log->metadata['reason']);
        $cage->update(['location_id' => $suggested->id]);
        Livewire::test(ScanPutaway::class)->assertSee('Riwayat Peletakan Saya')
            ->assertSee($other->kode)->assertSee('Lainnya')->assertSee($log->waktu->format('d/m/Y H:i:s'));
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $this->assertCount(0, Livewire::test(ScanPutaway::class)->instance()->recentPutaways);
    }

    public function test_restarting_putaway_clears_the_selection_without_saving(): void
    {
        [$cage, $suggested] = $this->fixture();
        Livewire::test(ScanPutaway::class)
            ->call('selectCage', $cage->cage_id)
            ->assertSet('step', 'location')
            ->call('pickLocation', $suggested->id)
            ->assertSet('step', 'confirm')
            ->call('restartPutaway')
            ->assertSet('step', 'cage')
            ->assertSet('scannedCageId', null)
            ->assertSet('scannedLocationId', null);
        $this->assertSame(CageStatus::PENDING, $cage->fresh()->status);
        $this->assertNull($cage->fresh()->location_id);
    }

    public function test_legacy_logs_appear_without_inventing_an_original_location(): void
    {
        [$cage] = $this->fixture();
        ActivityLog::create(['user_id' => auth()->id(), 'aksi' => 'putaway.scan', 'tabel' => 'cages', 'record_id' => $cage->id, 'waktu' => now()->subDay()]);
        $history = Livewire::test(ScanPutaway::class)->instance()->recentPutaways;
        $this->assertCount(1, $history);
        $this->assertSame($cage->cage_id, $history[0]['cage_code']);
        $this->assertNull($history[0]['location_code']);
    }
}
