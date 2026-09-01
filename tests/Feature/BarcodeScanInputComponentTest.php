<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\ScanGateOut;
use App\Filament\Pages\ScanPick;
use App\Filament\Pages\ScanPutaway;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundOrder;
use App\Models\OutboundLine;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Test untuk komponen shared <x-barcode-scan-input> yang sekarang mendukung
 * scan via kamera + QR code (tambahan dari HID scanner biasa).
 */
class BarcodeScanInputComponentTest extends TestCase
{
    use RefreshDatabase;

    public function test_component_renders_camera_controls_and_qr_script(): void
    {
        $html = Blade::render('<x-barcode-scan-input label="Scan test" />');

        $this->assertStringContainsString('Pakai kamera', $html);
        $this->assertStringContainsString('jsqr', strtolower($html));
        $this->assertStringContainsString('navigator.mediaDevices.getUserMedia', $html);
        $this->assertStringContainsString('enumerateDevices', $html);
        $this->assertStringContainsString('Ganti kamera belakang', $html);
        $this->assertStringContainsString('Ganti kamera depan', $html);
        $this->assertStringContainsString('Arahkan QR/barcode ke dalam kotak', $html);
        $this->assertStringContainsString('Memproses scan...', $html);
        $this->assertStringContainsString('Pilih dari galeri', $html);
        $this->assertStringContainsString('handleGalleryImage', $html);
        $this->assertStringContainsString('accept="image/*"', $html);
    }

    public function test_hid_input_is_primary_and_camera_is_demoted_to_fallback(): void
    {
        // Review #1 3.7 (2026-09-02): input HID/ketik manual jadi cara
        // UTAMA (fokus otomatis, tampil sebagai elemen paling menonjol),
        // kamera diturunkan jadi opsi kecil bertanda "(cadangan)" -- bukan
        // tombol besar berwarna primer di paling atas seperti sebelumnya.
        // Kata "QR" SENGAJA dipertahankan (bukan diganti "Barcode") karena
        // label cage memang QR sejak T-8 (lihat komentar di blade-nya).
        $html = Blade::render('<x-barcode-scan-input label="Scan test" />');

        $this->assertStringContainsString('$refs.scanInput.focus()', $html);
        $this->assertStringContainsString('Pakai kamera (cadangan)', $html);
        $this->assertStringContainsString('Tutup kamera', $html);
        $this->assertStringContainsString('Scan barcode/QR, atau ketik manual lalu Enter', $html);

        // Tombol kamera tidak lagi pakai styling tombol utama berwarna
        // (bg-primary-*) -- sekarang cuma teks kecil netral.
        $this->assertStringNotContainsString('bg-primary-50 px-3 py-2', $html);
    }

    public function test_qr_value_is_accepted_by_scan_putaway(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'A-01-1', 'chamber' => 'A', 'baris' => '01', 'level' => '1']);

        $cage = Cage::create([
            'cage_id' => 'CG-TEST-0001', 'barcode' => 'CG-TEST-0001', 'inbound_id' => $order->id,
            'product_id' => $product->id, 'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'pallet_type_id' => $pallet->id,
            'gross_kg' => 220, 'tare_kg' => 20, 'net_kg' => 200, 'lot_no' => 'LOT1',
            'status' => CageStatus::PENDING, 'stock_status' => 'Normal', 'tgl_masuk' => now()->toDateString(),
        ]);

        // Simulasikan hasil scan QR = isi barcode/cage_id persis.
        Livewire::test(ScanPutaway::class)
            ->call('scan', 'CG-TEST-0001')
            ->assertSet('step', 'location')
            ->call('scan', $location->kode)
            ->assertSet('step', 'cage');

        $cage->refresh();
        $this->assertEquals(CageStatus::STORED, $cage->status);
        $this->assertEquals($location->id, $cage->location_id);
    }

    public function test_qr_value_is_accepted_by_scan_pick(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus', 'berat_per_dus' => 20]);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'A-01-1', 'chamber' => 'A', 'baris' => '01', 'level' => '1']);

        $cage = Cage::create([
            'cage_id' => 'CG-TEST-0001', 'barcode' => 'CG-TEST-0001', 'inbound_id' => $inbound->id,
            'product_id' => $product->id, 'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'pallet_type_id' => $pallet->id,
            'gross_kg' => 220, 'tare_kg' => 20, 'net_kg' => 200, 'lot_no' => 'LOT1',
            'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => now()->toDateString(),
            'location_id' => $location->id,
        ]);

        $outbound = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'no' => 'OUT-TEST-0001', 'status' => 'proses']);
        $line = OutboundLine::create(['outbound_id' => $outbound->id, 'product_id' => $product->id, 'qty_diminta' => 10, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $outbound->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 10]);

        Livewire::test(ScanPick::class)
            ->call('selectOrder', $outbound->id)
            ->call('scan', 'CG-TEST-0001')
            ->assertSet('step', 'confirm-dus')
            ->call('confirmDus')
            ->assertSet('step', 'cage');

        $pick->refresh();
        $this->assertNotNull($pick->picked_at);
        $cage->refresh();
        $this->assertEquals(CageStatus::PICKED, $cage->status);
    }

    public function test_qr_value_is_accepted_by_scan_gate_out(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus', 'berat_per_dus' => 20]);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'A-01-1', 'chamber' => 'A', 'baris' => '01', 'level' => '1']);

        $cage = Cage::create([
            'cage_id' => 'CG-TEST-0001', 'barcode' => 'CG-TEST-0001', 'inbound_id' => $inbound->id,
            'product_id' => $product->id, 'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'pallet_type_id' => $pallet->id,
            'gross_kg' => 220, 'tare_kg' => 20, 'net_kg' => 200, 'lot_no' => 'LOT1',
            'status' => CageStatus::PICKED, 'stock_status' => 'Normal', 'tgl_masuk' => now()->toDateString(),
            'location_id' => $location->id,
        ]);

        $outbound = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'no' => 'OUT-TEST-0001', 'status' => 'proses']);
        $line = OutboundLine::create(['outbound_id' => $outbound->id, 'product_id' => $product->id, 'qty_diminta' => 10, 'uom' => 'dus']);
        $pick = Pick::create([
            'outbound_id' => $outbound->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 10,
            'dus_aktual' => 10, 'net_kg_keluar' => 200, 'picked_at' => now(),
        ]);

        Livewire::test(ScanGateOut::class)
            ->call('scan', 'CG-TEST-0001')
            ->assertSet('status', 'success');

        $cage->refresh();
        $this->assertEquals(CageStatus::OUT, $cage->status);
        $this->assertNull($cage->location_id);
    }
}
