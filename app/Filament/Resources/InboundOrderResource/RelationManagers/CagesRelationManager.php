<?php

namespace App\Filament\Resources\InboundOrderResource\RelationManagers;

use App\CageStatus;
use App\Filament\Resources\CageResource;
use App\Filament\Support\InboundCageForm;
use App\Models\Cage;
use App\Services\CreateInboundCage;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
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
    protected static string $relationship = 'cages';

    protected static ?string $title = 'Cage';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('cage_id')
            ->modifyQueryUsing(fn ($query) => $query->with('cageAsset'))
            ->columns([
                Tables\Columns\TextColumn::make('cage_id')
                    ->label('Cage ID')
                    ->fontFamily('mono'),
                Tables\Columns\TextColumn::make('product.kode')
                    ->label('SKU'),
                Tables\Columns\TextColumn::make('lot_no')
                    ->label('Lot Number'),
                Tables\Columns\TextColumn::make('location.kode')
                    ->label('Lokasi')
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('jumlah_dus_sisa')
                    ->label('Dus Sisa')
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
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('lihatDetail')
                    ->label('Detail')
                    ->icon('heroicon-o-eye')
                    ->url(fn (Cage $record) => CageResource::getUrl('view', ['record' => $record])),
                // Revisi P0 Item 1 (2026-09-22): mengarah ke label
                // CageAsset (aset permanen) -- reprint tag rusak/hilang,
                // bukan lagi cetak rutin per-inbound.
                Tables\Actions\Action::make('cetakLabel')
                    ->label('Cetak Label')
                    ->icon('heroicon-o-printer')
                    ->visible(fn (Cage $record) => $record->cage_asset_id !== null)
                    ->url(fn (Cage $record) => route('cage-assets.label', $record->cage_asset_id))
                    ->openUrlInNewTab(),
            ])
            ->bulkActions([]);
    }
}
