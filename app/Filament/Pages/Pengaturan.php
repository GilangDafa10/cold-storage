<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * Halaman Pengaturan (Review #1 T-5, 2026-08-31) — identitas perusahaan &
 * margin cetak, sebelumnya cuma bisa diatur lewat .env (lihat komentar di
 * config/print.php). Menyimpan ke tabel `settings` (App\Models\Setting,
 * single-row); App\Providers\AppServiceProvider::boot() yang membaca baris
 * ini dan meng-override config('print.*') supaya SEMUA PDF (Label Cage/
 * Tanda Terima/Surat Jalan/Invoice) otomatis ikut terupdate.
 *
 * SENGAJA cuma identitas perusahaan + margin cetak — TIDAK termasuk
 * "format penomoran dokumen" (di luar scope, lihat komentar migration
 * `create_settings_table`).
 */
class Pengaturan extends Page implements HasForms
{
    use InteractsWithForms;

    /**
     * Sensitivitas setara Master Tarif/User (prd.md §4: Admin TIDAK
     * mengakses setting ini, cuma Supervisor/Owner) — identitas
     * perusahaan & margin cetak ikut ke semua dokumen resmi yang keluar
     * ke customer, bukan sekadar preferensi tampilan.
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canManageUsersAndRates() ?? false;
    }

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationGroup = 'Pengaturan';

    protected static ?string $navigationLabel = 'Identitas Perusahaan';

    // Review #1 3.6: URL Inggris, teks layar Indonesia.
    protected static ?string $slug = 'settings';

    protected static ?string $title = 'Pengaturan';

    protected static string $view = 'filament.pages.pengaturan';

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(Setting::current()->only([
            'company_name', 'company_address', 'company_npwp', 'company_phone', 'company_logo_path',
            'margin_top_mm', 'margin_right_mm', 'margin_bottom_mm', 'margin_left_mm',
        ]));
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Identitas Perusahaan')
                    ->description('Tercetak di kop semua dokumen: Label Cage, Tanda Terima, Surat Jalan, Invoice.')
                    ->schema([
                        TextInput::make('company_name')
                            ->label('Nama Perusahaan')
                            ->maxLength(255),
                        Textarea::make('company_address')
                            ->label('Alamat')
                            ->rows(2),
                        TextInput::make('company_npwp')
                            ->label('NPWP')
                            ->maxLength(255),
                        TextInput::make('company_phone')
                            ->label('Telepon')
                            ->tel()
                            ->maxLength(255),
                        // Review 2 O3 (2026-09-07): helper text field ini dulu
                        // ikut mencantumkan catatan developer ("Upload file
                        // lewat form belum dibuat — berisiko kena masalah
                        // subpath production...") yang kebaca user akhir --
                        // dipindah ke sini. Field masih path/URL teks biasa
                        // (dibaca apa adanya oleh dompdf), belum ada form
                        // upload file (lihat O11 di PROGRESS.md — risiko
                        // subpath production sama seperti aset lain, belum
                        // dikerjakan sesi ini).
                        TextInput::make('company_logo_path')
                            ->label('Logo (path/URL)')
                            ->maxLength(255)
                            ->helperText('URL atau path gambar logo. Kosongkan kalau belum ada logo — dokumen tetap tercetak tanpa logo.'),
                    ])->columns(2),

                // Review 2 O3: deskripsi section ini dulu menyebut
                // "lihat config/print.php" (referensi file kode) -- catatan
                // itu dipindah ke sini. Margin ini hasil override tabel
                // `settings` terhadap default di config/print.php.
                Section::make('Margin Cetak (mm)')
                    ->description('Dipakai untuk layout dokumen A4 (Tanda Terima, Surat Jalan, Invoice) — tidak berlaku untuk Label Cage (ukurannya beda, sticker bukan A4).')
                    ->schema([
                        TextInput::make('margin_top_mm')->label('Atas')->numeric()->minValue(0)->suffix('mm'),
                        TextInput::make('margin_right_mm')->label('Kanan')->numeric()->minValue(0)->suffix('mm'),
                        TextInput::make('margin_bottom_mm')->label('Bawah')->numeric()->minValue(0)->suffix('mm'),
                        TextInput::make('margin_left_mm')->label('Kiri')->numeric()->minValue(0)->suffix('mm'),
                    ])->columns(4),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        Setting::current()->update($this->form->getState());

        Notification::make()
            ->success()
            ->title('Pengaturan disimpan')
            ->body('Dokumen yang dicetak setelah ini akan pakai nilai baru.')
            ->send();
    }
}
