<?php

namespace Tests\Feature;

use App\Filament\Pages\Pengaturan;
use App\Models\Setting;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        Setting::current(); // baris ada tapi semua field masih null/kosong

        (new AppServiceProvider(app()))->boot();

        $this->assertSame('Nilai .env Lama', config('print.company.name'));
    }

    public function test_boot_does_not_crash_when_settings_table_does_not_exist_yet(): void
    {
        \Illuminate\Support\Facades\Schema::drop('settings');

        (new AppServiceProvider(app()))->boot();

        $this->assertTrue(true, 'Tidak boleh melempar exception');
    }
}
