<?php

namespace App\Filament\Resources;

use App\Filament\Resources\InboundOrderResource\Pages;
use App\Filament\Resources\InboundOrderResource\RelationManagers;
use App\Filament\Support\CompanyIdentityWarning;
use App\Filament\Support\GuardedDelete;
use App\Models\InboundOrder;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class InboundOrderResource extends Resource
{
    protected static ?string $model = InboundOrder::class;

    protected static ?string $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $navigationGroup = 'Inbound';

    protected static ?string $navigationLabel = 'Inbound Order';

    protected static ?string $modelLabel = 'Inbound Order';

    protected static ?string $pluralModelLabel = 'Inbound Order';

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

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
                Forms\Components\Section::make('Informasi order')
                    ->description('Data pelanggan, pengiriman, dan dokumen inbound.')
                    ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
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
                            ->columnSpanFull()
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
                                ? 'Otomatis: mengikuti status cage di order ini (proses selama masih ada cage PENDING, selesai setelah semua peletakan dikonfirmasi).'
                                : null),
                    ]),
                Forms\Components\Section::make('Layanan tambahan')
                    ->description('Isi durasi layanan yang digunakan untuk order ini.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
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
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        $edit = Tables\Actions\EditAction::make()->label('Ubah')->button();
        $print = CompanyIdentityWarning::confirmBeforePrint(
            Tables\Actions\Action::make('cetakTandaTerima')
                ->label('Cetak Tanda Terima')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->button()
                ->authorize(fn (InboundOrder $record): bool => static::canView($record))
                ->url(fn (InboundOrder $record) => route('inbound-orders.receipt', $record))
                ->openUrlInNewTab()
        );
        $delete = GuardedDelete::action()->button()->cancelParentActions();

        return $table
            ->header(fn () => view('filament.tables.inbound-order-filters'))
            ->searchable(false)
            ->deferFilters(false)
            ->hiddenFilterIndicators()
            ->recordUrl(null)
            ->recordAction('detailInbound')
            ->columns([
                Tables\Columns\TextColumn::make('no')
                    ->alignCenter()
                    ->label('No. Order')
                    ->weight('bold')
                    ->searchable(),
                Tables\Columns\TextColumn::make('customer.nama')
                    ->alignStart()
                    ->label('Pelanggan')
                    ->sortable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('supplier')
                    ->alignCenter()
                    ->searchable(),
                Tables\Columns\TextColumn::make('tanggal')
                    ->alignCenter()
                    // Review #1 3.1: samakan ke d/m/Y — format yang sudah
                    // jadi konvensi mayoritas di Invoice/Laporan Outbound/
                    // PDF cetak, bukan default Filament "Aug 26, 2026".
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('container_no')
                    ->alignCenter()
                    ->label('No. Container')
                    ->searchable(),
                Tables\Columns\TextColumn::make('asn_no')
                    ->alignCenter()
                    ->label('No. ASN')
                    ->searchable(),
                Tables\Columns\TextColumn::make('cages_count')
                    ->alignCenter()
                    ->label('Jumlah Cage')
                    ->counts('cages')
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->alignCenter()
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
                    ->alignCenter()
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->alignCenter()
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\Filter::make('tanggal')
                    ->form([Forms\Components\DatePicker::make('value')->label('Tanggal inbound')])
                    ->query(function (Builder $query, array $data): Builder {
                        $date = $data['value'] ?? null;
                        if (blank($date) || validator(['date' => $date], ['date' => 'date_format:Y-m-d'])->fails()) {
                            return $query;
                        }

                        return $query->whereDate('tanggal', $date);
                    }),
            ])
            ->actions([])
            ->recordOnlyActions([
                $edit, $print, $delete,
                Tables\Actions\ViewAction::make('detailInbound')
                    ->label('Detail Inbound')
                    ->modalHeading(fn (InboundOrder $record): string => $record->no)
                    ->modalDescription('Detail Inbound Order')
                    ->slideOver()
                    ->modalWidth('lg')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->extraModalWindowAttributes(['class' => 'wms-inbound-detail-drawer'])
                    ->modalCancelAction(false)
                    ->extraModalFooterActions([$edit, $print, $delete])
                    ->infolist([
                        Section::make('Ringkasan order')->columns(2)->schema([
                            TextEntry::make('customer.nama')->label('Pelanggan')->columnSpanFull(),
                            TextEntry::make('tanggal')->label('Tanggal')->date('d/m/Y'),
                            TextEntry::make('status')->badge()
                                ->formatStateUsing(fn (string $state): string => InboundOrder::statusLabel($state))
                                ->color(fn (string $state): string => match ($state) {
                                    'proses' => 'warning', 'selesai' => 'success', default => 'gray',
                                }),
                            TextEntry::make('jumlah_cage')->label('Jumlah Cage')
                                ->state(fn (InboundOrder $record): int => $record->cages()->count()),
                            TextEntry::make('estimasi_jumlah')->label('Estimasi Jumlah')->placeholder('—'),
                        ]),
                        Section::make('Pengiriman dan dokumen')->columns(2)->schema([
                            TextEntry::make('supplier')->label('Supplier')->placeholder('—')->columnSpanFull(),
                            TextEntry::make('container_no')->label('No. Container/Lot')->placeholder('—'),
                            TextEntry::make('asn_no')->label('No. ASN')->placeholder('—'),
                        ]),
                        Section::make('Layanan tambahan')->columns(2)->schema([
                            TextEntry::make('plugin_jam')->label('Plug In')->suffix(' jam'),
                            TextEntry::make('overtime_jam')->label('Overtime')->suffix(' jam'),
                        ]),
                        Section::make('Catatan waktu')->columns(2)->schema([
                            TextEntry::make('created_at')->label('Dibuat')->dateTime('d/m/Y H:i'),
                            TextEntry::make('updated_at')->label('Diperbarui')->dateTime('d/m/Y H:i'),
                        ]),
                    ]),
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
