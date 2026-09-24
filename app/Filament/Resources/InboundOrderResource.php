<?php

namespace App\Filament\Resources;

use App\Filament\Resources\InboundOrderResource\Pages;
use App\Filament\Resources\InboundOrderResource\RelationManagers;
use App\Filament\Support\CompanyIdentityWarning;
use App\Filament\Support\GuardedDelete;
use App\Models\InboundOrder;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class InboundOrderResource extends Resource
{
    protected static ?string $model = InboundOrder::class;

    protected static ?string $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $navigationGroup = 'Inbound';

    protected static ?string $navigationLabel = 'Inbound Order';

    protected static ?string $modelLabel = 'Inbound Order';

    protected static ?string $pluralModelLabel = 'Inbound Order';

    // UI redesign — global search topbar (2026-09-02): lihat catatan
    // panjang di CageResource soal kenapa ini perlu di-set eksplisit.
    protected static ?string $recordTitleAttribute = 'no';

    public static function getGloballySearchableAttributes(): array
    {
        return ['no', 'container_no', 'asn_no'];
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                // 'no' sengaja tidak ada di sini — auto-generate di
                // InboundOrder::booted() (format IN-YYMMDD-NNNN), bukan
                // input manual. Muncul lagi otomatis di form Edit karena
                // sudah terisi di record.
                Forms\Components\Select::make('customer_id')
                    ->label('Pelanggan')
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
                    ->default('draft')
                    // Review #1 D-7: begitu order punya cage, status
                    // dihitung otomatis dari status cage-nya (lihat
                    // App\Models\InboundOrder::syncStatusFromCages) —
                    // tidak boleh diinjak manual lagi supaya bisa jadi
                    // pegangan. Sebelum cage pertama dibuat, field ini
                    // tetap manual (mis. tandai 'draft').
                    ->disabled(fn (?InboundOrder $record) => $record && $record->cages()->exists())
                    ->helperText(fn (?InboundOrder $record) => $record && $record->cages()->exists()
                        ? 'Otomatis: mengikuti status cage-cage di order ini (proses selama masih ada cage PENDING, selesai begitu semua sudah di-putaway).'
                        : null),
                // Revisi lanjutan #15 (2026-09-23): checkbox biaya transaksi
                // otomatis -- begitu order ini disimpan dengan salah satu
                // tercentang, baris tagihan "Plug In"/"Overtime" (tarif
                // dari Master Pelanggan) otomatis muncul saat generate
                // invoice, flat 1x per order (App\Services\InvoiceGenerationService::planPlugInOvertimeLines()).
                // Billing C6 (KB6): Plug In / Overtime = JAM per order (desimal), menggantikan
                // centang. Ditagih otomatis sebagai jam x tarif tipe Plug In / Overtime customer
                // (Master Tarif). 0 = tidak dipakai.
                Forms\Components\TextInput::make('plugin_jam')
                    ->label('Plug In (jam)')
                    ->numeric()
                    ->minValue(0)
                    ->step(0.25)
                    ->default(0)
                    ->helperText('Lama sumber listrik sementara dipakai. Contoh: 2,5. Isi 0 bila tidak dipakai.'),
                Forms\Components\TextInput::make('overtime_jam')
                    ->label('Overtime (jam)')
                    ->numeric()
                    ->minValue(0)
                    ->step(0.25)
                    ->default(0)
                    ->helperText('Lama proses inbound di luar jam kerja normal. Isi 0 bila tidak ada.'),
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
                    ->label('Pelanggan')
                    ->sortable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('supplier')
                    ->searchable(),
                Tables\Columns\TextColumn::make('tanggal')
                    // Review #1 3.1: samakan ke d/m/Y — format yang sudah
                    // jadi konvensi mayoritas di Invoice/Laporan Outbound/
                    // PDF cetak, bukan default Filament "Aug 26, 2026".
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('container_no')
                    ->label('No. Container')
                    ->searchable(),
                Tables\Columns\TextColumn::make('asn_no')
                    ->label('No. ASN')
                    ->searchable(),
                Tables\Columns\TextColumn::make('cages_count')
                    ->label('Jumlah Cage')
                    ->counts('cages')
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    // Review #1 3.3: dulu tampil mentah "draft"/"proses"/
                    // "selesai" (huruf kecil semua, tidak ada formatStateUsing).
                    ->formatStateUsing(fn (string $state) => InboundOrder::statusLabel($state))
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
                // belum diverifikasi ke form fisik asli. Review #1 T-4
                // (2026-08-31): peringatan ini dulu ikut TERCETAK di dalam
                // PDF-nya sendiri (sampai ke tangan customer) -- sekarang
                // dipindah ke sini, requiresConfirmation() sebelum PDF-nya
                // dibuka, supaya operator gudang yang lihat, bukan customer.
                Tables\Actions\Action::make('cetakTandaTerima')
                    ->label('Cetak Tanda Terima')
                    ->icon('heroicon-o-printer')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalHeading('⚠ Layout belum diverifikasi ke form fisik asli')
                    // Review 2 O5 (2026-09-07): kalau identitas perusahaan
                    // (Pengaturan) masih kosong, tambahkan barisnya di sini
                    // -- satu modal konfirmasi digabung, bukan dua modal
                    // bertumpuk (Filament cuma dukung satu per action).
                    ->modalDescription(fn () => collect([
                        'Draft — belum dicocokkan ke form kertas kuning yang sesungguhnya dipakai gudang. Jangan dipakai untuk transaksi resmi sebelum direview.',
                        CompanyIdentityWarning::isIncomplete() ? CompanyIdentityWarning::modalDescription() : null,
                    ])->filter()->implode(' '))
                    ->modalSubmitActionLabel('Tetap Cetak')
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
            // Review #1 T-2 (2026-08-31): daftar cage milik order ini,
            // sebelumnya tidak ada di sini sama sekali.
            RelationManagers\CagesRelationManager::class,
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
