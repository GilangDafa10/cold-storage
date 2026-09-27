<?php

namespace Tests\Feature;

use App\Filament\Pages\Pengaturan;
use App\Filament\Resources\LocationResource\Pages\ListLocations;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Revisi P3-8 (label barcode lokasi rak) & P3-7 (rangkap + lembar Invoice).
 */
class LabelLokasiDanRangkapTest extends TestCase
{
    use RefreshDatabase;

    public function test_printed_documents_use_pt_kent_jakarta_identity(): void
    {
        $this->assertSame('PT KENT JAKARTA', config('print.company.name'));
        $this->assertSame('PT KENT JAKARTA', Setting::current()->company_name);
    }

    private function lokasi(string $kode = '4K-L1'): Location
    {
        [$k, $l] = explode('-L', $kode);

        return Location::create(['kode' => $kode, 'chamber' => $k, 'level' => $l, 'kapasitas' => 1, 'status' => 'normal']);
    }

    private function invoice(): Invoice
    {
        $customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);

        return Invoice::create([
            'no' => 'INV-TEST-1', 'customer_id' => $customer->id, 'metode' => 'Sewa',
            'periode_awal' => now()->startOfMonth(), 'periode_akhir' => now()->endOfMonth(),
            'subtotal' => 0, 'diskon' => 0, 'ppn' => 0, 'total' => 0, 'status' => 'draft',
        ]);
    }

    // ---- P3-8

    public function test_single_location_label_returns_pdf(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $lokasi = $this->lokasi();

        $r = $this->get(route('locations.label', $lokasi));

        $r->assertOk();
        $this->assertStringStartsWith('%PDF', $r->getContent());
    }

    public function test_batch_label_is_one_page_per_location(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $ids = collect(['4K-L1', '4K-L2', '4K-L3'])->map(fn ($k) => $this->lokasi($k)->id)->all();

        $r = $this->get(route('locations.label-batch', ['ids' => $ids]));

        $r->assertOk();
        $this->assertSame(3, preg_match_all('#/Type\s*/Page[^s]#', $r->getContent()));
    }

    public function test_batch_rejects_empty_and_oversized_selection(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('locations.label-batch'))->assertStatus(400);

        config(['print.label_location.max_batch' => 2]);
        $ids = collect(['4K-L1', '4K-L2', '4K-L3'])->map(fn ($k) => $this->lokasi($k)->id)->all();
        $this->get(route('locations.label-batch', ['ids' => $ids]))->assertStatus(400);
    }

    public function test_location_label_is_forbidden_for_scan_only_roles(): void
    {
        $lokasi = $this->lokasi();

        $this->actingAs(User::factory()->forkliftDriver()->create());
        $this->get(route('locations.label', $lokasi))->assertForbidden();
        $this->get(route('locations.label-batch', ['ids' => [$lokasi->id]]))->assertForbidden();
    }

    public function test_list_page_has_print_row_action_and_bulk_action(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $lokasi = $this->lokasi();

        Livewire::test(ListLocations::class)
            ->assertTableActionHasUrl('cetakLabel', route('locations.label', $lokasi), record: $lokasi)
            ->assertTableBulkActionExists('cetakLabel');
    }

    // ---- P3-7

    public function test_lembar_defaults_to_asli_and_arsip_for_invoice(): void
    {
        $this->assertSame([1 => 'Asli', 2 => 'Arsip'], Setting::current()->lembarFor('invoice'));
    }

    public function test_lembar_follows_setting_and_falls_back_to_salinan(): void
    {
        Setting::current()->update(['copies_invoice' => 4, 'lembar_labels_invoice' => 'Asli, Customer']);

        $this->assertSame([1 => 'Asli', 2 => 'Customer', 3 => 'Salinan 3', 4 => 'Salinan 4'], Setting::current()->lembarFor('invoice'));
    }

    public function test_invoice_pdf_has_one_page_per_copy(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $invoice = $this->invoice();

        Setting::current()->update(['copies_invoice' => 3]);

        $r = $this->get(route('invoices.print', $invoice));

        $r->assertOk();
        $this->assertSame(3, preg_match_all('#/Type\s*/Page[^s]#', $r->getContent()));
    }

    public function test_invoice_pdf_single_copy_is_one_page(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $invoice = $this->invoice();

        Setting::current()->update(['copies_invoice' => 1]);

        $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $this->get(route('invoices.print', $invoice))->getContent()));
    }

    public function test_invoice_view_renders_lembar_labels(): void
    {
        $invoice = $this->invoice();
        Setting::current()->update(['copies_invoice' => 2, 'lembar_labels_invoice' => 'Asli,Arsip']);

        $html = view('pdf.invoice', [
            'invoice' => $invoice->load(['customer', 'lines']),
            'lembar' => Setting::current()->lembarFor('invoice'),
        ])->render();

        $this->assertStringContainsString('Lembar 1 / Asli', $html);
        $this->assertStringContainsString('Lembar 2 / Arsip', $html);
        $this->assertStringNotContainsString('Lembar 3', $html);
    }

    public function test_pengaturan_form_saves_copies(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        Livewire::test(Pengaturan::class)
            ->fillForm(['copies_invoice' => 3, 'lembar_labels_invoice' => 'Asli,Customer,Arsip'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(3, Setting::current()->copies_invoice);
        $this->assertSame('Asli,Customer,Arsip', Setting::current()->lembar_labels_invoice);
    }
}
