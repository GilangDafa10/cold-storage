<?php

namespace App\Console\Commands;

use App\Services\WarehouseLocationNormalizer;
use Illuminate\Console\Command;

class NormalizeWarehouseLocations extends Command
{
    protected $signature = 'locations:normalize-warehouse {--apply : Terapkan perubahan yang telah diperiksa} {--capacity= : Opsi lama, kapasitas petak sekarang mengikuti Pengaturan}';

    protected $description = 'Seragamkan kode dan koordinat lokasi tanpa mengganti ID atau barcode lama';

    public function handle(WarehouseLocationNormalizer $normalizer): int
    {
        if ($this->option('capacity') !== null) {
            $this->warn('Opsi --capacity diabaikan. Ubah Tinggi tumpukan maksimal di Pengaturan.');
        }
        $changes = $normalizer->run((bool) $this->option('apply'));
        $this->table(['ID', 'Kode lama', 'Kode baru', 'Kapasitas'], array_map(fn ($row) => [$row['id'], $row['before']['kode'], $row['after']['kode'], $row['after']['kapasitas']], $changes));
        $this->info(count($changes).' lokasi '.($this->option('apply') ? 'diperbarui.' : 'dalam pratinjau; gunakan --apply untuk menerapkan.'));

        return self::SUCCESS;
    }
}
