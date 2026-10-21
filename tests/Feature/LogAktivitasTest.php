<?php

namespace Tests\Feature;

use App\Filament\Pages\LogAktivitas;
use App\Filament\Pages\Penimbangan;
use App\Models\ActivityLog;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review #1 T-9 (2026-08-31): tabel `activity_logs` & hook penulisannya
 * (App\Services\ActivityLogger) sudah ada sejak Fase 0, tapi belum pernah
 * ada layar untuk melihatnya -- /admin/activity-logs 404 sebelum ini.
 */
class LogAktivitasTest extends TestCase
{
    use RefreshDatabase;

    public function test_backoffice_can_access_but_forklift_and_gate_cannot(): void
    {
        $this->actingAs(User::factory()->supervisor()->create())
            ->get(LogAktivitas::getUrl())->assertSuccessful();

        $this->actingAs(User::factory()->admin()->create())
            ->get(LogAktivitas::getUrl())->assertSuccessful();

        foreach (['forklift_driver', 'gate_security'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->get(LogAktivitas::getUrl())->assertForbidden();
        }
    }

    public function test_shows_logs_written_by_penimbangan(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'letter_prefix' => 'A', 'tare_kg' => 20]);
        $cageAsset = CageAsset::create(['kode' => 'A-0001', 'barcode' => 'A-0001', 'pallet_type_id' => $pallet->id]);

        Livewire::test(Penimbangan::class)
            ->fillForm([
                'inbound_id' => $order->id, 'product_id' => $product->id, 'jumlah_dus' => 5,
                'cage_asset_kode' => $cageAsset->kode, 'gross_kg' => 120, 'lot_no' => 'LOT1', 'stock_status' => 'Normal',
            ])
            ->call('create');

        $log = ActivityLog::where('aksi', 'inbound.buat_cage')->first();
        $this->assertNotNull($log, 'Penimbangan harus menulis activity log');

        Livewire::test(LogAktivitas::class)
            ->assertCanSeeTableRecords([$log]);
    }

    /**
     * Review 3 S4 (2026-09-08): kolom "Aksi" dulu tampil kode mentah
     * ("inbound.buat_order", "putaway.scan", dst) -- lihat
     * ActivityLogger::label() untuk daftar lengkap & alasan.
     */
    public function test_aksi_column_shows_human_readable_label_not_raw_code(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $log = ActivityLog::create(['user_id' => auth()->id(), 'aksi' => 'inbound.buat_order', 'tabel' => 'inbound_orders', 'record_id' => 1, 'waktu' => now()]);

        Livewire::test(LogAktivitas::class)
            ->assertTableColumnFormattedStateSet('aksi', 'Buat Inbound Order', $log);
    }

    public function test_aksi_filter_dropdown_shows_human_readable_labels(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        ActivityLog::create(['user_id' => auth()->id(), 'aksi' => 'putaway.scan', 'tabel' => 'cages', 'record_id' => 1, 'waktu' => now()]);

        $html = $this->get(LogAktivitas::getUrl())->assertOk()->getContent();

        // Filter select-nya render server-side sebagai bagian dari page
        // (bukan lazy-loaded) -- opsi "Scan Putaway" harus muncul, bukan
        // "putaway.scan" mentah.
        $this->assertStringContainsString('Konfirmasi Peletakan', $html);
    }

    public function test_user_filter_narrows_results(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $admin = User::factory()->admin()->create();
        $this->actingAs($supervisor);

        $logA = ActivityLog::create(['user_id' => $supervisor->id, 'aksi' => 'inbound.buat_cage', 'tabel' => 'cages', 'record_id' => 1, 'waktu' => now()]);
        $logB = ActivityLog::create(['user_id' => $admin->id, 'aksi' => 'putaway.scan', 'tabel' => 'cages', 'record_id' => 2, 'waktu' => now()]);

        Livewire::test(LogAktivitas::class)
            ->filterTable('user_id', $supervisor->id)
            ->assertCanSeeTableRecords([$logA])
            ->assertCanNotSeeTableRecords([$logB]);
    }

    public function test_activity_detail_modal_preserves_the_original_log(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $log = ActivityLog::create([
            'user_id' => auth()->id(), 'aksi' => 'putaway.scan',
            'tabel' => 'cages', 'record_id' => 42, 'waktu' => now(),
        ]);
        $before = $log->fresh()->getAttributes();

        Livewire::test(LogAktivitas::class)
            ->mountTableAction('detail', $log)
            ->assertSuccessful()
            ->assertSee('Rincian aktivitas')
            ->assertSee('Konfirmasi Peletakan')
            ->assertSee('putaway.scan');

        $this->assertDatabaseCount('activity_logs', 1);
        $this->assertSame($before, $log->fresh()->getAttributes());
    }
}
