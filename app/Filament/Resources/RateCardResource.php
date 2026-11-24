<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RateCardResource\Pages;
use App\Models\Customer;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class RateCardResource extends Resource
{
    protected static ?string $model = RateCard::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Tarif';

    protected static ?string $modelLabel = 'Tarif';

    protected static ?string $pluralModelLabel = 'Tarif';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Cakupan tarif')
                    ->columnSpanFull()
                    ->description('Pelanggan, produk, dan jenis layanan yang menggunakan tarif.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Forms\Components\Select::make('customer_id')
                            ->label('Pelanggan')
                            ->options(fn () => Customer::query()->pluck('nama', 'id'))
                            ->live()->afterStateUpdated(fn (Forms\Set $set) => $set('product_id', null))
                            ->searchable()
                            ->required(),
                        Forms\Components\Select::make('product_id')
                            ->label('Produk (opsional)')
                            ->rule(fn (Forms\Get $get) => Rule::exists('products', 'id')->where('customer_id', $get('customer_id')))
                            ->validationMessages(['exists' => 'Produk harus milik pelanggan yang dipilih.'])
                            ->helperText('Kosongkan agar tarif berlaku untuk semua produk pelanggan ini.')
                            ->options(function (Forms\Get $get) {
                                $customerId = $get('customer_id');

                                return $customerId
                                    ? Product::query()->where('customer_id', $customerId)->pluck('kode', 'id')
                                    : [];
                            })
                            ->searchable()
                            ->nullable(),
                        Forms\Components\Select::make('pricing_type_id')
                            ->label('Jenis Tarif')
                            ->relationship('pricingType', 'nama', modifyQueryUsing: fn ($query, ?RateCard $record) => $query->where(fn ($q) => $q->whereNull('archived_at')->when($record, fn ($q) => $q->orWhere('pricing_types.id', $record->pricing_type_id))))
                            ->preload()
                            ->live()->afterStateUpdated(function ($state, Forms\Set $set): void {
                                if (in_array(PricingType::find($state)?->trigger, ['inbound', 'outbound'], true)) {
                                    $set('tarif', 0);
                                    $set('minimum', 0);
                                }
                            })
                            ->searchable()
                            ->required()
                            ->unique(
                                table: 'rate_cards',
                                ignoreRecord: true,
                                modifyRuleUsing: function (Unique $rule, Forms\Get $get) {
                                    $productId = $get('product_id');

                                    return $rule
                                        ->where('customer_id', $get('customer_id'))
                                        ->where(fn ($query) => $productId
                                            ? $query->where('product_id', $productId)
                                            : $query->whereNull('product_id'));
                                },
                            )
                            ->validationMessages([
                                'unique' => 'Pelanggan ini sudah punya tarif dengan jenis tarif & produk yang sama.',
                            ]),
                    ]),
                Forms\Components\Section::make('Nilai tarif')
                    ->columnSpanFull()
                    ->description('Tarif layanan dan minimum nominal tagihan.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Forms\Components\TextInput::make('tarif')
                            ->label('Tarif (Rp)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(fn (Forms\Get $get) => in_array(PricingType::find($get('pricing_type_id'))?->trigger, ['inbound', 'outbound'], true) ? 0 : null)
                            ->helperText('Bongkar muat memakai BM-KG. Tarif Inbound/Outbound per palet tetap 0.')
                            ->required(),
                        // Billing C6: biaya handling In/Out tidak lagi kolom di sini -- buat tarif
                        // bertipe "Inbound - Pallet" / "Outbound - Pallet" (juga Plug In / Overtime,
                        // per jam) lewat pilihan Jenis Tarif di atas.
                        Forms\Components\TextInput::make('minimum')
                            ->label('Minimum Charge (Rp)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(fn (Forms\Get $get) => in_array(PricingType::find($get('pricing_type_id'))?->trigger, ['inbound', 'outbound'], true) ? 0 : null)
                            ->default(0)
                            ->required(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->withoutRecordDrawer()
            ->actionsColumnLabel('Aksi')->actionsAlignment('center')
            ->heading(null)
            ->emptyStateHeading('Tidak ada tarif sesuai pilihan')
            ->emptyStateDescription('Coba ubah pencarian atau filter, atau tambahkan data baru melalui tombol + Tarif.')
            ->emptyStateIcon('heroicon-o-folder-open')
            ->searchPlaceholder('Cari tarif')
            ->filtersFormWidth('lg')
            ->filtersTriggerAction(fn ($action) => $action->label('Filter')->button()->color('gray'))
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button()->color('gray'))
            ->columns([
                Tables\Columns\TextColumn::make('customer.nama')
                    ->color('primary')
                    ->weight('semibold')
                    ->wrap()
                    ->label('Pelanggan')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('product.kode')
                    ->label('Produk')
                    ->placeholder('Semua produk')
                    ->searchable(),
                Tables\Columns\TextColumn::make('pricingType.nama')
                    ->label('Jenis Tarif')
                    ->badge()->color(fn (RateCard $record) => match ($record->pricingType?->billing_basis) {
                        'period_based' => 'success', 'per_event_per_day' => 'info', 'transaction' => 'warning', default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('tarif')
                    ->label('Tarif')
                    ->alignEnd()
                    ->weight('semibold')
                    ->formatStateUsing(fn ($state) => 'Rp '.number_format($state, 0, ',', '.'))
                    ->sortable(),
                Tables\Columns\TextColumn::make('minimum')
                    ->label('Minimum')
                    ->alignEnd()
                    ->formatStateUsing(fn ($state) => 'Rp '.number_format($state, 0, ',', '.')),
                Tables\Columns\TextColumn::make('created_at')->label('Dibuat')->dateTime('d/m/Y H:i'),
                Tables\Columns\TextColumn::make('updated_at')->label('Diperbarui')->dateTime('d/m/Y H:i'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('customer_id')
                    ->label('Pelanggan')
                    ->options(fn () => Customer::query()->pluck('nama', 'id')),
                Tables\Filters\SelectFilter::make('pricing_type_id')
                    ->label('Jenis Tarif')
                    ->options(fn () => PricingType::query()->pluck('nama', 'id')),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->label('Ubah')->icon('heroicon-o-pencil-square')->color('gray'),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRateCards::route('/'),
            'create' => Pages\CreateRateCard::route('/create'),
            'edit' => Pages\EditRateCard::route('/{record}/edit'),
        ];
    }
}
