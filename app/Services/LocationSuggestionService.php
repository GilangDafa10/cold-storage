<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Location;
use Illuminate\Database\Eloquent\Builder;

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
        $groupedChambers = Cage::query()
            ->where('customer_id', $cage->customer_id)
            ->where('product_id', $cage->product_id)
            ->where('id', '!=', $cage->id)
            ->whereNotNull('location_id')
            ->where('status', '!=', CageStatus::OUT)
            ->with('location')
            ->get()
            ->pluck('location.chamber')
            ->filter()
            ->unique();

        if ($groupedChambers->isNotEmpty()) {
            $suggestion = $this->firstEmptyLocation(
                fn (Builder $query) => $query->whereIn('chamber', $groupedChambers)
            );

            if ($suggestion) {
                return $suggestion;
            }
        }

        // Fallback: tidak ada cage lain dari kombinasi customer+SKU yang
        // sama (atau chamber-nya sudah penuh semua) — cari lokasi kosong
        // terdekat secara umum.
        return $this->firstEmptyLocation();
    }

    protected function firstEmptyLocation(?callable $scope = null): ?Location
    {
        $query = Location::query()
            // Review #1 D-6: nilai kolom di-rename aktif/nonaktif ->
            // normal/blocked — lokasi blocked (rusak/maintenance) tetap
            // dikecualikan dari saran, sama seperti sebelumnya.
            ->where('status', '!=', 'blocked')
            ->withCount(['cages' => fn (Builder $q) => $q->where('status', '!=', CageStatus::OUT)])
            ->orderBy('chamber')
            ->orderBy('baris')
            ->orderBy('level');

        if ($scope) {
            $scope($query);
        }

        return $query->get()
            ->first(fn (Location $location) => $location->cages_count < $location->kapasitas);
    }
}
