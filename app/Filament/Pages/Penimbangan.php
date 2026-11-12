<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\InboundOrder;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\ActivityLogger;
use App\Services\CageLookupService;
use App\Services\TareCalculatorService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Layar Penimbangan & Buat Cage (screen 10, prd.md §5.2 poin 2-3).
 * Custom page (bukan CRUD) karena logic-nya: auto-deduct tare, generate
 * Cage ID + barcode otomatis, satu cage = satu SKU + satu lot dipaksa oleh
 * bentuk form ini sendiri (satu product_id + satu lot_no per submit).
 */
class Penimbangan extends Page implements HasForms
{
    use InteractsWithForms;

    /**
     * Layar back office (prd.md §4) — Forklift Driver/Gate Security
     * dibatasi "HANYA" ke layar scan mereka, jadi tidak termasuk ini.
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected static ?string $navigationIcon = 'heroicon-o-scale';

    protected static ?string $navigationGroup = 'Inbound';

    protected static ?string $navigationLabel = 'Penimbangan & Buat Cage';

    // Review #1 3.6 (2026-09-02): URL Inggris, teks layar Indonesia --
    // slug lama ('penimbangan') di-redirect dari routes/web.php, tidak
    // 404 begitu saja.
    protected static ?string $slug = 'weighing';

    protected static ?string $title = 'Penimbangan & Buat Cage';

    protected static string $view = 'filament.pages.penimbangan';

    public function getSubheading(): string
    {
        return 'Timbang barang dan catat produk, jumlah dus, serta berat bersih setiap cage.';
    }

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public ?array $data = [];

    /** Cage yang berhasil dibuat di sesi halaman ini — untuk link cetak label langsung. */
    public Collection $recentCages;

    public function mount(): void
    {
        // Bookmark lama tetap hidup, tetapi alur operasional sekarang berada
        // di halaman edit Inbound Order. Kondisi route membuat test komponen
        // legacy tetap dapat memverifikasi aturan form selama masa transisi.
        if (request()->routeIs('filament.*.pages.weighing')) {
            $this->redirect(InboundWork::getUrl(), navigate: true);

            return;
        }

        $this->recentCages = collect();
        $this->form->fill();
    }

    protected function resolveCageAsset(?string $kode): ?CageAsset
    {
        if (blank($kode)) {
            return null;
        }

        return app(CageLookupService::class)->findAsset($kode);
    }

    /** Tare bawaan dari jenis palet aset yang discan (null bila aset tak ditemukan). */
    protected function defaultTareFor(?string $kode): ?float
    {
        $asset = $this->resolveCageAsset($kode);

        return $asset?->defaultTareKg();
    }

    /** Tare efektif: isian manual bila ada, kalau kosong ikut jenis palet. */
    protected function effectiveTare(?string $kode, mixed $tareInput): ?float
    {
        return filled($tareInput) ? (float) $tareInput : $this->defaultTareFor($kode);
    }

    /** Tare diisi berbeda dari tare jenis palet? (dibandingkan 2 desimal) */
    protected function isTareOverridden(?string $kode, mixed $tareInput): bool
    {
        $default = $this->defaultTareFor($kode);

        return filled($tareInput) && $default !== null
            && number_format((float) $tareInput, 2, '.', '') !== number_format($default, 2, '.', '');
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Select::make('inbound_id')
                    ->label('Inbound Order')
                    ->options(fn () => InboundOrder::query()
                        ->where('status', '!=', 'selesai')
                        ->with('customer')
                        ->get()
                        ->mapWithKeys(fn (InboundOrder $order) => [
                            $order->id => "{$order->no} — {$order->customer->nama}",
                        ]))
                    ->searchable()
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (callable $set, $state) {
                        $set('product_id', null);
                        // Billing C5 (KB3): pricing type per cage, default dari customer order.
                        $set('pricing_type_id', InboundOrder::with('customer')->find($state)?->customer?->default_pricing_type_id);
                    }),

                Select::make('product_id')
                    ->label('SKU / Produk')
                    ->options(function (Get $get) {
                        $order = InboundOrder::find($get('inbound_id'));

                        if (! $order) {
                            return [];
                        }

                        return Product::where('customer_id', $order->customer_id)
                            ->get()
                            ->mapWithKeys(fn (Product $p) => [$p->id => "{$p->kode} — {$p->deskripsi}"]);
                    })
                    ->searchable()
                    ->required()
                    ->disabled(fn (Get $get) => blank($get('inbound_id')))
                    ->helperText('Terkunci ke SKU milik customer yang sama dengan Inbound Order — satu cage hanya boleh satu SKU.'),

                // Billing C5 (KB3): pricing type dipilih PER CAGE, default dari customer
                // Inbound Order. Hanya tipe storage yang punya tarif untuk customer ini;
                // wajib bila ada pilihan (cage tanpa tipe tidak akan tertagih).
                Select::make('pricing_type_id')
                    ->label('Pricing Type (tagihan storage)')
                    ->options(function (Get $get) {
                        $customer = InboundOrder::with('customer')->find($get('inbound_id'))?->customer;

                        return $customer ? $customer->storagePricingTypes()->pluck('nama', 'id')->all() : [];
                    })
                    ->required(function (Get $get) {
                        $customer = InboundOrder::with('customer')->find($get('inbound_id'))?->customer;

                        return $customer && $customer->storagePricingTypes()->isNotEmpty();
                    })
                    ->disabled(fn (Get $get) => blank($get('inbound_id')))
                    ->placeholder('Pilih tipe tagihan')
                    ->helperText(function (Get $get) {
                        $customer = InboundOrder::with('customer')->find($get('inbound_id'))?->customer;

                        if (! $customer) {
                            return 'Terisi otomatis dari default customer setelah Inbound Order dipilih.';
                        }

                        return $customer->storagePricingTypes()->isEmpty()
                            ? '⚠ Customer ini belum punya tarif storage — cage tidak akan tertagih sampai tarif dibuat.'
                            : 'Default dari customer; ganti bila cage ini ditagih dengan tipe lain.';
                    }),

                TextInput::make('jumlah_dus')
                    ->label('Jumlah Dus')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->nullable()
                    ->helperText('Kosongkan jika barang tanpa dus; stok dan pengambilan menggunakan kg.'),

                // Revisi P0 Item 1 (2026-09-22, disetujui user): Cage ID
                // jadi identitas ASET PERMANEN (huruf = kode jenis palet,
                // mis. "A-0001"), discan/diketik di sini alih-alih pilih
                // Jenis Palet manual dari dropdown -- jenis palet & tare
                // otomatis ikut dari asetnya (auto-deduct penuh, tanpa
                // langkah manual tambahan). Sengaja TextInput biasa (bukan
                // Select) supaya scanner HID (mode keyboard) bisa langsung
                // ketik ke sini seperti kolom scan lain di app ini.
                TextInput::make('cage_asset_kode')
                    ->label('Scan / Ketik Kode Cage')
                    ->placeholder('Contoh: A-0001')
                    ->required()
                    ->live(onBlur: true)
                    ->autofocus()
                    // Revisi B1: ganti cage -> tare & alasan kembali ke bawaan
                    // jenis palet cage BARU (jangan bawa tare hasil edit cage lain).
                    ->afterStateUpdated(function ($state, callable $set, TextInput $component) {
                        $default = $this->defaultTareFor($state);
                        $set('tare_kg', $default);
                        $set('tare_alasan', null);
                        $component->getLivewire()->validateOnly($component->getStatePath());
                    })
                    // Revisi A3: aset Rusak/Perbaikan/terisi ditolak di form.
                    ->rules([fn (Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($get) {
                        $asset = $this->resolveCageAsset($value);

                        if (! $asset) {
                            $fail(app(CageLookupService::class)->closedReceiptMessage((string) $value) ?? 'Kode Cage tidak ditemukan di Master Data Cage Asset.');

                            return;
                        }

                        if ($pesan = app(CageLookupService::class)->canBeFilled($asset, InboundOrder::find($get('inbound_id'))?->customer_id)) {
                            $fail($pesan);
                        }
                    }])
                    ->helperText(function (Get $get) {
                        $asset = $this->resolveCageAsset($get('cage_asset_kode'));

                        if (! $asset) {
                            return $get('cage_asset_kode') ? 'Kode tidak ditemukan.' : 'Jenis palet & tare terisi otomatis dari aset yang discan.';
                        }

                        if ($pesan = app(CageLookupService::class)->canBeFilled($asset, InboundOrder::find($get('inbound_id'))?->customer_id)) {
                            return "⚠ {$pesan}";
                        }

                        return "Jenis Palet: {$asset->palletType->nama} — Tare: ".number_format($asset->defaultTareKg(), 2).' kg';
                    }),

                // Revisi B1 (spek 5.2, K3): tare terisi otomatis dari jenis palet
                // aset yang discan, tapi boleh diubah -- kalau BERBEDA dari
                // tare jenis palet, ALASAN wajib (min 5 karakter). Kosong =
                // ikut jenis palet.
                TextInput::make('tare_kg')
                    ->label('Tare (kg)')
                    ->numeric()
                    ->minValue(0)
                    ->live(onBlur: true)
                    ->suffix('kg')
                    ->helperText(function (Get $get) {
                        $default = $this->defaultTareFor($get('cage_asset_kode'));

                        return $default === null
                            ? 'Mengikuti tare individual aset; jika kosong, memakai tare jenis palet.'
                            : 'Tare bawaan aset: '.number_format($default, 2).' kg. Ubah hanya bila perlu — alasan wajib diisi.';
                    })
                    ->rules([fn (Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($get) {
                        $gross = $get('gross_kg');

                        if (filled($value) && filled($gross) && (float) $value >= (float) $gross) {
                            $fail('Tare harus lebih kecil dari berat kotor.');
                        }
                    }]),

                TextInput::make('tare_alasan')
                    ->label('Alasan ubah tare')
                    ->maxLength(255)
                    ->minLength(5)
                    ->visible(fn (Get $get) => $this->isTareOverridden($get('cage_asset_kode'), $get('tare_kg')))
                    ->required(fn (Get $get) => $this->isTareOverridden($get('cage_asset_kode'), $get('tare_kg')))
                    ->helperText('Wajib karena tare berbeda dari bawaan aset (minimal 5 karakter).'),

                // Review 3 S3 (2026-09-08): reviewer eksternal foto kotak
                // ini menampilkan "215,5" (koma). Ditelusuri: ->numeric()
                // di TextInput cuma set atribut HTML5 `type="number"`
                // (beda dari TextColumn -- TIDAK lewat Number::format()/
                // config('app.locale') sama sekali, lihat
                // AppServiceProvider::forceConsistentDecimalFormatting()).
                // Browser-lah yang menampilkan digit pakai locale OS/
                // browser user (wajar untuk pengguna Indonesia) -- TAPI
                // `value`/data yang sungguhan dikirim ke server SELALU
                // titik apa pun yang tampil di kotaknya (bagian dari spek
                // HTML5, bukan perilaku app ini). Bukan bug data, dan
                // mengubahnya butuh ganti total ke `type="text"` + masking
                // JS custom (kehilangan spinner & validasi numerik native
                // browser) -- perubahan UX lebih besar dari cakupan temuan
                // "Kecil" ini, sengaja tidak dilakukan di sini.
                TextInput::make('gross_kg')
                    ->label('Berat Kotor (kg)')
                    ->numeric()
                    ->minValue(0)
                    ->required()
                    ->live(onBlur: true)
                    ->suffix('kg')
                    ->rules([fn (Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($get) {
                        $tare = $this->effectiveTare($get('cage_asset_kode'), $get('tare_kg'));

                        if (filled($value) && $tare !== null && (float) $value <= $tare) {
                            $fail('Berat kotor harus lebih besar dari tare ('.number_format($tare, 2).' kg).');
                        }
                    }]),

                Placeholder::make('net_kg_preview')
                    ->label('Berat Bersih (auto)')
                    ->content(function (Get $get) {
                        $tare = $this->effectiveTare($get('cage_asset_kode'), $get('tare_kg'));
                        $gross = (float) ($get('gross_kg') ?? 0);

                        if ($tare === null || $gross <= 0) {
                            return '—';
                        }

                        $net = app(TareCalculatorService::class)->netWeight($gross, $tare);

                        // Review 3 S3 (2026-09-08): reviewer eksternal
                        // ketemu SATU string ini sendiri sudah tidak
                        // konsisten -- interpolasi float mentah (`{$gross}`)
                        // membuang trailing zero sesuai nilai (mis. "215.5"
                        // untuk 215.50), sementara `{$pt->tare_kg}` (atribut
                        // Eloquent decimal:2) SELALU 2 desimal ("20.00") --
                        // dua angka di kalimat yang sama, dua gaya beda.
                        // number_format($x, 2) di ketiganya menyamakan
                        // semua ke 2 desimal, konsisten dengan konvensi kg
                        // yang sudah dominan di PDF/widget lain di app ini.
                        return number_format($net, 2).' kg (= '.number_format($gross, 2).' − '.number_format($tare, 2).')';
                    }),

                TextInput::make('lot_no')
                    ->label('Lot Number')
                    ->required()
                    ->maxLength(255),

                DatePicker::make('expiry_date')
                    ->label('Expiry Date'),

                Select::make('stock_status')
                    ->label('Status Stock')
                    ->options([
                        'Normal' => 'Normal',
                        'Hold' => 'Hold',
                        'Damaged' => 'Damaged',
                    ])
                    ->default('Normal')
                    ->required(),
            ])
            ->statePath('data');
    }

    public function create(): void
    {
        $state = $this->form->getState();
        $state['jumlah_dus'] = filled($state['jumlah_dus'] ?? null) ? (int) $state['jumlah_dus'] : null;

        $order = InboundOrder::findOrFail($state['inbound_id']);
        $product = Product::findOrFail($state['product_id']);

        // Billing C5: pricing type WAJIB salah satu tipe storage yang punya tarif
        // untuk customer order ini (dicek ulang di sisi simpan, bukan hanya opsi form).
        $tipeStorage = $order->customer->storagePricingTypes()->pluck('id');
        $pilihan = $state['pricing_type_id'] ?? null;

        if (($tipeStorage->isNotEmpty() && blank($pilihan)) || (filled($pilihan) && ! $tipeStorage->contains((int) $pilihan))) {
            throw ValidationException::withMessages([
                'data.pricing_type_id' => 'Pilih pricing type storage yang sudah punya tarif untuk customer ini.',
            ]);
        }

        // Defensif — form sudah filter opsi produk by customer, tapi cek
        // ulang di server, jangan percaya state dari client begitu saja.
        if ($product->customer_id !== $order->customer_id) {
            Notification::make()
                ->danger()
                ->title('SKU tidak valid')
                ->body('SKU yang dipilih bukan milik customer yang sama dengan Inbound Order ini.')
                ->send();

            return;
        }

        // Revisi P0 Item 1 (2026-09-22): Cage ID sekarang identitas ASET
        // permanen yang di-scan/diketik, BUKAN digenerate baru tiap
        // inbound -- resolve dulu, tolak dengan pesan jelas kalau tidak
        // ketemu atau sudah terisi cage lain.
        $lookup = app(CageLookupService::class);
        $asset = $lookup->findAsset($state['cage_asset_kode']);

        if (! $asset) {
            Notification::make()
                ->danger()
                ->title('Kode Cage tidak ditemukan')
                ->body("'{$state['cage_asset_kode']}' bukan kode Cage Asset yang terdaftar. Cek Master Data → Cage Asset, atau generate aset baru dulu kalau memang cage fisik baru.")
                ->send();

            return;
        }

        $palletType = $asset->palletType;

        try {
            $cage = DB::transaction(function () use ($state, $order, $product, $asset, $palletType, $lookup) {
                // Lock baris asset di dalam transaksi supaya dua submit
                // Penimbangan bersamaan untuk cage fisik yang sama tidak
                // bisa lolos dua-duanya (race condition antara cek
                // isAvailable() di form dan insert sungguhan di sini).
                $lockedAsset = CageAsset::whereKey($asset->id)->lockForUpdate()->firstOrFail();
                $lookup->assertReceiptOpen((string) $state['cage_asset_kode'], 'data.cage_asset_kode');

                // Cek ULANG di dalam transaksi setelah lock (kondisi/isi bisa
                // berubah antara validasi form dan simpan).
                if ($pesan = $lookup->canBeFilled($lockedAsset, (int) $order->customer_id)) {
                    throw new \RuntimeException('CAGE_ASSET_TIDAK_BISA|'.$pesan);
                }

                // Revisi B1: validasi tare DIULANG di sisi simpan (bukan hanya rule
                // form) -- tare efektif, alasan wajib bila beda dari jenis palet,
                // net harus > 0.
                $tare = filled($state['tare_kg'] ?? null) ? (float) $state['tare_kg'] : $lockedAsset->defaultTareKg();
                $tareOverridden = number_format($tare, 2, '.', '') !== number_format($lockedAsset->defaultTareKg(), 2, '.', '');
                $alasan = trim((string) ($state['tare_alasan'] ?? ''));

                if ($tare < 0 || $tare >= (float) $state['gross_kg']) {
                    throw ValidationException::withMessages([
                        'data.tare_kg' => 'Tare harus ≥ 0 dan lebih kecil dari berat kotor.',
                    ]);
                }

                if ($tareOverridden && mb_strlen($alasan) < 5) {
                    throw ValidationException::withMessages([
                        'data.tare_alasan' => 'Alasan ubah tare wajib diisi (minimal 5 karakter).',
                    ]);
                }

                $netKg = app(TareCalculatorService::class)->netWeight((float) $state['gross_kg'], $tare);
                if ($netKg <= 0) {
                    throw ValidationException::withMessages(['data.gross_kg' => 'Berat bersih harus lebih dari 0 kg pada presisi 0,01 kg.']);
                }

                $newCage = Cage::create([
                    'cage_asset_id' => $lockedAsset->id,
                    'inbound_id' => $order->id,
                    'product_id' => $product->id,
                    'customer_id' => $order->customer_id,
                    'jumlah_dus_awal' => $state['jumlah_dus'],
                    'jumlah_dus_sisa' => $state['jumlah_dus'],
                    'pallet_type_id' => $palletType->id,
                    'pricing_type_id' => $state['pricing_type_id'] ?? null,
                    'gross_kg' => $state['gross_kg'],
                    'tare_kg' => $tare,
                    'tare_alasan' => $tareOverridden ? $alasan : null,
                    'net_kg' => $netKg,
                    'lot_no' => $state['lot_no'],
                    'expiry_date' => $state['expiry_date'],
                    'status' => CageStatus::PENDING,
                    'stock_status' => $state['stock_status'],
                    'tgl_masuk' => now()->toDateString(),
                ]);

                // Kontrak format baris stock_movements tipe IN harus
                // konsisten dengan tipe OUT milik Developer B (lihat
                // AGENTS-developer-A.md §5, §7 no. 3) — jangan ubah
                // sepihak field yang diisi di sini.
                StockMovement::create([
                    'cage_id' => $newCage->id,
                    'tipe' => 'IN',
                    'dus' => $state['jumlah_dus'],
                    'net_kg' => $netKg,
                    'tanggal' => now()->toDateString(),
                    'ref_type' => InboundOrder::class,
                    'ref_id' => $order->id,
                    'user_id' => auth()->id(),
                ]);

                // Review #1 D-7: status order dihitung otomatis dari
                // status cage-cage-nya (App\Models\InboundOrder::syncStatusFromCages),
                // bukan cuma transisi draft->proses satu arah lagi --
                // ini juga yang membuka lagi order 'selesai' kalau
                // ternyata masih ditimbang cage susulan.
                $order->syncStatusFromCages();

                // prd.md §2/§3.1/§7: log aktivitas "siapa input apa,
                // kapan" — di dalam transaction yang sama supaya
                // atomic dengan pembuatan cage-nya (rollback bareng
                // kalau ada langkah lain gagal).
                ActivityLogger::record('inbound.buat_cage', 'cages', $newCage->id);

                return $newCage;
            });
        } catch (\RuntimeException $e) {
            if (! str_starts_with($e->getMessage(), 'CAGE_ASSET_TIDAK_BISA|')) {
                throw $e;
            }

            Notification::make()
                ->danger()
                ->title('Cage tidak bisa dipakai')
                ->body(substr($e->getMessage(), strlen('CAGE_ASSET_TIDAK_BISA|')).' Scan cage lain yang kosong dan berkondisi Baik.')
                ->send();

            return;
        }

        $this->recentCages->prepend($cage);

        // Revisi P0 Item 1 (2026-09-22): label barcode SEKARANG dicetak
        // SEKALI saat registrasi/generate-massal Cage Asset (sudah
        // menempel fisik di cage sebelum inbound ini terjadi) -- tombol
        // "Cetak Label" di sini DIHAPUS, sudah tidak relevan lagi di alur
        // normal (beda dari dulu waktu Cage ID baru dibuat tiap inbound).
        // Reprint tag rusak/hilang tetap bisa lewat Master Data → Cage
        // Asset, bukan bagian dari notifikasi ini lagi.
        Notification::make()
            ->success()
            ->title('Cage berhasil dibuat')
            ->body("Cage {$asset->kode} siap dilanjutkan ke Konfirmasi Peletakan.")
            ->send();

        // Reset field per-cage, pertahankan Inbound Order (biasanya
        // konstan untuk satu batch container yang sama) -- cage_asset_kode
        // SELALU dikosongkan, tiap cage fisik cuma dipakai sekali per
        // submit (beda cage, beda scan).
        $this->form->fill([
            'inbound_id' => $state['inbound_id'],
        ]);
    }
}
