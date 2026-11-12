<?php

namespace App\Services;

use App\CageAssetKondisi;
use App\CageStatus;
use App\Models\Cage;
use App\Models\CageAsset;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Revisi P0 Item 1 (2026-09-22): satu tempat resolve "string yang discan
 * → cage ISI yang sedang aktif" -- sejak identitas pindah ke `CageAsset`
 * (permanen) dan isi/stok tetap di `Cage` (siklus PENDING→STORED→
 * PARTIAL/PICKED→OUT), lookup jadi 2 langkah: cari asetnya dulu, baru
 * ambil isi yang sedang berjalan. Dipakai ulang di ScanPutaway, ScanPick,
 * GateOutService, CageResource global search -- JANGAN duplikasi 2-step
 * lookup ini di tempat lain (pola reuse-service sama seperti
 * BarcodeService yang sudah ada).
 */
class CageLookupService
{
    /**
     * Cari CageAsset dari string hasil scan/ketik manual (kode ATAU
     * barcode -- sama nilainya saat ini, dua kolom terpisah untuk
     * fleksibilitas encoding masa depan).
     */
    public function findAsset(string $scanned): ?CageAsset
    {
        if ($receipt = $this->receipt($scanned)) {
            return $receipt->status === CageStatus::OUT ? null : $receipt->cageAsset;
        }

        return CageAsset::where('kode', $scanned)->orWhere('barcode', $scanned)->first();
    }

    private function receipt(string $scanned): ?Cage
    {
        return preg_match('/^R\d{8}$/', trim($scanned)) ? Cage::where('receipt_number', trim($scanned))->first() : null;
    }

    public function closedReceiptMessage(string $scanned): ?string
    {
        $cage = $this->receipt($scanned);
        if (! $cage || $cage->status !== CageStatus::OUT) {
            return null;
        }
        $at = $cage->picks()->whereNotNull('gateout_at')->orderByDesc('gateout_at')->value('gateout_at');
        $date = $at ? Carbon::parse($at)->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB'
            : ($cage->tgl_keluar?->format('d/m/Y') ?? 'tanggal belum tercatat');

        return 'Stok ini sudah keluar pada '.$date.'.';
    }

    public function assertReceiptOpen(string $scanned, string $field = 'barcode'): void
    {
        if ($message = $this->closedReceiptMessage($scanned)) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    /**
     * Cage (isi) yang SEDANG AKTIF untuk sebuah asset -- status apa pun
     * SELAIN OUT. Satu asset seharusnya cuma punya maksimal SATU isi aktif
     * pada satu waktu (invarian dijaga di Penimbangan: asset yang sudah
     * terisi tidak bisa dipakai untuk inbound baru) -- `latest()` sebagai
     * jaga-jaga kalau invarian itu somehow terlanggar, bukan asumsi normal.
     */
    public function activeCageForAsset(CageAsset $asset): ?Cage
    {
        return $asset->cages()->whereNotIn('status', [CageStatus::OUT->value])->latest('id')->first();
    }

    /**
     * Gabungan findAsset() + activeCageForAsset() -- ini yang dipakai
     * hampir semua titik scan (cari cage isi aktif langsung dari string
     * yang discan, tanpa peduli asetnya).
     */
    public function resolveActiveCage(string $scanned): ?Cage
    {
        if ($receipt = $this->receipt($scanned)) {
            return $receipt->status === CageStatus::OUT ? null : $receipt;
        }
        $asset = $this->findAsset($scanned);

        if (! $asset) {
            return null;
        }

        return $this->activeCageForAsset($asset);
    }

    /**
     * Aset yang TERSEDIA untuk inbound baru -- belum punya isi aktif sama
     * sekali. Dipakai Penimbangan untuk membatasi pilihan/scan cuma ke
     * aset yang benar-benar kosong (kebutuhan eksplisit user: tolak scan
     * aset yang sudah terisi, dengan pesan jelas).
     */
    public function isAvailable(CageAsset $asset): bool
    {
        return $this->activeCageForAsset($asset) === null;
    }

    /**
     * Apakah asset ini boleh dipakai untuk inbound baru? null = boleh;
     * selain itu pesan penolakan siap tampil. SATU tempat untuk semua
     * pengecekan Penimbangan (form + ulang di dalam transaksi) -- aset
     * Rusak/Perbaikan ditolak walau sedang kosong (revisi A3, spek 4.3b).
     * `isAvailable()` sendiri TIDAK berubah (tetap = tidak punya isi aktif,
     * dipakai status Tersedia/Terisi & GateOut).
     */
    public function canBeFilled(CageAsset $asset, ?int $customerId = null): ?string
    {
        if ($customerId && ! $asset->allowsCustomer($customerId)) {
            return "Cage/palet {$asset->kode} milik {$asset->ownerLabel()}; hanya boleh dipakai untuk barang customer tersebut.";
        }
        if ($asset->kondisi !== CageAssetKondisi::BAIK) {
            return "Cage {$asset->kode} berkondisi {$asset->kondisi->label()} — tidak bisa dipakai untuk inbound baru. Ubah kondisinya di Master Data → Cage Asset bila sudah baik.";
        }

        if (! $this->isAvailable($asset)) {
            return "Cage {$asset->kode} sedang terisi — tidak bisa dipakai untuk inbound baru.";
        }

        return null;
    }
}
