<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RateCardResource\Pages;
use App\Models\Customer;
use App\Models\Product;
use App\Models\RateCard;
use App\RateCardMethod;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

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
                Forms\Components\Select::make('customer_id')
                    ->label('Pelanggan')
                    ->options(fn () => Customer::query()->pluck('nama', 'id'))
                    ->searchable()
                    ->required(),
                Forms\Components\Select::make('product_id')
                    ->label('Produk (opsional — kosongkan untuk berlaku semua produk customer ini)')
                    ->options(function (Forms\Get $get) {
                        $customerId = $get('customer_id');

                        return $customerId
                            ? Product::query()->where('customer_id', $customerId)->pluck('kode', 'id')
                            : [];
                    })
                    ->searchable()
                    ->nullable(),
                Forms\Components\Select::make('metode')
                    ->label('Metode Tagih')
                    ->options(collect(RateCardMethod::cases())->mapWithKeys(fn ($m) => [$m->value => $m->label()]))
                    ->required()
                    ->unique(
                        table: 'rate_cards',
                        ignoreRecord: true,
                        modifyRuleUsing: function (\Illuminate\Validation\Rules\Unique $rule, Forms\Get $get) {
                            $productId = $get('product_id');

                            return $rule
                                ->where('customer_id', $get('customer_id'))
                                ->where(fn ($query) => $productId
                                    ? $query->where('product_id', $productId)
                                    : $query->whereNull('product_id'));
                        },
                    )
                    ->validationMessages([
                        'unique' => 'Pelanggan ini sudah punya tarif dengan metode & produk yang sama.',
                    ]),
                Forms\Components\TextInput::make('tarif')
                    ->label('Tarif (Rp)')
                    ->numeric()
                    ->minValue(0)
                    ->required(),
                Forms\Components\TextInput::make('minimum')
                    ->label('Minimum Charge (Rp)')
                    ->numeric()
                    ->minValue(0)
                    ->default(0)
                    ->required(),
                Forms\Components\TextInput::make('biaya_handling')
                    ->label('Biaya Handling In/Out (Rp)')
                    ->numeric()
                    ->minValue(0)
                    ->default(0)
                    ->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('customer.nama')
                    ->label('Pelanggan')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('product.kode')
                    ->label('Produk')
                    ->placeholder('Semua produk')
                    ->searchable(),
                Tables\Columns\TextColumn::make('metode')
                    ->label('Metode')
                    ->formatStateUsing(fn (RateCardMethod $state) => $state->label())
                    ->badge(),
                Tables\Columns\TextColumn::make('tarif')
                    ->label('Tarif')
                    ->formatStateUsing(fn ($state) => 'Rp '.number_format($state, 0, ',', '.'))
                    ->sortable(),
                Tables\Columns\TextColumn::make('minimum')
                    ->label('Minimum')
                    ->formatStateUsing(fn ($state) => 'Rp '.number_format($state, 0, ',', '.')),
                Tables\Columns\TextColumn::make('biaya_handling')
                    ->label('Handling')
                    ->formatStateUsing(fn ($state) => 'Rp '.number_format($state, 0, ',', '.')),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('customer_id')
                    ->label('Pelanggan')
                    ->options(fn () => Customer::query()->pluck('nama', 'id')),
                Tables\Filters\SelectFilter::make('metode')
                    ->options(collect(RateCardMethod::cases())->mapWithKeys(fn ($m) => [$m->value => $m->label()])),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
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
