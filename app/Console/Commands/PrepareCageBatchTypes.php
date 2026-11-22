<?php

namespace App\Console\Commands;

use App\Models\PalletType;
use App\Services\ActivityLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PrepareCageBatchTypes extends Command
{
    protected $signature = 'cold-storage:prepare-cage-batches {--apply : Simpan dua jenis cage; tanpa opsi ini hanya pratinjau}';

    protected $description = 'Siapkan jenis cage besi batch 1/2 tanpa memindahkan aset lama yang belum diklasifikasikan';

    public function handle(): int
    {
        $rows = [
            ['kode' => 'CG-B1', 'nama' => 'Cage besi batch 1', 'tare_kg' => 147, 'notes' => 'Acuan handover: 147 kg; rentang sampel 146–150 kg. Aset lama menunggu daftar pembagian batch.'],
            ['kode' => 'CG-B2', 'nama' => 'Cage besi batch 2 (sementara)', 'tare_kg' => 161, 'notes' => 'Acuan sementara 161 kg dari satu sampel; verifikasi saat penimbangan. Aset lama menunggu daftar pembagian batch.'],
        ];
        $this->table(['Kode', 'Jenis', 'Acuan kg'], array_map(fn ($r) => [$r['kode'], $r['nama'], $r['tare_kg']], $rows));
        if (! $this->option('apply')) {
            $this->info('Pratinjau saja; aset lama tidak dipindahkan.');

            return self::SUCCESS;
        }
        DB::transaction(function () use ($rows): void {
            foreach ($rows as $row) {
                $existing = PalletType::where('kode', $row['kode'])->first();
                if ($existing) {
                    if ($existing->nama !== $row['nama']) {
                        throw new \RuntimeException('Kode '.$row['kode'].' dipakai jenis lain. Periksa master sebelum melanjutkan.');
                    }

                    continue;
                }
                $type = PalletType::create($row + ['asset_code_prefix' => 'C', 'tare_min_kg' => 140, 'tare_max_kg' => 170]);
                ActivityLogger::record('pallet_type.buat_batch', 'pallet_types', $type->id, ['kode' => $type->kode, 'tare_kg' => $type->tare_kg, 'source' => 'handover_20261121', 'existing_assets_reassigned' => false]);
            }
        });
        $this->info('Dua jenis siap. Jenis dan aset lama tetap menunggu klasifikasi.');

        return self::SUCCESS;
    }
}
