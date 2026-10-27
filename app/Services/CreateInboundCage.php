<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\InboundOrder;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CreateInboundCage
{
    public function __construct(
        private readonly CageLookupService $cageLookup,
        private readonly TareCalculatorService $tareCalculator,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(InboundOrder $order, array $data): Cage
    {
        Validator::make($data, [
            'jumlah_dus' => ['nullable', 'integer', 'min:1'],
            'gross_kg' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'tare_kg' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'lot_no' => ['required', 'string', 'max:255'],
            'expiry_date' => ['nullable', 'date'],
            'stock_status' => ['sometimes', 'in:Normal,Hold,Damaged'],
        ])->validate();
        $data['jumlah_dus'] = filled($data['jumlah_dus'] ?? null) ? (int) $data['jumlah_dus'] : null;
        $order->loadMissing('customer');
        $product = Product::findOrFail($data['product_id']);

        $storageTypeIds = $order->customer->storagePricingTypes()->pluck('id');
        $pricingTypeId = $data['pricing_type_id'] ?? null;

        if (($storageTypeIds->isNotEmpty() && blank($pricingTypeId))
            || (filled($pricingTypeId) && ! $storageTypeIds->contains((int) $pricingTypeId))) {
            throw ValidationException::withMessages([
                'pricing_type_id' => 'Pilih pricing type storage yang sudah punya tarif untuk customer ini.',
            ]);
        }

        if ($product->customer_id !== $order->customer_id) {
            throw ValidationException::withMessages([
                'product_id' => 'SKU yang dipilih bukan milik customer yang sama dengan Inbound Order ini.',
            ]);
        }

        $asset = $this->cageLookup->findAsset((string) ($data['cage_asset_kode'] ?? ''));

        if (! $asset) {
            throw ValidationException::withMessages([
                'cage_asset_kode' => 'Kode Cage tidak ditemukan di Master Data Cage Asset.',
            ]);
        }

        $defaultTare = (float) $asset->palletType->tare_kg;
        $tare = filled($data['tare_kg'] ?? null) ? (float) $data['tare_kg'] : $defaultTare;
        $tareOverridden = filled($data['tare_kg'] ?? null)
            && number_format($tare, 2, '.', '') !== number_format($defaultTare, 2, '.', '');
        $reason = trim((string) ($data['tare_alasan'] ?? ''));

        if ($tare < 0 || $tare >= (float) $data['gross_kg']) {
            throw ValidationException::withMessages([
                'tare_kg' => 'Tare harus ≥ 0 dan lebih kecil dari berat kotor.',
            ]);
        }

        if ($tareOverridden && mb_strlen($reason) < 5) {
            throw ValidationException::withMessages([
                'tare_alasan' => 'Alasan ubah tare wajib diisi (minimal 5 karakter).',
            ]);
        }

        $netKg = $this->tareCalculator->netWeight((float) $data['gross_kg'], $tare);
        if ($netKg <= 0) {
            throw ValidationException::withMessages(['gross_kg' => 'Berat bersih harus lebih dari 0 kg pada presisi 0,01 kg.']);
        }

        return DB::transaction(function () use ($order, $product, $asset, $data, $tare, $tareOverridden, $reason, $netKg): Cage {
            $lockedAsset = CageAsset::query()->whereKey($asset->id)->lockForUpdate()->firstOrFail();

            if ($message = $this->cageLookup->canBeFilled($lockedAsset)) {
                throw ValidationException::withMessages([
                    'cage_asset_kode' => $message.' Scan cage lain yang kosong dan berkondisi Baik.',
                ]);
            }

            $cage = Cage::create([
                'cage_asset_id' => $lockedAsset->id,
                'inbound_id' => $order->id,
                'product_id' => $product->id,
                'customer_id' => $order->customer_id,
                'jumlah_dus_awal' => $data['jumlah_dus'],
                'jumlah_dus_sisa' => $data['jumlah_dus'],
                'pallet_type_id' => $lockedAsset->pallet_type_id,
                'pricing_type_id' => $data['pricing_type_id'] ?? null,
                'gross_kg' => $data['gross_kg'],
                'tare_kg' => $tare,
                'tare_alasan' => $tareOverridden ? $reason : null,
                'net_kg' => $netKg,
                'lot_no' => $data['lot_no'],
                'expiry_date' => $data['expiry_date'] ?? null,
                'status' => CageStatus::PENDING,
                'stock_status' => $data['stock_status'] ?? 'Normal',
                'tgl_masuk' => now()->toDateString(),
            ]);

            StockMovement::create([
                'cage_id' => $cage->id,
                'tipe' => 'IN',
                'dus' => $data['jumlah_dus'],
                'net_kg' => $netKg,
                'tanggal' => now()->toDateString(),
                'ref_type' => InboundOrder::class,
                'ref_id' => $order->id,
                'user_id' => auth()->id(),
            ]);

            $order->syncStatusFromCages();
            ActivityLogger::record('inbound.buat_cage', 'cages', $cage->id);

            return $cage;
        });
    }
}
