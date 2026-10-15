<?php

namespace Tests\Feature;

use AnourValar\EloquentSerialize\Facades\EloquentSerializeFacade;
use App\Filament\Exports\CageExporter;
use App\Filament\Pages\LaporanStockByLocation;
use App\Models\Cage;
use App\Services\StockEligibilityService;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Support\StockAuditTestCase;

class StockEligibilityReportTest extends StockAuditTestCase
{
    public static function balances(): array
    {
        return [
            'normal reserved partly' => ['Normal', 1, 'STORED', 4, 6, 6],
            'normal fully reserved' => ['Normal', 1, 'STORED', 10, 0, 0],
            'over reservation' => ['Normal', 1, 'STORED', 15, 0, 0],
            'expired normal' => ['Normal', -1, 'STORED', 4, 6, 0],
            'expiry today' => ['Normal', 0, 'STORED', 4, 6, 6],
            'unrecorded expiry' => ['Normal', null, 'STORED', 4, 6, 6],
            'hold' => ['Hold', 1, 'STORED', 4, 6, 0],
            'damaged expired' => ['Damaged', -1, 'PARTIAL', 4, 6, 0],
            'picked legacy balance' => ['Normal', 1, 'PICKED', 4, 6, 0],
        ];
    }

    #[DataProvider('balances')]
    public function test_screen_excel_pdf_share_unambiguous_stock_metrics(string $condition, ?int $expiryDays, string $status, int $reserved, int $free, int $eligible): void
    {
        $cage = $this->cage(['stock_status' => $condition, 'expiry_date' => $expiryDays === null ? null : today()->addDays($expiryDays), 'status' => $status]);
        $this->reserve($cage, $reserved);
        // Confirmed picks have already affected the balance; do not deduct them again.
        $this->reserve($cage, 30, ['picked_at' => now(), 'dus_aktual' => 30]);
        $component = Livewire::test(LaporanStockByLocation::class)
            ->assertTableColumnStateSet('jumlah_dus_sisa', 10, $cage)
            ->assertTableColumnStateSet('reserved_dus', $reserved, $cage)
            ->assertTableColumnStateSet('unreserved_dus', $free, $cage)
            ->assertTableColumnStateSet('auto_pickable_dus', $eligible, $cage);
        $label = $expiryDays === null ? 'Tanggal tidak tercatat' : ($expiryDays < 0 ? 'Kedaluwarsa' : 'Belum lewat');
        $component->assertTableColumnStateSet('expiry_status', $label, $cage);
        $row = LaporanStockByLocation::reportQuery()->findOrFail($cage->id);
        $expected = [10, $reserved, $free, $eligible];
        $this->assertSame($expected, array_values(array_intersect_key(app(StockEligibilityService::class)->quantities($row), array_flip(['physical_dus', 'reserved_dus', 'unreserved_dus', 'auto_pickable_dus']))));
        $html = view('pdf.laporan-stock-by-location', ['rows' => collect([$row])])->render();
        preg_match_all('/<td class="number">([^<]*)<\/td>/', $html, $matches);
        $this->assertEquals($expected, array_slice($matches[1], 1));
        $this->assertStringContainsString($label, $html);
        $this->assertStringContainsString('bukan sensus barang', $html);

        $export = Export::create(['file_disk' => 'local', 'file_name' => 'stock-test.xlsx', 'exporter' => CageExporter::class, 'total_rows' => 1, 'user_id' => auth()->id()]);
        $exporter = new CageExporter($export, array_combine(['jumlah_dus_sisa', 'reserved_dus', 'unreserved_dus', 'auto_pickable_dus', 'expiry_status'], ['Saldo', 'Reservasi', 'Bebas', 'Dasar', 'Expiry']), []);
        $this->assertEquals([...$expected, $label], $exporter($row));
    }

    public function test_serialized_queue_query_preloads_reservations_and_metrics_do_not_query_per_row(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->reserve($this->cage(['stock_status' => $i % 2 ? 'Hold' : 'Normal']), 3);
        }
        $serialized = EloquentSerializeFacade::serialize(CageExporter::modifyQuery(Cage::query()));
        $rows = EloquentSerializeFacade::unserialize($serialized)->get();
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            foreach ($rows as $row) {
                $q = app(StockEligibilityService::class)->quantities($row);
                $this->assertSame(3, $q['reserved_dus']);
                $this->assertSame(7, $q['unreserved_dus']);
                $this->assertNotNull($row->cage_id);
                $this->assertNotNull($row->product->kode);
            }
            view('pdf.laporan-stock-by-location', ['rows' => $rows])->render();
            $stockQueries = collect(DB::getQueryLog())->filter(fn ($q) => preg_match('/\b(picks|cages|cage_assets|products|customers|inbound_orders|locations)\b/', $q['query']));
            $this->assertCount(0, $stockQueries, $stockQueries->toJson());
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_legacy_qty_available_accessor_is_not_silently_redefined(): void
    {
        $held = $this->cage(['stock_status' => 'Hold']);
        $expired = $this->cage(['expiry_date' => today()->subDay()]);
        $this->assertSame(0, $held->qty_available);
        $this->assertSame(10, $expired->qty_available);
        $this->assertSame(10, app(StockEligibilityService::class)->quantities($held)['unreserved_dus']);
        $this->assertSame(0, app(StockEligibilityService::class)->quantities($expired)['auto_pickable_dus']);
    }

    public function test_old_queued_export_column_map_remains_supported_but_not_selected_by_default(): void
    {
        $cage = $this->cage();
        $this->reserve($cage, 3);
        $export = Export::create(['file_disk' => 'local', 'file_name' => 'old.xlsx', 'exporter' => CageExporter::class, 'total_rows' => 1, 'user_id' => auth()->id()]);
        $exporter = new CageExporter($export, ['qty_available' => 'QTY Available'], []);
        $this->assertEquals([7], $exporter($cage->fresh()));
        $legacy = collect(CageExporter::getColumns())->first(fn ($column) => $column->getName() === 'qty_available');
        $this->assertFalse($legacy->isEnabledByDefault());
    }
}
