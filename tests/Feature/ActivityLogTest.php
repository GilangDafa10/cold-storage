<?php

namespace Tests\Feature;

use App\Filament\Pages\Penimbangan;
use App\Filament\Pages\ScanPutaway;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * prd.md §2/§3.1/§7: activity_logs "siapa input/scan apa, kapan".
 *
 * Scope sesi ini cuma hook sisi Developer A (Penimbangan, Scan Putaway) —
 * lihat komentar App\Services\ActivityLogger untuk kenapa Scan Pick/Gate-Out/
 * Invoicing (Developer B) belum dihubungkan ke sini.
 */
class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_penimbangan_writes_activity_log_atomically_with_cage(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        Livewire::test(Penimbangan::class)
            ->fillForm([
                'inbound_id' => $order->id,
                'product_id' => $product->id,
                'jumlah_dus' => 10,
                'pallet_type_id' => $pallet->id,
                'gross_kg' => 120,
                'lot_no' => 'LOT-1',
                'stock_status' => 'Normal',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $cage = Cage::firstOrFail();

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'aksi' => 'inbound.buat_cage',
            'tabel' => 'cages',
            'record_id' => $cage->id,
        ]);

        $log = ActivityLog::firstOrFail();
        $this->assertNotNull($log->waktu);
    }

    public function test_scan_putaway_writes_activity_log_atomically_with_status_change(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'LOC-01', 'chamber' => 'A']);

        $cage = Cage::create([
            'cage_id' => 'CG-1', 'barcode' => 'CG-1',
            'inbound_id' => $order->id, 'product_id' => $product->id, 'customer_id' => $customer->id,
            'lot_no' => 'LOT-1', 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pallet->id, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100,
            'status' => 'PENDING', 'stock_status' => 'Normal', 'tgl_masuk' => now(),
        ]);

        Livewire::test(ScanPutaway::class)
            ->call('scan', 'CG-1')
            ->call('scan', 'LOC-01');

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'aksi' => 'putaway.scan',
            'tabel' => 'cages',
            'record_id' => $cage->id,
        ]);
    }

    /**
     * Kalau scan ditolak (idempotency, cage sudah bukan PENDING), TIDAK
     * boleh ada log ditulis — konsisten dengan "atomic dalam transaction",
     * bukan dicatat terpisah di luar hasil sukses/gagalnya operasi.
     */
    public function test_rejected_putaway_does_not_write_activity_log(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'LOC-01', 'chamber' => 'A']);

        Cage::create([
            'cage_id' => 'CG-1', 'barcode' => 'CG-1',
            'inbound_id' => $order->id, 'product_id' => $product->id, 'customer_id' => $customer->id,
            'lot_no' => 'LOT-1', 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pallet->id, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100,
            'status' => 'STORED', 'location_id' => $location->id, 'stock_status' => 'Normal', 'tgl_masuk' => now(),
        ]);

        Livewire::test(ScanPutaway::class)->call('scan', 'CG-1');

        $this->assertDatabaseCount('activity_logs', 0);
    }
}
