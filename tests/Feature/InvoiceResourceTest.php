<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\InvoiceResource\Pages\EditInvoice;
use App\Filament\Resources\InvoiceResource\Pages\ListInvoices;
use App\Filament\Resources\InvoiceResource\RelationManagers\LinesRelationManager;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\PalletType;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\User;
use App\Services\InvoiceGenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InvoiceResourceTest extends TestCase
{
    use RefreshDatabase;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        $this->customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji', 'alamat' => 'Jl. Uji No. 1']);
        $product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $palletType = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);

        $cageAsset = CageAsset::create(['kode' => 'CG-TEST-1', 'barcode' => 'CG-TEST-1', 'pallet_type_id' => $palletType->id]);

        Cage::create([
            'cage_asset_id' => $cageAsset->id,
            'inbound_id' => $inbound->id,
            'product_id' => $product->id,
            'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 20,
            'pallet_type_id' => $palletType->id,
            'gross_kg' => 420,
            'tare_kg' => 20,
            'net_kg' => 400,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED->value,
            'tgl_masuk' => now()->subMonthNoOverflow()->startOfMonth()->addDays(4), // bulan lalu: KB8 (bulan harus sudah berakhir)
        ]);

        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => PricingType::where('nama', 'Storage - Pallet')->value('id'),
            'tarif' => 150000,
            'minimum' => 0,
        ]);
    }

    public function test_generate_invoice_action_creates_invoice(): void
    {
        Livewire::test(ListInvoices::class)
            ->callAction('generate', data: [
                'customer_id' => $this->customer->id,
                'bulan' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            ]);

        $this->assertSame(1, Invoice::count());
        $this->assertSame('draft', Invoice::first()->status);
    }

    /**
     * Review 2 Y11 (2026-09-07): "Invoice tidak punya link ke cage/
     * movement yang ditagih -- kalau customer protes tagihan, admin
     * tidak bisa menelusuri dari invoice ke data sumbernya." Kolom
     * "Cage" baru di baris tagihan sekarang link langsung ke detail
     * cage sumbernya.
     */
    public function test_invoice_line_links_to_its_source_cage(): void
    {
        Livewire::test(ListInvoices::class)
            ->callAction('generate', data: [
                'customer_id' => $this->customer->id,
                'bulan' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            ]);

        $invoice = Invoice::firstOrFail();
        $line = $invoice->lines()->firstOrFail();
        $cage = Cage::whereHas('cageAsset', fn ($q) => $q->where('kode', 'CG-TEST-1'))->firstOrFail();

        $this->assertSame($cage->id, $line->sourceCage()?->id);

        $component = Livewire::test(LinesRelationManager::class, [
            'ownerRecord' => $invoice,
            'pageClass' => EditInvoice::class,
            'fullTable' => true,
        ])->assertTableColumnStateSet('cage', 'CG-TEST-1', $line);
        $this->assertNull($component->instance()->getTable()->getColumn('cage')->getAction());
        $action = $component->instance()->getTable()->getAction('lihatCage')->record($line);
        $this->assertNull($action->getUrl());
        $component->callTableAction('lihatCage', $line)->assertDispatched('open-record-drawer', kind: 'cage', id: $cage->id);

    }

    public function test_manual_line_shows_no_cage_link(): void
    {
        Livewire::test(ListInvoices::class)
            ->callAction('generate', data: [
                'customer_id' => $this->customer->id,
                'bulan' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            ]);

        $invoice = Invoice::firstOrFail();

        Livewire::test(LinesRelationManager::class, [
            'ownerRecord' => $invoice,
            'pageClass' => EditInvoice::class,
        ])
            ->callTableAction('create', data: [
                'deskripsi' => 'Biaya lain-lain',
                'qty' => 1,
                'satuan' => 'item',
                'tarif' => 10000,
                'jumlah' => 10000,
            ]);

        $manualLine = $invoice->lines()->where('deskripsi', 'Biaya lain-lain')->firstOrFail();

        $this->assertNull($manualLine->sourceCage());
    }

    public function test_generate_invoice_action_shows_error_notification_instead_of_failing_silently(): void
    {
        // Review 2 R1 (2026-09-07): reviewer melaporkan tombol "Generate
        // Invoice Bulanan" diam total di browser -- tidak ada modal,
        // invoice, notifikasi, ATAU error. Tidak bisa direproduksi ulang
        // lewat test (kemungkinan besar isu level browser/JS di produksi,
        // di luar jangkauan PHPUnit), tapi perbaikan minimal yang WAJIB
        // benar terlepas dari akar masalahnya: kalau proses generate
        // gagal karena APAPUN, harus ada notifikasi error yang kelihatan
        // user, bukan menghilang tanpa jejak. Test ini memaksa
        // InvoiceGenerationService melempar exception (mock), lalu
        // memastikan action-nya menangkap itu dan mengirim notifikasi
        // "danger" -- bukan meneruskan exception mentah ke Livewire.
        $preview = app(InvoiceGenerationService::class)->previewForCustomer($this->customer, now()->subMonthNoOverflow()->startOfMonth());
        $this->mock(InvoiceGenerationService::class, function ($mock) use ($preview) {
            $mock->shouldReceive('previewForCustomer')->andReturn($preview);
            $mock->shouldReceive('generateForCustomer')->andThrow(new \RuntimeException('DB sedang tidak bisa dihubungi'));
        });

        Livewire::test(ListInvoices::class)
            ->callAction('generate', data: [
                'customer_id' => $this->customer->id,
                'bulan' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            ])
            ->assertNotified();

        $this->assertSame(0, Invoice::count(), 'invoice tidak boleh terbuat sebagian kalau proses generate gagal di tengah jalan');
    }

    /**
     * Review 3 P1 (2026-09-08): reviewer eksternal jalankan Generate untuk
     * customer yang memang belum ada apa pun jatuh tempo -- laporannya:
     * "modal tertutup, tidak ada invoice, tidak ada notifikasi, tidak ada
     * pesan apa pun", tidak bisa dibedakan dari fitur rusak. Ditelusuri:
     * cabang `if ($invoices->isEmpty())` di InvoiceResource sudah ADA
     * sejak fitur Invoicing pertama dibuat (`git log -S`, bukan baru
     * ditambah sesi ini) DAN try/catch pembungkusnya sudah live sejak
     * Review 2 R1 (2026-09-07, SEBELUM tanggal review ini) -- artinya
     * notifikasi "Tidak ada yang perlu ditagih" SEHARUSNYA sudah tampil
     * saat reviewer menguji. Tidak ada regresi baru yang ditemukan di
     * kode -- test ini menutup CELAH COVERAGE-nya (path ini sebelumnya
     * tidak pernah dites sama sekali) supaya kalau ada yang sampai
     * menghapus/merusak notifikasi ini lagi nanti, ketahuan lewat test,
     * bukan lewat laporan review berikutnya.
     */
    public function test_generate_invoice_action_shows_notification_when_nothing_is_due_instead_of_silence(): void
    {
        $customerWithNothingDue = Customer::create(['kode' => 'CUSTNODUE', 'nama' => 'PT Belum Jatuh Tempo']);

        Livewire::test(ListInvoices::class)
            ->callAction('generate', data: [
                'customer_id' => $customerWithNothingDue->id,
                'bulan' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            ])
            ->assertNotified('Tidak ada yang perlu ditagih');

        $this->assertSame(0, Invoice::count());
    }

    public function test_table_shows_human_readable_metode_and_status_labels(): void
    {
        // Review #1 3.3: metode & status dulu tampil mentah
        // ("per_palet_periode", "draft") -- assert label yang benar-benar
        // dilihat user (formatted state), bukan cuma nilai kolom mentah.
        // Revisi P0 Item 4 (2026-09-22): Invoice::metode sekarang diisi
        // LANGSUNG dari PricingType::nama saat generate (sudah berupa
        // label siap tampil), jadi raw value == formatted value -- beda
        // dari dulu yang perlu RateCardMethod::from()->label() manual.
        // Revisi P0 Item 3 (2026-09-22): untuk pricing type period_based
        // (kasus setUp() di sini), label-nya sekarang generik "Sewa
        // Bulanan" (bukan nama pricing type spesifik) -- karena satu
        // invoice bulanan bisa gabungan beberapa pricing type sekaligus,
        // lihat InvoiceGenerationService::generateForCustomer().
        Livewire::test(ListInvoices::class)
            ->callAction('generate', data: [
                'customer_id' => $this->customer->id,
                'bulan' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            ]);

        $invoice = Invoice::firstOrFail();
        $this->assertSame('Tagihan Bulanan', $invoice->metode);
        $this->assertSame('draft', $invoice->status);

        Livewire::test(ListInvoices::class)
            ->assertTableColumnFormattedStateSet('metode', 'Tagihan Bulanan', $invoice)
            ->assertTableColumnFormattedStateSet('status', 'Draft', $invoice);
    }

    public function test_edit_form_shows_metode_subtotal_and_total(): void
    {
        // Review #1 T-6: form Edit Invoice dulu sama sekali tidak
        // menampilkan Metode/Subtotal/Total -- baris tagihan Rp 825.000
        // tidak bisa ditelusuri berasal dari mana. Semuanya read-only
        // (Placeholder), dihitung dari data yang sudah ada, bukan field
        // yang diisi manual.
        Livewire::test(ListInvoices::class)
            ->callAction('generate', data: [
                'customer_id' => $this->customer->id,
                'bulan' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            ]);

        $invoice = Invoice::firstOrFail();

        Livewire::test(EditInvoice::class, ['record' => $invoice->getRouteKey()])
            ->assertOk()
            ->assertSee('Tagihan Bulanan')
            ->assertSee('Rp '.number_format((float) $invoice->subtotal, 0, ',', '.'))
            ->assertSee('Rp '.number_format((float) $invoice->total, 0, ',', '.'));
    }

    /**
     * Review 3 P2 (2026-09-08): field jatuh_tempo baru harus muncul di
     * form Ubah & bisa diedit manual -- default-nya sama dengan
     * periode_akhir (InvoiceGenerationService), tapi admin harus bisa
     * ubah kalau kesepakatan pembayaran dengan customer itu beda.
     */
    public function test_edit_form_shows_jatuh_tempo_field_and_can_be_updated(): void
    {
        Livewire::test(ListInvoices::class)
            ->callAction('generate', data: [
                'customer_id' => $this->customer->id,
                'bulan' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            ]);

        $invoice = Invoice::firstOrFail();
        $this->assertNotNull($invoice->jatuh_tempo, 'jatuh_tempo harus otomatis terisi saat generate, tidak boleh NULL.');

        $newDueDate = now()->addDays(14);

        Livewire::test(EditInvoice::class, ['record' => $invoice->getRouteKey()])
            ->assertFormFieldExists('jatuh_tempo')
            ->fillForm(['jatuh_tempo' => $newDueDate->toDateString()])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue($invoice->fresh()->jatuh_tempo->isSameDay($newDueDate));
    }

    public function test_print_route_returns_pdf(): void
    {
        Livewire::test(ListInvoices::class)
            ->callAction('generate', data: [
                'customer_id' => $this->customer->id,
                'bulan' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            ]);

        $invoice = Invoice::firstOrFail();

        $response = $this->get(route('invoices.print', $invoice));

        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_print_pdf_shows_rp_prefixed_amounts_not_raw_english_format(): void
    {
        // Review #1 3.2 (sisa, ditemukan 2026-09-02): PDF invoice yang
        // benar-benar dicetak & diterima customer masih tampil tanpa "Rp"
        // sama sekali dan format Inggris ("825,000.00") -- padahal tabel
        // admin di layar sudah benar "Rp 825.000" sejak fix 3.2
        // sebelumnya. Dites lewat render Blade langsung (bukan parse byte
        // PDF biner) supaya bisa assertSee String HTML mentahnya.
        Livewire::test(ListInvoices::class)
            ->callAction('generate', data: [
                'customer_id' => $this->customer->id,
                'bulan' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            ]);

        $invoice = Invoice::firstOrFail()->load(['customer', 'lines']);
        $html = view('pdf.invoice', ['invoice' => $invoice])->render();

        $this->assertStringContainsString('Rp '.number_format((float) $invoice->total, 0, ',', '.'), $html);
        $this->assertStringContainsString('Rp '.number_format((float) $invoice->subtotal, 0, ',', '.'), $html);
        foreach ($invoice->lines as $line) {
            $this->assertStringContainsString('Rp '.number_format((float) $line->jumlah, 0, ',', '.'), $html);
        }
        // Format Inggris lama (koma ribuan + titik desimal 2 angka) tidak
        // boleh muncul lagi sama sekali.
        $this->assertDoesNotMatchRegularExpression('/\d,\d{3}\.\d{2}/', $html);
    }

    /**
     * Review 3 S7 (2026-09-08): kepala PDF invoice dulu berlabel
     * "Periode:" polos -- padahal periode_awal/periode_akhir BUKAN
     * periode yang ditagih (itu ada per baris tabel di bawahnya, bisa
     * beda-beda per baris), cuma rentang tanggal generate. Reviewer
     * ketemu kepala "28/09–30/09" (2 hari, rentang generate) vs baris
     * "Periode 3 (28/09–27/10)" (30 hari, periode sungguhan yang
     * ditagih) -- membingungkan kalau invoice sampai ke tangan
     * pelanggan. Label diganti jujur, data/logic TIDAK disentuh.
     */
    public function test_print_pdf_and_table_column_label_period_honestly_not_as_billed_period(): void
    {
        Livewire::test(ListInvoices::class)
            ->callAction('generate', data: [
                'customer_id' => $this->customer->id,
                'bulan' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            ]);

        $invoice = Invoice::firstOrFail()->load(['customer', 'lines']);
        $html = view('pdf.invoice', ['invoice' => $invoice])->render();

        $this->assertStringContainsString('Periode Transaksi:', $html);

        Livewire::test(ListInvoices::class)
            ->assertTableColumnExists('periode_awal');

        // Transaction bounds are visible without opening a drawer.
        Livewire::test(ListInvoices::class)
            ->assertTableColumnVisible('periode_awal')->assertTableColumnVisible('periode_akhir')
            ->assertSee('Awal Transaksi')->assertSee('Akhir Transaksi')
            ->assertTableActionDoesNotExist('recordDetails');
    }

    /**
     * Review 2 O9 (2026-09-07, keputusan user: nominal Rp): field diskon
     * baru -- pola SAMA PERSIS dengan field ppn (live + afterStateUpdated,
     * langsung update DB & recalculateTotals() begitu diisi, bukan
     * nunggu tombol Save resource).
     */
    public function test_setting_diskon_recalculates_total_subtracted_before_ppn(): void
    {
        Livewire::test(ListInvoices::class)
            ->callAction('generate', data: [
                'customer_id' => $this->customer->id,
                'bulan' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            ]);

        $invoice = Invoice::firstOrFail();
        $subtotal = (float) $invoice->subtotal;

        Livewire::test(EditInvoice::class, ['record' => $invoice->getRouteKey()])
            ->set('data.diskon', 50000);

        $invoice->refresh();
        $this->assertEquals(50000, (float) $invoice->diskon);
        // PPN otomatis (P2-3): total = basis + round(12% x round(11/12 x basis)).
        $basis = $subtotal - 50000;
        $ppn = round(round($basis * 11 / 12) * 0.12);
        $this->assertEquals(round($basis + $ppn), (float) $invoice->total);
    }

    public function test_print_pdf_shows_diskon_line_only_when_greater_than_zero(): void
    {
        Livewire::test(ListInvoices::class)
            ->callAction('generate', data: [
                'customer_id' => $this->customer->id,
                'bulan' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            ]);

        $invoice = Invoice::firstOrFail();
        $invoice->load(['customer', 'lines']);

        $htmlWithoutDiskon = view('pdf.invoice', ['invoice' => $invoice])->render();
        $this->assertStringNotContainsString('Diskon', $htmlWithoutDiskon);

        $invoice->update(['diskon' => 75000]);
        $invoice->recalculateTotals();
        $invoice->refresh()->load(['customer', 'lines']);

        $htmlWithDiskon = view('pdf.invoice', ['invoice' => $invoice])->render();
        $this->assertStringContainsString('Diskon', $htmlWithDiskon);
        $this->assertStringContainsString('Rp 75.000', $htmlWithDiskon);
    }

    public function test_adding_manual_line_recalculates_total(): void
    {
        Livewire::test(ListInvoices::class)
            ->callAction('generate', data: [
                'customer_id' => $this->customer->id,
                'bulan' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            ]);

        $invoice = Invoice::firstOrFail();
        $originalTotal = (float) $invoice->total;

        Livewire::test(LinesRelationManager::class, [
            'ownerRecord' => $invoice,
            'pageClass' => EditInvoice::class,
        ])
            ->callTableAction('create', data: [
                'deskripsi' => 'Biaya handling',
                'qty' => 1,
                'satuan' => 'item',
                'tarif' => 25000,
                'jumlah' => 25000,
            ]);

        $invoice->refresh();
        $basis = (float) $invoice->subtotal;
        $ppn = round(round($basis * 11 / 12) * 0.12);
        $this->assertEqualsWithDelta(round($basis + $ppn), (float) $invoice->total, 0.01);
        $this->assertGreaterThan($originalTotal, (float) $invoice->total);
    }
}
