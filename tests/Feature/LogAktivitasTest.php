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
use App\Services\ActivityLogger;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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

    public function test_role_date_action_filters_combine_and_reset_without_changing_logs(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $admin = User::factory()->admin()->create();
        $this->actingAs($supervisor);
        $logs = collect([
            ActivityLog::create(['user_id' => $admin->id, 'aksi' => 'putaway.scan', 'tabel' => 'cages', 'record_id' => 1, 'waktu' => now()]),
            ActivityLog::create(['user_id' => $supervisor->id, 'aksi' => 'putaway.scan', 'tabel' => 'cages', 'record_id' => 2, 'waktu' => now()]),
            ActivityLog::create(['user_id' => $admin->id, 'aksi' => 'inbound.buat_cage', 'tabel' => 'cages', 'record_id' => 3, 'waktu' => now()->subDays(7)]),
        ]);
        $page = Livewire::test(LogAktivitas::class)->filterTable('role', 'admin')
            ->call('applyActivityPeriod', 'custom', today()->toDateString(), today()->toDateString())
            ->filterTable('aksi', 'putaway.scan')->assertCanSeeTableRecords([$logs[0]])
            ->assertCanNotSeeTableRecords([$logs[1], $logs[2]]);
        $page->call('resetActivityFilters')->assertCanSeeTableRecords($logs);
        $this->assertDatabaseCount('activity_logs', 3);
    }

    public function test_period_shortcuts_include_both_boundary_days_and_reset_pagination(): void
    {
        $this->travelTo(Carbon::parse('2026-10-26 12:00:00'));
        $this->actingAs(User::factory()->supervisor()->create());

        foreach (['7d' => '2026-10-20', '1m' => '2026-09-27', '90d' => '2026-07-29', '1y' => '2025-10-27'] as $period => $from) {
            ActivityLog::query()->delete();
            $start = ActivityLog::create(['user_id' => auth()->id(), 'aksi' => 'putaway.scan', 'tabel' => 'cages', 'record_id' => 1, 'waktu' => $from.' 00:00:00']);
            $end = ActivityLog::create(['user_id' => auth()->id(), 'aksi' => 'putaway.scan', 'tabel' => 'cages', 'record_id' => 2, 'waktu' => '2026-10-26 23:59:59']);
            $before = ActivityLog::create(['user_id' => auth()->id(), 'aksi' => 'putaway.scan', 'tabel' => 'cages', 'record_id' => 3, 'waktu' => Carbon::parse($from)->subSecond()]);
            $after = ActivityLog::create(['user_id' => auth()->id(), 'aksi' => 'putaway.scan', 'tabel' => 'cages', 'record_id' => 4, 'waktu' => '2026-10-27 00:00:00']);

            Livewire::test(LogAktivitas::class)->call('gotoPage', 2)
                ->call('applyActivityPeriod', $period)
                ->assertSet('tableFilters.waktu', ['dari' => $from, 'sampai' => '2026-10-26'])
                ->assertSet('paginators.page', 1)
                ->assertCanSeeTableRecords([$start, $end])
                ->assertCanNotSeeTableRecords([$before, $after])
                ->call('resetActivityFilters')->assertCanSeeTableRecords([$start, $end, $before, $after]);
            $this->assertDatabaseCount('activity_logs', 4);
        }
    }

    public function test_custom_period_rejects_missing_invalid_or_reversed_dates(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        foreach ([[null, null, 'dari'], ['invalid', '2026-10-26', 'dari'], ['2026-10-26', '2026-10-25', 'sampai']] as [$from, $until, $field]) {
            $page = Livewire::test(LogAktivitas::class);
            $before = $page->get('tableFilters.waktu');
            $page->call('applyActivityPeriod', 'custom', $from, $until)
                ->assertHasErrors([$field])->assertSet('tableFilters.waktu', $before);
        }
    }

    public function test_related_data_shows_document_identity_and_keeps_deleted_source_visible(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $customer = Customer::create(['kode' => 'LOG', 'nama' => 'Pelanggan Uji Log']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $known = ActivityLog::create(['user_id' => auth()->id(), 'aksi' => 'inbound.buat_order', 'tabel' => 'inbound_orders', 'record_id' => $order->id, 'waktu' => now()]);
        $deleted = ActivityLog::create(['user_id' => null, 'aksi' => 'putaway.scan', 'tabel' => 'cages', 'record_id' => 99999, 'waktu' => now()]);
        Livewire::test(LogAktivitas::class)->assertTableColumnStateSet('related_data', $order->no, $known)
            ->assertCanSeeTableRecords([$deleted])->assertSee('Catatan #99999')->assertSee('Pelaku tidak tercatat');
    }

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
                'cage_asset_kode' => $cageAsset->kode, 'gross_kg' => 120, 'tare_kg' => 20, 'lot_no' => 'LOT1', 'stock_status' => 'Normal',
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

    public function test_activity_table_details_preserve_the_original_log(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $log = ActivityLog::create([
            'user_id' => auth()->id(), 'aksi' => 'putaway.scan',
            'tabel' => 'cages', 'record_id' => 42, 'waktu' => now(),
        ]);
        $before = $log->fresh()->getAttributes();

        $page = Livewire::test(LogAktivitas::class)
            ->assertSuccessful()
            ->assertTableActionDoesNotExist('detail')
            ->assertTableActionDoesNotExist('recordDetails')
            ->assertTableColumnStateSet('tabel', 'cages', $log)
            ->assertTableColumnStateSet('record_id', 42, $log)
            ->assertTableColumnStateSet('kode_aksi', 'putaway.scan', $log)
            ->assertSee('Konfirmasi Peletakan')
            ->assertSee('putaway.scan');
        $this->assertNull($page->instance()->getTable()->getRecordAction($log));
        $this->assertNull($page->instance()->getTable()->getRecordUrl($log));

        $this->assertDatabaseCount('activity_logs', 1);
        $this->assertSame($before, $log->fresh()->getAttributes());
    }

    public function test_system_deleted_user_and_legacy_unknown_actors_remain_distinct(): void
    {
        $operator = User::factory()->admin()->create(['name' => 'Rian Riwayat']);
        $this->actingAs($operator);
        $userLog = ActivityLogger::record('user.buat', 'users', $operator->id, ['actor' => ['type' => 'system'], 'reason' => 'Catatan asli']);
        $this->assertSame($operator->id, $userLog->metadata['actor']['id']);
        $this->assertSame('Catatan asli', $userLog->metadata['reason']);
        auth()->logout();
        $system = ActivityLogger::record('maintenance.reconcile_fifo', 'cages', 1);
        $unknown = ActivityLog::create(['aksi' => 'user.buat', 'tabel' => 'users', 'record_id' => 999, 'waktu' => now()]);
        $operator->delete();
        $this->actingAs(User::factory()->supervisor()->create());
        $this->assertSame('Rian Riwayat (akun dihapus)', $userLog->fresh()->actorLabel());
        Livewire::test(LogAktivitas::class)
            ->assertTableColumnStateSet('user.name', 'Rian Riwayat (akun dihapus)', $userLog)
            ->assertTableColumnStateSet('user.name', 'Sistem', $system)
            ->assertTableColumnStateSet('user.name', 'Pelaku tidak tercatat', $unknown)
            ->assertSee('Tambah Pengguna');
        $this->assertSame(UserRole::ADMIN, $userLog->fresh()->actorRole());
        $this->assertDatabaseCount('activity_logs', 3);
    }
}
