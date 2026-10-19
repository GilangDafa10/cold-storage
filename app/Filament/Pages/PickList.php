<?php

namespace App\Filament\Pages;

use App\Filament\Resources\CageResource;
use App\Models\Cage;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Services\FifoGroupingService;
use App\Services\FifoService;
use App\Services\PdaPickService;
use App\Services\PickOverrideService;
use App\Services\StackAccessibilityService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * Pick List + FIFO (screen 14, prd.md §5.4 poin 2-3). Admin pilih Outbound
 * Order, klik "Generate Pick List" -> FifoService pilih cage FIFO otomatis
 * per baris SKU. Admin boleh override SATU baris (ganti cage lain) tapi
 * wajib isi alasan (prd.md §5.4 poin 3) -- lihat action `override` di
 * bawah, kolom `alasan_override` di tabel `picks`.
 *
 * Tidy-up (2026-09-03, user lapor lewat screenshot): pemilih order
 * SEBELUMNYA `<select>` HTML polos (bukan komponen Filament resmi) --
 * daftar semua order langsung ditumpuk mentah tanpa pencarian, jadi
 * berat dipakai begitu Outbound Order sudah banyak. BEDA dari Scan Pick
 * (App\Filament\Pages\ScanPick, redesign terpisah hari yang sama) --
 * di sana masalahnya kebocoran data customer ke Forklift Driver via
 * dropdown yang TIDAK PERLU ADA SAMA SEKALI (scan cage cukup). Di sini
 * halaman ini MEMANG back-office-only (canAccess() di bawah) dan
 * tugasnya sendiri adalah "cari & pilih satu Outbound Order" -- jadi
 * pemilih order itu sendiri TETAP DIPERLUKAN, bukan dihapus seperti
 * Scan Pick.
 *
 * Percobaan pertama (masih di commit yang sama sesi ini, sudah dibatalkan):
 * `Forms\Components\Select` resmi Filament (searchable). SECARA TEKNIS
 * jalan (dicek: elemen & search textbox-nya beneran ada di DOM/a11y
 * tree), TAPI panel dropdown-nya tidak pernah kebuka secara visual saat
 * diklik/diketik di halaman custom ini (dicek langsung lewat browser
 * sungguhan -- klik & ketik tidak menghasilkan perubahan apa pun,
 * tanpa error console). Kemungkinan isu inisialisasi JS spesifik untuk
 * custom Page (bukan Resource) yang tidak sempat ditelusuri akarnya.
 * Daripada gantung ke komponen yang terbukti tidak reliable di konteks
 * ini, **user eksplisit minta "langsung search aja"** -- diganti ke
 * search box polos (`wire:model.live`) + daftar hasil pencarian
 * langsung di bawahnya, TANPA langkah "klik dulu buat buka dropdown"
 * sama sekali. Livewire reactivity biasa, tidak bergantung JS pihak
 * ketiga yang bermasalah di atas.
 */
class PickList extends Page implements HasTable
{
    protected array $extraBodyAttributes = ['class' => 'wms-outbound-screen'];

    use InteractsWithTable;

    /**
     * Layar back office (prd.md §4) — Forklift Driver/Gate Security
     * dibatasi "HANYA" ke layar scan mereka, jadi tidak termasuk ini.
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationGroup = 'Outbound';

    protected static ?string $navigationLabel = 'Pick List';

    protected static ?string $title = 'Pick List';

    protected static string $view = 'filament.pages.pick-list';

    /**
     * Review 2 Y13 (2026-09-07): dihapus dari sidebar sebagai menu
     * berdiri sendiri -- OutboundOrderResource sudah punya tombol row
     * action "Pick List" (lihat `pickList` action di sana) yang link ke
     * halaman ini persis dengan `?outboundOrderId=` sudah terisi
     * (properti #[Url] $outboundOrderId di atas), jadi dari sidebar
     * langsung buka halaman kosong yang minta user cari/pilih order
     * manual itu langkah ekstra yang tidak perlu -- akses SATU-SATUNYA
     * yang masuk akal ke halaman ini adalah lewat baris Outbound Order
     * yang sudah jelas order-nya. Route & halaman TIDAK dihapus, cuma
     * tidak lagi didaftarkan ke nav.
     */
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    #[Url]
    public ?int $outboundOrderId = null;

    public string $orderSearch = '';

    public function getSubheading(): string
    {
        return 'Tinjau alokasi FIFO, lokasi cage, dan progres pengambilan untuk satu outbound order.';
    }

    /** Counts cover the entire order, not just the visible table page. */
    #[Computed]
    public function allocationSummary(): array
    {
        if (! $this->outboundOrderId) {
            return ['dus' => 0, 'pending' => 0, 'ready' => 0, 'out' => 0];
        }

        $summary = Pick::query()->where('outbound_id', $this->outboundOrderId)
            ->selectRaw('COUNT(*) as allocation_count, COALESCE(SUM(dus_rencana), 0) as planned_dus')
            ->selectRaw('COALESCE(SUM(CASE WHEN picked_at IS NOT NULL THEN 1 ELSE 0 END), 0) as picked_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN gateout_at IS NOT NULL THEN 1 ELSE 0 END), 0) as out_count')
            ->first();

        return [
            'dus' => (int) $summary->planned_dus,
            'pending' => (int) $summary->allocation_count - (int) $summary->picked_count,
            'ready' => (int) $summary->picked_count - (int) $summary->out_count,
            'out' => (int) $summary->out_count,
        ];
    }

    #[Computed]
    public function outboundOrder(): ?OutboundOrder
    {
        return $this->outboundOrderId ? OutboundOrder::with('customer')->find($this->outboundOrderId) : null;
    }

    /**
     * Hasil pencarian live -- cuma jalan kalau ada teks diketik (query
     * kosong = tidak query sama sekali, bukan nampilin semua order),
     * dibatasi 15 hasil per ketikan (cukup untuk daftar pendek yang
     * langsung kelihatan, bukan scroll panjang).
     */
    #[Computed]
    public function searchResults(): EloquentCollection
    {
        $search = trim($this->orderSearch);

        if ($search === '') {
            return new EloquentCollection;
        }

        return OutboundOrder::query()
            ->whereIn('status', ['draft', 'proses'])
            ->where(fn (Builder $q) => $q
                ->where('no', 'like', "%{$search}%")
                ->orWhereHas('customer', fn (Builder $q2) => $q2->where('nama', 'like', "%{$search}%")))
            ->with('customer')
            ->orderByDesc('id')
            ->limit(15)
            ->get();
    }

    public function selectOrder(?int $orderId): void
    {
        unset($this->allocationSummary);
        $this->outboundOrderId = $orderId;
        $this->orderSearch = '';
        unset($this->outboundOrder);
        unset($this->fifoWarnings);
        unset($this->expiryAlternatives);
    }

    /** Satu lookup per pick saat render, dipakai bersama kartu mobile dan tabel. */
    #[Computed]
    public function expiryAlternatives(): array
    {
        $alternatives = [];
        foreach ($this->getTableRecords() as $record) {
            $alternatives[$record->id] = $record->cage
                ? app(FifoService::class)->nearestExpiryAlternative(
                    $record->cage,
                    $record->outboundLine->outboundOrder->customer_id,
                    $record->outboundLine->product_id,
                ) : null;
        }

        return $alternatives;
    }

    #[Computed]
    public function fifoWarnings(): EloquentCollection
    {
        if (! $this->outboundOrderId) {
            return new EloquentCollection;
        }

        return $this->outboundOrder?->lines()
            ->whereNotNull('fifo_warning')
            ->with('product')
            ->get() ?? new EloquentCollection;
    }

    public function generate(): void
    {
        unset($this->allocationSummary);
        $order = $this->outboundOrder;

        if (! $order) {
            return;
        }

        try {
            $result = app(FifoService::class)->generatePickList($order);
        } catch (ValidationException $exception) {
            Notification::make()->title('Pick List belum diperbarui')
                ->body(collect($exception->errors())->flatten()->first())->danger()->send();

            return;
        } catch (\RuntimeException $exception) {
            if (! in_array($exception->getMessage(), ['stock-busy', 'stock-context-changed'], true)) {
                throw $exception;
            }

            Notification::make()->title('Pick List belum diperbarui')
                ->body('Data stok sedang diproses atau berubah. Muat ulang halaman dan coba lagi.')
                ->danger()->send();

            return;
        }

        $totalShortage = collect($result['lines'])->sum('shortage_dus');

        if ($totalShortage > 0) {
            Notification::make()
                ->title('Pick List dibuat, tetapi alokasi belum mencukupi')
                ->body(collect($result['lines'])->filter(fn (array $line) => $line['shortage_dus'] > 0)
                    ->map(fn (array $line) => '<p>'.e($this->shortageDescription($line)).'</p>')->implode(''))
                ->persistent()
                ->warning()
                ->send();
        } else {
            Notification::make()
                ->title('Pick List berhasil dibuat')
                ->success()
                ->send();
        }

        unset($this->outboundOrder);
        unset($this->fifoWarnings);
        unset($this->expiryAlternatives);
    }

    public function table(Table $table): Table
    {
        return $table
            ->emptyStateHeading('Belum ada alokasi cage')
            ->emptyStateDescription('Klik Generate Pick List untuk menyusun alokasi dari stok yang memenuhi aturan FIFO.')
            ->query(fn () => Pick::query()
                ->when(
                    $this->outboundOrderId,
                    fn (Builder $q) => $q->where('outbound_id', $this->outboundOrderId),
                    fn (Builder $q) => $q->whereRaw('1 = 0'),
                )
                ->with(['cage.product', 'cage.location', 'cage.cageAsset', 'outboundLine.product', 'outboundLine.outboundOrder', 'latestIssue.reporter']))
            ->columns([
                Tables\Columns\TextColumn::make('outboundLine.product.kode')
                    ->label('SKU'),
                Tables\Columns\TextColumn::make('cage.cage_id')
                    ->label('Cage')
                    ->fontFamily('mono')
                    ->url(fn (Pick $record) => CageResource::getUrl('view', ['record' => $record->cage]))
                    ->openUrlInNewTab(),
                Tables\Columns\TextColumn::make('cage.location.kode')
                    ->label('Lokasi'),
                Tables\Columns\TextColumn::make('dus_rencana')
                    ->label('Dus Rencana')
                    ->numeric(),
                Tables\Columns\TextColumn::make('cage.jumlah_dus_sisa')
                    ->label('Sisa di Cage')
                    ->numeric(),
                Tables\Columns\TextColumn::make('fifo_group_label')
                    ->label('Kelompok FIFO')
                    ->badge()
                    ->placeholder('Kelompok historis belum tersedia')
                    ->wrap(),
                Tables\Columns\TextColumn::make('fifo_selection_reason')
                    ->label('Alasan Rekomendasi')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->wrap()
                    ->placeholder('Alasan pemilihan asli belum tersedia untuk data lama.'),
                // Revisi lanjutan #2 & #5 (2026-09-23): expiry cage yang
                // TERPILIH -- konteks yang wajib kelihatan supaya
                // peringatan "expiry lebih dekat" di bawah masuk akal
                // (bandingkan dengan apa).
                Tables\Columns\TextColumn::make('cage.expiry_date')
                    ->label('Kedaluwarsa')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->color(fn (Pick $record) => $record->cage && $record->cage->expiry_date && $record->cage->expiry_date->lt(today()) ? 'danger' : null),
                // Item #2: cage LAIN (customer+SKU sama, belum
                // expired, belum kepakai pick lain) dengan expiry lebih
                // dekat dari yang FIFO pilih -- peringatan kuning, admin
                // boleh lanjut apa adanya atau ganti lewat action
                // "Override Cage" yang sudah ada.
                Tables\Columns\TextColumn::make('peringatan_expiry')
                    ->label('')
                    ->state(function (Pick $record) {
                        if (! $record->cage) {
                            return null;
                        }

                        $alternative = $this->expiryAlternatives[$record->id] ?? null;

                        if (! $alternative) {
                            return null;
                        }

                        return "⚠ Cage {$alternative->cage_id} expiry lebih dekat ({$alternative->expiry_date->format('d/m/Y')})";
                    })
                    ->color('warning')
                    ->wrap(),
                // Review #1 T-7 (2026-09-02): prd.md §7.2 minta "no. cage,
                // lokasi, jumlah dus yang diambil, berat" -- kolom berat
                // sebelumnya tidak ada sama sekali. Sebelum discan
                // (net_kg_keluar belum terisi), berat aktual belum ada --
                // ditampilkan estimasi dari dus_rencana x berat_per_dus
                // produk (jelas ditandai "≈" bukan angka final). Setelah
                // discan, berat AKTUAL (net_kg_keluar dari PartialPickService)
                // yang ditampilkan, bukan estimasi lagi.
                Tables\Columns\TextColumn::make('berat')
                    ->label('Berat (kg)')
                    ->state(function (Pick $record) {
                        if ($record->net_kg_keluar !== null) {
                            // Format polos (bukan format Rp) -- konsisten
                            // dengan tampilan berat kg lain di aplikasi
                            // (pdf.surat-jalan, View Cage), bukan gaya baru.
                            return number_format((float) $record->net_kg_keluar, 2).' kg';
                        }

                        $estimasi = $record->dus_rencana * (float) $record->outboundLine->product->berat_per_dus;

                        return '≈ '.number_format($estimasi, 2).' kg';
                    }),
                Tables\Columns\IconColumn::make('picked_at')
                    ->label('Pengambilan Dikonfirmasi')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->boolean(),
                Tables\Columns\TextColumn::make('progress')
                    ->label('Tahap')
                    ->state(fn (Pick $record): string => $record->gateout_at ? 'Sudah keluar' : ($record->picked_at ? 'Siap keluar' : 'Menunggu diambil'))
                    ->badge()
                    ->color(fn (Pick $record): string => $record->gateout_at ? 'success' : ($record->picked_at ? 'primary' : 'warning')),
                Tables\Columns\TextColumn::make('alasan_override')
                    ->label('Alasan Override')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('latestIssue.reason')
                    ->label('Kendala PDA')->wrap()->placeholder('—')
                    ->description(fn (Pick $record): ?string => $record->latestIssue
                        ? ($record->latestIssue->resolved_at ? 'Selesai' : 'Menunggu penanganan').' · '.($record->latestIssue->reporter?->name ?? 'Operator').' · '.$record->latestIssue->occurred_at->format('d/m/Y H:i')
                        : null),
            ])
            ->actions([
                Tables\Actions\Action::make('resolveIssue')
                    ->label('Selesaikan Kendala')->modalHeading('Selesaikan kendala PDA')
                    ->modalSubmitActionLabel('Simpan penanganan')
                    ->modalDescription('Pastikan kondisi fisik sudah diperiksa. Tugas dengan cage yang sama dapat disiapkan kembali setelah laporan diselesaikan. Gunakan Ganti Cage untuk mengganti alokasi.')
                    ->visible(fn (Pick $record): bool => ! $record->picked_at && $record->issues()->whereNull('resolved_at')->exists())
                    ->form([Forms\Components\Textarea::make('resolution')->label('Catatan penanganan')->required()->minLength(5)->maxLength(1000)])
                    ->action(function (Pick $record, array $data): void {
                        app(PdaPickService::class)->resolveIssue($record, auth()->user(), $data['resolution']);
                        Notification::make()->success()->title('Kendala selesai ditangani')->send();
                    }),
                Tables\Actions\Action::make('override')
                    ->label('Ganti Cage')
                    ->modalHeading('Ganti cage pengambilan')
                    ->modalDescription('Pilih cage pengganti yang memenuhi syarat dan catat alasan perubahan alokasi.')
                    ->modalSubmitActionLabel('Simpan penggantian')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->icon('heroicon-o-arrow-path')
                    ->visible(fn (Pick $record) => $record->picked_at === null)
                    ->form([
                        Forms\Components\Select::make('cage_id')
                            ->label('Ganti ke Cage')
                            ->options(function (Pick $record) {
                                $cages = app(PickOverrideService::class)->candidates($record)->get()
                                    ->filter(fn (Cage $cage) => $cage->qty_available >= $record->dus_rencana);
                                $accessibility = app(StackAccessibilityService::class);
                                $stacks = $accessibility->buildStacks($cages);

                                return $cages
                                    // Kebijakan B F01/F02: expired tidak boleh
                                    // dipilih, termasuk lewat override manual.
                                    ->mapWithKeys(function (Cage $c) use ($accessibility, $stacks) {
                                        $expiryLabel = $c->expiry_date
                                            ? "expiry {$c->expiry_date->format('d/m/Y')}"
                                            : 'expiry tidak tercatat';

                                        $group = app(FifoGroupingService::class)->metadata($c);
                                        $accessLabel = $accessibility->accessibilityLabel($c, $stacks);

                                        return [$c->id => "{$c->cage_id} ({$group['label']}, {$accessLabel}, sisa {$c->jumlah_dus_sisa} dus, masuk {$c->tgl_masuk->format('d/m/Y')}, {$expiryLabel})"];
                                    });
                            })
                            ->helperText('Hanya cage belum kedaluwarsa yang dapat dipilih. Alasan override tidak membolehkan pengeluaran stok kedaluwarsa.')
                            ->required(),
                        Forms\Components\Textarea::make('alasan_override')
                            ->label('Alasan Override')
                            ->required()
                            ->helperText('Wajib diisi untuk mencatat alasan penggantian cage FIFO secara manual.'),
                    ])
                    ->action(function (Pick $record, array $data): void {
                        try {
                            app(PickOverrideService::class)->replace($record, (int) $data['cage_id'], $data['alasan_override']);
                        } catch (ValidationException $error) {
                            $path = $this->getMountedTableActionForm()->getStatePath();
                            throw ValidationException::withMessages(collect($error->errors())
                                ->mapWithKeys(fn ($messages, $field) => ["{$path}.{$field}" => $messages])->all());
                        }

                        Notification::make()->title('Cage berhasil diganti')->success()->send();
                    }),
            ]);
    }

    protected function shortageDescription(array $line): string
    {
        $d = $line['diagnostics'];
        $parts = ["SKU {$line['product_code']} (baris {$line['outbound_line_id']}) kurang {$line['shortage_dus']} dus. Saldo fisik tercatat {$d['physical_dus']} dus; bebas reservasi {$d['unreserved_dus']} dus."];
        if ($d['physical_dus'] === 0) {
            $parts[] = 'Tidak ada saldo pada cage STORED/PARTIAL untuk SKU ini.';
        }
        foreach ([
            'reserved_dus' => 'dus sudah direservasi pick pending lain.',
            'hold_dus' => 'dus bebas reservasi berstatus Hold.',
            'damaged_dus' => 'dus bebas reservasi berstatus Damaged.',
            'other_ineligible_dus' => 'dus bebas reservasi tidak berstatus Normal.',
            'expired_dus' => 'dus bebas reservasi kedaluwarsa sehingga tidak boleh dialokasikan.',
            'blocked_dus' => 'dus memenuhi syarat dasar tetapi terhalang tumpukan, tanpa lokasi, atau lokasi tidak dapat digunakan.',
            'fifo_deferred_dus' => 'dus pada kelompok lebih baru ditahan sampai kelompok tertua dapat diselesaikan.',
        ] as $key => $message) {
            if ($d[$key] > 0) {
                $parts[] = "{$d[$key]} {$message}";
            }
        }
        if ($d['excess_reserved_dus'] > 0) {
            $parts[] = "Anomali: reservasi melebihi saldo sebesar {$d['excess_reserved_dus']} dus. Hubungi admin; saldo bebas ditampilkan minimum 0.";
        }
        if ($line['fifo_warning']) {
            $parts[] = $line['fifo_warning'];
        }

        return implode(' ', $parts);
    }
}
