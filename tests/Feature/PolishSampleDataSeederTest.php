<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\User;
use Database\Seeders\PolishSampleDataSeeder;
use Database\Seeders\RoomMapDemoSeeder;
use Database\Seeders\ShowcaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class PolishSampleDataSeederTest extends TestCase
{
    use RefreshDatabase;

    private const EDITABLE = [
        'customers' => ['nama', 'alamat', 'pic'], 'products' => ['kode', 'deskripsi', 'brand'],
        'pallet_types' => ['nama'], 'pricing_types' => ['nama'], 'inbound_orders' => ['supplier'],
        'outbound_orders' => ['tujuan'], 'cages' => ['nomor_code', 'lot_no'],
        'invoice_lines' => ['deskripsi'], 'pick_issues' => ['reason', 'resolution'],
        'cage_location_movements' => ['reason'],
        'cage_assets' => [], 'stock_movements' => [], 'invoices' => [], 'rate_cards' => [],
        'picks' => [], 'billing_periods' => [], 'locations' => [],
    ];

    private function snapshot(bool $onlyProtected = false): array
    {
        return collect(self::EDITABLE)->mapWithKeys(function ($fields, $table) use ($onlyProtected) {
            $rows = DB::table($table)->orderBy('id')->get()->map(fn ($row) => $onlyProtected
                ? collect((array) $row)->except([...$fields, 'updated_at'])->all() : (array) $row)->all();

            return [$table => $rows];
        })->all();
    }

    public function test_verified_samples_look_natural_without_changing_balances_keys_barcodes_or_real_data(): void
    {
        $actor = User::factory()->supervisor()->create();
        $this->actingAs($actor);
        $real = Customer::create(['kode' => 'REAL', 'nama' => '[DEMO] Existing unrelated customer']);
        $realBefore = $real->fresh()->getRawOriginal();
        app(ShowcaseSeeder::class)->run();
        app(RoomMapDemoSeeder::class)->run();
        $protected = $this->snapshot(true);
        $mapCustomer = Customer::where('kode', RoomMapDemoSeeder::CUSTOMER_CODE)->firstOrFail();
        $mapCages = Cage::where('customer_id', $mapCustomer->id)->get();
        $oldCages = Cage::where('customer_id', '!=', $mapCustomer->id)->orderBy('id')->get(['id', 'nomor_code', 'lot_no'])->toArray();

        app(PolishSampleDataSeeder::class)->run();

        $this->assertSame($protected, $this->snapshot(true));
        $this->assertSame($realBefore, $real->fresh()->getRawOriginal());
        $this->assertSame($actor->id, auth()->id());
        $this->assertSame('PT Sentra Pangan Sejahtera', $mapCustomer->fresh()->nama);
        $this->assertDatabaseHas('customers', ['kode' => 'DMO-01', 'nama' => 'PT Samudra Pangan']);
        $this->assertDatabaseHas('products', ['customer_id' => $mapCustomer->id, 'kode' => 'FLT-001', 'deskripsi' => 'Fillet Beku']);
        foreach ($mapCages as $cage) {
            $cage->refresh();
            $this->assertStringNotContainsString('DEMO', $cage->nomor_code);
            $this->assertStringContainsString('.FLT-001.', $cage->nomor_code);
            $this->assertStringStartsWith('LOT-'.today()->format('ymd').'-', $cage->lot_no);
        }
        $this->assertSame($oldCages, Cage::where('customer_id', '!=', $mapCustomer->id)->orderBy('id')->get(['id', 'nomor_code', 'lot_no'])->toArray());
        foreach (['products' => ['deskripsi', 'brand'], 'pallet_types' => ['nama'], 'pricing_types' => ['nama'], 'invoice_lines' => ['deskripsi'], 'inbound_orders' => ['supplier']] as $table => $fields) {
            foreach (DB::table($table)->get($fields) as $row) {
                foreach ($fields as $field) {
                    $this->assertStringNotContainsString('[DEMO', $row->{$field} ?? '');
                }
            }
        }
        $snapshot = $this->snapshot();
        $logs = ActivityLog::count();
        app(PolishSampleDataSeeder::class)->run();
        app(ShowcaseSeeder::class)->run();
        app(RoomMapDemoSeeder::class)->run();
        $this->assertSame($snapshot, $this->snapshot());
        $this->assertSame($logs, ActivityLog::count());
    }

    public function test_billed_map_code_is_never_rewritten_and_all_cosmetic_updates_roll_back(): void
    {
        $actor = User::factory()->supervisor()->create();
        $this->actingAs($actor);
        app(RoomMapDemoSeeder::class)->run();
        $order = InboundOrder::where('asn_no', RoomMapDemoSeeder::ASN)->firstOrFail();
        $invoice = Invoice::create(['customer_id' => $order->customer_id, 'periode_awal' => today()->startOfMonth(), 'periode_akhir' => today()->endOfMonth(), 'metode' => 'Sewa Bulanan']);
        InvoiceLine::create(['invoice_id' => $invoice->id, 'cage_id' => $order->cages()->firstOrFail()->id, 'deskripsi' => 'Sewa', 'qty' => 1, 'satuan' => 'palet', 'tarif' => 100, 'jumlah' => 100]);
        $before = $this->snapshot();
        $logs = ActivityLog::count();
        try {
            app(PolishSampleDataSeeder::class)->run();
            $this->fail('A billed code must stay frozen.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('sudah ditagih', $exception->getMessage());
        }
        $this->assertSame($before, $this->snapshot());
        $this->assertSame($logs, ActivityLog::count());
        $this->assertSame($actor->id, auth()->id());
    }

    public function test_demo_text_alone_never_authorizes_updating_unrelated_records(): void
    {
        User::factory()->supervisor()->create();
        Customer::create(['kode' => 'DMO-01', 'nama' => '[DEMO] Not a verified seeded record']);
        $before = $this->snapshot();
        try {
            app(PolishSampleDataSeeder::class)->run();
            $this->fail('Provenance is required.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('terverifikasi', $exception->getMessage());
        }
        $this->assertSame($before, $this->snapshot());
    }
}
