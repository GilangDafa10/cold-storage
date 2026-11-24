<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\InboundWork;
use App\Filament\Resources\PricingTypeResource\Pages\CreatePricingType;
use App\Filament\Resources\RateCardResource\Pages\CreateRateCard;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Location;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\InvoiceGenerationService;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Billing C6: basis Transaction -- Inbound / Outbound / Plug In / Overtime.
 */
class TransaksiBillingTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->supervisor()->create());
        $this->customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU1', 'deskripsi' => 'x', 'uom' => 'dus']);
    }

    public function test_archiving_hourly_alias_preserves_preview_amounts_and_prevents_rebilling(): void
    {
        $type = PricingType::create(['nama' => 'Plug In', 'unit' => 'Hour', 'billing_basis' => 'transaction', 'trigger' => 'plug_in', 'qty_basis' => 'flat']);
        RateCard::create(['customer_id' => $this->customer->id, 'pricing_type_id' => $type->id, 'tarif' => 20000, 'minimum' => 0]);
        $this->inbound(['plugin_jam' => 2.5]);
        $month = Carbon::parse('2026-06-30');
        $before = app(InvoiceGenerationService::class)->previewForCustomer($this->customer, $month);
        $this->assertSame(50000.0, (float) $before['subtotal']);
        $this->artisan('pricing:normalize-catalog', ['--apply' => true])->assertSuccessful();
        $after = app(InvoiceGenerationService::class)->previewForCustomer($this->customer, $month);
        $this->assertSame($before['lines'], $after['lines']);
        $this->assertSame($before['total'], $after['total']);
        app(InvoiceGenerationService::class)->generateForCustomer($this->customer, $month);
        $this->assertSame(1, InvoiceLine::where('jenis_baris', 'plugin')->count());
        app(InvoiceGenerationService::class)->generateForCustomer($this->customer, $month);
        $this->assertSame(1, InvoiceLine::where('jenis_baris', 'plugin')->count());
    }

    public function test_transaction_date_cutoff_includes_same_day_but_not_next_day(): void
    {
        $this->rate('Inbound - Pallet', 25000);
        $this->rate('Outbound - Pallet', 30000);
        $this->rate('Plug In - Hour', 20000);
        $this->rate('Overtime - Hour', 50000);
        $same = $this->inbound(['tanggal' => '2026-06-30', 'plugin_jam' => 1, 'overtime_jam' => 1]);
        $next = $this->inbound(['tanggal' => '2026-07-01', 'plugin_jam' => 1, 'overtime_jam' => 1]);
        $sameCage = $this->cage($same);
        $nextCage = $this->cage($next);
        $sameOut = $this->outbound(['tanggal' => '2026-06-30', 'plugin_jam' => 1, 'overtime_jam' => 1]);
        $nextOut = $this->outbound(['tanggal' => '2026-07-01', 'plugin_jam' => 1, 'overtime_jam' => 1]);
        $this->pick($sameOut, $sameCage);
        $this->pick($nextOut, $nextCage);

        $preview = app(InvoiceGenerationService::class)->previewForCustomer($this->customer, Carbon::parse('2026-06-30 23:59:59'));
        $descriptions = implode(' ', array_column($preview['lines'], 'deskripsi'));
        $this->assertStringContainsString($same->no, $descriptions);
        $this->assertStringContainsString($sameOut->no, $descriptions);
        $this->assertStringNotContainsString($next->no, $descriptions);
        $this->assertStringNotContainsString($nextOut->no, $descriptions);
        $this->assertCount(6, $preview['lines']);
    }

    private function rate(string $type, float $tarif, ?int $productId = null): RateCard
    {
        return RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => $productId, 'pricing_type_id' => PricingType::where('nama', $type)->value('id'),
            'tarif' => $tarif, 'minimum' => 0,
        ]);
    }

    private function cage(InboundOrder $order, ?Product $product = null): Cage
    {
        $n = ++$this->n;
        $pallet = PalletType::firstOrCreate(['nama' => 'P'], ['tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => "T-{$n}", 'barcode' => "T-{$n}", 'pallet_type_id' => $pallet->id]);

        $cage = Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'product_id' => ($product ?? $this->product)->id, 'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'pallet_type_id' => $pallet->id, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100,
            'lot_no' => 'L', 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => '2026-06-01',
        ]);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 10, 'net_kg' => 100, 'tanggal' => '2026-06-01']);

        return $cage;
    }

    private function inbound(array $extra = []): InboundOrder
    {
        return InboundOrder::create(array_merge(['customer_id' => $this->customer->id, 'tanggal' => '2026-06-01'], $extra));
    }

    private function outbound(array $extra = []): OutboundOrder
    {
        return OutboundOrder::create(array_merge(['customer_id' => $this->customer->id, 'tanggal' => '2026-06-10'], $extra));
    }

    private function pick(OutboundOrder $order, Cage $cage, bool $picked = true): StockMovement
    {
        $line = OutboundLine::firstOrCreate(['outbound_id' => $order->id, 'product_id' => $cage->product_id], ['qty_diminta' => 1, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 1, 'picked_at' => $picked ? '2026-06-10 08:00:00' : null, 'gateout_at' => $picked ? '2026-06-10 09:00:00' : null]);

        return StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 1, 'net_kg' => 10, 'tanggal' => '2026-06-10', 'ref_type' => 'pick', 'ref_id' => $pick->id]);
    }

    /** Baris invoice sungguhan (penanda handling lama menunjuk ke baris, ada FK). */
    private function legacyLineId(): int
    {
        $invoice = Invoice::create([
            'customer_id' => $this->customer->id, 'metode' => 'lama', 'periode_awal' => now(), 'periode_akhir' => now(),
            'subtotal' => 0, 'diskon' => 0, 'ppn' => 0, 'total' => 0, 'status' => 'terbit', 'ppn_auto' => false,
        ]);

        return $invoice->lines()->create(['deskripsi' => 'Handling lama', 'qty' => 1, 'satuan' => 'kali', 'tarif' => 1, 'jumlah' => 1])->id;
    }

    private function generate(string $asOf = '2026-06-30')
    {
        $service = app(InvoiceGenerationService::class);

        return [$service->generateForCustomer($this->customer, Carbon::parse($asOf), strict: false), $service];
    }

    // ---- Inbound

    public function test_inbound_bills_one_line_per_cage_in_the_order_and_marks_the_movement(): void
    {
        $this->rate('Inbound - Pallet', 25000);
        $order = $this->inbound();
        $a = $this->cage($order);
        $b = $this->cage($order);

        [$invoices] = $this->generate();

        $this->assertCount(1, $invoices);
        $this->assertSame('Tagihan Bulanan', $invoices->first()->metode);
        $lines = $invoices->first()->lines()->orderBy('id')->get();
        $this->assertCount(2, $lines);
        $this->assertSame([0.0, 0.0], $lines->map(fn ($l) => (float) $l->jumlah)->all());
        $l = $lines[0];
        $this->assertSame('inbound', $l->jenis_baris);
        $this->assertSame('transaction', $l->basis);
        $this->assertSame('Inbound - Pallet', $l->pricingType->nama);
        $this->assertSame($order->no, $l->referensi);
        $this->assertSame($a->id, $l->cage_id);
        $this->assertSame('Pallet', $l->uom);
        $this->assertNotNull(StockMovement::where('cage_id', $b->id)->where('tipe', 'IN')->value('handling_invoice_line_id'));
    }

    public function test_inbound_is_not_rebilled_and_respects_the_legacy_handling_marker(): void
    {
        $this->rate('Inbound - Pallet', 25000);
        $order = $this->inbound();
        $cage = $this->cage($order);
        $legacy = $this->cage($order);
        StockMovement::where('cage_id', $legacy->id)->where('tipe', 'IN')->update(['handling_invoice_line_id' => $this->legacyLineId()]); // ditagih handling lama

        [$pertama] = $this->generate();
        [$kedua] = $this->generate();

        $this->assertSame([$cage->id], $pertama->first()->lines->pluck('cage_id')->all(), 'cage yang sudah ditagih handling lama dilewati');
        $this->assertCount(0, $kedua);
    }

    public function test_general_and_product_pallet_rates_remain_zero_and_cage_is_billed_once(): void
    {
        $this->rate('Inbound - Pallet', 25000);
        $khusus = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU2', 'deskripsi' => 'y', 'uom' => 'dus']);
        $this->rate('Inbound - Pallet', 40000, $khusus->id);
        $order = $this->inbound();
        $this->cage($order);
        $this->cage($order, $khusus);

        [$invoices] = $this->generate();

        $this->assertSame([0.0, 0.0], $invoices->first()->lines->map(fn ($l) => (float) $l->jumlah)->sort()->values()->all());
    }

    // ---- Outbound (KB5)

    public function test_outbound_counts_distinct_cages_per_order_not_pick_events(): void
    {
        $this->rate('Outbound - Pallet', 30000);
        $in = $this->inbound();
        $a = $this->cage($in);
        $b = $this->cage($in);
        $order = $this->outbound();
        $m1 = $this->pick($order, $a);
        $m2 = $this->pick($order, $a); // partial pick ke-2 pada cage yang sama, order yang sama
        $this->pick($order, $b);

        [$invoices] = $this->generate();

        $lines = $invoices->first()->lines;
        $this->assertCount(2, $lines, '2 cage berbeda = 2 baris, walau ada 3 kejadian pick');
        $this->assertSame([0.0], [(float) $lines->sum('jumlah')]);
        $this->assertNotNull($m1->fresh()->handling_invoice_line_id);
        $this->assertSame($m1->fresh()->handling_invoice_line_id, $m2->fresh()->handling_invoice_line_id);
        $this->assertSame('outbound', $lines[0]->jenis_baris);
        $this->assertSame($order->no, $lines[0]->referensi);
    }

    public function test_unpicked_and_already_billed_cages_are_not_billed_for_outbound(): void
    {
        $this->rate('Outbound - Pallet', 30000);
        $in = $this->inbound();
        $a = $this->cage($in);
        $order = $this->outbound();
        $this->pick($order, $a, false); // belum discan pick

        [$none] = $this->generate();
        $this->assertCount(0, $none);

        $m = $this->pick($order, $a, true);
        $m->update(['handling_invoice_line_id' => $this->legacyLineId()]); // ditagih handling lama
        [$legacy] = $this->generate();
        $this->assertCount(0, $legacy);
    }

    // ---- Plug In / Overtime (jam)

    public function test_plug_in_and_overtime_bill_hours_times_rate_per_order(): void
    {
        $this->rate('Plug In - Hour', 20000);
        $this->rate('Overtime - Hour', 50000);
        $in = $this->inbound(['plugin_jam' => 2.5]);
        $out = $this->outbound(['overtime_jam' => 1.5, 'plugin_jam' => 4]);

        [$invoices] = $this->generate();

        $lines = $invoices->first()->lines()->orderBy('id')->get();
        $this->assertCount(3, $lines);
        $byDesk = $lines->keyBy(fn ($l) => $l->jenis_baris.'|'.$l->referensi);
        $this->assertEquals(2.5, (float) $byDesk["plugin|{$in->no}"]->qty);
        $this->assertSame(50000.0, (float) $byDesk["plugin|{$in->no}"]->jumlah);
        $this->assertSame(80000.0, (float) $byDesk["plugin|{$out->no}"]->jumlah);
        $this->assertSame(75000.0, (float) $byDesk["overtime|{$out->no}"]->jumlah);
        $this->assertSame('jam', $byDesk["plugin|{$in->no}"]->satuan);
        $this->assertSame('Hour', $byDesk["plugin|{$in->no}"]->uom);
        $this->assertNotNull($in->fresh()->plugin_invoice_line_id);
    }

    public function test_zero_hours_generate_no_line_but_zero_rate_still_generates_a_line(): void
    {
        $this->rate('Plug In - Hour', 0);
        $this->inbound(['plugin_jam' => 0]);
        [$none] = $this->generate();
        $this->assertCount(0, $none);

        $this->inbound(['plugin_jam' => 3]);
        [$invoices] = $this->generate();
        $this->assertSame(0.0, (float) $invoices->first()->lines->first()->jumlah, 'R7: tarif 0 tetap menghasilkan baris');
        $this->assertCount(1, $invoices->first()->lines);
    }

    public function test_hours_without_a_rate_card_warn_and_bill_nothing(): void
    {
        $order = $this->inbound(['plugin_jam' => 2]);

        [$invoices, $service] = $this->generate();

        $this->assertCount(0, $invoices);
        $this->assertCount(1, $service->warnings);
        $this->assertStringContainsString($order->no, $service->warnings[0]);
        $this->assertStringContainsString('belum punya tarif', $service->warnings[0]);
    }

    public function test_plug_in_is_not_rebilled(): void
    {
        $this->rate('Plug In - Hour', 20000);
        $this->inbound(['plugin_jam' => 2]);

        [$pertama] = $this->generate();
        [$kedua] = $this->generate();

        $this->assertCount(1, $pertama);
        $this->assertCount(0, $kedua);
    }

    public function test_admin_created_transaction_type_with_a_trigger_is_billed_too(): void
    {
        $tipe = PricingType::create(['nama' => 'Plug In Malam', 'unit' => 'Hour', 'billing_basis' => 'transaction', 'trigger' => 'plug_in', 'qty_basis' => 'flat']);
        RateCard::create(['customer_id' => $this->customer->id, 'product_id' => null, 'pricing_type_id' => $tipe->id, 'tarif' => 35000, 'minimum' => 0]);
        $this->inbound(['plugin_jam' => 2]);

        [$invoices] = $this->generate();

        $this->assertSame(70000.0, (float) $invoices->first()->lines->first()->jumlah);
        $this->assertSame($tipe->id, $invoices->first()->lines->first()->pricing_type_id);
    }

    public function test_transaction_rate_cards_do_not_disturb_storage_billing(): void
    {
        RateCard::create(['customer_id' => $this->customer->id, 'product_id' => null, 'pricing_type_id' => PricingType::where('nama', 'Storage - Pallet')->value('id'), 'tarif' => 150000, 'minimum' => 0]);
        $this->rate('Inbound - Pallet', 25000);
        $order = $this->inbound();
        $this->cage($order)->update(['tgl_masuk' => '2026-05-05']);

        [$invoices] = $this->generate();

        $jenis = $invoices->flatMap(fn ($i) => $i->lines->pluck('jenis_baris'))->unique()->sort()->values()->all();
        $this->assertSame(['inbound', 'sewa_bulan_penuh', 'sewa_sisa_hari'], $jenis);
        $this->assertSame(0, InvoiceLine::where('jenis_baris', 'sewa_harian')->count());
    }

    // ---- migrasi data

    public function test_rate_migration_moves_old_costs_into_transaction_rate_cards_idempotently(): void
    {
        $storage = PricingType::where('nama', 'Storage - Pallet')->value('id');
        DB::table('rate_cards')->insert(['customer_id' => $this->customer->id, 'product_id' => null, 'pricing_type_id' => $storage, 'tarif' => 1, 'minimum' => 0, 'biaya_handling' => 25000, 'created_at' => now(), 'updated_at' => now()]);
        $nol = Customer::create(['kode' => 'C0', 'nama' => 'Nol']);
        DB::table('customers')->where('id', $this->customer->id)->update(['biaya_plugin' => 50000, 'biaya_overtime' => 0]); // kolom lama: tidak fillable lagi, diisi lewat SQL

        $migration = require database_path('migrations/2026_09_26_030000_migrate_transaction_rates_to_rate_cards.php');
        $migration->up();
        $migration->up();

        $tarif = fn (string $tipe) => RateCard::where('customer_id', $this->customer->id)->where('pricing_type_id', PricingType::where('nama', $tipe)->value('id'))->pluck('tarif')->map(fn ($t) => (float) $t)->all();
        $this->assertSame([25000.0], $tarif('Inbound - Pallet'));
        $this->assertSame([25000.0], $tarif('Outbound - Pallet'));
        $this->assertSame([50000.0], $tarif('Plug In - Hour'));
        $this->assertSame([], $tarif('Overtime - Hour'), 'nilai 0 tidak dibuatkan rate card');
        $this->assertSame(0, RateCard::where('customer_id', $nol->id)->count());
    }

    public function test_hours_migration_turns_old_checkbox_into_one_hour(): void
    {
        DB::table('inbound_orders')->insert(['no' => 'IN-X', 'customer_id' => $this->customer->id, 'tanggal' => '2026-06-01', 'status' => 'draft', 'pakai_plugin' => true, 'pakai_overtime' => false, 'plugin_jam' => 0, 'overtime_jam' => 0, 'created_at' => now(), 'updated_at' => now()]);

        DB::table('inbound_orders')->where('pakai_plugin', true)->update(['plugin_jam' => 1]); // isi yang sama dengan migrasi 020000

        $migration = require database_path('migrations/2026_09_26_020000_add_jam_to_inbound_and_outbound_orders.php');
        $this->assertNotNull($migration);
        $this->assertSame('1.00', (string) InboundOrder::where('no', 'IN-X')->value('plugin_jam'));
        $this->assertSame('0.00', (string) InboundOrder::where('no', 'IN-X')->value('overtime_jam'));
    }

    // ---- layar

    public function test_pricing_type_form_requires_a_trigger_for_transaction_basis(): void
    {
        Livewire::test(CreatePricingType::class)
            ->fillForm(['nama' => 'Bongkar', 'unit' => 'Pallet', 'billing_basis' => 'transaction', 'qty_basis' => 'flat'])
            ->call('create')
            ->assertHasFormErrors(['trigger']);

        Livewire::test(CreatePricingType::class)
            ->fillForm(['nama' => 'Bongkar', 'unit' => 'Pallet', 'billing_basis' => 'transaction', 'trigger' => 'inbound', 'qty_basis' => 'flat'])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame('inbound', PricingType::where('nama', 'Bongkar')->value('trigger'));
    }

    public function test_rate_card_form_has_no_biaya_handling_field_but_offers_transaction_types(): void
    {
        $t = Livewire::test(CreateRateCard::class);
        $t->assertFormFieldDoesNotExist('biaya_handling');
        $t->assertFormFieldExists('pricing_type_id', fn (Select $field) => in_array('BM-KG', $field->getOptions(), true)
            && in_array('Storage - Pallet', $field->getOptions(), true));

        $t->fillForm(['customer_id' => $this->customer->id, 'pricing_type_id' => PricingType::where('nama', 'Plug In - Hour')->value('id'), 'tarif' => 20000, 'minimum' => 0])
            ->call('create')->assertHasNoFormErrors();
    }

    public function test_inbound_order_form_saves_decimal_hours(): void
    {
        $pallet = PalletType::create(['nama' => 'Palet Jam', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'H-0001', 'barcode' => 'H-0001', 'pallet_type_id' => $pallet->id]);
        $location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 12, 'status' => 'normal']);
        Livewire::test(InboundWork::class)
            ->fillForm(['customer_id' => $this->customer->id, 'product_id' => $this->product->id,
                'cage_asset_kode' => $asset->kode, 'gross_kg' => 120, 'tare_kg' => 20, 'jumlah_dus' => 1,
                'lot_no' => 'LOT-JAM', 'stock_status' => 'Normal', 'planned_location_id' => $location->id,
                'plugin_jam' => 2.5, 'overtime_jam' => 0.75])
            ->call('save')
            ->assertHasNoFormErrors();

        $o = InboundOrder::firstOrFail();
        $this->assertSame(['2.50', '0.75'], [(string) $o->plugin_jam, (string) $o->overtime_jam]);
    }
}
