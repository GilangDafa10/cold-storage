<?php

namespace App\Filament\Resources\InboundOrderResource\RelationManagers;

use App\CageStatus;
use App\Models\Cage;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * Review #1 T-2 (2026-08-31): "Formnya berisi 7 field... Belum ada daftar
 * cage" -- dari edit Inbound Order, sebelum ini tidak ada cara melihat
 * cage apa saja yang sudah dibuat untuk order ini, apalagi cetak ulang
 * labelnya, tanpa pindah ke Laporan Inbound/Stock by Location dulu.
 * Read-only (cage cuma dibuat lewat Penimbangan, bukan dari sini).
 */
class CagesRelationManager extends RelationManager
{
    protected static string $relationship = 'cages';

    protected static ?string $title = 'Cage';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('cage_id')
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
            ->headerActions([])
            ->actions([
                Tables\Actions\Action::make('lihatDetail')
                    ->label('Detail')
                    ->icon('heroicon-o-eye')
                    ->url(fn (Cage $record) => \App\Filament\Resources\CageResource::getUrl('view', ['record' => $record])),
                Tables\Actions\Action::make('cetakLabel')
                    ->label('Cetak Label')
                    ->icon('heroicon-o-printer')
                    ->url(fn (Cage $record) => route('cages.label', $record))
                    ->openUrlInNewTab(),
            ])
            ->bulkActions([]);
    }
}
