<?php

namespace App\Filament\Resources;

use App\Filament\Imports\LocationImporter;
use App\Filament\Pages\MoveCage;
use App\Filament\Pages\RoomMap;
use App\Filament\Resources\LocationResource\Pages;
use App\Filament\Support\GuardedDelete;
use App\Models\Location;
use App\Services\FloorLocationService;
use App\Services\LocationBatchGenerator;
use App\Support\LocationCode;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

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
                    ->description('Kode lokasi, kapasitas, dan status ketersediaan.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        // Koordinat fisik terkunci setelah dibuat; lokasi lama dipetakan melalui tindakan khusus.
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
                            ->required(fn (string $operation) => $operation === 'create')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(99)
                            ->live(onBlur: true)
                            ->disabledOn('edit'),
                        Forms\Components\TextInput::make('kolom')
                            ->label('Kolom')->required(fn (string $operation) => $operation === 'create')->numeric()->integer()->minValue(1)->maxValue(99)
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
                            ->helperText('Nomor kamar–baris–kolom, contoh 1-03-05. Level cage mengikuti urutan penempatan.')
                            ->disabled()
                            ->dehydrated(false)
                            ->placeholder(fn (Get $get) => filled($get('chamber')) && filled($get('baris')) && filled($get('kolom'))
                                ? Location::composeKode((string) $get('chamber'), $get('baris'), $get('kolom'))
                                : 'Isi Kamar, Baris dan Kolom'),
                        Forms\Components\TextInput::make('kapasitas')
                            ->label('Kapasitas (cage)')->default(10)
                            ->helperText(fn (?Location $record): string => 'Batas cage per titik lantai, contoh 10 atau 12. '.($record ? 'Saat ini terisi '.$record->occupyingCages()->count().' cage. ' : '').'Kosongkan = tidak dibatasi.')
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
                            ->helperText('Status Kosong/Terisi dihitung otomatis. Pilih Tidak Dapat Digunakan untuk lokasi rusak atau dalam perbaikan.')
                            ->options([
                                'normal' => 'Dapat Digunakan',
                                'blocked' => 'Tidak Dapat Digunakan',
                            ])
                            ->required()
                            ->default('normal'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->heading('Daftar lokasi')
            ->emptyStateHeading('Tidak ada lokasi sesuai pilihan')
            ->emptyStateDescription('Coba ubah pencarian atau filter, atau tambahkan data baru melalui tombol Tambah Lokasi.')
            ->emptyStateIcon('heroicon-o-folder-open')
            ->searchPlaceholder('Cari lokasi')
            ->filtersFormWidth('lg')
            ->filtersTriggerAction(fn ($action) => $action->label('Filter')->button()->color('gray'))
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button()->color('gray'))
            // Review #1 D-6: butuh hitungan cage yang menempati untuk
            // menentukan kosong/terisi — lihat Location::occupancyStatus().
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('occupyingCages'))
            ->columns([
                Tables\Columns\TextColumn::make('kode')->formatStateUsing(fn (?string $state) => LocationCode::html($state))
                    ->weight('semibold')
                    ->searchable(),
                Tables\Columns\TextColumn::make('chamber')
                    ->searchable(),
                Tables\Columns\TextColumn::make('baris')
                    ->searchable(),
                Tables\Columns\TextColumn::make('kolom')->label('Kolom')->placeholder('Belum dipetakan'),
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
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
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

                        // "kosong"/"terisi" lewat scope Location::hasRoom/isFull
                        // (subquery correlated di WHERE, bukan alias withCount --
                        // Postgres/MySQL tidak izinkan alias SELECT di WHERE) yang
                        // juga menangani kapasitas NULL (tidak dibatasi).
                        return $query->where('status', '!=', 'blocked')
                            ->{$value === 'kosong' ? 'hasRoom' : 'isFull'}();
                    }),
            ])
            ->headerActions([
                Tables\Actions\Action::make('roomMap')->label('Peta Kamar')->icon('heroicon-o-map')->url(fn () => RoomMap::getUrl()),
                Tables\Actions\Action::make('moveCage')->label('Pindah Lokasi')->icon('heroicon-o-arrows-right-left')->url(fn () => MoveCage::getUrl()),
                // Generate titik lantai untuk seluruh baris dan kolom kamar.
                Tables\Actions\Action::make('generateMassal')
                    ->label('Generate Massal')
                    ->color('gray')
                    ->modalHeading('Generate lokasi massal')
                    ->modalDescription('Buat lokasi untuk satu kamar sekaligus. Kode yang sudah terdaftar akan dilewati.')
                    ->modalSubmitActionLabel('Generate lokasi')
                    ->modalWidth('2xl')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->icon('heroicon-o-squares-plus')
                    ->form([
                        Forms\Components\TextInput::make('kamar')
                            ->label('Kamar')->required()->maxLength(50)->regex(Location::ROOM_NUMBER_PATTERN)
                            ->validationMessages(['regex' => 'Gunakan nomor kamar, contoh 1, tanpa awalan huruf atau nol.'])
                            ->helperText('Contoh: 1'),
                        Forms\Components\TextInput::make('jumlah_baris')
                            ->label('Jumlah Baris')->required()->numeric()->integer()->minValue(1)->maxValue(99),
                        Forms\Components\TextInput::make('jumlah_kolom')
                            ->label('Jumlah Kolom')->required()->numeric()->integer()->minValue(1)->maxValue(99),
                        Forms\Components\TextInput::make('kapasitas')
                            ->label('Kapasitas default (cage per lokasi)')->default(10)->numeric()->integer()->minValue(1)
                            ->placeholder('Tidak dibatasi')
                            ->helperText('Kosongkan = tidak dibatasi.'),
                    ])
                    ->action(function (array $data): void {
                        $hasil = app(LocationBatchGenerator::class)
                            ->generate($data['kamar'], (int) $data['jumlah_baris'], (int) $data['jumlah_kolom'], filled($data['kapasitas'] ?? null) ? (int) $data['kapasitas'] : null);

                        Notification::make()
                            ->success()
                            ->title($hasil['created'].' lokasi dibuat'.($hasil['skipped'] ? ', '.$hasil['skipped'].' sudah ada (dilewati)' : ''))
                            ->body($hasil['created'] ? 'Kode: '.$hasil['kode'][0].' s.d. '.end($hasil['kode']) : null)
                            ->send();
                    }),
                Tables\Actions\ImportAction::make()
                    ->label('Import CSV')
                    ->color('gray')
                    ->modalHeading('Import CSV — Lokasi')
                    ->modalDescription('Unggah CSV dan cocokkan kolomnya. Lokasi yang sudah ada diperbarui berdasarkan kode; kapasitas kosong mempertahankan kapasitas lama.')
                    ->modalWidth('3xl')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->importer(LocationImporter::class),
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
                Tables\Actions\EditAction::make()->label('Ubah')->color('gray'),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('cetakLabel')
                        ->label('Cetak Label')
                        ->icon('heroicon-o-printer')
                        ->url(fn (Location $record) => route('locations.label', $record))
                        ->openUrlInNewTab(),
                    GuardedDelete::action(),
                ])->label('Tindakan lainnya')->tooltip('Tindakan lainnya')->extraAttributes(['aria-label' => 'Tindakan lainnya'])->icon('heroicon-o-ellipsis-horizontal')->color('gray'),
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
