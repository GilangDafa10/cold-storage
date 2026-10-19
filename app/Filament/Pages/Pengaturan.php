<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Services\CageCodeGenerator;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Tabs;
use Filament\Forms\Components\Tabs\Tab;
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
 * Review 2 Y4 (2026-09-07): "format penomoran dokumen" (prefix Inbound
 * Order/Outbound Order/Invoice) sekarang IKUT bisa diatur di sini juga
 * — lihat section "Format Nomor Dokumen" di bawah & komentar lengkap di
 * migration `add_document_number_prefixes_to_settings_table`. Cage ID
 * SENGAJA TIDAK termasuk (formatnya dikunci, lihat CageIdGenerator).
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

    // Review 3 S13 (2026-09-08): menu ini dulu berlabel "Identitas
    // Perusahaan" -- tapi isi halamannya 3 seksi (Identitas Perusahaan,
    // Margin Cetak, Format Nomor Dokumen), bukan cuma identitas. Label
    // menu lebih sempit dari isinya, disamakan ke $title di bawah
    // ("Pengaturan") supaya konsisten. Section "Identitas Perusahaan" DI
    // DALAM halaman (lihat pengaturan.blade.php) TETAP dipertahankan
    // namanya -- itu section spesifik yang memang soal identitas, beda
    // dari label menu sidebar yang mewakili SELURUH halaman.
    protected static ?string $navigationLabel = 'Pengaturan';

    // Review #1 3.6: URL Inggris, teks layar Indonesia.
    protected static ?string $slug = 'settings';

    protected static ?string $title = 'Pengaturan';

    protected static string $view = 'filament.pages.pengaturan';

    protected array $extraBodyAttributes = ['class' => 'wms-settings-screen'];

    public function getSubheading(): string
    {
        return 'Kelola identitas perusahaan, dokumen cetak, penomoran, dan tarif PPN dari satu tempat.';
    }

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(Setting::current()->only([
            'company_name', 'company_address', 'company_npwp', 'company_phone', 'company_logo_path',
            'gateout_warning_minutes',
            'margin_top_mm', 'margin_right_mm', 'margin_bottom_mm', 'margin_left_mm',
            'doc_prefix_inbound_order', 'doc_prefix_outbound_order', 'doc_prefix_invoice',
            'ppn_rate', 'dpp_numerator', 'dpp_denominator',
            'copies_invoice', 'copies_tanda_terima', 'copies_surat_jalan',
            'lembar_labels_invoice', 'lembar_labels_tanda_terima', 'lembar_labels_surat_jalan',
            'code_format', 'code_date_format',
        ]));
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Tabs::make('Kategori pengaturan')
                    ->id('settings-tabs')
                    ->persistTabInQueryString('pengaturan')
                    ->contained(false)
                    ->extraAlpineAttributes([
                        'x-effect' => "tab; \$nextTick(() => {
                            const list = \$el.querySelector('.fi-tabs');
                            const active = list?.querySelector('.fi-tabs-item.fi-active');
                            if (list && active) list.scrollLeft += active.getBoundingClientRect().left - list.getBoundingClientRect().left - 12;
                        })",
                    ])
                    ->tabs([
                        Tab::make('Perusahaan')
                            ->id('perusahaan')
                            ->icon('heroicon-o-building-office')
                            ->schema([
                                Section::make('Identitas Perusahaan')
                                    ->description('Tercetak di kop semua dokumen: Label Cage, Tanda Terima, Surat Jalan, Invoice.')
                                    ->schema([
                                        TextInput::make('company_name')
                                            ->label('Nama Perusahaan')
                                            ->helperText('Gunakan nama yang akan tampil pada kop dokumen.')
                                            ->maxLength(255),
                                        Textarea::make('company_address')
                                            ->view('filament.forms.settings-address')
                                            ->label('Alamat')
                                            ->rows(3),
                                        TextInput::make('company_npwp')
                                            ->label('NPWP')
                                            ->maxLength(255),
                                        TextInput::make('company_phone')
                                            ->label('Telepon')
                                            ->tel()
                                            ->maxLength(255),
                                        // Review 2 O11 (2026-09-07): dulu TextInput path/URL
                                        // mentah (pemilik non-teknis tidak bisa masukin logo
                                        // sendiri) -- sekarang upload file betulan. Disimpan
                                        // sebagai path RELATIF terhadap disk 'public' (bukan
                                        // path absolut) -- portable lintas environment (dev
                                        // vs production checkout beda root filesystem, DB-nya
                                        // SAMA/shared, jadi path absolut yang disimpan salah
                                        // satu environment akan salah di environment lain).
                                        // Diresolve ke path absolut SAAT DIBACA untuk dompdf,
                                        // bukan saat disimpan -- lihat
                                        // AppServiceProvider::applySettingsOverridesToPrintConfig().
                                        // Route upload/preview Livewire perlu di-override
                                        // untuk subpath produksi juga (lihat AppServiceProvider
                                        // boot()) & storage:link WAJIB ada (lihat deploy.sh) --
                                        // dua hal yang belum pernah dikerjakan sebelum ini,
                                        // persis risiko yang disebut helper text lama.
                                        FileUpload::make('company_logo_path')
                                            ->label('Logo Perusahaan')
                                            ->columnSpanFull()
                                            ->image()
                                            ->imageEditor()
                                            ->disk('public')
                                            ->directory('company-logo')
                                            ->maxSize(2048)
                                            ->helperText('PNG/JPG, maks 2MB. Kosongkan kalau belum ada logo — dokumen tetap tercetak tanpa logo.'),
                                    ])->columns(2),
                            ]),
                        Tab::make('Cetak Dokumen')
                            ->id('cetak')
                            ->icon('heroicon-o-printer')
                            ->schema([
                                Section::make('Margin Cetak (mm)')
                                    ->description('Atur jarak isi dari tepi kertas A4. Label Cage memakai ukuran stiker tersendiri. Kosongkan untuk menggunakan nilai bawaan yang tertera pada kolom.')
                                    // Review 3 S12 (2026-09-08): keempat field ini dulu
                                    // kosong TANPA nilai apa pun ditampilkan -- padahal
                                    // kalau kosong, aplikasi TIDAK PERNAH benar-benar
                                    // "tanpa margin": AppServiceProvider::boot() (baca
                                    // config('print.margin.*') di sini) fallback diam-diam
                                    // ke default config/print.php (env PRINT_MARGIN_TOP
                                    // dkk) begitu field DB kosong (array_filter buang value
                                    // yang blank() sebelum di-config() ulang) -- jadi
                                    // margin aktif SUNGGUHAN selalu ada, cuma tidak
                                    // terlihat di form ini sama sekali. Placeholder di
                                    // bawah ambil dari SUMBER YANG SAMA PERSIS
                                    // (config('print.margin.*'), bukan angka hardcode
                                    // terpisah yang bisa basi kalau .env berubah) supaya
                                    // admin lihat angka yang BENAR-BENAR aktif sekarang,
                                    // bukan cuma placeholder generik.
                                    ->schema([
                                        TextInput::make('margin_top_mm')->label('Atas')->numeric()->minValue(0)->suffix('mm')->placeholder((string) config('print.margin.top')),
                                        TextInput::make('margin_right_mm')->label('Kanan')->numeric()->minValue(0)->suffix('mm')->placeholder((string) config('print.margin.right')),
                                        TextInput::make('margin_bottom_mm')->label('Bawah')->numeric()->minValue(0)->suffix('mm')->placeholder((string) config('print.margin.bottom')),
                                        TextInput::make('margin_left_mm')->label('Kiri')->numeric()->minValue(0)->suffix('mm')->placeholder((string) config('print.margin.left')),
                                    ])->columns(['default' => 2, 'md' => 4]),

                                Section::make('Rangkap Dokumen')
                                    ->description('Jumlah lembar per cetak dan label tiap lembar (dipisah koma, urut Lembar 1, 2, ...). Berlaku untuk Invoice, Tanda Terima, dan Surat Jalan.')
                                    ->schema([
                                        TextInput::make('copies_invoice')->label('Rangkap Invoice')
                                            ->numeric()->integer()->minValue(1)->maxValue(10)->required(),
                                        TextInput::make('lembar_labels_invoice')->label('Label lembar Invoice')
                                            ->placeholder('Asli,Arsip')->maxLength(100)->required(),
                                        TextInput::make('copies_tanda_terima')->label('Rangkap Tanda Terima')
                                            ->numeric()->integer()->minValue(1)->maxValue(10)->required(),
                                        TextInput::make('lembar_labels_tanda_terima')->label('Label lembar Tanda Terima')
                                            ->placeholder('Arsip,Customer,Sopir')->maxLength(100)->required(),
                                        TextInput::make('copies_surat_jalan')->label('Rangkap Surat Jalan')
                                            ->numeric()->integer()->minValue(1)->maxValue(10)->required(),
                                        TextInput::make('lembar_labels_surat_jalan')->label('Label lembar Surat Jalan')
                                            ->placeholder('Arsip,Customer,Sopir')->maxLength(100)->required(),
                                    ])->columns(2),
                            ]),
                        Tab::make('Penomoran')
                            ->id('penomoran')
                            ->icon('heroicon-o-hashtag')
                            ->schema([
                                Section::make('Format Nomor Dokumen')
                                    ->description('Mengubah awalan nomor untuk dokumen baru. Nomor dokumen yang sudah ada tetap. Kosongkan untuk memakai awalan bawaan.')
                                    ->schema([
                                        TextInput::make('doc_prefix_inbound_order')
                                            ->helperText('Contoh format: IN-260907-0001')
                                            ->label('Prefix Inbound Order')
                                            ->placeholder('IN')
                                            ->maxLength(10),
                                        TextInput::make('doc_prefix_outbound_order')
                                            ->helperText('Contoh format: OUT-260907-0001')
                                            ->label('Prefix Outbound Order')
                                            ->placeholder('OUT')
                                            ->maxLength(10),
                                        TextInput::make('doc_prefix_invoice')
                                            ->helperText('Contoh format: INV-260907-0001')
                                            ->label('Prefix Invoice')
                                            ->placeholder('INV')
                                            ->maxLength(10),
                                    ])->columns(3),

                                Section::make('Format Nomor Code')
                                    ->description('Code dibentuk saat peletakan dikonfirmasi. Perubahan hanya berlaku untuk Code baru; kode cage fisik dan barcode tetap.')
                                    ->schema([
                                        TextInput::make('code_format')->label('Format')
                                            ->helperText('Token: {tgl} tanggal masuk · {sku} produk · {cage} kode cage fisik · {lokasi} kamar · {qty} jumlah dus. Contoh: {tgl}.{sku}.{cage}.{lokasi}.{qty}')
                                            ->required()->maxLength(100)
                                            ->rules([fn () => function (string $attribute, $value, \Closure $fail) {
                                                if ($error = CageCodeGenerator::formatError($value)) {
                                                    $fail($error);
                                                }
                                            }]),
                                        TextInput::make('code_date_format')->label('Format Tanggal')
                                            ->required()->maxLength(20)
                                            ->helperText('j/n/Y → 18/8/2026 · d/m/Y → 18/08/2026 · j/n/y → 18/8/26'),
                                    ])->columns(2),
                            ]),
                        Tab::make('Operasional')->icon('heroicon-o-clock')->schema([
                            Section::make('Peringatan Keluar Gudang')->schema([
                                TextInput::make('gateout_warning_minutes')->label('Batas menunggu gate-out (menit)')->required()->integer()->minValue(1)->maxValue(10080)->default(120)
                                    ->helperText('Pengambilan yang melewati batas ditandai terlambat. Supervisor dapat mencatat tanggal/jam asli jika keberangkatan terlambat diinput.'),
                            ]),
                        ]),
                        Tab::make('PPN')
                            ->id('ppn')
                            ->icon('heroicon-o-calculator')
                            ->schema([
                                Section::make('PPN Otomatis')
                                    ->description('Berlaku untuk invoice yang dibuat SETELAH disimpan. Invoice yang sudah ada tidak berubah (tarif tersimpan di tiap invoice).')
                                    ->schema([
                                        TextInput::make('ppn_rate')
                                            ->label('Tarif PPN (%)')
                                            ->numeric()->minValue(0)->maxValue(100)->required()->suffix('%'),
                                        TextInput::make('dpp_numerator')
                                            ->label('Faktor DPP — pembilang')
                                            ->numeric()->integer()->minValue(0)->required()
                                            ->helperText('Default 11 (DPP Nilai Lain = 11/12 dari subtotal).'),
                                        TextInput::make('dpp_denominator')
                                            ->label('Faktor DPP — penyebut')
                                            ->numeric()->integer()->minValue(1)->required()
                                            ->helperText('Default 12. Isi 1 dan 1 kalau DPP = subtotal penuh.'),
                                    ])->columns(3),
                            ]),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        Setting::current()->update($this->form->getState());

        Notification::make()
            ->success()
            ->title('Pengaturan disimpan')
            ->body('Identitas dan pengaturan cetak berlaku pada dokumen berikutnya. Tarif PPN berlaku untuk invoice baru.')
            ->send();
    }
}
