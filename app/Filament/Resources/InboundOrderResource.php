<?php

namespace App\Filament\Resources;

use App\Filament\Resources\InboundOrderResource\Pages;
use App\Filament\Resources\InboundOrderResource\RelationManagers;
use App\Filament\Support\GuardedDelete;
use App\Models\InboundOrder;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class InboundOrderResource extends Resource
{
    protected static ?string $model = InboundOrder::class;

    protected static ?string $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $navigationGroup = 'Inbound';

    protected static ?string $navigationLabel = 'Inbound Order';

    protected static ?string $modelLabel = 'Inbound Order';

    protected static ?string $pluralModelLabel = 'Inbound Order';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                // 'no' sengaja tidak ada di sini — auto-generate di
                // InboundOrder::booted() (format IN-YYMMDD-NNNN), bukan
                // input manual. Muncul lagi otomatis di form Edit karena
                // sudah terisi di record.
                Forms\Components\Select::make('customer_id')
                    ->label('Customer')
                    ->relationship('customer', 'nama')
                    ->searchable()
                    ->preload()
                    ->required(),
                Forms\Components\TextInput::make('supplier')
                    ->label('Supplier')
                    ->maxLength(255),
                Forms\Components\DatePicker::make('tanggal')
                    ->label('Tanggal')
                    ->required()
                    ->default(now()),
                Forms\Components\TextInput::make('container_no')
                    ->label('No. Container/Lot')
                    ->maxLength(255),
                Forms\Components\TextInput::make('asn_no')
                    ->label('No. ASN')
                    ->maxLength(255),
                Forms\Components\TextInput::make('estimasi_jumlah')
                    ->label('Estimasi Jumlah')
                    ->numeric()
                    ->minValue(0),
                Forms\Components\Select::make('status')
                    ->label('Status')
                    ->options([
                        'draft' => 'Draft',
                        'proses' => 'Proses',
                        'selesai' => 'Selesai',
                    ])
                    ->required()
                    ->default('draft'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('no')
                    ->label('No. Order')
                    ->weight('bold')
                    ->searchable(),
                Tables\Columns\TextColumn::make('customer.nama')
                    ->label('Customer')
                    ->sortable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('supplier')
                    ->searchable(),
                Tables\Columns\TextColumn::make('tanggal')
                    ->date()
                    ->sortable(),
                Tables\Columns\TextColumn::make('container_no')
                    ->label('No. Container')
                    ->searchable(),
                Tables\Columns\TextColumn::make('asn_no')
                    ->label('No. ASN')
                    ->searchable(),
                Tables\Columns\TextColumn::make('cages_count')
                    ->label('Jml Cage')
                    ->counts('cages')
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'draft' => 'gray',
                        'proses' => 'warning',
                        'selesai' => 'success',
                        default => 'gray',
                    })
                    ->searchable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'draft' => 'Draft',
                        'proses' => 'Proses',
                        'selesai' => 'Selesai',
                    ]),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                // DRAFT — lihat komentar InboundReceiptController, layout
                // belum diverifikasi ke form fisik asli.
                Tables\Actions\Action::make('cetakTandaTerima')
                    ->label('Cetak Tanda Terima')
                    ->icon('heroicon-o-printer')
                    ->color('gray')
                    ->url(fn (InboundOrder $record) => route('inbound-orders.receipt', $record))
                    ->openUrlInNewTab(),
                GuardedDelete::action(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    GuardedDelete::bulkAction(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInboundOrders::route('/'),
            'create' => Pages\CreateInboundOrder::route('/create'),
            'edit' => Pages\EditInboundOrder::route('/{record}/edit'),
        ];
    }
}
