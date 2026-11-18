<?php

namespace App\Filament\Imports;

use App\Models\Location;
use App\UserRole;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Validation\ValidationException;

class LocationImporter extends Importer
{
    protected static ?string $model = Location::class;

    protected ?string $sourceCodeAlias = null;

    public static function getColumns(): array
    {
        return [
            // Kode baru mengikuti koordinat; perubahan koordinat existing harus lewat pemetaan.
            ImportColumn::make('kode')
                ->label('Kode Lokasi')
                ->guess(['kode', 'Kode lokasi'])
                ->rules(['nullable', 'max:255']),
            ImportColumn::make('chamber')
                ->label('Kamar')->guess(['chamber', 'Kamar'])
                ->requiredMapping()
                ->rules(['required', 'max:255']),
            ImportColumn::make('location_type')->label('Tipe lokasi')->guess(['location_type', 'Tipe lokasi'])->ignoreBlankState()->rules(['nullable', 'in:floor,rack']),
            ImportColumn::make('block')->label('Blok')->guess(['block', 'Blok'])->rules(['nullable', 'regex:/^[A-HJ-NP-Z]$/iD']),
            ImportColumn::make('lane')->label('Lajur')->guess(['lane', 'Lajur (dari pintu)', 'Lajur'])->numeric()->rules(['nullable', 'integer', 'min:1', 'max:50']),
            ImportColumn::make('depth')->label('Kedalaman')->guess(['depth', 'Kedalaman'])->numeric()->rules(['nullable', 'integer', 'in:1,2']),
            ImportColumn::make('position_number')->label('Nomor petak')->guess(['position_number', 'Nomor'])->numeric()->rules(['nullable', 'integer', 'min:1', 'max:99']),
            ImportColumn::make('rack_code')->label('Kode rak')->guess(['rack_code', 'Rak'])->rules(['nullable', 'regex:/^[A-HJ-NP-Z]$/iD']),
            ImportColumn::make('rack_column')->label('Kolom rak')->guess(['rack_column', 'Kolom'])->numeric()->rules(['nullable', 'integer', 'min:1', 'max:99']),
            ImportColumn::make('rack_level')->label('Level rak')->guess(['rack_level', 'Level'])->numeric()->rules(['nullable', 'integer', 'min:1', 'max:99']),
            ImportColumn::make('max_weight_kg')->label('Beban maks per posisi (kg)')->guess(['max_weight_kg', 'Beban maks per posisi (kg)'])
                ->numeric()->ignoreBlankState()->rules(['nullable', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2']),
            ImportColumn::make('baris')
                ->rules(['max:255']),
            ImportColumn::make('kolom')->numeric()->rules(['nullable', 'integer', 'min:1', 'max:99']),
            // Revisi A2 (K1): kosong = tidak dibatasi (lokasi baru). Untuk baris
            // yang SUDAH ada, sel kosong tidak menimpa kapasitas yang ada.
            ImportColumn::make('kapasitas')
                ->label('Kapasitas (cage)')->guess(['kapasitas', 'Kapasitas (cage)'])
                ->numeric()
                ->ignoreBlankState()
                ->rules(['nullable', 'integer', 'min:1']),
            // Review #1 D-6: nilai kolom di-rename aktif/nonaktif -> normal/blocked.
            ImportColumn::make('status')
                ->label('Ketersediaan')->guess(['status', 'Ketersediaan'])->ignoreBlankState()
                ->rules(['in:normal,blocked']),
        ];
    }

    public function resolveRecord(): ?Location
    {
        $this->sourceCodeAlias = null;
        if (filled($this->data['status'] ?? null)) {
            $this->data['status'] = match (mb_strtolower(trim($this->data['status']))) {
                'dapat digunakan', 'normal' => 'normal',
                'tidak dapat digunakan', 'blocked' => 'blocked',
                default => $this->data['status'],
            };
        }
        if (filled($this->data['location_type'] ?? null)) {
            $this->data['location_type'] = match (mb_strtolower(trim($this->data['location_type']))) {
                'lantai', 'floor' => 'floor', 'rak', 'rack' => 'rack', default => $this->data['location_type'],
            };
        }
        $kode = filled($this->data['kode'] ?? null) ? strtoupper(trim($this->data['kode'])) : null;
        $this->data['kode'] = $kode;
        if (filled($this->data['rack_code'] ?? null)) {
            if ($this->import->user->role !== UserRole::SUPERVISOR) {
                throw ValidationException::withMessages(['rack_code' => 'Konfigurasi posisi rak hanya dapat diimpor Supervisor.']);
            }
            if (filled($this->data['block'] ?? null) || filled($this->data['lane'] ?? null) || filled($this->data['depth'] ?? null)) {
                throw ValidationException::withMessages(['rack_code' => 'Posisi rak tidak memakai blok, lajur, atau kedalaman lantai.']);
            }
            $expectedCode = sprintf('%s-%s%02d-%d', $this->data['chamber'] ?? '', strtoupper($this->data['rack_code']), $this->data['rack_column'] ?? 0, $this->data['rack_level'] ?? 0);
            $existing = Location::where('kode', $kode ?: $expectedCode)->orWhere('legacy_kode', $kode ?: $expectedCode)->first();
            foreach (['max_weight_kg', 'kapasitas', 'status'] as $key) {
                if ($existing && blank($this->data[$key] ?? null)) {
                    $this->data[$key] = $existing->$key;
                }
            }
            $normalized = Location::normalizeRackData($this->data);
            if ($kode && $kode !== $normalized['kode']) {
                throw ValidationException::withMessages(['kode' => 'Kode tidak sesuai kamar, rak, kolom, dan level.']);
            }
            $this->data = array_merge($this->data, $normalized);
            $kode = $normalized['kode'];
        } elseif (($this->data['location_type'] ?? null) === 'rack'
            || filled($this->data['rack_column'] ?? null) || filled($this->data['rack_level'] ?? null) || filled($this->data['max_weight_kg'] ?? null)) {
            throw ValidationException::withMessages(['rack_code' => 'Lengkapi kode rak, kolom, dan level untuk mengimpor posisi rak.']);
        }
        if (filled($this->data['block'] ?? null)) {
            $normalized = Location::normalizeBlockData($this->data);
            if (filled($kode) && $kode !== $normalized['kode']) {
                $clientCode = sprintf('%s-%s%d', $normalized['chamber'], $normalized['block'], $normalized['position_number']);
                if ($kode !== $clientCode) {
                    throw ValidationException::withMessages(['kode' => 'Kode tidak sesuai kamar, blok, lajur, dan kedalaman.']);
                }
                $this->sourceCodeAlias = $kode;
            }
            $this->data = array_merge($this->data, $normalized);
            $kode = $normalized['kode'];
        }
        if (blank($kode) && filled($this->data['chamber'] ?? null) && filled($this->data['baris'] ?? null) && filled($this->data['kolom'] ?? null)) {
            $kode = Location::composeKode($this->data['chamber'], $this->data['baris'], $this->data['kolom']);
            $this->data['kode'] = $kode;
        }
        $existing = filled($kode) ? Location::where(fn ($q) => $q->where('kode', $kode)->orWhere('legacy_kode', $kode))->first() : null;
        if ($existing) {
            // An import may update capacity/status, never relocate existing stock or its barcode.
            foreach (['kode', 'chamber', 'baris', 'kolom', 'block', 'lane', 'depth', 'position_number', 'rack_code', 'rack_column', 'rack_level', 'location_type'] as $key) {
                $same = $key === 'baris' && is_numeric($this->data[$key] ?? null) && is_numeric($existing->$key) ? (int) $this->data[$key] === (int) $existing->$key : (string) ($this->data[$key] ?? '') === (string) $existing->$key;
                if (filled($this->data[$key] ?? null) && ! $same && ! ($key === 'kode' && $this->data[$key] === $existing->legacy_kode)) {
                    throw ValidationException::withMessages([$key => 'Koordinat lokasi existing tidak boleh diubah melalui import. Gunakan Petakan Lokasi Lama.']);
                }
                $this->data[$key] = $existing->$key;
            }

            return $existing;
        }
        if (filled($this->data['block'] ?? null) || filled($this->data['rack_code'] ?? null)) {
            return new Location(['kode' => $kode]);
        }
        if (isset($this->data['baris']) && ctype_digit((string) $this->data['baris'])) {
            $this->data['baris'] = (int) $this->data['baris'];
        }
        validator($this->data, [
            'chamber' => ['required', 'regex:'.Location::ROOM_NUMBER_PATTERN, 'max:50'],
            'baris' => 'required|integer|min:1|max:99',
            'kolom' => 'required|integer|min:1|max:99',
        ])->validate();
        $canonical = Location::composeKode($this->data['chamber'], $this->data['baris'], $this->data['kolom']);
        if (filled($kode) && $kode !== $canonical) {
            throw ValidationException::withMessages(['kode' => 'Kode harus sesuai nomor kamar–baris–kolom, contoh 4-03-05.']);
        }
        $this->data['kode'] = $canonical;
        $this->data['chamber'] = strtoupper($this->data['chamber']);
        $this->data['baris'] = sprintf('%02d', (int) $this->data['baris']);

        return new Location(['kode' => $canonical]);
    }

    protected function beforeSave(): void
    {
        if (! $this->sourceCodeAlias) {
            return;
        }
        if (Location::whereKeyNot($this->record->id)->where(fn ($q) => $q->where('kode', $this->sourceCodeAlias)->orWhere('legacy_kode', $this->sourceCodeAlias))->exists()) {
            throw ValidationException::withMessages(['kode' => 'Kode client sudah dipakai lokasi lain. Tidak ada kode yang ditimpa.']);
        }
        if (blank($this->record->legacy_kode)) {
            $this->record->legacy_kode = $this->sourceCodeAlias;
        }
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $body = 'Import lokasi selesai, '.number_format($import->successful_rows).' '.str('baris')->plural($import->successful_rows).' berhasil diimport.';

        if ($failedRowsCount = $import->getFailedRowsCount()) {
            $body .= ' '.number_format($failedRowsCount).' '.str('baris')->plural($failedRowsCount).' gagal diimport.';
        }

        return $body;
    }
}
