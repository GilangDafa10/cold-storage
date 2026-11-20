<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Filament\Support\GuardedDelete;
use App\Models\User;
use App\Services\PdaDeviceService;
use App\Services\UserAccountService;
use App\UserRole;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'Pengaturan';

    protected static ?string $navigationLabel = 'Users';

    protected static ?string $modelLabel = 'User';

    protected static ?string $pluralModelLabel = 'Users';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Identitas pengguna')
                    ->columnSpanFull()
                    ->description('Nama, username, dan alamat email pengguna.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('Nama')
                            ->required()
                            ->maxLength(255),
                        // Revisi P2-4: login pakai username (huruf kecil).
                        Forms\Components\TextInput::make('username')
                            ->label('Username (dipakai untuk login)')
                            ->required()
                            ->maxLength(50)
                            ->regex('/^[A-Za-z0-9._-]+$/')
                            ->validationMessages(['regex' => 'Hanya huruf, angka, titik, strip, dan garis bawah (tanpa spasi).'])
                            ->dehydrateStateUsing(fn (?string $state) => mb_strtolower(trim((string) $state)))
                            ->rule(fn (?User $record) => function (string $attribute, mixed $value, \Closure $fail) use ($record) {
                                $exists = User::whereRaw('lower(username) = ?', [mb_strtolower(trim((string) $value))])
                                    ->when($record, fn ($q) => $q->where('id', '!=', $record->id))
                                    ->exists();
                                if ($exists) {
                                    $fail('Username sudah dipakai.');
                                }
                            }),
                        Forms\Components\TextInput::make('email')
                            ->label('Email (opsional, tidak dipakai login)')
                            ->email()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255),
                    ]),
                Forms\Components\Section::make('Akses akun')
                    ->columnSpanFull()
                    ->description('Peran pengguna dan kata sandi akun.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Forms\Components\Toggle::make('is_active')
                            ->label('Akun aktif')->default(true)
                            ->helperText('Akun nonaktif tidak dapat mengakses aplikasi.')
                            ->disabled(fn (?User $record) => $record?->id === auth()->id()),
                        Forms\Components\Select::make('role')
                            ->label('Role')
                            ->options(collect(UserRole::cases())->mapWithKeys(fn ($r) => [$r->value => $r->label()]))
                            ->required()
                            ->live()
                            ->default(UserRole::ADMIN->value),
                        Forms\Components\Select::make('forklift_zone')->label('Zona Forklift')
                            ->options(['room' => 'Forklift Kamar — lantai atas', 'dock' => 'Forklift Dock — lantai bawah'])
                            ->visible(fn (Forms\Get $get) => in_array($get('role'), [UserRole::FORKLIFT_DRIVER, UserRole::FORKLIFT_DRIVER->value], true))
                            ->default('room')->required(fn (?User $record) => $record === null)
                            ->helperText('Selesaikan tugas yang dikunci sebelum mengganti zona.'),
                        Forms\Components\Toggle::make('can_create_operational_master')
                            ->label('Boleh tambah Pelanggan / SKU')
                            ->helperText('Khusus Admin utama yang ditunjuk. Tidak memberikan akses tarif atau penerbitan invoice.')
                            ->default(false)
                            ->visible(fn (Forms\Get $get): bool => in_array($get('role'), [UserRole::ADMIN, UserRole::ADMIN->value], true))
                            ->dehydrateStateUsing(fn (bool $state, Forms\Get $get): bool => in_array($get('role'), [UserRole::ADMIN, UserRole::ADMIN->value], true) && $state)
                            ->dehydratedWhenHidden(),
                        Forms\Components\TextInput::make('password')
                            ->label('Password')
                            ->helperText(fn (string $operation) => $operation === 'edit' ? 'Kosongkan untuk mempertahankan password saat ini.' : 'Password digunakan bersama username untuk login.')
                            ->password()
                            ->revealable()
                            ->dehydrateStateUsing(fn (string $state): string => Hash::make($state))
                            // Kosongkan saat edit = password tidak berubah.
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('pda_pin')
                            ->label('PIN Forklift / Gate (6 digit)')
                            ->helperText('PIN personal untuk akun Forklift atau Gate / Security. Kosongkan untuk mempertahankan PIN sebelumnya; login password tetap tersedia.')
                            ->password()->revealable()->inputMode('numeric')
                            ->rule('regex:/^[0-9]{6}$/')->maxLength(6)
                            ->required(fn (Forms\Get $get, ?User $record): bool => in_array($get('role'), [UserRole::FORKLIFT_DRIVER, UserRole::FORKLIFT_DRIVER->value, UserRole::GATE_SECURITY, UserRole::GATE_SECURITY->value], true) && ! $record?->pda_pin)
                            ->afterStateHydrated(fn (Forms\Components\TextInput $component) => $component->state(null))
                            ->visible(fn (Forms\Get $get) => in_array($get('role'), [UserRole::FORKLIFT_DRIVER, UserRole::FORKLIFT_DRIVER->value, UserRole::GATE_SECURITY, UserRole::GATE_SECURITY->value], true))
                            ->dehydrateStateUsing(fn (string $state): string => Hash::make($state))
                            ->dehydrated(fn (?string $state, Forms\Get $get): bool => filled($state) && in_array($get('role'), [UserRole::FORKLIFT_DRIVER, UserRole::FORKLIFT_DRIVER->value, UserRole::GATE_SECURITY, UserRole::GATE_SECURITY->value], true)),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->withoutRecordDrawer()
            ->heading(null)
            ->emptyStateHeading('Tidak ada user sesuai pilihan')
            ->emptyStateDescription(fn (): string => static::canCreate()
                ? 'Coba ubah pencarian atau filter, atau tambahkan data baru melalui tombol + User.'
                : 'Coba ubah pencarian atau filter pengguna.')
            ->emptyStateIcon('heroicon-o-folder-open')
            ->searchPlaceholder('Cari user')
            ->filtersFormWidth('lg')
            ->filtersTriggerAction(fn ($action) => $action->label('Filter')->button()->color('gray'))
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button()->color('gray'))
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->wrap()->label('Nama & Email')->weight('bold')
                    ->description(fn (User $record): string => $record->email ?: 'Email belum diisi')
                    ->searchable(['name', 'email'])
                    ->width('240px')->extraCellAttributes(['style' => 'min-width: 210px']),
                Tables\Columns\TextColumn::make('username')->label('Username')->searchable(),
                Tables\Columns\TextColumn::make('pda_device_id')->label('PDA aktif')
                    ->formatStateUsing(fn (?string $state): string => $state ? 'PDA '.substr($state, 0, 8) : 'Belum terhubung')
                    ->placeholder('Belum terhubung'),
                Tables\Columns\TextColumn::make('role')->label('Role')->badge()
                    ->formatStateUsing(fn (UserRole $state) => $state->label())
                    ->color(fn (UserRole $state): string => match ($state) {
                        UserRole::SUPERVISOR => 'success', UserRole::ADMIN => 'info',
                        UserRole::FORKLIFT_DRIVER => 'warning', default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('is_active')->label('Status')->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger'),
                Tables\Columns\TextColumn::make('created_at')->label('Joined At')
                    ->dateTime('d/m/Y H:i')->timezone(config('app.timezone')),
                Tables\Columns\TextColumn::make('last_activity_at')->label('Last Activity')
                    ->dateTime('d/m/Y H:i')->timezone(config('app.timezone'))->placeholder('Belum tercatat'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('is_active')->label('Status')->options(['1' => 'Aktif', '0' => 'Nonaktif']),
                Tables\Filters\SelectFilter::make('role')
                    ->options(collect(UserRole::cases())->mapWithKeys(fn ($r) => [$r->value => $r->label()])),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('releasePda')->label('Lepaskan PDA aktif')->icon('heroicon-o-device-phone-mobile')
                        ->visible(fn (User $record): bool => $record->role === UserRole::FORKLIFT_DRIVER && filled($record->pda_device_id))
                        ->authorize(fn (User $record): bool => static::canEdit($record))
                        ->modalDescription('Pakai setelah operator berhenti dan seluruh hasil tersinkron. Tugas terkunci harus diselesaikan atau dilepas lebih dahulu. Perangkat lama wajib login kembali.')
                        ->form([
                            Forms\Components\Hidden::make('expected_device')->default(fn (User $record) => $record->pda_device_id)->required()->rules(['uuid']),
                            Forms\Components\Textarea::make('reason')->label('Alasan ganti PDA')->required()->minLength(5)->maxLength(1000),
                            Forms\Components\Checkbox::make('verified')->label('Operator berhenti dan tidak ada hasil offline yang tertunda.')->accepted(),
                        ])
                        ->action(function (User $record, array $data): void {
                            Gate::authorize('update', $record);
                            app(PdaDeviceService::class)->release($record, auth()->user(), $data['expected_device'], $data['reason']);
                            Notification::make()->success()->title('PDA dilepas. Operator dapat login pada PDA pengganti.')->send();
                        }),
                    Tables\Actions\Action::make('changePassword')->label('Ubah Password')->icon('heroicon-o-key')
                        ->authorize(fn (User $record): bool => static::canEdit($record))
                        ->modalHeading('Ubah Password')->modalDescription(fn (User $record): string => $record->name.' · @'.$record->username)
                        ->modalWidth('md')->modalSubmitActionLabel('Simpan Password')
                        ->form([
                            Forms\Components\TextInput::make('password')->label('Password Baru')
                                ->password()->revealable()->required()->minLength(8)->maxLength(255)->confirmed(),
                            Forms\Components\TextInput::make('password_confirmation')->label('Konfirmasi Password')
                                ->password()->revealable()->required()->dehydrated(false),
                        ])
                        ->action(function (User $record, array $data): void {
                            Gate::authorize('update', $record);
                            app(UserAccountService::class)->update($record, ['password' => Hash::make($data['password'])]);
                            Notification::make()->success()->title('Password berhasil diperbarui')->send();
                        }),
                    Tables\Actions\EditAction::make()->label('Edit User')->icon('heroicon-o-pencil-square')
                        ->url(null)->slideOver(false)->modalWidth('2xl')
                        ->modalHeading('Edit User')->modalSubmitActionLabel('Simpan Perubahan')
                        ->mutateRecordDataUsing(function (array $data): array {
                            $data['password'] = null;
                            $data['pda_pin'] = null;

                            return $data;
                        }),
                    GuardedDelete::action(fn (User $record): bool => app(UserAccountService::class)->delete($record))->label('Delete User')->icon('heroicon-o-trash')
                        ->modalHeading('Hapus User')
                        ->modalDescription(fn (User $record): string => 'Hapus '.$record->name.' (@'.$record->username.')?')
                        ->authorize(fn (): bool => static::canViewAny())
                        ->disabled(fn (User $record): bool => ! static::canDelete($record))
                        ->tooltip(fn (User $record): ?string => static::canDelete($record) ? null : 'Anda tidak memiliki izin menghapus akun ini.')
                        ->before(fn (User $record) => Gate::authorize('delete', $record)),
                ])->label('Tindakan User')->tooltip('Tindakan User')->extraAttributes(['aria-label' => 'Tindakan User'])
                    ->icon('heroicon-o-ellipsis-horizontal')->color('gray'),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
