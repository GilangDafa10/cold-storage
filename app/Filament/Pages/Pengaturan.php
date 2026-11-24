<?php

namespace App\Filament\Pages;

use App\Models\Location;
use App\Models\Setting;
use App\Services\CageCodeGenerator;
use App\Services\StorageZoneService;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Tabs;
use Filament\Forms\Components\Tabs\Tab;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Alignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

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

    #[Locked]
    public int $initialMaxStackHeight;

    #[Locked]
    public int $initialMaxBuriedDays = 30;

    public function mount(): void
    {
        $setting = Setting::current();
        $this->initialMaxStackHeight = $setting->max_stack_height;
        $this->initialMaxBuriedDays = $setting->max_buried_days;
        $this->form->fill($setting->only([
            'company_name', 'company_address', 'company_npwp', 'company_phone', 'company_logo_path',
            'partial_weight_tolerance_percent', 'sku_completion_hours', 'default_payment_terms_days', 'pph23_rate', 'coretax_code',
            'max_stack_height', 'max_buried_days',
            'gateout_warning_minutes', 'transit_warning_minutes', 'inbound_weight_tolerance_percent', 'auto_fill_tare', 'validate_container_numbers', 'fifo_tolerance_days', 'speed_history_days', 'speed_fast_monthly', 'speed_slow_monthly', 'speed_fast_days', 'speed_slow_days', 'floor_rack_threshold', 'large_lot_min_cages', 'room_storage_rules',
            'margin_top_mm', 'margin_right_mm', 'margin_bottom_mm', 'margin_left_mm',
            'doc_prefix_inbound_order', 'doc_prefix_outbound_order', 'doc_prefix_invoice',
            'ppn_rate', 'dpp_numerator', 'dpp_denominator',
            'copies_inbound_label', 'copies_invoice', 'copies_tanda_terima', 'copies_surat_jalan',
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
                    ->extraAttributes(['class' => 'kent-settings-tabs'])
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

                            ->schema([
                                Section::make('Identitas Perusahaan')->columns(['default' => 1, 'md' => 2])
                                    ->description('Identitas yang tampil pada dokumen cetak.')
                                    ->schema([
                                        TextInput::make('company_name')
                                            ->label('Nama Perusahaan')->columnSpanFull()
                                            ->helperText('Gunakan nama yang akan tampil pada kop dokumen.')
                                            ->maxLength(255),
                                        Textarea::make('company_address')
                                            ->view('filament.forms.settings-address')
                                            ->label('Alamat')->columnSpanFull()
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
                                            ->label('Logo Perusahaan')->columnSpanFull()
                                            ->columnSpanFull()
                                            ->image()
                                            ->imageEditor()
                                            ->disk('public')
                                            ->directory('company-logo')
                                            ->maxSize(2048)
                                            ->helperText('PNG/JPG, maksimal 2 MB.'),
                                    ])->columns(2),
                            ]),
                        Tab::make('Cetak Dokumen')
                            ->id('cetak')

                            ->schema([
                                Section::make('Margin Cetak (mm)')
                                    ->description('Margin A4. Kosongkan untuk memakai nilai bawaan.')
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

                                Section::make('Label Thermal Cage')
                                    ->description('Label isi cage berukuran 100 × 150 mm.')
                                    ->schema([
                                        Select::make('copies_inbound_label')->label('Label per cage')
                                            ->options([1 => '1 label', 2 => '2 label — untuk dua sisi cage'])->required()->rules(['integer', 'in:1,2'])
                                            ->helperText('Bawaan 2 label untuk dua sisi cage. Berlaku saat Simpan & Cetak maupun cetak ulang. Palet tanpa tag selalu dicetak 2 label.'),
                                    ]),

                                Section::make('Rangkap Dokumen')
                                    ->description('Jumlah rangkap dan nama lembar, dipisahkan koma.')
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

                            ->schema([
                                Section::make('Format Nomor Dokumen')
                                    ->description('Awalan nomor untuk dokumen baru.')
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
                                    ->description('Format Code untuk peletakan baru.')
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
                        Tab::make('Operasional')->extraAttributes(['class' => 'wms-operational-tab'])->schema([
                            Section::make('Aturan penyimpanan')->schema([
                                TextInput::make('max_stack_height')->label('Tinggi tumpukan maksimal')->suffix('cage per petak')
                                    ->required()->integer()->minValue(1)->maxValue(2147483647)->default(Setting::DEFAULT_MAX_STACK_HEIGHT)
                                    ->helperText('Berlaku per petak lantai. Satu posisi rak menampung satu cage.'),
                                TextInput::make('large_lot_min_cages')->label('Batas kiriman besar')->integer()->minValue(1)->maxValue(100000)->nullable()
                                    ->suffix('cage / SKU / kedatangan')
                                    ->helperText('Opsional. Mulai dari batas ini, prioritaskan kamar besar. Di bawahnya, prioritaskan kamar sedang atau kecil.'),
                                TextInput::make('floor_rack_threshold')->label('Batas lantai atau rak')->suffix('cage / SKU / kedatangan')
                                    ->required()->integer()->minValue(1)->maxValue(10000)->default(3)
                                    ->helperText('Mulai dari batas ini, sarankan lantai. Di bawahnya, sarankan rak jika ada rak aktif dengan batas beban.'),
                                Repeater::make('room_storage_rules')->label('Zona dan ukuran kamar')
                                    ->defaultItems(0)->maxItems(100)->reorderable(false)->addActionLabel('Tambah aturan kamar')->columns(2)
                                    ->addActionAlignment(Alignment::Start)
                                    ->helperText('Kamar tanpa aturan menerima SKU berstatus Belum diklasifikasi selain kategori babi. Lengkapi klasifikasi SKU sebelum mengubah zona kamar yang berisi stok.')
                                    ->schema([
                                        Select::make('chamber')->label('Kamar')->required()->searchable()
                                            ->options(fn () => Location::select('chamber')->distinct()->orderBy('chamber')->pluck('chamber', 'chamber')->all())
                                            ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                                        Select::make('size')->label('Ukuran kamar')->options(StorageZoneService::ROOM_SIZES)->default('unclassified')->required(),
                                        Select::make('halal_policy')->label('Zona halal')->options(StorageZoneService::POLICIES)->default('unclassified')->required()->live()
                                            ->afterStateUpdated(function (Set $set, $state): void {
                                                if ($state === 'pork') {
                                                    $set('categories', ['pork']);
                                                }
                                            }),
                                        Select::make('categories')->label('Kategori yang diterima')->multiple()->options(StorageZoneService::CATEGORIES)->default([])
                                            ->helperText('Kosong berarti semua kategori yang sesuai zona halal kamar. Kategori babi tetap khusus kamar Khusus babi.'),
                                    ]),
                                TextInput::make('fifo_tolerance_days')->label('Toleransi kedatangan FIFO')->suffix('hari')
                                    ->required()->integer()->minValue(1)->maxValue(365)->default(7)
                                    ->helperText('Mode Kelompok Kedatangan menghitung sejak hari pertama. Dengan 7 hari, tanggal 1–7 satu kelompok. Berlaku untuk alokasi baru.'),
                                TextInput::make('max_buried_days')->label('Batas umur tertimbun')->suffix('hari')
                                    ->required()->integer()->minValue(1)->maxValue(32767)
                                    ->helperText('Dihitung sejak cage tertutup. Setelah lewat batas, cage tertua wajib diambil meski harus membongkar tumpukan.'),
                            ]),
                            Section::make('Saran Kecepatan Keluar')->schema([
                                TextInput::make('speed_history_days')->label('Periode riwayat')->suffix('hari')->required()->integer()->minValue(1)->maxValue(3650)->default(90),
                                TextInput::make('speed_fast_monthly')->label('Cepat: minimal pengiriman / bulan')->required()->numeric()->minValue(0.01)->maxValue(100000)->default(4),
                                TextInput::make('speed_slow_monthly')->label('Lambat: kurang dari pengiriman / bulan')->required()->numeric()->minValue(0)->lt('speed_fast_monthly')->default(1),
                                TextInput::make('speed_fast_days')->label('Cepat: lama simpan kurang dari')->suffix('hari')->required()->integer()->minValue(1)->maxValue(3650)->default(30),
                                TextInput::make('speed_slow_days')->label('Lambat: lama simpan lebih dari')->suffix('hari')->required()->integer()->gte('speed_fast_days')->maxValue(3650)->default(90),
                                Placeholder::make('speed_explanation')->label('Perhitungan')->content('Dihitung awal bulan dari pengiriman yang sudah dikonfirmasi keluar. Frekuensi dinormalisasi per 30 hari; lama simpan dibobot berat keluar. Kedua syarat Cepat/Lambat harus terpenuhi; selain itu Sedang. Tanpa riwayat keluar, kelas tetap manual. Supervisor menyetujui saran di Master Data → Pelanggan.')->columnSpanFull(),
                            ]),
                            Section::make('Identitas Penerimaan')->schema([
                                Toggle::make('validate_container_numbers')->label('Validasi nomor kontainer (ISO 6346)')->inline(false)->default(true)
                                    ->helperText('Periksa format dan angka kontrol saat nomor kontainer baru diisi. Tidak berlaku untuk plat truk atau surat jalan customer.'),
                            ]),
                            Section::make('Pemeriksaan Berat Inbound')->schema([
                                Toggle::make('auto_fill_tare')->label('Isi tare otomatis dari master')->inline(false)->default(false)
                                    ->helperText('Tidak: tare diketik setiap penerimaan. Ya: isi dari tare individual, atau tare jenis palet jika belum ada. Operator tetap memeriksa hasil timbang.'),
                                TextInput::make('inbound_weight_tolerance_percent')->label('Toleransi berat per dus')->suffix('%')
                                    ->numeric()->required()->minValue(0)->maxValue(100)->default(10)
                                    ->helperText('Dibandingkan dengan berat per dus pada master SKU. Hasil di luar toleransi memerlukan alasan.'),
                            ]),
                            Section::make('Berat Sisa dan Kelengkapan SKU')->schema([
                                TextInput::make('partial_weight_tolerance_percent')->label('Toleransi berat sisa')->suffix('%')->numeric()->required()->minValue(0)->maxValue(100)->default(10)
                                    ->helperText('Dihitung dari berat bersih sisa menurut proporsi dus. Di luar toleransi wajib alasan.'),
                                TextInput::make('sku_completion_hours')->label('Batas melengkapi SKU')->suffix('jam')->integer()->required()->minValue(1)->maxValue(8760)->default(24),
                            ]),
                            Section::make('Peringatan Transit')->schema([
                                TextInput::make('transit_warning_minutes')->label('Batas menunggu peletakan di transit (menit)')
                                    ->required()->integer()->minValue(1)->maxValue(10080)->default(30)
                                    ->helperText('Berlaku untuk penerimaan dan sisa cage yang menunggu ditaruh kembali. Bawaan 30 menit.'),
                            ]),
                            Section::make('Peringatan Keluar Gudang')->schema([
                                TextInput::make('gateout_warning_minutes')->label('Batas menunggu gate-out (menit)')->required()->integer()->minValue(1)->maxValue(10080)->default(120)
                                    ->helperText('Pengambilan melewati batas ini ditandai terlambat.'),
                            ]),
                        ]),
                        Tab::make('PPN')
                            ->id('ppn')
                            ->schema([
                                Section::make('Termin dan Referensi Pajak')->schema([
                                    TextInput::make('default_payment_terms_days')->label('Termin pembayaran bawaan')->suffix('hari')->integer()->required()->minValue(0)->maxValue(3650)
                                        ->helperText('Berlaku untuk invoice baru bila termin pelanggan kosong. 0 berarti jatuh tempo pada tanggal terbit.'),
                                    TextInput::make('pph23_rate')->label('Tarif informasi PPh 23')->suffix('%')->numeric()->required()->minValue(0)->maxValue(100)
                                        ->helperText('Informasi pada invoice baru untuk pelanggan yang memotong PPh: tarif × subtotal setelah diskon sebelum PPN. Tidak mengurangi total invoice.'),
                                    TextInput::make('coretax_code')->label('Kode transaksi Coretax')->required()->length(2)->regex('/^[0-9]{2}$/D')
                                        ->helperText('Disimpan pada invoice baru dan tersedia pada ekspor. Sesuaikan dengan ketentuan dari client.'),
                                ]),
                                Section::make('PPN Otomatis')
                                    ->description('Berlaku untuk invoice baru setelah pengaturan disimpan.')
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
        abort_unless(auth()->user()?->is_active && static::canAccess(), 403);
        $state = $this->form->getState();
        try {
            $setting = DB::transaction(function () use ($state) {
                $setting = Setting::whereKey(1)->lockForUpdate()->first() ?? Setting::current();
                foreach (['max_stack_height' => $this->initialMaxStackHeight, 'max_buried_days' => $this->initialMaxBuriedDays] as $field => $initial) {
                    if ((int) $state[$field] === $initial) {
                        unset($state[$field]);
                    } elseif ($setting->$field !== $initial) {
                        $label = $field === 'max_stack_height' ? 'Tinggi tumpukan' : 'Batas umur tertimbun';
                        throw ValidationException::withMessages([$field => $label.' sudah berubah. Muat ulang pengaturan sebelum menyimpan.']);
                    }
                }
                $setting->update($state);

                return $setting;
            }, 3);
            $this->data['max_stack_height'] = $this->initialMaxStackHeight = $setting->max_stack_height;
            $this->data['max_buried_days'] = $this->initialMaxBuriedDays = $setting->max_buried_days;
        } catch (ValidationException $error) {
            $keys = array_keys($this->data['room_storage_rules'] ?? []);
            throw ValidationException::withMessages(collect($error->errors())
                ->mapWithKeys(function ($messages, $field) use ($keys) {
                    $field = preg_replace_callback('/^room_storage_rules\.(\d+)(\.|$)/',
                        fn ($match) => 'room_storage_rules.'.($keys[(int) $match[1]] ?? $match[1]).$match[2], $field);

                    return ['data.'.$field => $messages];
                })->all());
        }

        $this->dispatch('settings-saved', data: $this->data);

        Notification::make()
            ->success()
            ->title('Pengaturan disimpan')
            ->body('Identitas dan pengaturan cetak berlaku pada dokumen berikutnya. Tarif PPN berlaku untuk invoice baru.')
            ->send();
    }
}
