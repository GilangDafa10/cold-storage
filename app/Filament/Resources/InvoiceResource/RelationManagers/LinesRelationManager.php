<?php

namespace App\Filament\Resources\InvoiceResource\RelationManagers;

use App\Filament\Concerns\InteractsWithInvoicingTable;
use App\Filament\Exports\InvoiceLineExporter;
use App\Filament\Resources\CageResource;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Services\StockReservationService;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;

/**
 * Baris tagihan invoice — sebagian besar dibuat otomatis oleh
 * InvoiceGenerationService (sewa periode/kg-hari/handling, prd.md §5.6),
 * hanya Supervisor boleh menyesuaikan baris manual (biaya lain-lain, bongkar muat)
 * di sini. Diskon PUNYA field-nya sendiri di level invoice sekarang
 * (Review 2 O9, 2026-09-07) — komentar lama yang bilang "diskon = baris
 * manual bernilai negatif" sudah tidak akurat, diperbaiki di sini.
 */
class LinesRelationManager extends RelationManager
{
    use InteractsWithInvoicingTable;

    protected static string $view = 'filament.invoices.lines-relation-manager';

    protected static bool $isLazy = false;

    protected bool $deletingConfirmedCharge = false;

    public bool $fullTable = false;

    protected static string $relationship = 'lines';

    protected static ?string $title = 'Baris Tagihan';

    public function form(Form $form): Form
    {
        return $form
            ->columns(['default' => 1, 'md' => 2])
            ->schema([
                Forms\Components\TextInput::make('deskripsi')
                    ->label('Deskripsi')
                    ->columnSpanFull()
                    ->required()
                    ->maxLength(255),
                Forms\Components\TextInput::make('qty')
                    ->label('Qty')
                    ->numeric()
                    ->required()
                    ->default(1),
                Forms\Components\TextInput::make('satuan')
                    ->label('Satuan')
                    ->required()
                    ->default('item'),
                Forms\Components\TextInput::make('tarif')
                    ->label('Tarif (Rp)')
                    ->numeric()
                    ->prefix('Rp')
                    ->required(),
                Forms\Components\TextInput::make('jumlah')
                    ->label('Jumlah baris (Rp)')
                    ->helperText('Nilai akhir baris; dapat negatif untuk penyesuaian. Diskon invoice diatur terpisah pada Ringkasan tagihan.')
                    ->numeric()
                    ->prefix('Rp')
                    ->required(),
            ]);
    }

    public function table(Table $table): Table
    {
        $table
            ->recordTitleAttribute('deskripsi')
            ->emptyStateHeading('Belum ada baris tagihan')
            ->emptyStateDescription('Baris dibuat saat generate invoice. Tambahkan baris manual hanya untuk layanan atau penyesuaian yang diperlukan.')
            ->emptyState(fn () => $this->fullTable ? view('filament.invoices.charge-empty-state', [
                'columns' => $this->getTable()->getVisibleColumns(),
                'showActions' => $this->canAdjustCharges(),
                'searching' => filled($this->tableSearch) || collect($this->tableFilters)->flatten()->contains(fn ($value) => filled($value)),
            ]) : null)
            ->heading(null)
            ->description(fn () => $this->isInvoiceDraft() ? 'Baris otomatis menyimpan riwayat tagihan. Koreksi nominal atau tambahkan penyesuaian; baris otomatis tidak dapat dihapus.' : 'Invoice Terbit/Lunas — baris terkunci.')
            ->withoutRecordDrawer()
            ->contentGrid($this->fullTable ? null : ['default' => 1])
            ->paginated($this->fullTable ? [25, 50, 100] : false)
            ->searchPlaceholder('Cari cage atau layanan')
            ->searchable($this->fullTable ? false : null)
            ->modifyQueryUsing(fn ($query) => $query->with(['pricingType', 'cage.cageAsset', 'billingPeriod.cage.cageAsset', 'stockMovement.cage.cageAsset', 'handlingStockMovement.cage.cageAsset']))
            ->columns($this->fullTable ? [
                Tables\Columns\TextColumn::make('cage')->label('Cage')->state(fn (InvoiceLine $record) => $record->sourceCage()?->cage_id ?? $record->pallet_no)->placeholder('—')->color('primary')->weight('semibold'),
                Tables\Columns\TextColumn::make('layanan')->label('Layanan')->state(fn (InvoiceLine $record) => $record->serviceName()),
                Tables\Columns\TextColumn::make('deskripsi')->label('Deskripsi')->wrap()
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                        ->where('deskripsi', 'like', '%'.$search.'%')->orWhere('pallet_no', 'like', '%'.$search.'%')
                        ->orWhere('referensi', 'like', '%'.$search.'%')->orWhere('code', 'like', '%'.$search.'%')
                        ->orWhereHas('pricingType', fn (Builder $query) => $query->where('nama', 'like', '%'.$search.'%')))),
                Tables\Columns\TextColumn::make('referensi')->label('Referensi')->placeholder('—'),
                Tables\Columns\TextColumn::make('tanggal')->label('Tanggal Transaksi')->date('d/m/Y')->placeholder('—'),
                Tables\Columns\TextColumn::make('periode_awal')->label('Periode awal')->date('d/m/Y')->placeholder('—'),
                Tables\Columns\TextColumn::make('periode_akhir')->label('Periode akhir')->date('d/m/Y')->placeholder('—'),
                Tables\Columns\TextColumn::make('hari')->label('Hari tagihan')->suffix(' hari')->placeholder('—'),
                Tables\Columns\TextColumn::make('qty')->label('Qty')->numeric(2),
                Tables\Columns\TextColumn::make('satuan')->label('Satuan'),
                Tables\Columns\TextColumn::make('kg')->label('Berat Tagihan (kg)')->numeric(2)->placeholder('—'),
                Tables\Columns\TextColumn::make('lokasi')->label('Lokasi Saat Tagihan')->placeholder('—'),
                Tables\Columns\TextColumn::make('tipe')->label('Tipe')->placeholder('—'),
                Tables\Columns\TextColumn::make('uom')->label('UOM')->placeholder('—'),
                Tables\Columns\TextColumn::make('code')->label('Code')->placeholder('—'),
                Tables\Columns\TextColumn::make('basis')->label('Basis')->formatStateUsing(fn ($state) => match ($state) {
                    'period_based' => 'Month', 'per_event_per_day' => 'Day', 'transaction' => 'Transaction', default => $state,
                })->badge()->color(fn ($state) => match ($state) {
                    'period_based' => 'success', 'per_event_per_day' => 'info', 'transaction' => 'warning', default => 'gray',
                })->placeholder('—'),
                Tables\Columns\TextColumn::make('manual')->label('Sumber Baris')->formatStateUsing(fn ($state) => $state ? 'Manual' : 'Otomatis'),
                Tables\Columns\TextColumn::make('tarif')->label('Tarif')->formatStateUsing(fn ($state) => 'Rp '.number_format($state, 0, ',', '.')),
                Tables\Columns\TextColumn::make('jumlah')->label('Jumlah')->weight('semibold')->color(fn ($state) => $state < 0 ? 'danger' : 'primary')->formatStateUsing(fn ($state) => 'Rp '.number_format($state, 0, ',', '.')),
            ] : [
                Tables\Columns\Layout\Stack::make([
                    Tables\Columns\ViewColumn::make('deskripsi')->view('filament.invoices.line-card'),
                ]),
            ])
            ->headerActions([
                // Billing C2 (KB9): Excel per baris, 14 kolom spek 9.6 (aman untuk semua status).
                Tables\Actions\ExportAction::make('exportExcel')
                    ->label($this->fullTable ? 'Eksport' : 'Export Excel')
                    ->color('gray')
                    ->modalHeading('Export Baris Tagihan')
                    ->modalDescription('Unduh rincian qty, periode, tarif, dan nominal baris pada invoice ini.')
                    ->stickyModalHeader()
                    ->icon('heroicon-o-table-cells')
                    ->exporter(InvoiceLineExporter::class),
                Tables\Actions\CreateAction::make()
                    ->databaseTransaction()
                    ->label('Baris Manual')->icon('heroicon-o-plus')
                    ->modalHeading('Tambah Baris Manual')
                    ->extraModalWindowAttributes(['class' => 'kent-compact-form'], merge: true)
                    ->modalWidth('2xl')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    // Billing C2: baris manual ditandai (kolom terstruktur lain kosong).
                    ->mutateFormDataUsing(fn (array $data) => [...$data, 'manual' => true, 'jenis_baris' => 'manual'])
                    ->using(fn (array $data) => $this->withLockedDraft(fn () => $this->getOwnerRecord()->lines()->create($data)))
                    ->visible(fn () => $this->canAdjustCharges())
                    ->before(function () {
                        Gate::authorize('create', InvoiceLine::class);
                        abort_unless($this->isInvoiceDraft(), 403);
                    })
                    ->after(fn () => $this->recalculate()),
            ])
            ->actions([
                ...($this->fullTable ? [Tables\Actions\Action::make('lihatCage')->label('Detail cage')->icon('heroicon-o-cube')->color('primary')
                    ->disabled(fn (InvoiceLine $record) => $record->sourceCage() === null)
                    ->action(function (InvoiceLine $record): void {
                        $cage = $record->sourceCage();
                        abort_unless($cage && CageResource::canView($cage), 403);
                        $this->dispatch('open-record-drawer', kind: 'cage', id: $cage->id);
                    })] : []),
                Tables\Actions\EditAction::make()
                    ->databaseTransaction()
                    ->label($this->fullTable ? 'Ubah baris' : __('filament-actions::edit.single.label'))->icon('heroicon-o-pencil-square')->iconButton($this->fullTable)
                    ->extraAttributes(['class' => $this->fullTable ? 'kent-charge-line-action' : ''])
                    ->modalHeading('Edit baris tagihan')
                    ->extraModalWindowAttributes(['class' => 'kent-compact-form'], merge: true)
                    ->modalWidth('2xl')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->visible(fn () => $this->canAdjustCharges())
                    ->before(fn (InvoiceLine $record) => Gate::authorize('update', $record))
                    ->using(fn (InvoiceLine $record, array $data) => $this->withLockedDraft(function () use ($record, $data) {
                        $line = $this->getOwnerRecord()->lines()->lockForUpdate()->findOrFail($record->id);
                        Gate::authorize('update', $line);
                        $line->update($data);

                        return $line;
                    }))
                    ->after(fn () => $this->recalculate()),
                Tables\Actions\DeleteAction::make()
                    ->databaseTransaction()
                    ->label($this->fullTable ? 'Hapus baris' : __('filament-actions::delete.single.label'))->icon('heroicon-o-trash')->iconButton($this->fullTable)
                    ->extraAttributes(['class' => $this->fullTable ? 'kent-charge-line-action' : ''])
                    ->alpineClickHandler($this->fullTable ? fn (InvoiceLine $record) => '$dispatch("confirm-invoice-line-delete", '.json_encode([
                        'component' => $this->getId(),
                        'recordId' => $record->getKey(),
                        'title' => $record->deskripsi,
                    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT).')' : null)
                    ->modalHidden(fn () => $this->deletingConfirmedCharge)
                    ->visible(fn (InvoiceLine $record) => $this->canAdjustCharges() && ! $record->hasBillingSource())
                    ->before(fn (InvoiceLine $record) => Gate::authorize('delete', $record))
                    ->using(fn (InvoiceLine $record) => $this->withLockedDraft(function () use ($record) {
                        $line = $this->getOwnerRecord()->lines()->lockForUpdate()->findOrFail($record->id);
                        Gate::authorize('delete', $line);

                        return $line->delete();
                    }))
                    ->after(fn () => $this->recalculate()),
            ])
            ->bulkActions($this->fullTable ? [] : [
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->databaseTransaction()
                        ->action(function (Collection $records, $action): void {
                            $this->withLockedDraft(function () use ($records): void {
                                foreach ($records as $record) {
                                    $line = $this->getOwnerRecord()->lines()->lockForUpdate()->findOrFail($record->id);
                                    Gate::authorize('delete', $line);
                                    $line->delete();
                                }
                            });
                            $action->success();
                        })
                        ->visible(fn () => $this->canAdjustCharges())
                        ->before(function (Collection $records) {
                            foreach ($records as $record) {
                                Gate::authorize('delete', $record);
                            }
                        })
                        ->after(fn () => $this->recalculate()),
                ])->visible(fn () => $this->canAdjustCharges()),
            ]);

        if ($this->fullTable) {
            $table->inlineFilters()->filters($this->chargeFilters());
            $this->invoicingTable($table);
        }

        return $table;
    }

    protected function chargeFilters(): array
    {
        $filters = [
            Tables\Filters\SelectFilter::make('service')->label('Layanan')->placeholder('Semua layanan')
                ->options(fn () => $this->getOwnerRecord()->lines()
                    ->select(['pricing_type_id', 'jenis_baris', 'manual'])->distinct()->with('pricingType')->get()
                    ->mapWithKeys(fn (InvoiceLine $line) => [$line->serviceFilterKey() => $line->serviceName()])
                    ->sort()->all())
                ->modifyFormFieldUsing(fn (Forms\Components\Select $field) => $field->hiddenLabel()->native()
                    ->extraInputAttributes(['aria-label' => 'Layanan']))
                ->query(function (Builder $query, array $data): Builder {
                    $value = $data['value'] ?? null;
                    if (! is_string($value) || $value === '') {
                        return $query;
                    }
                    if (str_starts_with($value, 'pricing:') && ctype_digit(substr($value, 8))) {
                        return $query->where('pricing_type_id', (int) substr($value, 8));
                    }
                    if ($value === 'manual') {
                        return $query->whereNull('pricing_type_id')->where('manual', true);
                    }
                    if (str_starts_with($value, 'kind:')) {
                        return $query->whereNull('pricing_type_id')->where('manual', false)->where('jenis_baris', substr($value, 5));
                    }
                    if ($value === 'other') {
                        return $query->whereNull('pricing_type_id')->where('manual', false)
                            ->where(fn (Builder $query) => $query->whereNull('jenis_baris')->orWhere('jenis_baris', ''));
                    }

                    return $query->whereRaw('1 = 0');
                }),
        ];

        $filters[] = Tables\Filters\Filter::make('hari')
            ->form([Forms\Components\TextInput::make('value')->label('Hari tagihan')->hiddenLabel()->placeholder('Hari tagihan')
                ->numeric()->minValue(0)->step(1)->live(debounce: 350)->extraInputAttributes(['aria-label' => 'Hari tagihan'])])
            ->query(function (Builder $query, array $data): Builder {
                $value = $data['value'] ?? null;
                if (! filled($value)) {
                    return $query;
                }

                return filter_var($value, FILTER_VALIDATE_INT) !== false && (int) $value >= 0
                    ? $query->where('hari', (int) $value)
                    : $query->whereRaw('1 = 0');
            });

        foreach (['periode_awal' => ['Periode awal', '>='], 'periode_akhir' => ['Periode akhir', '<=']] as $column => [$label, $operator]) {
            $filters[] = Tables\Filters\Filter::make($column)
                ->form([Forms\Components\DatePicker::make('value')->label($label)->hiddenLabel()->placeholder($label)
                    ->native(false)->closeOnDateSelection()->displayFormat('d/m/Y')->live()->extraInputAttributes(['aria-label' => $label])])
                ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                    fn (Builder $query, $value) => $query->whereDate($column, $operator, $value)));
        }

        return $filters;
    }

    public function usesInlinePeriodCalendar(): bool
    {
        return $this->fullTable;
    }

    /** The browser already obtained confirmation; reuse the authorized native delete and recalculation. */
    public function deleteConfirmedCharge(int $recordId): void
    {
        abort_unless($this->fullTable && $this->canAdjustCharges(), 403);
        $record = $this->getOwnerRecord()->lines()->find($recordId);
        abort_unless($record, 404);
        Gate::authorize('delete', $record);

        $this->deletingConfirmedCharge = true;
        try {
            $this->mountTableAction('delete', (string) $record->getKey());
        } finally {
            $this->deletingConfirmedCharge = false;
        }
    }

    #[On('invoice-charge-action')]
    public function openChargeAction(int $invoiceId, string $actionName): void
    {
        if (! $this->fullTable || $invoiceId !== $this->getOwnerRecord()->getKey()) {
            return;
        }

        Gate::authorize('view', $this->getOwnerRecord());
        abort_unless(in_array($actionName, ['exportExcel', 'create'], true), 403);
        abort_if($actionName === 'create' && ! $this->canAdjustCharges(), 403);
        $this->mountTableAction($actionName);
    }

    protected function withLockedDraft(Closure $operation): mixed
    {
        return app(StockReservationService::class)->run($this->getOwnerRecord()->customer_id, function () use ($operation) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($this->getOwnerRecord()->id);
            abort_unless($invoice->isDraft() && (auth()->user()?->role?->canAdjustInvoiceCharges() ?? false), 403);
            $this->ownerRecord = $invoice;

            return $operation();
        });
    }

    protected function isInvoiceDraft(): bool
    {
        /** @var Invoice $invoice */
        $invoice = $this->getOwnerRecord();

        return $invoice->fresh()?->isDraft() ?? false;
    }

    protected function canAdjustCharges(): bool
    {
        return (auth()->user()?->role?->canAdjustInvoiceCharges() ?? false) && $this->isInvoiceDraft();
    }

    protected function recalculate(): void
    {
        /** @var Invoice $invoice */
        $invoice = $this->getOwnerRecord();
        try {
            $invoice->recalculateTotals();
        } catch (ValidationException $error) {
            $message = implode(' ', Arr::flatten($error->errors()));
            Notification::make()->title('Nominal invoice tidak valid')->body($message)->warning()->send();
            $form = $this->getMountedTableActionForm();
            throw ValidationException::withMessages([($form?->getStatePath() ?? 'data').'.jumlah' => $message]);
        }
        $this->dispatch('invoice-lines-updated', invoiceId: $invoice->getKey());
    }

    #[On('invoice-status-updated')]
    public function refreshInvoiceLock(int $invoiceId): void
    {
        if ($invoiceId === $this->getOwnerRecord()->getKey()) {
            $this->ownerRecord = $this->getOwnerRecord()->fresh();
        }
    }
}
