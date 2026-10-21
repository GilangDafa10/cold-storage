<?php

namespace App\Filament\Resources\InboundOrderResource\RelationManagers;

use App\CageStatus;
use App\Filament\Resources\CageResource;
use App\Filament\Resources\InboundOrderResource\Pages\ListInboundOrders;
use App\Filament\Support\InboundCageForm;
use App\Models\Cage;
use App\Services\BarcodeService;
use App\Services\CreateInboundCage;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\MaxWidth;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * Review #1 T-2 (2026-08-31): "Formnya berisi 7 field... Belum ada daftar
 * cage" -- dari edit Inbound Order, sebelum ini tidak ada cara melihat
 * cage apa saja yang sudah dibuat untuk order ini, apalagi cetak ulang
 * labelnya, tanpa pindah ke Laporan Inbound/Stock by Location dulu.
 * Cage baru dibuat langsung dari workspace Inbound Order agar admin dapat
 * menyelesaikan satu container tanpa berpindah menu.
 */
class CagesRelationManager extends RelationManager
{
    protected static bool $isLazy = false;

    public bool $inDrawer = false;

    protected static string $relationship = 'cages';

    protected static ?string $title = 'Hasil Penimbangan';

    public function table(Table $table): Table
    {
        $actions = [
            Tables\Actions\ViewAction::make('recordDetails')
                ->label('Detail')
                ->icon('heroicon-o-eye')
                ->url(null)
                ->slideOver()->modalWidth('2xl')->stickyModalHeader()->stickyModalFooter()
                ->extraModalWindowAttributes(['class' => 'wms-inbound-detail-drawer wms-inbound-cage-detail-drawer'])
                ->modalHeading(fn (Cage $record): string => 'Detail Cage '.$record->cage_id)
                ->modalSubmitAction(false)->modalCancelAction(fn ($action) => $action->label('Kembali ke order'))
                ->infolist(fn (Infolist $infolist): Infolist => CageResource::infolist($infolist, linkInbound: ! $this->inDrawer)),
            // Revisi P0 Item 1 (2026-09-22): mengarah ke label
            // CageAsset (aset permanen) -- reprint tag rusak/hilang,
            // bukan lagi cetak rutin per-inbound.
            Tables\Actions\Action::make('cetakLabel')
                ->label('Cetak Label')
                ->icon('heroicon-o-printer')
                ->visible(fn (Cage $record) => $record->cage_asset_id !== null)
                ->url($this->inDrawer ? null : fn (Cage $record) => route('cage-assets.label', $record->cage_asset_id))
                ->openUrlInNewTab(! $this->inDrawer)
                ->slideOver()->modalWidth('2xl')->stickyModalHeader()->stickyModalFooter()
                ->extraModalWindowAttributes(['class' => 'wms-inbound-detail-drawer wms-inbound-document-drawer'])
                ->modalHeading('Label Cage')->modalSubmitAction(false)->modalCancelActionLabel('Kembali ke order')
                ->modalContent(fn (Cage $record) => view('filament.inbound.document-preview', [
                    'documentUrl' => route('cage-assets.label', $record->cage_asset_id),
                    'documentTitle' => 'Label Cage '.$record->cage_id,
                    'documentHtml' => view('pdf.label-cage-asset', [
                        'assets' => collect([$record->cageAsset->load('palletType')]),
                        'barcodeDataUri' => fn ($asset) => app(BarcodeService::class)->toSvgDataUri($asset->barcode),
                    ])->render(),
                ])),
        ];

        $table = $table
            ->recordTitleAttribute('cage_id')
            ->description(function (): string {
                $cages = $this->getOwnerRecord()->cages()->withInboundWeight()->get();

                return 'Total penimbangan: '.$cages->count().' cage · '.$cages->sum('jumlah_dus_awal').' dus · '
                    .number_format($cages->sum('inbound_net_kg'), 2, ',', '.').' kg bersih masuk.';
            })
            ->modifyQueryUsing(fn ($query) => $query->withInboundWeight()->with('cageAsset'))
            ->columns([
                Tables\Columns\TextColumn::make('cage_id')
                    ->label('Cage ID')
                    ->fontFamily('mono'),
                Tables\Columns\TextColumn::make('product.kode')
                    ->label('SKU'),
                Tables\Columns\TextColumn::make('jumlah_dus_awal')
                    ->label('Dus Masuk')->numeric(),
                Tables\Columns\TextColumn::make('inbound_gross_kg')
                    ->label('Kotor (kg)')->numeric(2),
                Tables\Columns\TextColumn::make('tare_kg')
                    ->label('Tare (kg)')->numeric(2),
                Tables\Columns\TextColumn::make('inbound_net_kg')
                    ->label('Bersih Masuk (kg)')->numeric(2),
                Tables\Columns\TextColumn::make('lot_no')
                    ->label('Nomor Lot')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('location.kode')
                    ->label('Lokasi')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('jumlah_dus_sisa')
                    ->label('Dus Sisa')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->numeric(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (CageStatus $state) => $state->label())
                    ->color(fn (CageStatus $state) => match ($state) {
                        CageStatus::PENDING => 'gray',
                        CageStatus::STORED => 'success',
                        CageStatus::PARTIAL, CageStatus::PICKED => 'warning',
                        CageStatus::OUT => 'danger',
                    }),
            ])
            ->headerActions([
                Tables\Actions\Action::make('tambahCage')
                    ->label('Tambah Cage')
                    ->icon('heroicon-o-plus')
                    ->color('primary')
                    ->slideOver()
                    ->modalWidth(MaxWidth::TwoExtraLarge)
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->extraModalWindowAttributes(['class' => 'wms-inbound-cage-drawer'])
                    ->modalHeading('Tambah Cage')
                    ->modalDescription(fn (): string => 'Inbound Order '.$this->getOwnerRecord()->no)
                    ->modalSubmitActionLabel('Simpan Cage')
                    ->form(fn (): array => InboundCageForm::schema($this->getOwnerRecord()))
                    ->fillForm(fn (): array => [
                        'pricing_type_id' => $this->getOwnerRecord()->customer?->default_pricing_type_id,
                        'stock_status' => 'Normal',
                    ])
                    ->action(function (array $data): void {
                        $cage = app(CreateInboundCage::class)->handle($this->getOwnerRecord(), $data);

                        Notification::make()
                            ->success()
                            ->title('Cage berhasil dibuat')
                            ->body("Cage {$cage->cageAsset->kode} siap dilanjutkan ke Konfirmasi Peletakan.")
                            ->send();
                        $this->dispatch('inbound-cages-updated')->to(ListInboundOrders::class);
                    }),
            ])
            ->actions($this->inDrawer ? [] : $actions)
            ->bulkActions([]);

        if ($this->inDrawer) {
            $table->heading('')->description(null)
                ->paginated(fn (): bool => $this->getOwnerRecord()->cages()->count() > 10)
                ->columns([
                    Tables\Columns\TextColumn::make('cage_id')->label('Cage / SKU')->fontFamily('mono')
                        ->description(fn (Cage $record): string => ($record->product?->kode ?? '—').' · '.$record->jumlah_dus_awal.' dus'),
                    Tables\Columns\TextColumn::make('location.kode')->label('Lokasi')->placeholder('—'),
                    Tables\Columns\TextColumn::make('status')->label('Status')->badge()
                        ->formatStateUsing(fn (CageStatus $state): string => $state->label())
                        ->color(fn (CageStatus $state): string => match ($state) {
                            CageStatus::STORED => 'success',
                            CageStatus::PARTIAL, CageStatus::PICKED => 'warning',
                            CageStatus::OUT => 'danger',
                            default => 'gray',
                        }),
                ]);
            $actions[0]->extraModalFooterActions([$actions[1]]);
            $table->recordOnlyActions($actions)->recordUrl(null)->recordAction('recordDetails');
        }

        return $table;
    }
}
