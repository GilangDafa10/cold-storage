<?php

namespace App\Services;

use App\Models\Cage;
use App\Models\Location;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Room zoning is explicit; product names and free-text location labels are never guessed. */
class StorageZoneService
{
    public const CATEGORIES = ['meat' => 'Daging selain babi', 'poultry' => 'Unggas', 'fish' => 'Ikan / Seafood', 'pork' => 'Babi', 'other' => 'Lainnya'];

    public const HALAL_STATUSES = ['unknown' => 'Belum diklasifikasi', 'halal' => 'Halal', 'non_halal' => 'Nonhalal'];

    public const POLICIES = ['unclassified' => 'Belum diklasifikasi', 'halal' => 'Khusus halal', 'non_halal' => 'Nonhalal selain babi', 'pork' => 'Khusus babi'];

    public const ROOM_SIZES = ['unclassified' => 'Belum ditentukan', 'large' => 'Besar', 'medium' => 'Sedang / kecil'];

    public const SPEEDS = ['fast' => 'Cepat', 'medium' => 'Sedang', 'slow' => 'Lambat'];

    public function normalizeRules(array $rules): array
    {
        $rules = array_values($rules);
        foreach ($rules as &$rule) {
            if (is_array($rule)) {
                $rule['chamber'] = trim((string) ($rule['chamber'] ?? ''));
                $rule['categories'] ??= [];
                $rule['halal_policy'] ??= 'unclassified';
                $rule['size'] ??= 'unclassified';
            }
        }
        unset($rule);
        validator(['room_storage_rules' => $rules], [
            'room_storage_rules' => 'array|max:100',
            'room_storage_rules.*' => 'array',
            'room_storage_rules.*.chamber' => ['required', 'string', 'max:50', 'distinct', Rule::exists('locations', 'chamber')],
            'room_storage_rules.*.categories' => 'array',
            'room_storage_rules.*.categories.*' => ['required', Rule::in(array_keys(self::CATEGORIES))],
            'room_storage_rules.*.halal_policy' => ['required', Rule::in(array_keys(self::POLICIES))],
            'room_storage_rules.*.size' => ['required', Rule::in(array_keys(self::ROOM_SIZES))],
        ])->validate();
        foreach ($rules as $index => $rule) {
            if (in_array('pork', $rule['categories'], true) && $rule['halal_policy'] !== 'pork') {
                throw ValidationException::withMessages(['room_storage_rules.'.$index.'.categories' => 'Kategori babi harus memakai kamar Khusus babi.']);
            }
            if ($rule['halal_policy'] === 'pork' && array_diff($rule['categories'], ['pork'])) {
                throw ValidationException::withMessages(['room_storage_rules.'.$index.'.categories' => 'Kamar Khusus babi tidak boleh menerima kategori lain.']);
            }
        }

        return array_map(fn ($rule) => [
            'chamber' => $rule['chamber'], 'categories' => array_values(array_unique($rule['categories'])),
            'halal_policy' => $rule['halal_policy'], 'size' => $rule['size'],
        ], $rules);
    }

    public function rules(bool $fresh = false): array
    {
        $setting = $fresh ? Setting::query()->first(['room_storage_rules']) : Setting::forPrintConfig();

        return collect($setting?->room_storage_rules ?? [])->keyBy('chamber')->all();
    }

    public function matches(?Product $product, ?array $rule): bool
    {
        $category = $product?->storage_category;
        $policy = $category === 'pork' ? 'pork' : ($product?->halal_status ?: 'unknown');
        $policy = $policy === 'unknown' ? 'unclassified' : $policy;
        $rule ??= ['halal_policy' => 'unclassified', 'categories' => []];

        return ($rule['halal_policy'] ?? 'unclassified') === $policy
            && (empty($rule['categories']) || in_array($category, $rule['categories'], true));
    }

    public function compatibleQuery(Builder $query, Cage $cage, ?array $rules = null): Builder
    {
        $rules ??= $this->rules();
        $product = $cage->product;
        $unconfiguredAllowed = $this->matches($product, null);
        $rooms = array_keys(array_filter($rules, fn ($rule) => $this->matches($product, $rule)));
        $query->where(function ($where) use ($unconfiguredAllowed, $rooms, $rules) {
            $where->whereIn('locations.chamber', $rooms);
            if ($unconfiguredAllowed) {
                $where->orWhereNotIn('locations.chamber', array_keys($rules));
            }
        });

        // Physical contents and pending inbound/return reservations both protect a room.
        // This also handles a SKU classification corrected after an older receipt.
        foreach (['location_id', 'planned_location_id'] as $column) {
            $conflicts = DB::table('cages as zone_cargo')
                ->join('products as zone_product', 'zone_product.id', '=', 'zone_cargo.product_id')
                ->join('locations as zone_location', 'zone_location.id', '=', 'zone_cargo.'.$column)
                ->selectRaw('1')->whereColumn('zone_location.chamber', 'locations.chamber')
                ->where('zone_cargo.id', '!=', $cage->id ?? 0);
            if ($column === 'location_id') {
                $conflicts->whereIn('zone_cargo.status', ['STORED', 'PARTIAL']);
            } else {
                $conflicts->where(fn ($pending) => $pending->where('zone_cargo.status', 'PENDING')
                    ->orWhereNotNull('zone_cargo.return_pending_at')->orWhereNotNull('zone_cargo.in_transit_at'));
            }
            $conflicts->where(function ($different) use ($product) {
                if ($product?->storage_category === 'pork') {
                    $different->whereNull('zone_product.storage_category')->orWhere('zone_product.storage_category', '!=', 'pork');
                } else {
                    $different->where('zone_product.storage_category', 'pork')
                        ->orWhereRaw("COALESCE(zone_product.halal_status, 'unknown') != ?", [$product?->halal_status ?: 'unknown']);
                }
            });
            $query->whereNotExists($conflicts);
        }

        return $query;
    }

    public function assertDestination(Location $location, Cage $cage, string $field): void
    {
        $rules = $this->rules(fresh: true);
        if (! $this->matches($cage->product, $rules[$location->chamber] ?? null)) {
            throw ValidationException::withMessages([$field => 'Kategori atau status halal SKU tidak sesuai zona Kamar '.$location->chamber.'. Lengkapi klasifikasi produk dan aturan kamar atau pilih kamar lain.']);
        }
        if (! $this->compatibleQuery(Location::whereKey($location->id), $cage, $rules)->exists()) {
            throw ValidationException::withMessages([$field => 'Kamar '.$location->chamber.' masih berisi atau dipesan untuk barang dengan status halal atau kategori babi yang berbeda. Pilih kamar lain.']);
        }
    }

    public function assertExistingStockFits(array $rules): void
    {
        $byRoom = collect($rules)->keyBy('chamber');
        if ($byRoom->isEmpty()) {
            return;
        }
        $cages = Cage::where(function ($q) use ($byRoom) {
            $q->where(fn ($physical) => $physical->whereIn('status', ['STORED', 'PARTIAL'])->whereHas('location', fn ($location) => $location->whereIn('chamber', $byRoom->keys())))
                ->orWhere(fn ($pending) => $pending->where(fn ($active) => $active->where('status', 'PENDING')->orWhereNotNull('return_pending_at')->orWhereNotNull('in_transit_at'))
                    ->whereHas('plannedLocation', fn ($location) => $location->whereIn('chamber', $byRoom->keys())));
        })->with(['product', 'location', 'plannedLocation'])->get();
        foreach ($cages as $cage) {
            $rooms = [];
            if (in_array($cage->status->value, ['STORED', 'PARTIAL'], true) && $cage->location) {
                $rooms[] = $cage->location->chamber;
            }
            if (($cage->status->value === 'PENDING' || $cage->return_pending_at || $cage->in_transit_at) && $cage->plannedLocation) {
                $rooms[] = $cage->plannedLocation->chamber;
            }
            foreach ($rooms as $room) {
                if (isset($byRoom[$room]) && ! $this->matches($cage->product, $byRoom[$room])) {
                    throw ValidationException::withMessages(['room_storage_rules' => 'Kamar '.$room.' masih berisi atau dipesan untuk SKU yang tidak sesuai aturan baru. Periksa klasifikasi SKU dan pindahkan atau koreksi tujuan cage tersebut dahulu.']);
                }
            }
        }
    }
}
