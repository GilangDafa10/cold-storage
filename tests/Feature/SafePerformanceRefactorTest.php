<?php

namespace Tests\Feature;

use AnourValar\EloquentSerialize\Facades\EloquentSerializeFacade;
use App\Filament\Exports\StockMovementExporter;
use App\Filament\Pages\LaporanMovementLog;
use App\Filament\Pages\LaporanStockByLocation;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Filament\Actions\Exports\Jobs\ExportCsv;
use Filament\Actions\Exports\Models\Export;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SafePerformanceRefactorTest extends TestCase
{
    use RefreshDatabase;

    private function movementPair(int $i): array
    {
        $customer = Customer::create(['kode' => "PERF-$i", 'nama' => "Customer $i"]);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => "SKU-$i", 'deskripsi' => 'Performance fixture', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => "Pallet $i", 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => '2026-10-14']);
        $asset = CageAsset::create(['kode' => "CG-$i", 'barcode' => "CG-$i", 'pallet_type_id' => $pallet->id]);
        $cage = Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'customer_id' => $customer->id,
            'product_id' => $product->id, 'pallet_type_id' => $pallet->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'gross_kg' => 120, 'tare_kg' => 20,
            'net_kg' => 100, 'lot_no' => 'PERF', 'status' => 'STORED', 'stock_status' => 'Normal', 'tgl_masuk' => '2026-10-14',
        ]);
        $out = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => '2026-10-14']);
        $line = OutboundLine::create(['outbound_id' => $out->id, 'product_id' => $product->id, 'qty_diminta' => 1, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $out->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 1]);
        $base = ['cage_id' => $cage->id, 'tanggal' => '2026-10-14', 'dus' => 1, 'net_kg' => 10];

        return [
            StockMovement::create($base + ['tipe' => 'IN', 'ref_type' => InboundOrder::class, 'ref_id' => $order->id]),
            StockMovement::create($base + ['tipe' => 'OUT', 'ref_type' => 'pick', 'ref_id' => $pick->id]),
        ];
    }

    public function test_spa_is_enabled_and_links_use_livewire_navigation(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $this->assertTrue(Filament::getPanel('admin')->hasSpaMode());
        $this->get(LaporanStockByLocation::getUrl())->assertSuccessful()->assertSee('wire:navigate', false);
    }

    public function test_serialized_export_labels_keep_all_fallbacks_without_lazy_queries(): void
    {
        [$in, $out] = $this->movementPair(1);
        foreach ([[null, null], ['pick', null], ['pick', 999999], [InboundOrder::class, 999999], ['legacy.InboundOrder', $in->ref_id], ['unknown', $out->ref_id]] as [$type, $id]) {
            StockMovement::create(['cage_id' => $in->cage_id, 'tanggal' => '2026-10-14', 'dus' => 1, 'net_kg' => 1, 'tipe' => 'IN', 'ref_type' => $type, 'ref_id' => $id]);
        }
        $expected = StockMovement::preloadReferenceLabels(StockMovement::all());
        $query = EloquentSerializeFacade::serialize(StockMovementExporter::modifyQuery(StockMovement::query()));
        $rows = EloquentSerializeFacade::unserialize($query)->get();
        DB::enableQueryLog();
        DB::flushQueryLog();
        foreach ($rows as $row) {
            $this->assertSame($expected[$row->id], $row->referenceLabel());
        }
        $this->assertCount(0, DB::getQueryLog());
        DB::disableQueryLog();
    }

    public function test_actual_serialized_csv_job_query_count_is_constant_for_distinct_references(): void
    {
        Storage::fake('local');
        $user = User::factory()->supervisor()->create();
        $this->movementPair(1);
        $small = $this->runCsvChunk($user, 1);
        foreach (range(2, 12) as $i) {
            $this->movementPair($i);
        }
        $this->assertSame($small, $this->runCsvChunk($user, 2));
    }

    private function runCsvChunk(User $user, int $page): int
    {
        $rows = StockMovement::all();
        $export = Export::create(['file_disk' => 'local', 'file_name' => "movement-$page", 'exporter' => StockMovementExporter::class, 'total_rows' => $rows->count(), 'user_id' => $user->id]);
        $columns = collect(StockMovementExporter::getColumns())->mapWithKeys(fn ($column) => [$column->getName() => $column->getLabel()])->all();
        $query = EloquentSerializeFacade::serialize(StockMovementExporter::modifyQuery(StockMovement::query()));
        // The action serializes its query; the worker separately serializes its job.
        $job = unserialize(serialize(new ExportCsv($export, $query, $rows->modelKeys(), $page, $columns)));
        DB::enableQueryLog();
        DB::flushQueryLog();
        $job->handle();
        $count = collect(DB::getQueryLog())
            ->filter(fn ($query) => preg_match('/from "(inbound_orders|picks|outbound_orders|cages|cage_assets|products|customers)"/i', $query['query']))
            ->count();
        DB::disableQueryLog();
        $this->assertSame($rows->count(), $export->fresh()->successful_rows);
        $path = $export->getFileDirectory().DIRECTORY_SEPARATOR.str_pad((string) $page, 16, '0', STR_PAD_LEFT).'.csv';
        $csv = Storage::disk('local')->get($path);
        foreach ($rows as $row) {
            $this->assertStringContainsString($row->referenceLabel(), $csv);
        }

        return $count;
    }

    public function test_direct_date_filters_include_both_boundaries_for_date_and_midnight_storage(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        [$first] = $this->movementPair(1);
        [$last] = $this->movementPair(2);
        [$future] = $this->movementPair(3);
        foreach ([$first, $last, $future] as $index => $movement) {
            $date = ['2026-10-13', '2026-10-14 00:00:00', '2026-10-15'][$index];
            DB::table('stock_movements')->where('cage_id', $movement->cage_id)->update(['tanggal' => $date]);
            DB::table('cages')->where('id', $movement->cage_id)->update(['tgl_masuk' => $date]);
        }
        $range = ['dari' => '2026-10-13', 'sampai' => '2026-10-14'];
        $movementPage = Livewire::test(LaporanMovementLog::class)->set('reportPeriod', 'all')->filterTable('tanggal', $range);
        $stockPage = Livewire::test(LaporanStockByLocation::class)->filterTable('tgl_masuk', $range);
        $this->assertEqualsCanonicalizing([$first->cage_id, $last->cage_id], $movementPage->instance()->getFilteredTableQuery()->pluck('cage_id')->unique()->all());
        $this->assertEqualsCanonicalizing([$first->cage_id, $last->cage_id], $stockPage->instance()->getFilteredTableQuery()->pluck('id')->all());
        $this->assertStringNotContainsString('strftime', $movementPage->instance()->getFilteredTableQuery()->toSql());
        $this->assertStringNotContainsString('strftime', $stockPage->instance()->getFilteredTableQuery()->toSql());
    }
}
