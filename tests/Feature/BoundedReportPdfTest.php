<?php

namespace Tests\Feature;

use App\Filament\Pages\LaporanAgingStock;
use App\Filament\Pages\LaporanInbound;
use App\Filament\Pages\LaporanMovementLog;
use App\Filament\Pages\LaporanOkupansi;
use App\Filament\Pages\LaporanOutbound;
use App\Filament\Pages\LaporanPiutang;
use App\Filament\Pages\LaporanStockByLocation;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BoundedReportPdfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The export limits must not depend on the day the suite is executed.
        $this->travelTo(Carbon::parse('2026-10-14 12:00:00'));
    }

    public static function reports(): array
    {
        return array_map(fn ($page) => [$page], [LaporanStockByLocation::class, LaporanAgingStock::class, LaporanMovementLog::class, LaporanOkupansi::class, LaporanOutbound::class, LaporanInbound::class, LaporanPiutang::class]);
    }

    private function seedRows(string $page, int $count): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $customer = Customer::create(['kode' => 'PDF', 'nama' => 'PDF Fixture']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'PDF', 'deskripsi' => 'PDF fixture', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'PDF', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => '2026-10-14']);
        $asset = CageAsset::create(['kode' => 'PDF-1', 'barcode' => 'PDF-1', 'pallet_type_id' => $pallet->id]);
        $location = Location::create(['kode' => 'PDF-1', 'chamber' => 'A']);
        $cage = Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'product_id' => $product->id,
            'customer_id' => $customer->id, 'pallet_type_id' => $pallet->id, 'location_id' => $location->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100,
            'lot_no' => 'PDF', 'status' => 'STORED', 'stock_status' => 'Normal', 'tgl_masuk' => '2026-10-14',
        ]);
        $model = match ($page) {
            LaporanStockByLocation::class, LaporanAgingStock::class => $cage,
            LaporanOkupansi::class => $location,
            LaporanInbound::class => $order,
            LaporanMovementLog::class => StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 1, 'net_kg' => 10, 'tanggal' => '2026-10-14', 'ref_type' => InboundOrder::class, 'ref_id' => $order->id]),
            LaporanPiutang::class => Invoice::create(['customer_id' => $customer->id, 'no' => 'PDF-1', 'metode' => 'per_palet_periode', 'status' => 'terbit', 'periode_awal' => '2026-09-01', 'periode_akhir' => '2026-09-30', 'subtotal' => 100, 'ppn' => 0, 'total' => 100]),
            LaporanOutbound::class => $this->seedPick($cage),
        };
        $base = $model->getAttributes();
        unset($base['id']);
        $rows = [];
        for ($i = 2; $i <= $count; $i++) {
            $row = $base;
            if ($model instanceof Cage) {
                $newAsset = CageAsset::create(['kode' => "PDF-$i", 'barcode' => "PDF-$i", 'pallet_type_id' => $pallet->id]);
                $row['cage_asset_id'] = $newAsset->id;
                $row['receipt_number'] = sprintf('R%08d', $i);
                if (array_key_exists('nomor_code', $row)) {
                    $row['nomor_code'] = null;
                }
                if (array_key_exists('code_urut', $row)) {
                    $row['code_urut'] = null;
                }
            } elseif ($model instanceof Location) {
                $row['kode'] = "PDF-$i";
            } elseif ($model instanceof InboundOrder || $model instanceof Invoice) {
                $row['no'] = "PDF-$i";
            }
            $rows[] = $row;
        }
        foreach (array_chunk($rows, 50) as $chunk) {
            DB::table($model->getTable())->insert($chunk);
        }
    }

    private function seedPick(Cage $cage): Pick
    {
        $order = OutboundOrder::create(['customer_id' => $cage->customer_id, 'tanggal' => '2026-10-14']);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $cage->product_id, 'qty_diminta' => 1, 'uom' => 'dus']);

        return Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 1, 'dus_aktual' => 1, 'net_kg_keluar' => 10, 'picked_at' => '2026-10-14 23:59:59', 'gateout_at' => '2026-10-14 23:59:59']);
    }

    #[DataProvider('reports')]
    public function test_all_500_rows_are_exported_not_just_current_page(string $page): void
    {
        $this->seedRows($page, 500);
        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->andReturnSelf();
        $pdf->shouldReceive('output')->once()->andReturn('%PDF-test');
        Pdf::shouldReceive('loadView')->once()->withArgs(fn ($view, $data) => $data['rows']->count() === 500)->andReturn($pdf);
        Livewire::test($page)->callTableAction('exportPdf')->assertSuccessful();
    }

    #[DataProvider('reports')]
    public function test_501_rows_are_rejected_before_rendering(string $page): void
    {
        $this->seedRows($page, 501);
        Pdf::shouldReceive('loadView')->never();
        DB::enableQueryLog();
        DB::flushQueryLog();
        Livewire::test($page)->callTableAction('exportPdf')->assertSuccessful();
        Notification::assertNotified('Data terlalu banyak untuk PDF');
        $this->assertTrue(collect(DB::getQueryLog())->contains(fn ($query) => str_contains($query['query'], 'limit 501')));
        DB::disableQueryLog();
    }

    public function test_filter_can_reduce_large_dataset_without_limiting_excel_query(): void
    {
        $this->seedRows(LaporanInbound::class, 501);
        $other = Customer::create(['kode' => 'FILTER', 'nama' => 'Filter Fixture']);
        $order = InboundOrder::create(['customer_id' => $other->id, 'tanggal' => '2026-10-14']);
        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->andReturnSelf();
        $pdf->shouldReceive('output')->once()->andReturn('%PDF-test');
        Pdf::shouldReceive('loadView')->once()->withArgs(fn ($view, $data) => $data['rows']->modelKeys() === [$order->id])->andReturn($pdf);
        $test = Livewire::test(LaporanInbound::class);
        $this->assertSame(502, $test->instance()->getFilteredTableQuery()->count());
        $test->filterTable('customer', $other->id)->callTableAction('exportPdf')->assertSuccessful();
        $this->assertNull($test->instance()->getFilteredTableQuery()->getQuery()->limit);
    }

    #[DataProvider('reports')]
    public function test_empty_report_remains_exportable(string $page): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->andReturnSelf();
        $pdf->shouldReceive('output')->once()->andReturn('%PDF-test');
        Pdf::shouldReceive('loadView')->once()->withArgs(fn ($view, $data) => $data['rows']->isEmpty())->andReturn($pdf);
        Livewire::test($page)->callTableAction('exportPdf')->assertSuccessful();
    }

    public function test_queued_excel_export_still_processes_more_than_500_rows(): void
    {
        $this->seedRows(LaporanInbound::class, 501);
        config(['queue.default' => 'database']);
        Livewire::test(LaporanInbound::class)->callTableAction('export', data: ['format' => 'xlsx'])->assertHasNoTableActionErrors();
        $export = $this->runQueueUntilExportCompletes();
        $this->assertSame(501, $export->total_rows);
        $this->assertSame(501, $export->successful_rows);
    }
}
