<?php

namespace App\Filament\Pages;

use App\Models\Cage;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Services\FifoGroupingService;
use App\Services\FifoService;
use App\Services\PdaPickService;
use App\Services\PickOverrideService;
use App\Services\StackAccessibilityService;
use App\Support\LocationCode;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

class PickList extends Page implements HasTable
{
    protected array $extraBodyAttributes = ['class' => 'wms-outbound-screen wms-inbound-screen'];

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

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    #[Url]
    public ?int $outboundOrderId = null;

    public string $orderSearch = '';

    public function getSubheading(): string
    {
        return 'Antrean alokasi dan pengambilan barang.';
    }

    public string $queueStage = 'all';

    public string $shippingDate = '';

    public const QUEUE_STAGES = [
        'all' => 'Semua', 'allocate' => 'Perlu Alokasi', 'ready' => 'Siap Diambil',
        'picking' => 'Sedang Diambil', 'done' => 'Selesai',
    ];

    private const STAGE_SQL = "CASE
        WHEN picks_count > 0 AND picked_count = picks_count AND unallocated_count = 0 THEN 'done'
        WHEN picked_count > 0 OR claimed_count > 0 THEN 'picking'
        WHEN picks_count = 0 OR unallocated_count > 0 THEN 'allocate'
        ELSE 'ready' END";

    /** Compare coverage per SKU line, using the same dus rounding as FifoService. */
    private function queueQuery(): Builder
    {
        // Aggregate once per order/line instead of repeating correlated subqueries
        // through every branch of the status CASE (expensive PostgreSQL JIT).
        $pickTotals = DB::table('picks')->select('outbound_id')
            ->selectRaw('COUNT(*) AS picks_count, COUNT(DISTINCT cage_id) AS cage_count')
            ->selectRaw('SUM(CASE WHEN picked_at IS NOT NULL THEN 1 ELSE 0 END) AS picked_count')
            ->selectRaw('SUM(CASE WHEN picked_at IS NULL AND pda_device_id IS NOT NULL THEN 1 ELSE 0 END) AS claimed_count')
            ->selectRaw('SUM(dus_rencana) AS planned_dus')->groupBy('outbound_id');
        $lineAllocations = DB::table('picks')->select('outbound_line_id')
            ->selectRaw('SUM(CASE WHEN dus_rencana IS NULL THEN CASE WHEN picked_at IS NULL THEN net_kg_rencana ELSE COALESCE(net_kg_keluar, 0) END ELSE CASE WHEN picked_at IS NULL THEN dus_rencana ELSE COALESCE(dus_aktual, 0) END END) AS allocated_dus')
            ->selectRaw('MAX(CASE WHEN net_kg_rencana IS NOT NULL THEN 1 ELSE 0 END) AS weight_mode')
            ->groupBy('outbound_line_id');
        $weight = "COALESCE(line_allocations.weight_mode, CASE WHEN queue_products.uom IN ('kg', 'ton') THEN 1 ELSE 0 END) = 1";
        $target = "CASE WHEN {$weight} THEN outbound_lines.qty_diminta * CASE WHEN outbound_lines.uom = 'ton' THEN 1000 ELSE 1 END ELSE CEIL(CASE outbound_lines.uom WHEN 'kg' THEN outbound_lines.qty_diminta * 1.0 / NULLIF(queue_products.berat_per_dus, 0) WHEN 'ton' THEN outbound_lines.qty_diminta * 1000.0 / NULLIF(queue_products.berat_per_dus, 0) ELSE outbound_lines.qty_diminta END) END";
        $lineTotals = DB::table('outbound_lines')
            ->leftJoin('products as queue_products', 'queue_products.id', '=', 'outbound_lines.product_id')
            ->leftJoinSub($lineAllocations, 'line_allocations', 'line_allocations.outbound_line_id', '=', 'outbound_lines.id')
            ->select('outbound_lines.outbound_id')
            ->selectRaw("COALESCE(SUM(CASE WHEN {$weight} THEN 0 ELSE {$target} END), 0) AS requested_dus")
            ->selectRaw("COALESCE(SUM(CASE WHEN {$weight} THEN {$target} ELSE 0 END), 0) AS requested_kg")
            ->selectRaw("SUM(CASE WHEN {$target} IS NULL OR COALESCE(line_allocations.allocated_dus, 0) < {$target} THEN 1 ELSE 0 END) AS unallocated_count")
            ->groupBy('outbound_lines.outbound_id');
        $base = OutboundOrder::query()->whereIn('status', ['draft', 'proses', 'selesai'])
            ->leftJoinSub($pickTotals, 'pick_totals', 'pick_totals.outbound_id', '=', 'outbound_orders.id')
            ->leftJoinSub($lineTotals, 'line_totals', 'line_totals.outbound_id', '=', 'outbound_orders.id')
            ->select('outbound_orders.*', 'pick_totals.planned_dus');
        foreach (['picks_count', 'picked_count', 'claimed_count', 'cage_count'] as $column) {
            $base->selectRaw("COALESCE(pick_totals.{$column}, 0) AS {$column}");
        }
        foreach (['requested_dus', 'requested_kg', 'unallocated_count'] as $column) {
            $base->selectRaw("COALESCE(line_totals.{$column}, 0) AS {$column}");
        }

        return OutboundOrder::query()->fromSub($base->toBase(), 'outbound_orders');
    }

    private function filteredQueueQuery(): Builder
    {
        return $this->queueQuery()
            ->when(trim($this->orderSearch) !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('no', 'like', '%'.trim($this->orderSearch).'%')
                ->orWhereHas('customer', fn (Builder $q) => $q->where('nama', 'like', '%'.trim($this->orderSearch).'%'))))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->shippingDate), fn (Builder $q) => $q->whereDate('tanggal', $this->shippingDate));
    }

    #[Computed]
    public function queueCounts(): array
    {
        $counts = $this->filteredQueueQuery()->selectRaw(self::STAGE_SQL.' AS queue_stage, COUNT(*) AS total')
            ->groupByRaw(self::STAGE_SQL)->pluck('total', 'queue_stage')->map(fn ($count) => (int) $count)->all();

        return array_merge(array_fill_keys(array_keys(self::QUEUE_STAGES), 0), $counts, ['all' => array_sum($counts)]);
    }

    #[Computed]
    public function queueOrders(): LengthAwarePaginator
    {
        return $this->filteredQueueQuery()->selectRaw('outbound_orders.*, '.self::STAGE_SQL.' AS queue_stage')
            ->when($this->queueStage !== 'all', fn (Builder $q) => $q->whereRaw('('.self::STAGE_SQL.') = ?', [$this->queueStage]))
            ->with('customer')->orderByDesc('tanggal')->orderByDesc('id')->paginate(10, ['*'], 'orderQueuePage');
    }

    #[Computed]
    public function selectedQueueOrder(): ?OutboundOrder
    {
        return $this->outboundOrderId ? $this->queueQuery()
            ->selectRaw('outbound_orders.*, '.self::STAGE_SQL.' AS queue_stage')->find($this->outboundOrderId) : null;
    }

    public function setQueueStage(string $stage): void
    {
        abort_unless(array_key_exists($stage, self::QUEUE_STAGES), 422);
        $this->queueStage = $stage;
        $this->resetPage('orderQueuePage');
        unset($this->queueOrders);
    }

    public function updatedOrderSearch(): void
    {
        $this->resetPage('orderQueuePage');
        unset($this->queueOrders, $this->queueCounts, $this->searchResults);
    }

    public function updatedShippingDate(): void
    {
        $this->validateOnly('shippingDate', ['shippingDate' => ['nullable', 'date_format:Y-m-d']]);
        $this->resetPage('orderQueuePage');
        unset($this->queueOrders, $this->queueCounts);
    }

    public function resetQueueFilters(): void
    {
        $this->orderSearch = '';
        $this->shippingDate = '';
        $this->resetValidation('shippingDate');
        $this->resetPage('orderQueuePage');
        unset($this->queueOrders, $this->queueCounts);
    }

    public function mount(): void
    {
        if (request()->routeIs(static::getRouteName())) {
            $this->redirect(OutboundWork::getUrl($this->outboundOrderId ? ['order' => $this->outboundOrderId] : []), navigate: true);

            return;
        }
        if ($this->outboundOrderId) {
            OutboundOrder::findOrFail($this->outboundOrderId);
        }
    }

    /** Counts cover the entire order, not just the visible table page. */
    #[Computed]
    public function allocationSummary(): array
    {
        if (! $this->outboundOrderId) {
            return ['dus' => 0, 'kg' => 0, 'pending' => 0, 'ready' => 0, 'out' => 0];
        }

        $summary = Pick::query()->where('outbound_id', $this->outboundOrderId)
            ->selectRaw('COUNT(*) as allocation_count, COALESCE(SUM(dus_rencana), 0) as planned_dus, COALESCE(SUM(net_kg_rencana), 0) as planned_kg')
            ->selectRaw('COALESCE(SUM(CASE WHEN picked_at IS NOT NULL THEN 1 ELSE 0 END), 0) as picked_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN gateout_at IS NOT NULL THEN 1 ELSE 0 END), 0) as out_count')
            ->first();

        return [
            'dus' => (int) $summary->planned_dus, 'kg' => (float) $summary->planned_kg,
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
        if ($orderId) {
            OutboundOrder::findOrFail($orderId);
        }
        $this->outboundOrderId = $orderId;
        $this->resetTable();
        unset($this->selectedQueueOrder);
        if ($orderId) {
            $this->dispatch('open-modal', id: 'pick-order-detail');
        }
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

        $totalShortage = collect($result['lines'])->sum(fn ($line) => ($line['shortage_dus'] ?? 0) + ($line['shortage_kg'] ?? 0));

        if ($totalShortage > 0) {
            Notification::make()
                ->title('Pick List dibuat, tetapi alokasi belum mencukupi')
                ->body(collect($result['lines'])->filter(fn (array $line) => ($line['shortage_dus'] ?? $line['shortage_kg'] ?? 0) > 0)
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
        unset($this->expiryAlternatives, $this->queueOrders, $this->queueCounts, $this->selectedQueueOrder);
        $this->resetTable();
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
                    ->action(fn (Pick $record, $livewire) => $livewire->dispatch('open-record-drawer', kind: 'cage', id: $record->cage_id)),
                Tables\Columns\TextColumn::make('cage.location.kode')->formatStateUsing(fn (?string $state) => LocationCode::html($state))
                    ->label('Lokasi'),
                Tables\Columns\TextColumn::make('dus_rencana')
                    ->label('Jumlah Rencana')
                    ->state(fn (Pick $record) => $record->plannedQuantity().' '.$record->quantityUnit()),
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
                        if ($record->isWeightOnly() && $record->net_kg_keluar === null) {
                            return number_format((float) $record->net_kg_rencana, 2).' kg';
                        }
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
                    ->modalDescription('Pastikan kondisi fisik sudah diperiksa. Tugas dengan cage yang sama dapat disiapkan kembali setelah laporan diselesaikan.')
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
                    ->visible(fn (Pick $record) => $record->picked_at === null && ! $record->room_prepared_at
                        && (! $record->fifo_buried_required || ! app(PickOverrideService::class)->requiresBuriedCage($record)))
                    ->form([
                        Forms\Components\Select::make('cage_id')
                            ->label('Ganti ke Cage')
                            ->options(function (Pick $record) {
                                $cages = app(PickOverrideService::class)->candidates($record)->get()
                                    ->filter(fn (Cage $cage) => $cage->available_quantity >= $record->plannedQuantity());
                                $accessibility = app(StackAccessibilityService::class);
                                $stacks = $accessibility->buildStacks($cages);
                                $groups = app(FifoGroupingService::class)->metadataFor($cages);

                                return $cages
                                    // Kebijakan B F01/F02: expired tidak boleh
                                    // dipilih, termasuk lewat override manual.
                                    ->mapWithKeys(function (Cage $c) use ($accessibility, $stacks, $record, $groups) {
                                        $expiryLabel = $c->expiry_date
                                            ? "expiry {$c->expiry_date->format('d/m/Y')}"
                                            : 'expiry tidak tercatat';

                                        $group = $groups[$c->id];
                                        $accessLabel = $accessibility->accessibilityLabel($c, $stacks);

                                        return [$c->id => "{$c->cage_id} ({$group['label']}, {$accessLabel}, tersedia {$c->available_quantity} {$record->quantityUnit()}, masuk {$c->tgl_masuk->format('d/m/Y')}, {$expiryLabel})"];
                                    });
                            })
                            ->helperText('Hanya cage belum kedaluwarsa yang dapat dipilih. Alasan override tidak membolehkan pengeluaran stok kedaluwarsa.')
                            ->required(),
                        Forms\Components\Textarea::make('alasan_override')
                            ->label('Alasan Override')
                            ->required()
                            ->minLength(5)->maxLength(1000)->helperText('Hanya Supervisor yang bisa memilih kelompok FIFO lebih baru atau melewati prioritas kedaluwarsa. Catat alasannya.'),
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
        if (($line['allocation_uom'] ?? 'dus') === 'kg') {
            return "SKU {$line['product_code']} kurang {$line['shortage_kg']} kg. Saldo {$d['physical_kg']} kg; bebas reservasi {$d['unreserved_kg']} kg. ".($line['fifo_warning'] ?? 'Periksa reservasi, kondisi, expiry dan akses tumpukan.');
        }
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
            'fifo_deferred_dus' => 'dus menunggu sampai cage yang diprioritaskan dapat diambil.',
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
