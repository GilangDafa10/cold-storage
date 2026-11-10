<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Location;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Saran lokasi kosong untuk putaway (AGENTS-developer-A.md §4.4, prd.md §5.2
 * poin 4): pilih lokasi kosong terdekat, dan kalau memungkinkan kelompokkan
 * per kombinasi customer+SKU. Ini SARAN, bukan pemaksaan — Scan Putaway
 * tetap boleh override ke lokasi lain asal alasan diisi.
 *
 * Catatan definisi "terdekat": skema `locations` tidak punya sistem
 * koordinat/jarak fisik, hanya chamber/baris/level. "Terdekat" di sini
 * didefinisikan sebagai urutan kanonik chamber → baris → level (ascending)
 * — lokasi kosong pertama dalam urutan itu. Kalau nanti ada kebutuhan
 * jarak fisik sungguhan, ini perlu direvisi (bukan concern layar ini).
 */
class LocationSuggestionService
{
    public function suggest(Cage $cage): ?Location
    {
        if ($cage->planned_location_id && $planned = Location::whereKey($cage->planned_location_id)->compatibleWith($cage)->accessibleFromAisle()->where('status', '!=', 'blocked')->hasRoom($cage->id)->first()) {
            return $planned;
        }
        if ($cage->product?->is_temporary) {
            return Location::where('status', '!=', 'blocked')->forCustomer((int) $cage->customer_id)->whereNotNull('kolom')->hasRoom()
                ->doesntHave('occupyingCages')->doesntHave('pendingInboundCages')->compatibleWith($cage)->accessibleFromAisle()
                ->orderByRaw('COALESCE(lane, kolom, 0)')->orderByRaw('COALESCE(depth, 0) DESC')->naturalOrder()->first();
        }
        $groupedChambers = Cage::query()
            ->where('customer_id', $cage->customer_id)
            ->where('product_id', $cage->product_id)
            ->where('id', '!=', $cage->id)
            ->whereNotNull('location_id')
            ->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL])
            ->with('location')
            ->get()
            ->pluck('location.chamber')
            ->filter()
            ->unique();

        if ($groupedChambers->isNotEmpty()) {
            $suggestion = $this->firstEmptyLocation(
                fn (Builder $query) => $query->whereIn('chamber', $groupedChambers), $cage
            );

            if ($suggestion) {
                return $suggestion;
            }
        }

        // Fallback: tidak ada cage lain dari kombinasi customer+SKU yang
        // sama (atau chamber-nya sudah penuh semua) — cari lokasi kosong
        // terdekat secara umum.
        return $this->firstEmptyLocation(context: $cage);
    }

    protected function firstEmptyLocation(?callable $scope = null, ?Cage $context = null): ?Location
    {
        $query = Location::query()
            // Review #1 D-6: nilai kolom di-rename aktif/nonaktif ->
            // normal/blocked — lokasi blocked (rusak/maintenance) tetap
            // dikecualikan dari saran, sama seperti sebelumnya.
            ->where('status', '!=', 'blocked')
            ->hasRoom()->accessibleFromAisle()
            ->orderByRaw('CASE WHEN kolom IS NULL THEN 1 ELSE 0 END')
            ->withCount(['cages' => fn (Builder $q) => $q->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL])])
            ->orderByRaw('LENGTH(chamber)')->orderBy('chamber')->orderBy('baris')
            ->orderByRaw('COALESCE(lane, kolom, 0)')->orderByRaw('COALESCE(depth, 0) DESC')->naturalOrder();

        if ($context) {
            $query->compatibleWith($context);
        }
        if ($scope) {
            $scope($query);
        }

        return $query->get()
            ->first(fn (Location $location) => ! $location->isFull($location->cages_count));
    }

    /**
     * Revisi B2 (spek 4.4/5.4): daftar lokasi yang bisa dipilih driver --
     * tidak blocked dan masih ada ruang (`hasRoom`, termasuk kapasitas NULL
     * = tidak dibatasi), urutan natural. `$kamar` menyaring satu chamber.
     * Setiap lokasi membawa `cages_count` (isi saat ini).
     *
     * @return Collection<int, Location>
     */
    public function availableLocations(?string $kamar = null, ?int $exceptCageId = null)
    {
        return Location::query()
            ->where('status', '!=', 'blocked')
            ->orderByRaw('CASE WHEN kolom IS NULL THEN 1 ELSE 0 END')
            ->hasRoom($exceptCageId)->accessibleFromAisle()
            ->when(filled($kamar), fn (Builder $q) => $q->where('chamber', $kamar))
            ->withCount(['cages' => fn (Builder $q) => $q->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL])])
            ->withCount(['pendingInboundCages as inbound_reservations_count' => fn ($q) => $q->when($exceptCageId, fn ($q) => $q->whereKeyNot($exceptCageId))])
            ->naturalOrder()
            ->get();
    }

    /** Daftar kamar (chamber) yang masih punya lokasi tersedia, urutan natural. */
    public function availableChambers(?int $exceptCageId = null): array
    {
        return $this->availableLocations(exceptCageId: $exceptCageId)->pluck('chamber')->unique()->values()->all();
    }
}
