<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use App\UserRole;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Hash;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'User';

    protected static ?string $modelLabel = 'User';

    protected static ?string $pluralModelLabel = 'User';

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
                        Forms\Components\Select::make('role')
                            ->label('Role')
                            ->options(collect(UserRole::cases())->mapWithKeys(fn ($r) => [$r->value => $r->label()]))
                            ->required()
                            ->default(UserRole::ADMIN->value),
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
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->heading('Daftar user')
            ->emptyStateHeading('Tidak ada user sesuai pilihan')
            ->emptyStateDescription('Coba ubah pencarian atau filter, atau tambahkan data baru melalui tombol Tambah User.')
            ->emptyStateIcon('heroicon-o-folder-open')
            ->searchPlaceholder('Cari user')
            ->filtersFormWidth('lg')
            ->filtersTriggerAction(fn ($action) => $action->label('Filter')->button()->color('gray'))
            ->toggleColumnsTriggerAction(fn ($action) => $action->label('Kolom')->button()->color('gray'))
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->wrap()
                    ->label('Nama')
                    ->searchable(),
                Tables\Columns\TextColumn::make('username')
                    ->searchable(),
                Tables\Columns\TextColumn::make('email')
                    ->placeholder('—')
                    ->searchable(),
                Tables\Columns\TextColumn::make('role')
                    ->badge()
                    ->formatStateUsing(fn (UserRole $state) => $state->label()),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('role')
                    ->options(collect(UserRole::cases())->mapWithKeys(fn ($r) => [$r->value => $r->label()])),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->label('Ubah')->color('gray'),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\DeleteAction::make(),
                ])->label('Tindakan lainnya')->tooltip('Tindakan lainnya')->extraAttributes(['aria-label' => 'Tindakan lainnya'])->icon('heroicon-o-ellipsis-horizontal')->color('gray'),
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
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
