<?php

namespace App\Filament\Imports;

use App\CageAssetKondisi;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\PalletType;
use App\Services\CageAssetIdGenerator;
use App\UserRole;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Client asset sheets retain physical tags; old Nomor Lama imports remain supported. */
class CageAssetImporter extends Importer
{
    protected static ?string $model = CageAsset::class;

    protected PalletType $resolvedPalletType;

    public function __invoke(array $data): void
    {
        DB::transaction(fn () => parent::__invoke($data));
    }

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('kode')->label('Kode aset')->guess(['Kode aset', 'kode'])->ignoreBlankState()->rules(['nullable', 'string', 'max:255'])
                ->fillRecordUsing(fn () => null),
            ImportColumn::make('nomor_lama')->label('Nomor Lama')->ignoreBlankState()->rules(['nullable', 'string', 'max:255']),
            ImportColumn::make('jenis_palet')->label('Jenis Palet')->guess(['Jenis palet', 'jenis_palet'])->requiredMapping()->rules(['required', 'string', 'max:255'])
                ->fillRecordUsing(function (CageAsset $record, CageAssetImporter $importer): void {
                    if (! $record->exists) {
                        $record->pallet_type_id = $importer->resolvedPalletType->id;
                    }
                }),
            ImportColumn::make('individual_tare_kg')->label('Tare individual (kg)')->guess(['Tare individual (kg)', 'individual_tare_kg'])
                ->numeric()->ignoreBlankState()->rules(['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2']),
            ImportColumn::make('owner')->label('Pemilik cage')->guess(['Pemilik cage', 'owner'])->ignoreBlankState()->rules(['nullable', 'string', 'max:255'])
                ->fillRecordUsing(function (CageAsset $record, ?string $state): void {
                    if (blank($state)) {
                        return;
                    }
                    if (mb_strtolower(trim($state)) === 'kent') {
                        $record->owner_customer_id = null;

                        return;
                    }
                    $customers = Customer::where('kode', trim($state))->orWhere('nama', trim($state))->get();
                    if ($customers->count() !== 1) {
                        throw ValidationException::withMessages(['owner' => 'Pemilik harus Kent atau kode/nama satu pelanggan yang sudah terdaftar.']);
                    }
                    $record->owner_customer_id = $customers->sole()->id;
                }),
            ImportColumn::make('kondisi')->label('Kondisi')->guess(['Kondisi', 'kondisi'])->ignoreBlankState()
                ->rules(['nullable', 'in:baik,rusak,perbaikan,Baik,Rusak,Perbaikan,BAIK,RUSAK,PERBAIKAN'])
                ->fillRecordUsing(function (CageAsset $record, ?string $state): void {
                    if (filled($state)) {
                        $record->kondisi = CageAssetKondisi::from(mb_strtolower(trim($state)));
                    }
                }),
            ImportColumn::make('notes')->label('Catatan')->guess(['Catatan', 'notes'])->ignoreBlankState()->rules(['nullable', 'string', 'max:5000']),
        ];
    }

    public function resolveRecord(): ?CageAsset
    {
        $code = filled($this->columnMap['kode'] ?? null) ? trim((string) ($this->data['kode'] ?? '')) : '';
        $legacy = filled($this->columnMap['nomor_lama'] ?? null) ? trim((string) ($this->data['nomor_lama'] ?? '')) : '';
        if ($code === '' && $legacy === '') {
            throw ValidationException::withMessages(['kode' => 'Petakan Kode aset dari sheet client, atau Nomor Lama untuk impor format lama.']);
        }
        $type = trim((string) ($this->data['jenis_palet'] ?? ''));
        $types = PalletType::where('kode', $type)->orWhere('nama', $type)->get();
        if ($types->count() !== 1) {
            throw ValidationException::withMessages(['jenis_palet' => 'Jenis palet harus cocok dengan satu kode atau nama di Master Jenis Palet.']);
        }
        $this->resolvedPalletType = $types->sole();
        $record = $code !== ''
            ? CageAsset::where('kode', $code)->lockForUpdate()->first()
            : CageAsset::where('nomor_lama', $legacy)->lockForUpdate()->first();
        if ($code !== '' && $record && $record->pallet_type_id !== $this->resolvedPalletType->id) {
            throw ValidationException::withMessages(['jenis_palet' => 'Jenis palet aset existing tidak boleh diganti melalui impor.']);
        }
        $user = $this->import->user->fresh();
        abort_unless($user?->is_active && $user->role?->canAccessBackOffice(), 403);
        Gate::forUser($user)->authorize($record ? 'update' : 'create', $record ?? CageAsset::class);
        if (filled($this->columnMap['individual_tare_kg'] ?? null) && filled($this->data['individual_tare_kg'] ?? null)
            && $user->role !== UserRole::SUPERVISOR) {
            throw ValidationException::withMessages(['individual_tare_kg' => 'Hanya Supervisor dapat mengimpor tare individual.']);
        }

        return $record ?? new CageAsset($code !== '' ? ['kode' => $code, 'barcode' => $code] : ['nomor_lama' => $legacy]);
    }

    public function beforeSave(): void
    {
        if (! $this->record->exists && blank($this->record->kode)) {
            $code = app(CageAssetIdGenerator::class)->generate($this->resolvedPalletType);
            $this->record->kode = $code;
            $this->record->barcode = $code;
        }
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $body = 'Import Cage Asset selesai, '.number_format($import->successful_rows).' baris berhasil diimport.';
        if ($failedRowsCount = $import->getFailedRowsCount()) {
            $body .= ' '.number_format($failedRowsCount).' baris gagal diimport.';
        }

        return $body;
    }
}
