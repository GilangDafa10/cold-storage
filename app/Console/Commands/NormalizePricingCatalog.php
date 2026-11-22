<?php

namespace App\Console\Commands;

use App\Models\PricingType;
use App\Services\ActivityLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class NormalizePricingCatalog extends Command
{
    protected $signature = 'pricing:normalize-catalog {--apply : Terapkan setelah memeriksa pratinjau}';

    protected $description = 'Rapikan alias katalog Kent tanpa mengubah tarif, referensi stok, atau invoice lama';

    public function handle(): int
    {
        // Explicit known aliases only; custom services and rates awaiting Kent remain intact.
        $catalog = [
            ['ST-PLT', 'Storage - Pallet', ['Storage Pallet Month']],
            ['ST-KGD', 'Storage - KG Daily', ['Storage Day', 'Sewa Penyimpanan Harian']],
            ['ST-KGM', 'Storage - KG Monthly', ['Storage KG Month']],
            ['IN-PLT', 'Inbound - Pallet', ['Inbound']],
            ['OUT-PLT', 'Outbound - Pallet', ['Outbound']],
            ['PLUG', 'Plug In - Hour', ['Plug In']],
            ['OT', 'Overtime - Hour', ['Overtime']],
            ['BM-KG', 'BM-KG', ['Bongkar Muat Terpadu']],
        ];
        $changes = DB::transaction(function () use ($catalog): array {
            $types = PricingType::orderBy('id')->lockForUpdate()->get();
            $changes = [];
            foreach ($catalog as [$code, $name, $aliases]) {
                $canonical = $types->where('nama', $name)->whereNull('archived_at')->first();
                if (! $canonical) {
                    throw ValidationException::withMessages(['catalog' => 'Jenis utama tidak ditemukan: '.$name]);
                }
                if ($types->contains(fn ($type) => $type->kode === $code && $type->id !== $canonical->id)) {
                    throw ValidationException::withMessages(['catalog' => 'Kode sudah digunakan: '.$code]);
                }
                $before = $canonical->only(['kode', 'unit']);
                $canonical->kode = $code;
                if (in_array($canonical->trigger, ['plug_in', 'overtime'], true)) {
                    $canonical->unit = 'Hour';
                }
                if ($canonical->isDirty()) {
                    $changes[] = ['id' => $canonical->id, 'before' => $before, 'after' => $canonical->only(['kode', 'unit'])];
                    if ($this->option('apply')) {
                        $canonical->save();
                        ActivityLogger::record('pricing.catalog_normalized', 'pricing_types', $canonical->id, end($changes));
                    }
                }
                foreach ($types->whereIn('nama', [...$aliases, $name])->whereNull('archived_at') as $alias) {
                    if ($alias->id === $canonical->id) {
                        continue;
                    }
                    // Refuse to hide any similarly named service with a different calculation.
                    foreach (['billing_basis', 'trigger', 'qty_basis', 'minimum_hari'] as $field) {
                        if ($alias->$field != $canonical->$field) {
                            throw ValidationException::withMessages(['catalog' => 'Aturan alias berbeda: #'.$alias->id.' '.$alias->nama]);
                        }
                    }
                    $changes[] = ['id' => $alias->id, 'nama' => $alias->nama, 'action' => 'archive', 'canonical_id' => $canonical->id];
                    if ($this->option('apply')) {
                        // Do not reassign IDs: existing agreements and billing ledger keys must survive.
                        $alias->archived_at = now();
                        $alias->save();
                        ActivityLogger::record('pricing.catalog_archived', 'pricing_types', $alias->id, end($changes));
                    }
                }
            }

            return $changes;
        });
        $this->line(json_encode(['applied' => (bool) $this->option('apply'), 'changes' => $changes], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
