<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LocationResource\Pages;
use App\Filament\Support\GuardedDelete;
use App\Models\Location;
use App\Services\FloorLocationService;
use App\Support\LocationCode;
use App\UserRole;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class LocationResource extends Resource
{
    protected static ?string $model = Location::class;

    protected static ?string $navigationIcon = 'heroicon-o-map-pin';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Lokasi';

    protected static ?string $modelLabel = 'Lokasi';

    protected static ?string $pluralModelLabel = 'Lokasi';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Lokasi penyimpanan')
                    ->columnSpanFull()
                    ->extraAttributes(['class' => 'wms-location-form'])
                    ->description('Kode lokasi, kapasitas, dan status ketersediaan.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        // Koordinat fisik terkunci setelah dibuat; lokasi lama dipetakan melalui tindakan khusus.
                        Forms\Components\Select::make('layout_format')->label('Format lokasi')
                            ->options(fn (?Location $record): array => ['block' => 'Blok–lajur–kedalaman'] + (($record?->isRackSlot() || auth()->user()?->role === UserRole::SUPERVISOR) ? ['rack' => 'Posisi rak'] : []) + ['legacy' => 'Baris–kolom (lama)'])
                            ->default(fn (?Location $record): string => $record?->isRackSlot() ? 'rack' : ($record?->exists && ! $record->usesBlockLayout() ? 'legacy' : 'block'))
                            ->live()->dehydrated(false)->disabledOn('edit')
                            ->afterStateHydrated(function (?Location $record, Forms\Components\Select $component): void {
                                if ($record?->exists) {
                                    $component->state($record->isRackSlot() ? 'rack' : ($record->usesBlockLayout() ? 'block' : 'legacy'));
                                }
                            })
                            ->afterStateUpdated(function ($state, Forms\Set $set): void {
                                foreach (['block', 'lane', 'depth', 'baris', 'kolom', 'rack_code', 'rack_column', 'rack_level', 'max_weight_kg'] as $field) {
                                    $set($field, null);
                                }
                                $set('location_type', $state === 'rack' ? 'rack' : 'floor');
                                $set('kapasitas', $state === 'rack' ? 1 : 10);
                                if ($state === 'rack') {
                                    $set('status', 'blocked');
                                }
                            }),
                        Forms\Components\TextInput::make('rack_code')->label('Kode rak')->maxLength(1)->regex('/^[A-HJ-NP-Z]$/iD')
                            ->dehydrateStateUsing(fn ($state) => strtoupper(trim((string) $state)))
                            ->visible(fn (Get $get): bool => $get('layout_format') === 'rack')->required(fn (Get $get): bool => $get('layout_format') === 'rack')
                            ->helperText('Satu huruf sesuai identitas rak pada gambar vendor, tanpa I atau O.')->live(onBlur: true)->disabledOn('edit'),
                        Forms\Components\TextInput::make('rack_column')->label('Kolom rak')->integer()->minValue(1)->maxValue(99)
                            ->visible(fn (Get $get): bool => $get('layout_format') === 'rack')->required(fn (Get $get): bool => $get('layout_format') === 'rack')
                            ->live(onBlur: true)->disabledOn('edit'),
                        Forms\Components\TextInput::make('rack_level')->label('Level rak')->integer()->minValue(1)->maxValue(99)
                            ->visible(fn (Get $get): bool => $get('layout_format') === 'rack')->required(fn (Get $get): bool => $get('layout_format') === 'rack')
                            ->live(onBlur: true)->disabledOn('edit')
                            ->rules([fn (Get $get, ?Location $record) => function (string $attribute, mixed $value, \Closure $fail) use ($get, $record): void {
                                if ($record || blank($get('chamber')) || blank($get('rack_code')) || blank($get('rack_column')) || blank($value)) {
                                    return;
                                }
                                $code = sprintf('%s-%s%02d-%d', $get('chamber'), strtoupper(trim((string) $get('rack_code'))), $get('rack_column'), $value);
                                if (Location::where(fn ($q) => $q->where('kode', $code)->orWhere('legacy_kode', $code))->exists()) {
                                    $fail("Posisi {$code} sudah ada.");
                                }
                            }]),
                        Forms\Components\TextInput::make('max_weight_kg')->label('Batas beban per posisi')->suffix('kg')
                            ->numeric()->minValue(.01)->maxValue(99999999.99)->rules(['decimal:0,2'])
                            ->visible(fn (Get $get): bool => $get('layout_format') === 'rack')
                            ->required(fn (Get $get): bool => $get('layout_format') === 'rack' && $get('status') === 'normal')
                            ->helperText('Isi sesuai spesifikasi vendor. Termasuk barang dan berat kosong cage. Tanpa batas beban, posisi harus berstatus Tidak Dapat Digunakan.')
                            ->disabled(fn () => auth()->user()?->role !== UserRole::SUPERVISOR),
                        Forms\Components\TextInput::make('block')->label('Blok')->maxLength(1)->regex('/^[A-HJ-NP-Z]$/iD')
                            ->dehydrateStateUsing(fn ($state) => strtoupper(trim((string) $state)))
                            ->visible(fn (Get $get): bool => $get('layout_format') === 'block')->required(fn (Get $get): bool => $get('layout_format') === 'block')
                            ->helperText('Satu huruf, tanpa I atau O.')->live(onBlur: true)->disabledOn('edit'),
                        Forms\Components\TextInput::make('lane')->label('Lajur')->integer()->minValue(1)->maxValue(50)
                            ->visible(fn (Get $get): bool => $get('layout_format') === 'block')->required(fn (Get $get): bool => $get('layout_format') === 'block')
                            ->live(onBlur: true)->disabledOn('edit'),
                        Forms\Components\Select::make('depth')->label('Kedalaman')->options([1 => '1 — depan / sisi jalan', 2 => '2 — belakang'])
                            ->visible(fn (Get $get): bool => $get('layout_format') === 'block')->required(fn (Get $get): bool => $get('layout_format') === 'block')
                            ->live()->disabledOn('edit')
                            ->rules([fn (Get $get, ?Location $record) => function (string $attribute, mixed $value, \Closure $fail) use ($get, $record): void {
                                if ($record || blank($get('chamber')) || blank($get('block')) || blank($get('lane')) || blank($value)) {
                                    return;
                                }
                                $number = ((int) $get('lane') - 1) * 2 + (int) $value;
                                if ($number > 99) {
                                    $fail('Nomor petak maksimal 99. Pilih lajur lain.');

                                    return;
                                }
                                $code = sprintf('%s-%s%02d', $get('chamber'), strtoupper(trim((string) $get('block'))), $number);
                                if (Location::where(fn ($q) => $q->where('kode', $code)->orWhere('legacy_kode', $code))->exists()) {
                                    $fail("Lokasi {$code} sudah ada.");
                                }
                            }]),
                        Forms\Components\Placeholder::make('position_number_preview')->label('Nomor petak (otomatis)')
                            ->visible(fn (Get $get): bool => $get('layout_format') === 'block')
                            ->content(fn (Get $get) => filled($get('lane')) && filled($get('depth')) ? ((int) $get('lane') - 1) * 2 + (int) $get('depth') : '—'),
                        Forms\Components\TextInput::make('chamber')
                            ->label('Kamar')
                            ->helperText('Nomor kamar tanpa awalan huruf, contoh: 1, 2, atau 3.')
                            ->required()
                            ->maxLength(50)
                            ->regex(fn (?Location $record): string => $record ? '/^[A-Z0-9]+$/' : Location::ROOM_NUMBER_PATTERN)
                            ->validationMessages(['regex' => 'Gunakan nomor kamar, contoh 1, tanpa awalan huruf atau nol.'])
                            ->dehydrateStateUsing(fn (?string $state) => strtoupper((string) $state))
                            ->live(onBlur: true)
                            ->disabledOn('edit'),
                        Forms\Components\TextInput::make('baris')
                            ->label('Baris')
                            ->mutateStateForValidationUsing(fn ($state) => filled($state) && ctype_digit((string) $state) ? (int) $state : $state)
                            ->visible(fn (Get $get): bool => $get('layout_format') === 'legacy')
                            ->required(fn (string $operation, Get $get) => $operation === 'create' && $get('layout_format') === 'legacy')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(99)
                            ->live(onBlur: true)
                            ->disabledOn('edit'),
                        Forms\Components\TextInput::make('kolom')
                            ->label('Kolom')->visible(fn (Get $get): bool => $get('layout_format') === 'legacy')
                            ->required(fn (string $operation, Get $get) => $operation === 'create' && $get('layout_format') === 'legacy')->numeric()->integer()->minValue(1)->maxValue(99)
                            ->live(onBlur: true)->disabledOn('edit')
                            ->rules([fn (Get $get, ?Location $record) => function (string $attribute, mixed $value, \Closure $fail) use ($get, $record): void {
                                if ($record || blank($get('chamber')) || blank($get('baris')) || blank($value)) {
                                    return;
                                }
                                $code = Location::composeKode($get('chamber'), $get('baris'), $value);
                                if (Location::where(fn ($query) => $query->where('kode', $code)->orWhere('legacy_kode', $code))->exists()) {
                                    $fail("Lokasi {$code} sudah ada.");
                                }
                            }]),
                        Forms\Components\TextInput::make('kode')
                            ->label('Kode Lokasi')
                            ->helperText('Lantai: 5-B17. Rak: 3-A05-2 = kamar 3, rak A, kolom 05, level 2.')
                            ->disabled()
                            ->dehydrated(false)
                            ->placeholder(fn (Get $get) => $get('layout_format') === 'rack'
                                ? (filled($get('chamber')) && filled($get('rack_code')) && filled($get('rack_column')) && filled($get('rack_level'))
                                    ? sprintf('%s-%s%02d-%d', $get('chamber'), strtoupper((string) $get('rack_code')), $get('rack_column'), $get('rack_level')) : 'Isi kamar, kode rak, kolom, dan level')
                                : ($get('layout_format') === 'block'
                                ? (filled($get('chamber')) && filled($get('block')) && filled($get('lane')) && filled($get('depth'))
                                    ? sprintf('%s-%s%02d', $get('chamber'), strtoupper((string) $get('block')), ((int) $get('lane') - 1) * 2 + (int) $get('depth')) : 'Isi kamar, blok, lajur, dan kedalaman')
                                : (filled($get('chamber')) && filled($get('baris')) && filled($get('kolom'))
                                ? Location::composeKode((string) $get('chamber'), $get('baris'), $get('kolom'))
                                : 'Isi Kamar, Baris dan Kolom'))),
                        Forms\Components\Select::make('location_type')->label('Tipe lokasi')
                            ->options(fn (Get $get): array => $get('layout_format') === 'rack' ? ['rack' => 'Rak'] : ($get('layout_format') === 'block' ? ['floor' => 'Lantai'] : ['floor' => 'Lantai', 'rack' => 'Rak']))->default('floor')->required()
                            ->disabled(fn () => auth()->user()?->role !== UserRole::SUPERVISOR),
                        Forms\Components\TextInput::make('storage_zone')->label('Zona penyimpanan')->maxLength(50)
                            ->placeholder('Contoh: Halal atau Ikan')->helperText('Isi sesuai pembagian fisik gudang.')
                            ->disabled(fn () => auth()->user()?->role !== UserRole::SUPERVISOR),
                        Forms\Components\Select::make('assigned_customer_id')->label('Customer khusus')
                            ->relationship('assignedCustomer', 'nama')->searchable()->preload()->placeholder('Semua customer')
                            ->helperText('Jika diisi, lokasi hanya dapat dipakai customer ini.')
                            ->disabled(fn () => auth()->user()?->role !== UserRole::SUPERVISOR),
                        Forms\Components\TextInput::make('kapasitas')
                            ->label('Kapasitas (cage)')->default(10)->readOnly(fn (Get $get): bool => $get('layout_format') === 'rack')
                            ->helperText(fn (Get $get, ?Location $record): string => $get('layout_format') === 'rack' ? 'Satu posisi rak untuk satu cage; level mengikuti posisi fisik rak.' : 'Batas cage per titik lantai, contoh 10 atau 12. '.($record ? 'Saat ini terisi '.$record->occupyingCages()->count().' cage. ' : '').'Kosongkan = tidak dibatasi.')
                            ->placeholder('Tidak dibatasi')
                            ->numeric()
                            ->integer()
                            ->minValue(fn (?Location $record): int => max(1, $record?->occupyingCages()->count() ?? 0))
                            ->validationMessages([
                                'integer' => 'Kapasitas harus berupa jumlah cage bulat.',
                                'min' => 'Kapasitas minimal 1 cage dan tidak boleh kurang dari jumlah cage yang sedang menempati lokasi ini.',
                            ]),
                        Forms\Components\Select::make('status')
                            ->label('Ketersediaan Lokasi')
                            ->helperText(fn (Get $get): string => $get('layout_format') === 'rack' ? 'Aktifkan setelah posisi dan batas beban dari vendor dikonfirmasi.' : 'Status Kosong/Terisi dihitung otomatis. Pilih Tidak Dapat Digunakan untuk lokasi rusak atau dalam perbaikan.')
                            ->options([
                                'normal' => 'Dapat Digunakan',
                                'blocked' => 'Tidak Dapat Digunakan',
                            ])
                            ->required()->live()
                            ->default('normal'),
                    ]),
            ]);
    }

    public static function normalizeCoordinates(array $data): array
    {
        if (filled($data['rack_code'] ?? null)) {
            return Location::normalizeRackData($data);
        }
        if (filled($data['block'] ?? null)) {
            return Location::normalizeBlockData($data);
        }
        $data['kode'] = Location::composeKode($data['chamber'], $data['baris'], $data['kolom']);
        $data['baris'] = sprintf('%02d', (int) $data['baris']);

        return $data;
    }

    public static function updateLocation(Location $record, array $data, string $statePath): Location
    {
        try {
            $record->update($data);
        } catch (ValidationException $error) {
            throw ValidationException::withMessages(collect($error->errors())->mapWithKeys(fn ($messages, $key) => [$statePath.'.'.$key => $messages])->all());
        }

        return $record;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->withoutRecordDrawer()
            ->actionsColumnLabel('Aksi')->actionsAlignment('center')
            ->heading(null)
            ->emptyStateHeading('Tidak ada lokasi sesuai pilihan')
            ->emptyStateDescription('Coba ubah pencarian atau filter, atau tambahkan data baru melalui tombol + Lokasi.')
            ->emptyStateIcon('heroicon-o-folder-open')
            ->searchPlaceholder('Cari lokasi')
            ->filtersFormWidth('lg')
            ->filtersTriggerAction(fn ($action) => $action->label('Filter')->button()->color('gray'))
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button()->color('gray'))
            // Review #1 D-6: butuh hitungan cage yang menempati untuk
            // menentukan kosong/terisi — lihat Location::occupancyStatus().
            ->modifyQueryUsing(fn (Builder $query) => $query->with('assignedCustomer')->withCount('occupyingCages'))
            ->columns([
                Tables\Columns\TextColumn::make('kode')->formatStateUsing(fn (?string $state) => LocationCode::html($state))
                    ->weight('semibold')
                    ->searchable(),
                Tables\Columns\TextColumn::make('chamber')
                    ->searchable(),
                Tables\Columns\TextColumn::make('baris')
                    ->searchable(),
                Tables\Columns\TextColumn::make('kolom')->label('Kolom')->placeholder('Belum dipetakan'),
                Tables\Columns\TextColumn::make('block')->label('Blok')->placeholder('—'),
                Tables\Columns\TextColumn::make('position_number')->label('Nomor petak')->placeholder('—'),
                Tables\Columns\TextColumn::make('lane')->label('Lajur')->placeholder('—'),
                Tables\Columns\TextColumn::make('depth')->label('Kedalaman')->placeholder('—'),
                Tables\Columns\TextColumn::make('rack_code')->label('Rak')->placeholder('—'),
                Tables\Columns\TextColumn::make('rack_column')->label('Kolom rak')->placeholder('—'),
                Tables\Columns\TextColumn::make('rack_level')->label('Level rak')->placeholder('—'),
                Tables\Columns\TextColumn::make('max_weight_kg')->label('Batas beban')->numeric(2)->suffix(' kg')->placeholder('Belum ditetapkan'),
                Tables\Columns\TextColumn::make('location_type')->label('Tipe')->formatStateUsing(fn (?string $state) => $state === 'rack' ? 'Rak' : 'Lantai'),
                Tables\Columns\TextColumn::make('storage_zone')->label('Zona')->placeholder('Belum ditetapkan')->searchable(),
                Tables\Columns\TextColumn::make('assignedCustomer.nama')->label('Customer khusus')->placeholder('Semua customer')->searchable(),
                Tables\Columns\TextColumn::make('occupying_cages_count')->label('Isi tumpukan')->suffix(' cage'),
                Tables\Columns\TextColumn::make('kapasitas')
                    ->numeric()->alignEnd()
                    ->placeholder('Tidak dibatasi')
                    ->sortable(),
                // Review #1 D-6: dulu nampilkan raw status "aktif" untuk
                // SEMUA lokasi (termasuk yang sudah penuh) — sekarang
                // 3-state kosong/terisi/blocked sesuai prd.md §4.4.
                Tables\Columns\TextColumn::make('occupancy_status')
                    ->label('Status')
                    ->state(fn (Location $record) => $record->occupancyStatus())
                    ->formatStateUsing(fn (string $state) => Location::occupancyStatusLabel($state))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'kosong' => 'success',
                        'terisi' => 'warning',
                        'blocked' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('location_type')->label('Tipe lokasi')->options(['floor' => 'Lantai', 'rack' => 'Rak']),
                Tables\Filters\SelectFilter::make('storage_zone')->label('Zona')->options(fn () => Location::whereNotNull('storage_zone')->distinct()->orderBy('storage_zone')->pluck('storage_zone', 'storage_zone')->all()),
                Tables\Filters\SelectFilter::make('assigned_customer_id')->label('Customer khusus')->relationship('assignedCustomer', 'nama')->searchable()->preload(),
                Tables\Filters\SelectFilter::make('occupancy_status')
                    ->label('Status')
                    ->options([
                        'kosong' => 'Kosong',
                        'terisi' => 'Terisi',
                        'blocked' => 'Tidak Dapat Digunakan',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (blank($value)) {
                            return $query;
                        }

                        if ($value === 'blocked') {
                            return $query->where('status', 'blocked');
                        }

                        return $query->where('status', '!=', 'blocked')
                            ->{$value === 'kosong' ? 'whereDoesntHave' : 'whereHas'}('occupyingCages');
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('mapCoordinates')->label('Petakan Lokasi Lama')->icon('heroicon-o-map-pin')
                    ->modalSubmitActionLabel('Simpan Pemetaan')
                    ->visible(fn (Location $record) => $record->kolom === null)
                    ->modalDescription('Isi posisi fisik yang sudah diperiksa. Barcode lama tetap dapat dipindai.')
                    ->form([
                        Forms\Components\TextInput::make('room')->label('Kamar')->default(fn (Location $record) => $record->chamber)->required()->regex(Location::ROOM_NUMBER_PATTERN)->maxLength(50)
                            ->helperText('Nomor kamar sesuai posisi fisik, contoh 1.'),
                        Forms\Components\TextInput::make('row')->label('Baris')->required()->integer()->minValue(1)->maxValue(99),
                        Forms\Components\TextInput::make('column')->label('Kolom')->required()->integer()->minValue(1)->maxValue(99),
                    ])
                    ->action(function (Location $record, array $data): void {
                        app(FloorLocationService::class)->map($record, $data['room'], (int) $data['row'], (int) $data['column'], auth()->user());
                        Notification::make()->success()->title('Lokasi berhasil dipetakan')->send();
                    }),
                Tables\Actions\EditAction::make()->label('Ubah')->icon('heroicon-o-pencil-square')->color('gray')
                    ->using(fn (Location $record, array $data, $livewire): Location => static::updateLocation($record, $data, $livewire->getMountedTableActionForm()->getStatePath())),
                Tables\Actions\Action::make('cetakLabel')
                    ->label('Cetak Label')
                    ->icon('heroicon-o-printer')
                    ->color('warning')
                    ->extraAttributes(['class' => 'kent-master-label-print'], merge: true)
                    ->url(fn (Location $record) => route('locations.label', $record))
                    ->openUrlInNewTab(),
                GuardedDelete::action(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('cetakLabel')
                        ->label('Cetak Label')
                        ->icon('heroicon-o-printer')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records, $livewire): void {
                            $max = config('print.label_location.max_batch');

                            if ($records->count() > $max) {
                                Notification::make()->danger()
                                    ->title("Maksimal {$max} label per cetak")
                                    ->body('Pilih lebih sedikit lokasi lalu ulangi.')->send();

                                return;
                            }

                            $livewire->js('window.open('.json_encode(route('locations.label-batch', ['ids' => $records->pluck('id')->all()])).', "_blank")');
                        }),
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
            'index' => Pages\ListLocations::route('/'),
            'create' => Pages\CreateLocation::route('/create'),
            'edit' => Pages\EditLocation::route('/{record}/edit'),
        ];
    }
}
