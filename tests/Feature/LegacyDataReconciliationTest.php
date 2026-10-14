<?php

namespace Tests\Feature;

use App\FifoMode;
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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegacyDataReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $customer = Customer::create(['kode' => 'LEGACY', 'nama' => 'PT Lama']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU', 'deskripsi' => 'Produk', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Kayu', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'A-0002', 'barcode' => 'A-0002', 'pallet_type_id' => $pallet->id]);
        $location = Location::create(['kode' => 'A-01', 'chamber' => 'A']);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => '2026-09-16', 'status' => 'proses']);
        $cage = Cage::create(['inbound_id' => $inbound->id, 'cage_asset_id' => $asset->id,
            'customer_id' => $customer->id, 'product_id' => $product->id, 'pallet_type_id' => $pallet->id,
            'jumlah_dus_awal' => 25, 'jumlah_dus_sisa' => 3, 'net_kg' => 30, 'gross_kg' => 50, 'tare_kg' => 20,
            'status' => 'PARTIAL', 'stock_status' => 'Normal', 'tgl_masuk' => '2026-09-16', 'lot_no' => 'LOT', 'location_id' => $location->id]);
        $outbound = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => '2026-09-23']);
        $line = OutboundLine::create(['outbound_id' => $outbound->id, 'product_id' => $product->id, 'qty_diminta' => 5, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $outbound->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 5]);

        return [$inbound, $cage, $pick];
    }

    public function test_default_is_read_only_and_apply_is_idempotent_without_changing_stock_or_pick(): void
    {
        [$order, $cage, $pick] = $this->fixture();
        $before = $cage->fresh()->toArray();
        $this->artisan('cold-storage:reconcile-legacy', ['--codes' => true])->assertSuccessful();
        $this->assertSame('proses', $order->fresh()->status);
        $this->assertNull($pick->fresh()->fifo_group_label);
        $this->assertSame($before, $cage->fresh()->toArray());
        $this->assertDatabaseCount('activity_logs', 0);

        $this->artisan('cold-storage:reconcile-legacy', ['--apply' => true, '--codes' => true])->assertSuccessful();
        $this->assertSame('selesai', $order->fresh()->status);
        $this->assertNotNull($pick->fresh()->fifo_group_label);
        $this->assertStringContainsString('pengaturan saat rekonsiliasi', $pick->fresh()->fifo_selection_reason);
        $this->assertStringContainsString('alasan pemilihan asli tidak tersedia', $pick->fresh()->fifo_selection_reason);
        $this->assertSame('16/9/2026.SKU.A-0002.A.25', $cage->fresh()->nomor_code);
        $this->assertSame(30.0, (float) $cage->fresh()->net_kg);
        $this->assertSame($cage->id, $pick->fresh()->cage_id);
        $this->assertSame(5, $pick->fresh()->dus_rencana);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('invoice_lines', 0);
        $this->assertDatabaseCount('activity_logs', 3);

        $snapshot = $pick->fresh()->toArray();
        $this->artisan('cold-storage:reconcile-legacy', ['--apply' => true, '--codes' => true])->assertSuccessful();
        $this->assertSame($snapshot, $pick->fresh()->toArray());
        $this->assertDatabaseCount('activity_logs', 3);
    }

    public function test_existing_snapshot_mode_and_original_code_are_preserved(): void
    {
        [, $cage, $pick] = $this->fixture();
        $pick->update(['fifo_mode_snapshot' => FifoMode::STRICT->value, 'alasan_override' => 'Persetujuan QC']);
        $cage->update(['nomor_code' => 'ORIGINAL-CODE']);
        $this->artisan('cold-storage:reconcile-legacy', ['--apply' => true, '--codes' => true])->assertSuccessful();
        $this->assertSame('date:2026-09-16', $pick->fresh()->fifo_group_key);
        $this->assertStringContainsString('mode snapshot tersimpan', $pick->fresh()->fifo_selection_reason);
        $this->assertStringContainsString('Persetujuan QC', $pick->fresh()->fifo_selection_reason);
        $this->assertSame('ORIGINAL-CODE', $cage->fresh()->nomor_code);

        $pick->update(['fifo_selection_reason' => 'Alasan asli']);
        $original = $pick->fresh()->toArray();
        $this->artisan('cold-storage:reconcile-legacy', ['--apply' => true])->assertSuccessful();
        $this->assertSame($original, $pick->fresh()->toArray());
    }

    public function test_pending_empty_and_missing_location_records_are_not_fabricated(): void
    {
        [$order, $cage] = $this->fixture();
        $cage->update(['status' => 'PENDING', 'location_id' => null]);
        $empty = InboundOrder::create(['customer_id' => $order->customer_id, 'tanggal' => today(), 'status' => 'draft']);
        $this->artisan('cold-storage:reconcile-legacy', ['--apply' => true, '--codes' => true])->assertSuccessful();
        $this->assertSame('proses', $order->fresh()->status);
        $this->assertSame('draft', $empty->fresh()->status);
        $this->assertNull($cage->fresh()->nomor_code);

        $cage->update(['status' => 'OUT']);
        $this->artisan('cold-storage:reconcile-legacy', ['--apply' => true, '--codes' => true])->assertSuccessful();
        $this->assertNull($cage->fresh()->nomor_code);
        $this->assertSame(0, ActivityLog::where('aksi', 'maintenance.reconcile_code')->count());
    }

    public function test_inconsistent_historical_group_key_is_skipped(): void
    {
        [, , $pick] = $this->fixture();
        $pick->update(['fifo_mode_snapshot' => 'strict', 'fifo_group_key' => 'date:2025-01-01']);
        $this->artisan('cold-storage:reconcile-legacy', ['--apply' => true])->assertSuccessful();
        $this->assertNull($pick->fresh()->fifo_group_label);
        $this->assertDatabaseMissing('activity_logs', ['aksi' => 'maintenance.reconcile_fifo']);
    }
}
