<?php

namespace App\Filament\Imports;

use App\Models\Location;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Validation\ValidationException;

class LocationImporter extends Importer
{
    protected static ?string $model = Location::class;

    public static function getColumns(): array
    {
        return [
            // Kode baru mengikuti koordinat; perubahan koordinat existing harus lewat pemetaan.
            ImportColumn::make('kode')
                ->label('Kode Lokasi')
                ->rules(['nullable', 'max:255']),
            ImportColumn::make('chamber')
                ->requiredMapping()
                ->rules(['required', 'max:255']),
            ImportColumn::make('block')->label('Blok')->rules(['nullable', 'regex:/^[A-HJ-NP-Z]$/iD']),
            ImportColumn::make('lane')->label('Lajur')->numeric()->rules(['nullable', 'integer', 'min:1', 'max:50']),
            ImportColumn::make('depth')->label('Kedalaman')->numeric()->rules(['nullable', 'integer', 'in:1,2']),
            ImportColumn::make('position_number')->label('Nomor petak')->numeric()->rules(['nullable', 'integer', 'min:1', 'max:99']),
            ImportColumn::make('baris')
                ->rules(['max:255']),
            ImportColumn::make('kolom')->numeric()->rules(['nullable', 'integer', 'min:1', 'max:99']),
            // Revisi A2 (K1): kosong = tidak dibatasi (lokasi baru). Untuk baris
            // yang SUDAH ada, sel kosong tidak menimpa kapasitas yang ada.
            ImportColumn::make('kapasitas')
                ->numeric()
                ->ignoreBlankState()
                ->rules(['nullable', 'integer', 'min:1']),
            // Review #1 D-6: nilai kolom di-rename aktif/nonaktif -> normal/blocked.
            ImportColumn::make('status')
                ->rules(['in:normal,blocked']),
        ];
    }

    public function resolveRecord(): ?Location
    {
        $kode = $this->data['kode'] ?? null;
        if (filled($this->data['block'] ?? null)) {
            $normalized = Location::normalizeBlockData($this->data);
            if (filled($kode) && $kode !== $normalized['kode']) {
                throw ValidationException::withMessages(['kode' => 'Kode tidak sesuai kamar, blok, lajur, dan kedalaman.']);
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
            foreach (['kode', 'chamber', 'baris', 'kolom', 'block', 'lane', 'depth', 'position_number'] as $key) {
                $same = $key === 'baris' && is_numeric($this->data[$key] ?? null) && is_numeric($existing->$key) ? (int) $this->data[$key] === (int) $existing->$key : (string) ($this->data[$key] ?? '') === (string) $existing->$key;
                if (filled($this->data[$key] ?? null) && ! $same && ! ($key === 'kode' && $this->data[$key] === $existing->legacy_kode)) {
                    throw ValidationException::withMessages([$key => 'Koordinat lokasi existing tidak boleh diubah melalui import. Gunakan Petakan Lokasi Lama.']);
                }
                $this->data[$key] = $existing->$key;
            }

            return $existing;
        }
        if (filled($this->data['block'] ?? null)) {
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

    public static function getCompletedNotificationBody(Import $import): string
    {
        $body = 'Import lokasi selesai, '.number_format($import->successful_rows).' '.str('baris')->plural($import->successful_rows).' berhasil diimport.';

        if ($failedRowsCount = $import->getFailedRowsCount()) {
            $body .= ' '.number_format($failedRowsCount).' '.str('baris')->plural($failedRowsCount).' gagal diimport.';
        }

        return $body;
    }
}
