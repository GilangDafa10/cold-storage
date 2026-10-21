<?php

namespace App\Filament\Resources\InvoiceResource\RelationManagers;

use App\Filament\Exports\InvoiceLineExporter;
use App\Filament\Resources\CageResource;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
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
    protected static bool $isLazy = false;

    protected static string $relationship = 'lines';

    protected static ?string $title = 'Baris Tagihan';

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Rincian baris')
                    ->columnSpanFull()
                    ->description('Jelaskan layanan atau penyesuaian yang ditagihkan.')
                    ->schema([
                        Forms\Components\TextInput::make('deskripsi')
                            ->label('Deskripsi')
                            ->required()
                            ->maxLength(255),
                    ]),
                Forms\Components\Section::make('Jumlah & nominal')
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'md' => 2])
                    ->description('Isi qty, tarif, dan nilai akhir baris sesuai perhitungan tagihan.')
                    ->schema([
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
                    ]),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('deskripsi')
            ->emptyStateHeading('Belum ada baris tagihan')
            ->emptyStateDescription('Baris dibuat saat generate invoice. Tambahkan baris manual hanya untuk layanan atau penyesuaian yang diperlukan.')
            ->columns([
                Tables\Columns\TextColumn::make('deskripsi')
                    ->wrap(),
                // Review 2 Y11 (2026-09-07): "kalau customer protes tagihan,
                // admin tidak bisa menelusuri dari invoice ke data
                // sumbernya" -- kolom ini yang menutupnya, link langsung ke
                // detail cage (CageResource::view). Placeholder "—" untuk
                // baris manual (memang tidak punya sumber cage).
                Tables\Columns\TextColumn::make('cage')
                    ->label('Cage')
                    ->state(fn (InvoiceLine $record) => $record->sourceCage()?->cage_id)
                    ->action(function (InvoiceLine $record): void {
                        if ($cage = $record->sourceCage()) {
                            $this->dispatch('open-record-drawer', kind: 'cage', id: $cage->id);
                        }
                    })
                    ->placeholder('—')
                    ->fontFamily('mono'),
                // Review 3 S3 -- 2 desimal eksplisit (lihat AppServiceProvider::boot()).
                Tables\Columns\TextColumn::make('qty')
                    ->label('Qty')
                    ->numeric(2),
                Tables\Columns\TextColumn::make('hari')->label('Hari')->numeric()->placeholder('—'),
                Tables\Columns\TextColumn::make('periode_awal')->label('Periode Awal')->date('d/m/Y')->placeholder('—')->toggleable(),
                Tables\Columns\TextColumn::make('periode_akhir')->label('Periode Akhir')->date('d/m/Y')->placeholder('—')->toggleable(),
                Tables\Columns\TextColumn::make('satuan'),
                Tables\Columns\TextColumn::make('tarif')
                    ->label('Tarif')
                    ->alignEnd()
                    ->formatStateUsing(fn ($state) => 'Rp '.number_format($state, 0, ',', '.')),
                Tables\Columns\TextColumn::make('jumlah')
                    ->label('Jumlah')
                    ->alignEnd()
                    ->weight('semibold')
                    ->formatStateUsing(fn ($state) => 'Rp '.number_format($state, 0, ',', '.'))
                    ->color(fn ($state) => $state < 0 ? 'danger' : null),
            ])
            // Revisi C1: baris hanya bisa ditambah/diubah/dihapus saat invoice
            // Draft. Action yang tidak visible ditolak Filament walau dipanggil
            // langsung lewat request.
            ->description(fn () => $this->isInvoiceDraft()
                ? 'Periksa cage sumber, qty, hari/periode, dan tarif. Penyesuaian baris tagihan hanya oleh Supervisor.'
                : 'Invoice sudah Terbit/Lunas — baris terkunci. Buka kembali ke Draft (Supervisor) untuk mengubah.')
            ->headerActions([
                // Billing C2 (KB9): Excel per baris, 14 kolom spek 9.6 (aman untuk semua status).
                Tables\Actions\ExportAction::make('exportExcel')
                    ->label('Export Excel')
                    ->color('gray')
                    ->modalHeading('Export Baris Tagihan')
                    ->modalDescription('Unduh rincian qty, periode, tarif, dan nominal baris pada invoice ini.')
                    ->stickyModalHeader()
                    ->icon('heroicon-o-table-cells')
                    ->exporter(InvoiceLineExporter::class),
                Tables\Actions\CreateAction::make()
                    ->label('Tambah Baris Manual')
                    ->modalHeading('Tambah Baris Manual')
                    ->modalDescription('Baris manual ditambahkan ke invoice Draft dan langsung memperbarui total tagihan.')
                    ->modalWidth('2xl')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    // Billing C2: baris manual ditandai (kolom terstruktur lain kosong).
                    ->mutateFormDataUsing(fn (array $data) => [...$data, 'manual' => true, 'jenis_baris' => 'manual'])
                    ->visible(fn () => $this->canAdjustCharges())
                    ->before(function () {
                        Gate::authorize('create', InvoiceLine::class);
                        abort_unless($this->isInvoiceDraft(), 403);
                    })
                    ->after(fn () => $this->recalculate()),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->modalHeading('Edit baris tagihan')
                    ->modalWidth('2xl')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->visible(fn () => $this->canAdjustCharges())
                    ->before(fn (InvoiceLine $record) => Gate::authorize('update', $record))
                    ->after(fn () => $this->recalculate()),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn () => $this->canAdjustCharges())
                    ->before(fn (InvoiceLine $record) => Gate::authorize('delete', $record))
                    ->after(fn () => $this->recalculate()),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->visible(fn () => $this->canAdjustCharges())
                        ->before(function (Collection $records) {
                            foreach ($records as $record) {
                                Gate::authorize('delete', $record);
                            }
                        })
                        ->after(fn () => $this->recalculate()),
                ])->visible(fn () => $this->canAdjustCharges()),
            ]);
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
        $invoice->recalculateTotals();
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
