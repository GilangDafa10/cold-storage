<?php

namespace App\Services;

use App\Models\Cage;
use App\Models\Location;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class InboundStoragePlanService
{
    public function normalize(int $customerId, array $plans): array
    {
        validator(['storage_plans' => $plans], [
            'storage_plans' => 'array|max:100',
            'storage_plans.*' => 'array',
            'storage_plans.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->where('customer_id', $customerId)],
            'storage_plans.*.expected_cages' => 'required|integer|min:1|max:100000',
            'storage_plans.*.storage_type' => 'nullable|in:auto,floor,rack',
        ], [
            'storage_plans.*.product_id.exists' => 'SKU perkiraan harus milik customer penerimaan ini.',
            'storage_plans.*.product_id.distinct' => 'Setiap SKU cukup dicantumkan satu kali dalam perkiraan kedatangan.',
        ])->validate();

        return array_values(array_map(fn (array $plan) => [
            'product_id' => (int) $plan['product_id'],
            'expected_cages' => (int) $plan['expected_cages'],
            'storage_type' => config('app.rack_storage_enabled', false) ? ($plan['storage_type'] ?? 'auto') : 'floor',
        ], $plans));
    }

    public function forProduct(array $plans, int $productId): ?array
    {
        return collect($plans)->first(fn ($plan) => is_array($plan) && (int) ($plan['product_id'] ?? 0) === $productId);
    }

    public function configuredRacks(): Builder
    {
        return Location::forReceiving()->where('location_type', 'rack')->whereNotNull('rack_code')->whereNotNull('kolom')
            ->where('max_weight_kg', '>', 0)->where('status', '!=', 'blocked');
    }

    public function decision(?array $plan): array
    {
        $expected = (int) ($plan['expected_cages'] ?? 0);
        $threshold = Setting::floorRackThreshold();
        $recommended = config('app.rack_storage_enabled', false) && $expected > 0 && $expected < $threshold ? 'rack' : 'floor';
        $choice = $plan['storage_type'] ?? 'auto';
        $selected = in_array($choice, ['floor', 'rack'], true) ? $choice : $recommended;
        $fallback = $selected === 'rack' && ! $this->configuredRacks()->exists();

        return [
            'recommended_type' => $recommended,
            'effective_type' => $fallback ? 'floor' : $selected,
            'fallback' => $fallback,
            'expected_cages' => $expected ?: null,
            'threshold' => $threshold,
            'manual' => $choice !== 'auto',
        ];
    }

    public function typeForCage(Cage $cage): ?string
    {
        if (! config('app.rack_storage_enabled', false)) {
            return 'floor';
        }
        if (! $cage->inbound_id) {
            return null;
        }
        $plan = $this->forProduct($cage->inboundOrder?->storage_plans ?? [], (int) $cage->product_id);

        return $plan ? $this->decision($plan)['effective_type'] : null;
    }

    public function label(?array $plan): string
    {
        if (! config('app.rack_storage_enabled', false)) {
            return 'Penyimpanan ke lantai. Penggunaan rak ditunda sementara.';
        }
        $decision = $this->decision($plan);
        if ($decision['fallback']) {
            return 'Rak belum tersedia. Saran dialihkan ke lantai.';
        }
        $type = $decision['effective_type'] === 'rack' ? 'Rak' : 'Lantai';
        if ($decision['manual']) {
            return $type.' dipilih Admin untuk SKU ini.';
        }
        if (! $decision['expected_cages']) {
            return 'Isi perkiraan cage untuk mendapatkan saran lantai atau rak.';
        }

        return 'Saran: '.$type.' · '.$decision['expected_cages'].' cage, batas '.$decision['threshold'].' cage per SKU per kedatangan.';
    }
}
