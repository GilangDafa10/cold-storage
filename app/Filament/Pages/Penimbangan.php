<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Models\Cage;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\ActivityLogger;
use App\Services\CageIdGenerator;
use App\Services\TareCalculatorService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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

    public ?array $data = [];

    /** Cage yang berhasil dibuat di sesi halaman ini — untuk link cetak label langsung. */
    public Collection $recentCages;

    public function mount(): void
    {
        $this->recentCages = collect();
        $this->form->fill();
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
                    ->afterStateUpdated(fn (callable $set) => $set('product_id', null)),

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

                TextInput::make('jumlah_dus')
                    ->label('Jumlah Dus')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->required(),

                Select::make('pallet_type_id')
                    ->label('Jenis Palet')
                    // Bukan ->relationship() -- ini custom Page yang tidak
                    // punya Eloquent record terikat ke form, relationship()
                    // Filament butuh $record non-null untuk resolve relasi
                    // (crash "isRelation() on null" kalau dipaksa di sini).
                    //
                    // Review 3 S14 (2026-09-08): daftar pilihan dulu cuma
                    // nama palet polos -- tare baru kelihatan SETELAH
                    // dipilih (helperText di bawah). Operator harus
                    // pilih-lihat-ganti bolak-balik kalau salah pilih.
                    // Tare ditampilkan LANGSUNG di label tiap opsi sekarang
                    // supaya bisa dibandingkan sebelum memilih.
                    ->options(fn () => PalletType::query()->get()
                        ->mapWithKeys(fn (PalletType $pt) => [$pt->id => "{$pt->nama} (Tare: {$pt->tare_kg} kg)"]))
                    ->searchable()
                    ->required()
                    ->live()
                    ->helperText(function (Get $get) {
                        $pt = PalletType::find($get('pallet_type_id'));

                        return $pt ? "Tare: {$pt->tare_kg} kg" : null;
                    }),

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
                    ->suffix('kg'),

                Placeholder::make('net_kg_preview')
                    ->label('Berat Bersih (auto)')
                    ->content(function (Get $get) {
                        $pt = PalletType::find($get('pallet_type_id'));
                        $gross = (float) ($get('gross_kg') ?? 0);

                        if (! $pt || $gross <= 0) {
                            return '—';
                        }

                        $net = app(TareCalculatorService::class)->netWeight($gross, (float) $pt->tare_kg);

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
                        return number_format($net, 2).' kg (= '.number_format($gross, 2).' − '.number_format((float) $pt->tare_kg, 2).')';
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

        $order = InboundOrder::findOrFail($state['inbound_id']);
        $product = Product::findOrFail($state['product_id']);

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

        $palletType = PalletType::findOrFail($state['pallet_type_id']);
        $netKg = app(TareCalculatorService::class)->netWeight((float) $state['gross_kg'], (float) $palletType->tare_kg);

        $cage = null;
        $attempts = 0;

        // Retry-on-collision — lihat komentar di CageIdGenerator soal race
        // condition, generate ID tidak pakai advisory lock supaya portable.
        while ($attempts < 3 && ! $cage) {
            $attempts++;
            $cageId = app(CageIdGenerator::class)->generate();

            try {
                $cage = DB::transaction(function () use ($state, $order, $product, $palletType, $netKg, $cageId) {
                    $newCage = Cage::create([
                        'cage_id' => $cageId,
                        'barcode' => $cageId,
                        'inbound_id' => $order->id,
                        'product_id' => $product->id,
                        'customer_id' => $order->customer_id,
                        'jumlah_dus_awal' => $state['jumlah_dus'],
                        'jumlah_dus_sisa' => $state['jumlah_dus'],
                        'pallet_type_id' => $palletType->id,
                        'gross_kg' => $state['gross_kg'],
                        'tare_kg' => $palletType->tare_kg,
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
            } catch (QueryException $e) {
                // Unique violation (Postgres 23505 / MySQL 1062) di cage_id —
                // race condition, coba lagi dengan sequence baru.
                if (! str_contains($e->getMessage(), 'cage_id') || $attempts >= 3) {
                    throw $e;
                }
            }
        }

        if (! $cage) {
            Notification::make()
                ->danger()
                ->title('Gagal generate Cage ID')
                ->body('Terjadi tabrakan Cage ID berulang kali, coba lagi.')
                ->send();

            return;
        }

        $this->recentCages->prepend($cage);

        // Review 2 Y9 (2026-09-07): tombol "Cetak Label" di tabel "Cage
        // Dibuat Sesi Ini" sudah ada sebelum ini, tapi notifikasi
        // suksesnya sendiri belum punya jalan langsung -- admin harus
        // scroll cari barisnya di tabel. Action di notifikasi ini
        // langsung buka PDF label cage yang baru dibuat, tanpa perlu
        // cari-cari lagi (spec §5: alur berurutan timbang -> cetak
        // label).
        Notification::make()
            ->success()
            ->title('Cage berhasil dibuat')
            ->body("Cage ID: {$cage->cage_id} — siap cetak label & lanjut putaway.")
            ->actions([
                Action::make('cetakLabel')
                    ->label('Cetak Label')
                    ->url(route('cages.label', $cage), shouldOpenInNewTab: true)
                    ->button(),
            ])
            ->send();

        // Reset field per-cage, pertahankan Inbound Order & Jenis Palet
        // (biasanya konstan untuk satu batch container yang sama).
        $this->form->fill([
            'inbound_id' => $state['inbound_id'],
            'pallet_type_id' => $state['pallet_type_id'],
        ]);
    }
}
