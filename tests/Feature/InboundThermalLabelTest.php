<?php

namespace Tests\Feature;

use App\Filament\Pages\Pengaturan;
use App\Filament\Resources\CageResource\Pages\ListCages;
use App\Models\Location;
use App\Models\Setting;
use App\Models\User;
use Livewire\Livewire;
use Tests\Feature\Support\StockAuditTestCase;

class InboundThermalLabelTest extends StockAuditTestCase
{
    private function pages(string $pdf): int
    {
        return preg_match_all('#/Type\s*/Page[^s]#', $pdf);
    }

    public function test_label_uses_thermal_paper_permanent_barcode_dates_and_writable_quantity(): void
    {
        $cage = $this->cage(['expiry_date' => today()->addYear(), 'jumlah_dus_sisa' => 8, 'net_kg' => 80]);
        $response = $this->get(route('inbound-cages.label', $cage))->assertOk()
            ->assertSee('size: 100mm 150mm', false)->assertSee('height:36mm', false)
            ->assertSeeInOrder(['LOKASI TUJUAN', $cage->location->kode, $this->customer->nama, 'Barcode penerimaan '.$cage->receipt_number, $cage->cage_id, $this->product->kode, 'LOT', $cage->lot_no, 'TANGGAL MASUK', $cage->tgl_masuk->format('d/m/Y'), 'KEDALUWARSA', $cage->expiry_date->format('d/m/Y'), 'QTY (DUS)', '80.00 kg', 'PARAF PETUGAS'])
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(2, substr_count($response->getContent(), 'data-label-copy='));
        $this->get(route('inbound-cages.label', ['cage' => $cage, 'preview' => 1]))->assertOk()->assertSee('content="378"', false)->assertSee('min-height:150mm', false);
    }

    public function test_pdf_has_one_100_by_150_mm_page_per_configured_copy(): void
    {
        $cage = $this->cage();
        foreach ([1, 2] as $copies) {
            Setting::current()->update(['copies_inbound_label' => $copies]);
            $pdf = $this->get(route('inbound-cages.label', ['cage' => $cage, 'download' => 1]))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
            $this->assertSame($copies, $this->pages($pdf));
            preg_match('#/MediaBox\s*\[([\d.\s]+)\]#', $pdf, $matches);
            $bounds = preg_split('/\s+/', trim($matches[1]));
            $this->assertEqualsWithDelta(100 * 72 / 25.4, (float) $bounds[2], .01);
            $this->assertEqualsWithDelta(150 * 72 / 25.4, (float) $bounds[3], .01);
            if ($copies === 1) {
                file_put_contents('/tmp/kent-inbound-thermal-label.pdf', $pdf);
            }
        }
    }

    public function test_long_customer_product_and_lot_fit_on_one_label_without_truncation(): void
    {
        Setting::current()->update(['copies_inbound_label' => 1]);
        $name = str_repeat('Customer panjang ', 14);
        $description = str_repeat('Deskripsi produk ', 14);
        $lot = str_repeat('LOT-PANJANG-', 20);
        $this->customer->update(['nama' => $name]);
        $this->product->update(['deskripsi' => $description]);
        $cage = $this->cage(['lot_no' => $lot]);
        $this->get(route('inbound-cages.label', $cage))->assertOk()->assertSee($name)->assertSee($description)->assertSee($lot);
        $pdf = $this->get(route('inbound-cages.label', ['cage' => $cage, 'download' => 1]))->assertOk()->getContent();
        file_put_contents('/tmp/kent-inbound-thermal-long-label.pdf', $pdf);
        $this->assertSame(1, $this->pages($pdf));
    }

    public function test_two_label_default_applies_to_new_settings_and_empty_configuration(): void
    {
        $this->assertSame(2, (int) Setting::current()->copies_inbound_label);
        $this->assertSame(2, Setting::inboundLabelCopies());
        Setting::current()->delete();
        $this->assertSame(2, Setting::inboundLabelCopies());
    }

    public function test_label_default_upgrade_changes_only_the_copy_setting(): void
    {
        $setting = Setting::current();
        $setting->update(['copies_inbound_label' => 1]);
        $before = $setting->fresh()->getAttributes();
        $stock = $this->stockSnapshot();
        $migration = require database_path('migrations/2026_11_16_102955_set_two_inbound_labels_as_default.php');
        $migration->up();
        Setting::forgetPrintCache();
        $this->assertSame(array_replace($before, ['copies_inbound_label' => 2]), $setting->fresh()->getAttributes());
        $this->assertSame(2, Setting::inboundLabelCopies());
        $this->assertSame($stock, $this->stockSnapshot());
    }

    public function test_two_copies_share_the_same_identity_and_current_balance_without_changing_stock(): void
    {
        $cage = $this->cage(['jumlah_dus_sisa' => 6, 'net_kg' => 60]);
        Setting::current()->update(['copies_inbound_label' => 2]);
        $before = $this->stockSnapshot();
        $html = $this->get(route('inbound-cages.label', $cage))->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'data-label-copy='));
        $this->assertSame(2, substr_count($html, '>60.00 kg<'));
        $this->assertSame(2, substr_count($html, 'alt="Barcode penerimaan '.$cage->receipt_number.'"'));
        $this->assertSame($before, $this->stockSnapshot());
    }

    public function test_reprint_uses_latest_location_and_remaining_balance_for_legacy_cages_too(): void
    {
        $old = $this->cage(['intake_token' => null, 'jumlah_dus_sisa' => 3, 'net_kg' => 30]);
        $newLocation = Location::create(['kode' => '1-02-04', 'chamber' => '1', 'baris' => '02', 'kolom' => 4, 'kapasitas' => 10]);
        $old->update(['location_id' => $newLocation->id, 'planned_location_code' => '1-01-01']);
        $this->get(route('inbound-cages.label', $old))->assertOk()->assertSee('1-02-04')->assertDontSee('1-01-01')->assertSee('30.00 kg');
        Livewire::test(ListCages::class)->set('activeTab', 'all')->mountTableAction('cetakLabel', $old)
            ->assertSee('QTY (DUS)')->assertSee('30.00 kg')->assertSee(route('inbound-cages.label', ['cage' => $old, 'download' => 1]), false);
    }

    public function test_weight_only_and_unknown_sku_labels_keep_required_fields(): void
    {
        $this->product->update(['is_temporary' => true]);
        $cage = $this->cage(['jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null, 'net_kg' => 125.5, 'expiry_date' => null]);
        $this->get(route('inbound-cages.label', $cage))->assertOk()->assertSee('BELUM DIKETAHUI')->assertSee('Tanpa dus')->assertSee('125.50')->assertSee('KEDALUWARSA')->assertSee('PARAF PETUGAS');
    }

    public function test_supervisor_can_set_one_or_two_labels_and_other_values_are_rejected(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $page = Livewire::test(Pengaturan::class)->fillForm(['copies_inbound_label' => 2])->call('save')->assertHasNoFormErrors();
        $this->assertSame(2, Setting::inboundLabelCopies());
        foreach ([0, 3, 1.5] as $invalid) {
            $page->fillForm(['copies_inbound_label' => $invalid])->call('save')->assertHasFormErrors(['copies_inbound_label']);
            $this->assertSame(2, Setting::inboundLabelCopies());
        }
    }

    public function test_thermal_setting_does_not_resize_permanent_asset_labels_and_scan_roles_are_denied(): void
    {
        $cage = $this->cage();
        $this->assertSame(60.0, config('print.label.height_mm'));
        foreach ([User::factory()->forkliftDriver()->create(), User::factory()->gateSecurity()->create()] as $user) {
            $this->actingAs($user);
            $this->get(route('inbound-cages.label', $cage))->assertForbidden();
            $this->get(route('inbound-cages.label', ['cage' => $cage, 'download' => 1]))->assertForbidden();
        }
    }
}
