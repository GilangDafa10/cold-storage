<?php

namespace App\Filament\Support;

use App\Models\CageAsset;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Services\CageLookupService;
use App\Services\InboundWeightCheckService;
use App\Services\TareCalculatorService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Get;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class InboundCageForm
{
    /** @return array<int, mixed> */
    public static function schema(InboundOrder $order, bool $includeProduct = true, ?Collection $storageTypes = null): array
    {
        $order->loadMissing('customer');
        $storageTypes ??= $order->customer?->storagePricingTypes() ?? collect();

        return [
            Section::make('Produk & cage')
                ->description('Pilih isi cage dan pindai identitas aset permanen.')
                ->columns(['default' => 1, 'sm' => 2])
                ->schema([
                    Toggle::make('untagged_pallet')->label('Palet tanpa tag')->default(false)->live()->columnSpanFull()
                        ->helperText('Nomor P00001 dan seterusnya dibuat saat disimpan. Cetak 2 label untuk dua sisi palet.')
                        ->afterStateUpdated(function ($state, callable $set, Get $get): void {
                            $set('cage_asset_kode', null);
                            $set('untagged_pallet_type_id', null);
                            $set('tare_kg', null);
                            $set('tare_alasan', null);
                            if ($state && blank($get('untagged_owner'))) {
                                $set('untagged_owner', 'kent');
                            }
                        }),
                    Select::make('untagged_pallet_type_id')->label('Jenis palet')->options(fn () => PalletType::where('asset_code_prefix', 'P')->orderBy('nama')->pluck('nama', 'id'))
                        ->visible(fn (Get $get): bool => (bool) $get('untagged_pallet'))->required()->searchable()->live()
                        ->helperText('Jenis palet plastik berkode P. Atur di Master Data → Jenis Palet jika belum tersedia.')
                        ->afterStateUpdated(function ($state, callable $set): void {
                            $set('tare_kg', app(TareCalculatorService::class)->initialInput(null, PalletType::find($state)));
                            $set('tare_alasan', null);
                        }),
                    ToggleButtons::make('untagged_owner')->label('Pemilik palet')->options(['kent' => 'Kent', 'customer' => 'Customer penerimaan'])
                        ->default('kent')->required()->inline()->visible(fn (Get $get): bool => (bool) $get('untagged_pallet')),
                    ...($includeProduct ? [
                        Select::make('product_id')
                            ->columnSpanFull()
                            ->label('SKU / Produk')
                            ->options(fn () => Product::query()
                                ->where('customer_id', $order->customer_id)
                                ->get()
                                ->mapWithKeys(fn (Product $product) => [$product->id => "{$product->kode} — {$product->deskripsi}"]))
                            ->searchable()
                            ->live()
                            ->required()
                            ->helperText('Hanya menampilkan SKU milik customer order ini.'),
                    ] : []),

                    Select::make('pricing_type_id')
                        ->label('Jenis Tarif Penyimpanan')
                        ->options($storageTypes->pluck('nama', 'id')->all())
                        ->required($storageTypes->isNotEmpty())
                        ->placeholder('Pilih tipe tagihan')
                        ->helperText($storageTypes->isNotEmpty()
                            ? 'Default dari customer; ganti bila cage ini memakai tipe lain.'
                            : '⚠ Customer ini belum punya tarif storage — cage belum dapat ditagih.'),

                    self::cartonCountField()->live(onBlur: true),

                    TextInput::make('cage_asset_kode')
                        ->columnSpanFull()
                        ->label('Scan / Ketik Kode Cage')
                        ->placeholder('Contoh: C00001')
                        ->visible(fn (Get $get): bool => ! $get('untagged_pallet'))
                        ->required()
                        ->live(onBlur: true)
                        ->autofocus()
                        ->afterStateUpdated(function ($state, callable $set, TextInput $component): void {
                            $set('tare_kg', app(TareCalculatorService::class)->initialInput(self::resolveAsset($state)));
                            $set('tare_alasan', null);
                            try {
                                $component->getLivewire()->validateOnly($component->getStatePath());
                            } catch (ValidationException $error) {
                                $set('cage_asset_kode', null);
                                $set('tare_kg', null);
                                $set('tare_alasan', null);
                                $component->getLivewire()->dispatch('inbound-scan-failed');
                                throw $error;
                            }
                        })
                        ->rules([fn (Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($get, $order): void {
                            $asset = self::resolveAsset($value);
                            if (! $asset) {
                                $fail(app(CageLookupService::class)->closedReceiptMessage((string) $value) ?? 'Kode Cage tidak ditemukan di Master Data Cage Asset.');

                                return;
                            }
                            if ($message = app(CageLookupService::class)->canBeFilled($asset, (int) ($get('customer_id') ?: $order->customer_id))) {
                                $fail($message);
                            }
                        }])
                        ->helperText(function (Get $get) use ($order): string {
                            $asset = self::resolveAsset($get('cage_asset_kode'));
                            if (! $asset) {
                                return $get('cage_asset_kode') ? (app(CageLookupService::class)->closedReceiptMessage($get('cage_asset_kode')) ?? 'Kode tidak ditemukan.') : 'Jenis palet mengikuti aset. Isi tare hasil timbang setiap penerimaan.';
                            }
                            if ($message = app(CageLookupService::class)->canBeFilled($asset, (int) ($get('customer_id') ?: $order->customer_id))) {
                                return "⚠ {$message}";
                            }

                            return "Pemilik: {$asset->ownerLabel()} — Jenis Palet: {$asset->palletType->nama} — Tare: ".number_format($asset->defaultTareKg(), 2).' kg';
                        }),
                ]),

            Section::make('Penimbangan')
                ->description('Berat bersih dihitung otomatis dari berat kotor dikurangi tare.')
                ->columns(['default' => 1, 'sm' => 2])
                ->schema([
                    TextInput::make('tare_kg')
                        ->label('Tare (kg)')
                        ->numeric()->required()->minValue(0)->maxValue(999999.99)->rules(['decimal:0,2'])->live(onBlur: true)->suffix('kg')
                        ->helperText(function (Get $get): string {
                            $default = self::selectedDefaultTare($get);

                            return $default === null
                                ? 'Isi tare hasil timbang. Nilai pertama disimpan sebagai acuan aset.'
                                : 'Acuan tare: '.number_format($default, 2).' kg. Isi hasil timbang aktual.';
                        })
                        ->rules([fn (Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                            if (filled($value) && filled($get('gross_kg')) && (float) $value >= (float) $get('gross_kg')) {
                                $fail('Tare harus lebih kecil dari berat kotor.');
                            }
                        }]),

                    Placeholder::make('tare_warning')->label('Pemeriksaan tare')->columnSpanFull()
                        ->visible(fn (Get $get): bool => self::tareWarnings($get) !== [])
                        ->content(fn (Get $get): string => '⚠ '.implode(' ', self::tareWarnings($get)).' Tetap boleh disimpan jika hasil timbang sudah benar.'),
                    TextInput::make('tare_alasan')
                        ->columnSpanFull()
                        ->label('Alasan ubah tare')
                        ->maxLength(255)
                        ->visible(fn (Get $get) => self::isTareOverridden($get))
                        ->required(false)
                        ->hidden()->dehydrated(false),

                    TextInput::make('gross_kg')
                        ->label('Berat Kotor (kg)')
                        ->numeric()->minValue(0)->required()->live(onBlur: true)->suffix('kg')
                        ->rules([fn (Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                            $tare = self::effectiveTare($get);
                            if (filled($value) && $tare !== null && (float) $value <= $tare) {
                                $fail('Berat kotor harus lebih besar dari tare ('.number_format($tare, 2).' kg).');
                            }
                        }]),

                    Placeholder::make('net_kg_preview')
                        ->columnSpanFull()
                        ->extraAttributes(['class' => 'wms-inbound-net-preview'])
                        ->label('Berat Bersih (auto)')
                        ->content(function (Get $get): string {
                            $tare = self::effectiveTare($get);
                            $gross = (float) ($get('gross_kg') ?? 0);
                            if ($tare === null || $gross <= 0) {
                                return '—';
                            }
                            $net = app(TareCalculatorService::class)->netWeight($gross, $tare);

                            return number_format($net, 2).' kg (= '.number_format($gross, 2).' − '.number_format($tare, 2).')';
                        }),
                    Placeholder::make('weight_check')->label('Pemeriksaan berat per dus')->columnSpanFull()
                        ->content(fn (Get $get): string => (self::weightCheck($get)['outside'] ? '⚠ ' : '').self::weightCheck($get)['message']),
                    Textarea::make('weight_variance_reason')->label('Alasan selisih berat')->columnSpanFull()->live(debounce: 500)
                        ->visible(fn (Get $get): bool => self::weightCheck($get)['outside'])
                        ->required(fn (Get $get): bool => self::weightCheck($get)['outside'])->minLength(5)->maxLength(1000)
                        ->helperText('Periksa berat dan jumlah dus terlebih dahulu. Isi alasan hanya jika hasil timbang benar.'),
                ]),

            Section::make('Lot & kondisi barang')
                ->columns(['default' => 1, 'sm' => 2])
                ->schema([
                    TextInput::make('lot_no')->label('Nomor Lot')->maxLength(255)->helperText('Kosongkan untuk nomor kontainer, surat jalan customer, atau plat truk + tanggal.'),
                    DatePicker::make('expiry_date')->label('Tanggal Kedaluwarsa'),
                    Select::make('stock_status')
                        ->label('Kondisi Stok (Barang)')
                        ->options(['Normal' => 'Normal', 'Hold' => 'Hold — Ditahan', 'Damaged' => 'Damaged — Barang rusak'])
                        ->helperText('Hold dan Damaged memblokir alokasi outbound. Kondisi fisik cage/palet diatur di Master Data → Cage Asset.')
                        ->default('Normal')->required(),
                ]),
        ];
    }

    public static function cartonCountField(): TextInput
    {
        return TextInput::make('jumlah_dus')->label('Jumlah Dus')->integer()->minValue(1)->maxValue(2147483647)
            ->required(fn (Get $get): bool => filled($get('product_id'))
                && Product::find((int) $get('product_id'))?->outboundUnit() === 'dus')
            ->validationMessages(['required' => 'Isi jumlah dus untuk SKU satuan dus.'])
            ->helperText('Untuk SKU dus, isi jumlah dus yang diterima. Untuk SKU kg atau ton, kolom ini opsional.');
    }

    public static function tareWarnings(Get $get): array
    {
        $asset = self::resolveAsset($get('cage_asset_kode'));
        $type = $get('untagged_pallet') ? PalletType::find($get('untagged_pallet_type_id')) : $asset?->palletType;

        return app(TareCalculatorService::class)->warnings($asset, $type, $get('tare_kg'));
    }

    public static function weightCheck(Get $get): array
    {
        $tare = self::effectiveTare($get);
        $net = $tare === null ? 0 : (float) ($get('gross_kg') ?? 0) - $tare;

        return app(InboundWeightCheckService::class)->assess(
            Product::find($get('product_id')), filled($get('jumlah_dus')) ? (int) $get('jumlah_dus') : null, $net,
        );
    }

    private static function resolveAsset(?string $code): ?CageAsset
    {
        return blank($code) ? null : app(CageLookupService::class)->findAsset($code);
    }

    private static function defaultTareFor(?string $code): ?float
    {
        $asset = self::resolveAsset($code);

        return $asset?->defaultTareKg();
    }

    private static function selectedDefaultTare(Get $get): ?float
    {
        return $get('untagged_pallet')
            ? (($pallet = PalletType::find($get('untagged_pallet_type_id'))) ? (float) $pallet->tare_kg : null)
            : self::defaultTareFor($get('cage_asset_kode'));
    }

    private static function effectiveTare(Get $get): ?float
    {
        return filled($get('tare_kg')) ? (float) $get('tare_kg') : null;
    }

    private static function isTareOverridden(Get $get): bool
    {
        $default = self::selectedDefaultTare($get);
        $tare = $get('tare_kg');

        return filled($tare) && $default !== null
            && number_format((float) $tare, 2, '.', '') !== number_format($default, 2, '.', '');
    }
}
