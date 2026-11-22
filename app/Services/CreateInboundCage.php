<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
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
        $data['lot_no'] = filled($data['lot_no'] ?? null) ? trim($data['lot_no'])
            : $order->defaultLot();
        Validator::make($data, [
            'untagged_pallet' => ['sometimes', 'boolean'],
            'untagged_pallet_type_id' => [Rule::requiredIf((bool) ($data['untagged_pallet'] ?? false)), 'nullable', 'integer', 'exists:pallet_types,id'],
            'untagged_owner' => ['sometimes', 'nullable', 'in:customer,kent'],
            'cage_asset_kode' => ($data['untagged_pallet'] ?? false) ? ['prohibited'] : ['required', 'string'],
            'jumlah_dus' => ['nullable', 'integer', 'min:1'],
            'gross_kg' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'tare_kg' => ['required', 'numeric', 'min:0', 'max:999999.99', 'decimal:0,2'],
            'weight_variance_reason' => ['nullable', 'string', 'max:1000'],
            'lot_no' => ['required', 'string', 'max:255'],
            'expiry_date' => ['nullable', 'date'],
            'stock_status' => ['sometimes', 'in:Normal,Hold,Damaged'],
        ], ['lot_no.required' => 'Isi lot manual atau lengkapi nomor kontainer, surat jalan customer, atau plat truk.'])->validate();
        if (filled($data['expiry_date'] ?? null) && Carbon::parse($data['expiry_date'])->startOfDay()->lt(today())
            && ($data['stock_status'] ?? 'Normal') === 'Normal') {
            $data['stock_status'] = 'Hold';
        }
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

        $untagged = (bool) ($data['untagged_pallet'] ?? false);
        $asset = $untagged ? null : $this->cageLookup->findAsset((string) ($data['cage_asset_kode'] ?? ''));

        if (! $untagged && ! $asset) {
            throw ValidationException::withMessages([
                'cage_asset_kode' => $this->cageLookup->closedReceiptMessage((string) ($data['cage_asset_kode'] ?? '')) ?? 'Kode Cage tidak ditemukan di Master Data Cage Asset.',
            ]);
        }

        $palletType = $untagged ? PalletType::findOrFail($data['untagged_pallet_type_id']) : $asset->palletType;

        return DB::transaction(function () use ($order, $product, $asset, $untagged, $palletType, $data): Cage {
            $lockedAsset = $untagged
                ? app(CageAssetIdGenerator::class)->generateUntaggedPallet($palletType, ($data['untagged_owner'] ?? 'kent') === 'kent' ? null : (int) $order->customer_id)
                : CageAsset::query()->whereKey($asset->id)->lockForUpdate()->firstOrFail();

            if (! $untagged) {
                $this->cageLookup->assertReceiptOpen((string) $data['cage_asset_kode'], 'cage_asset_kode');
            }
            if ($message = $this->cageLookup->canBeFilled($lockedAsset, (int) $order->customer_id)) {
                throw ValidationException::withMessages([
                    'cage_asset_kode' => $message.' Scan cage lain yang kosong dan berkondisi Baik.',
                ]);
            }

            $defaultTare = $lockedAsset->defaultTareKg();
            $tare = (float) $data['tare_kg'];
            $tareOverridden = filled($data['tare_kg'] ?? null)
                && number_format($tare, 2, '.', '') !== number_format($defaultTare, 2, '.', '');
            $reason = trim((string) ($data['tare_alasan'] ?? ''));

            if ($tare < 0 || $tare >= (float) $data['gross_kg']) {
                throw ValidationException::withMessages([
                    'tare_kg' => 'Tare harus ≥ 0 dan lebih kecil dari berat kotor.',
                ]);
            }

            $netKg = $this->tareCalculator->netWeight((float) $data['gross_kg'], $tare);
            if ($netKg <= 0) {
                throw ValidationException::withMessages(['gross_kg' => 'Berat bersih harus lebih dari 0 kg pada presisi 0,01 kg.']);
            }

            $weightCheck = app(InboundWeightCheckService::class)->validate($product, $data['jumlah_dus'], $netKg, $data['weight_variance_reason'] ?? null);

            $warnings = $this->tareCalculator->warnings($lockedAsset, $lockedAsset->palletType, $tare);
            $this->tareCalculator->rememberFirstMeasurement($lockedAsset, $tare);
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
                'inbound_weight_variance_reason' => $weightCheck['outside'] ? trim($data['weight_variance_reason']) : null,
                'tare_kg' => $tare,
                'tare_alasan' => $tareOverridden && filled($reason) ? $reason : null,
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
            ActivityLogger::record('inbound.buat_cage', 'cages', $cage->id, ['tare_warnings' => $warnings]);
            if ($untagged) {
                ActivityLogger::record('inbound.palet_tanpa_tag', 'cage_assets', $lockedAsset->id, [
                    'cage_code' => $lockedAsset->kode, 'owner_customer_id' => $lockedAsset->owner_customer_id, 'cage_id' => $cage->id,
                ]);
            }
            if ($weightCheck['outside']) {
                ActivityLogger::record('inbound.selisih_berat', 'cages', $cage->id, [
                    'actual_kg_per_carton' => $weightCheck['actual'], 'reference_kg_per_carton' => $weightCheck['reference'],
                    'tolerance_percent' => $weightCheck['tolerance'], 'reason' => trim($data['weight_variance_reason']),
                ]);
            }
            if ($tareOverridden) {
                ActivityLogger::record('inbound.ubah_tare', 'cages', $cage->id, ['before_kg' => $defaultTare, 'after_kg' => $tare]);
            }

            return $cage;
        });
    }
}
