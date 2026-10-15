<?php

namespace App\Filament\Resources\CageResource\RelationManagers;

use App\Models\StockMovement;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * Riwayat movement (masuk/keluar) cage ini — bagian dari T-2 "lihat
 * riwayatnya" di halaman detail Cage. Read-only (tidak ada create/edit di
 * sini, stock_movements cuma ditulis lewat Penimbangan/PartialPickService,
 * lihat kontrak §5/§7).
 */
class StockMovementsRelationManager extends RelationManager
{
    protected static string $relationship = 'stockMovements';

    protected static ?string $title = 'Riwayat Pergerakan';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Riwayat pergerakan stok')
            ->description('Transaksi masuk dan keluar pada siklus isi cage ini, sesuai tanggal pencatatan stok.')
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'inboundReference', 'pickReference.outboundOrder']))
            ->emptyStateHeading('Belum ada pergerakan tercatat')
            ->emptyStateDescription('Riwayat akan tampil setelah transaksi stok dicatat melalui proses operasional.')
            ->emptyStateIcon('heroicon-o-arrows-right-left')
            ->recordTitleAttribute('id')
            ->columns([
                Tables\Columns\TextColumn::make('tanggal')
                    ->label('Tanggal')
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('tipe')
                    ->badge()
                    ->color(fn (string $state) => $state === 'IN' ? 'success' : 'danger')
                    ->formatStateUsing(fn (string $state) => $state === 'IN' ? 'Masuk' : 'Keluar'),
                Tables\Columns\TextColumn::make('dus')
                    ->label('Jumlah Dus')
                    ->numeric()->alignEnd(),
                // Review 3 S3 -- 2 desimal eksplisit (lihat AppServiceProvider::boot()).
                Tables\Columns\TextColumn::make('net_kg')
                    ->label('Berat (kg)')
                    ->numeric(2)->alignEnd(),
                Tables\Columns\TextColumn::make('referensi')
                    ->label('Referensi')
                    ->wrap()
                    ->state(fn (StockMovement $record) => $record->referenceLabel() ?? '-'),
                Tables\Columns\TextColumn::make('user.name')
                    ->label('Pengguna')
                    ->wrap()
                    ->placeholder('—'),
            ])
            ->defaultSort('tanggal', 'desc')
            ->headerActions([])
            ->actions([])
            ->bulkActions([]);
    }
}
