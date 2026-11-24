<?php

namespace Tests\Feature;

use App\Filament\Pages\Pengaturan;
use App\Models\Location;
use App\Models\Setting;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review #1 T-5 (2026-08-31): identitas perusahaan & margin cetak dulu
 * cuma bisa diatur lewat .env, "belum ada layar setting sungguhan" (kop
 * dokumen masih placeholder "Nama Perusahaan" / "Alamat belum diisi").
 */
class PengaturanTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_supervisor_can_access(): void
    {
        $this->actingAs(User::factory()->supervisor()->create())
            ->get(Pengaturan::getUrl())->assertSuccessful();

        $this->actingAs(User::factory()->admin()->create())
            ->get(Pengaturan::getUrl())->assertForbidden();
    }

    public function test_an_older_form_preserves_a_new_stack_height_and_flags_a_conflicting_edit(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $unrelatedEdit = Livewire::test(Pengaturan::class);
        $conflictingEdit = Livewire::test(Pengaturan::class);
        $floor = Location::create(['kode' => 'TEST-HEIGHT', 'chamber' => '1']);

        Setting::current()->update(['max_stack_height' => 6]);
        $unrelatedEdit->set('data.company_name', 'PT Uji')
            ->call('save')->assertHasNoFormErrors()->assertSet('data.max_stack_height', 6);
        $conflictingEdit->set('data.max_stack_height', 7)
            ->call('save')->assertHasFormErrors(['max_stack_height']);
        $this->assertSame(6, Setting::current()->max_stack_height);
        $this->assertSame(6, $floor->fresh()->kapasitas);
    }

    public function test_supervisor_can_set_a_positive_burial_limit_in_days(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $page = Livewire::test(Pengaturan::class)->assertSee('Batas umur tertimbun')
            ->assertFormSet(['max_buried_days' => 30]);
        $this->assertSame(30, Setting::maxBuriedDays());

        $otherForm = Livewire::test(Pengaturan::class);
        $page->fillForm(['max_buried_days' => 14])->call('save')->assertHasNoFormErrors();
        $this->assertSame(14, Setting::maxBuriedDays());
        $otherForm->set('data.max_buried_days', 20)->call('save')->assertHasFormErrors(['max_buried_days'])
            ->set('data.max_buried_days', 30)->set('data.company_name', 'PT Uji')->call('save')->assertHasNoFormErrors()
            ->assertFormSet(['max_buried_days' => 14]);
        Livewire::test(Pengaturan::class)->assertFormSet(['max_buried_days' => 14]);
        foreach ([null, 0, -1, 1.5, 32768] as $invalid) {
            $page->fillForm(['max_buried_days' => $invalid])->call('save')->assertHasFormErrors(['max_buried_days']);
        }
        $this->assertSame(14, Setting::current()->max_buried_days);
    }

    public function test_only_the_singleton_settings_row_can_change_floor_capacity(): void
    {
        $floor = Location::create(['kode' => 'TEST-HEIGHT', 'chamber' => '1']);
        DB::table('settings')->insert(['id' => 2]);
        try {
            Setting::findOrFail(2)->update(['max_stack_height' => 4]);
            $this->fail('Setting di luar baris utama mengubah kapasitas.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('max_stack_height', $error->errors());
        }
        $this->assertSame(8, $floor->fresh()->kapasitas);
        $this->assertSame(8, Setting::current()->max_stack_height);
    }

    /**
     * Review 3 S12 (2026-09-08): keempat field Margin Cetak dulu kosong
     * TANPA nilai apa pun ditampilkan -- padahal margin AKTIF sungguhan
     * tidak pernah benar-benar kosong (AppServiceProvider fallback diam-
     * diam ke config/print.php begitu field DB blank). Admin tidak bisa
     * tahu margin berapa yang sedang dipakai. Placeholder sekarang ambil
     * dari config('print.margin.*') -- sumber yang SAMA PERSIS dengan
     * yang benar-benar dipakai AppServiceProvider, bukan angka hardcode
     * terpisah.
     */
    public function test_margin_fields_show_active_default_as_placeholder_when_empty(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $html = $this->get(Pengaturan::getUrl())->assertOk()->getContent();

        $this->assertStringContainsString('placeholder="'.config('print.margin.top').'"', $html);
        $this->assertStringContainsString('placeholder="'.config('print.margin.right').'"', $html);
        $this->assertStringContainsString('placeholder="'.config('print.margin.bottom').'"', $html);
        $this->assertStringContainsString('placeholder="'.config('print.margin.left').'"', $html);
    }

    public function test_saving_updates_the_settings_row(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        Livewire::test(Pengaturan::class)
            ->fillForm([
                'company_name' => 'PT Cold Storage Sejahtera',
                'company_address' => 'Jl. Beku Abadi No. 1, Jakarta',
                'company_npwp' => '01.234.567.8-901.000',
                'company_phone' => '021-1234567',
                'margin_top_mm' => 20,
                'margin_right_mm' => 12,
                'margin_bottom_mm' => 20,
                'margin_left_mm' => 12,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $setting = Setting::current();
        $this->assertSame('PT Cold Storage Sejahtera', $setting->company_name);
        $this->assertSame('Jl. Beku Abadi No. 1, Jakarta', $setting->company_address);
        $this->assertSame(20, $setting->margin_top_mm);
    }

    /**
     * Ini yang jadi inti T-5: begitu disimpan, PDF yang baca config('print.*')
     * harus otomatis ikut berubah -- tanpa perlu redeploy/ubah .env, dan
     * tanpa perlu sentuh file blade Surat Jalan/Invoice milik Developer B
     * satu-satu (lihat AppServiceProvider::applySettingsOverridesToPrintConfig()).
     */
    public function test_saved_settings_override_print_config_on_next_boot(): void
    {
        Setting::current()->update([
            'company_name' => 'PT Uji Cetak',
            'company_address' => 'Alamat Uji',
            'margin_top_mm' => 25,
        ]);

        (new AppServiceProvider(app()))->boot();

        $this->assertSame('PT Uji Cetak', config('print.company.name'));
        $this->assertSame('Alamat Uji', config('print.company.address'));
        $this->assertSame(25, config('print.margin.top'));
    }

    public function test_blank_fields_fall_back_to_existing_config_not_overridden_to_empty(): void
    {
        config(['print.company.name' => 'Nilai .env Lama']);
        Setting::current()->update(['company_name' => null]);

        (new AppServiceProvider(app()))->boot();

        $this->assertSame('Nilai .env Lama', config('print.company.name'));
    }

    public function test_print_settings_cache_avoids_queries_and_refreshes_after_save_or_delete(): void
    {
        $setting = Setting::current();
        $setting->update(['company_name' => 'Nama awal']);
        $this->assertSame('Nama awal', Setting::forPrintConfig()->company_name);

        DB::enableQueryLog();
        DB::flushQueryLog();
        Setting::forPrintConfig();
        $this->assertSame([], DB::getQueryLog());
        DB::disableQueryLog();

        $setting->update(['company_name' => 'Nama baru']);
        $this->assertSame('Nama baru', Setting::forPrintConfig()->company_name);
        $setting->delete();
        $this->assertNull(Setting::forPrintConfig());
    }

    public function test_boot_does_not_crash_when_settings_table_does_not_exist_yet(): void
    {
        Schema::drop('settings');

        (new AppServiceProvider(app()))->boot();

        $this->assertTrue(true, 'Tidak boleh melempar exception');
    }

    /**
     * Review 2 O11 (2026-09-07): field Logo dulu path/URL teks manual --
     * sekarang upload file betulan (FileUpload, disk 'public'). Disimpan
     * sebagai path RELATIF terhadap disk (bukan absolut) -- portable
     * lintas environment (dev vs production checkout beda root
     * filesystem, DB Neon-nya SAME/shared).
     */
    public function test_uploading_logo_stores_relative_path_on_public_disk(): void
    {
        Storage::fake('public');

        $this->actingAs(User::factory()->supervisor()->create());

        $file = UploadedFile::fake()->image('logo.png');

        Livewire::test(Pengaturan::class)
            ->fillForm([
                'company_name' => 'PT Cold Storage Sejahtera',
                'company_logo_path' => [$file],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $path = Setting::current()->company_logo_path;

        $this->assertNotNull($path);
        $this->assertStringStartsNotWith('/', $path, 'harus path relatif terhadap disk, bukan path absolut');
        $this->assertStringContainsString('company-logo/', $path);
        Storage::disk('public')->assertExists($path);
    }

    /**
     * Inti O11: begitu logo disimpan, dompdf (pdf.layout/label-cage, baca
     * config('print.company.logo_path') langsung sebagai <img src>) butuh
     * path ABSOLUT untuk baca file dari disk -- bukan path relatif/URL
     * web. Ini yang mengonfirmasi resolusinya benar, bukan cuma asumsi.
     */
    public function test_logo_path_resolved_to_absolute_filesystem_path_for_dompdf(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('company-logo/logo-test.png', 'fake-image-content');

        Setting::current()->update(['company_logo_path' => 'company-logo/logo-test.png']);

        (new AppServiceProvider(app()))->boot();

        $resolved = config('print.company.logo_path');

        $this->assertMatchesRegularExpression('~^(?:/|[A-Za-z]:/)~', str_replace('\\', '/', $resolved), 'harus path absolut Unix/Windows, bukan URL atau path relatif');
        $this->assertSame(Storage::disk('public')->path('company-logo/logo-test.png'), $resolved);
        $this->assertFileExists($resolved);
    }
}
