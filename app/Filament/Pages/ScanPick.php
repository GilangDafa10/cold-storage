<?php

namespace App\Filament\Pages;

use App\Exceptions\ExpiredStockException;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Services\CageLookupService;
use App\Services\PartialPickService;
use App\Services\StockEligibilityService;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * Layar Scan Pick (screen 15, prd.md §5.4.1) — mobile, dipakai driver
 * forklift. Alur: scan barcode cage -> sistem cari sendiri pick list mana
 * yang cocok (TIDAK minta pilih Outbound Order dulu, lihat catatan
 * redesign di bawah) -> tampilkan jumlah rencana -> driver input jumlah
 * dus aktual -> kalau kurang dari sisa cage (partial), wajib timbang ulang
 * -> simpan. Logic status/invarian ada di App\Services\PartialPickService,
 * dites terpisah (PartialPickServiceTest) -- halaman ini murni UI + scan
 * matching + idempotency guard di lapisan Livewire (server-side final guard
 * tetap di PartialPickService lewat lockForUpdate).
 *
 * Pakai <x-barcode-scan-input> shared (Fase 0), sama kontrak dengan
 * ScanPutaway: method scan(string $value) + event scan-fed-back.
 *
 * Redesign (2026-09-03) — user lapor lewat screenshot layar ini: langkah
 * pertama SEBELUMNYA adalah dropdown "Pilih Outbound Order" yang nampilin
 * SEMUA order berstatus proses + NAMA CUSTOMER-nya (selectableOrders() versi
 * lama, `"{no} — {customer->nama}"`). canAccess() di bawah membuka layar
 * ini untuk Forklift Driver, bukan cuma back office -- artinya siapa pun
 * yang megang device scan ini bisa lihat seluruh order book lintas customer
 * cuma dengan buka dropdown itu, sebelum scan apa pun. Itu juga beda
 * sendiri dari pola scan-dulu yang dipakai ScanPutaway & ScanGateOut
 * (lihat docblock ScanGateOut: "Tidak perlu pilih Outbound Order dulu").
 *
 * Sekarang: scan() jadi satu-satunya entry point. Kalau `outboundOrderId`
 * sudah "aktif" dari scan sebelumnya di sesi ini, cek dulu ke pick list
 * order itu (cepat, konsisten dengan pendingPicks() yang lagi ditampilkan).
 * Kalau tidak cocok (atau belum ada order aktif sama sekali), cari ke
 * SEMUA Outbound Order yang masih proses -- driver tidak pernah browsing
 * daftar order/customer, cuma pernah lihat SATU order yang benar-benar
 * cocok dengan cage yang barusan mereka scan sendiri.
 *
 * Satu cage YANG SAMA secara teori bisa nyangkut di pick list lebih dari
 * satu order sekaligus yang belum discan -- alokasi sebagian bisa dibagi
 * antarorder selama totalnya tidak melebihi stok. Auto-pilih salah satu berisiko salah order/FIFO/
 * billing, jadi kalau ini kejadian (jarang), step 'disambiguate' menampilkan
 * cuma NOMOR ORDER dari yang benar-benar match cage tsb (bukan seluruh
 * daftar, bukan nama customer) untuk driver pilih salah satu.
 */
class ScanPick extends Page
{
    protected array $extraBodyAttributes = ['class' => 'wms-outbound-screen'];

    protected static ?string $navigationIcon = 'heroicon-o-qr-code';

    protected static ?string $navigationGroup = 'Outbound';

    protected static ?string $navigationLabel = 'Konfirmasi Pengambilan';

    protected static ?string $title = 'Konfirmasi Pengambilan';

    protected static string $view = 'filament.pages.scan-pick';

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public function getSubheading(): string
    {
        return 'Pindai cage dan konfirmasikan jumlah barang yang diambil sesuai pick list.';
    }

    /**
     * prd.md §4: Forklift Driver "HANYA" Scan Putaway & Scan Pick — juga
     * dibuka untuk Admin/Supervisor (lihat App\UserRole::canScanPick()).
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canScanPick() ?? false;
    }

    #[Url]
    public ?int $outboundOrderId = null;

    /** cage | confirm-dus | reweigh | confirm | disambiguate */
    #[Locked]
    public string $step = 'cage';

    #[Locked]
    public ?int $scannedPickId = null;

    public ?int $dusAktual = null;

    public ?float $kgAktual = null;

    public ?float $grossBaru = null;

    /**
     * Kandidat pick kalau cage yang discan cocok ke lebih dari satu order
     * sekaligus (lihat docblock kelas) -- list of ['pick_id' => int,
     * 'order_no' => string]. SENGAJA tidak simpan/ambil nama customer sama
     * sekali di sini.
     *
     * @var array<int, array{pick_id: int, order_no: string}>
     */
    #[Locked]
    public array $ambiguousPicks = [];

    /** idle | success | error — prop untuk <x-barcode-scan-input> */
    public string $status = 'idle';

    public ?string $message = null;

    public Collection $recentPicks;

    public function mount(): void
    {
        $this->recentPicks = collect();
    }

    #[Computed]
    public function outboundOrder(): ?OutboundOrder
    {
        return $this->outboundOrderId ? OutboundOrder::with('customer')->find($this->outboundOrderId) : null;
    }

    #[Computed]
    public function pendingPicks(): Collection
    {
        if (! $this->outboundOrderId) {
            return collect();
        }

        return Pick::where('outbound_id', $this->outboundOrderId)
            ->whereNull('picked_at')
            ->with(['cage.product', 'cage.location', 'cage.cageAsset'])
            ->orderBy('id')
            ->get();
    }

    /**
     * Review 2 O6 (2026-09-07): sebelum scan apa pun, layar ini dulu cuma
     * kotak scan kosong -- driver tidak tahu harus ambil apa dari mana
     * sampai sudah scan satu cage (baru pendingPicks() di atas terisi,
     * itu SPESIFIK untuk satu order yang sudah "aktif"). Spec §7.4:
     * "Driver buka layar mobile -> pick list -> ambil cage -> scan
     * barcode cage" -- pick list-nya harus kelihatan DULU, sebelum scan.
     *
     * BEDA dari pendingPicks(): ini queue LINTAS SEMUA order proses
     * (belum ada order yang "aktif" di titik ini), dan SENGAJA TIDAK
     * memuat/menampilkan customer/no. order sama sekali -- redesign
     * 2026-09-03 (lihat docblock kelas) khusus menghapus dropdown
     * "Pilih Outbound Order" karena itu membocorkan seluruh order book +
     * NAMA CUSTOMER ke Forklift Driver sebelum scan apa pun. Queue ini
     * meniru pola App\Filament\Pages\ScanPutaway::pendingCages() --
     * cage/produk/lokasi/dus rencana saja, tanpa identitas customer.
     */
    #[Computed]
    public function pendingPicksQueue(): Collection
    {
        return Pick::query()
            ->whereNull('picked_at')
            ->whereHas('outboundOrder', fn ($q) => $q->where('status', 'proses'))
            ->with(['cage.product', 'cage.location', 'cage.cageAsset'])
            ->orderBy('id')
            ->limit(20)
            ->get();
    }

    #[Computed]
    public function scannedPick(): ?Pick
    {
        return $this->scannedPickId ? Pick::with(['cage.product', 'cage.cageAsset'])->find($this->scannedPickId) : null;
    }

    #[Computed]
    public function pickBlockReason(): ?string
    {
        if ($this->scannedPick?->issues()->whereNull('resolved_at')->exists()) {
            return 'Kendala menunggu penanganan Admin.';
        }
        $cage = $this->scannedPick?->cage;

        return $cage ? app(StockEligibilityService::class)->pickBlockReason($cage) : 'Pick list sudah berubah. Pindai ulang cage dan coba lagi.';
    }

    public function cancelScan(): void
    {
        $this->resetFlow();
        $this->feedback('idle', null);
    }

    /**
     * Kontrak wajib untuk <x-barcode-scan-input>.
     */
    public function scan(string $value): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->step !== 'cage') {
            return;
        }
        $value = trim($value);

        if ($value === '') {
            return;
        }

        $this->ambiguousPicks = [];
        if ($message = app(CageLookupService::class)->closedReceiptMessage($value)) {
            $this->feedback('error', $message);

            return;
        }

        if ($this->outboundOrderId) {
            $pick = $this->pendingPicks->first(
                fn (Pick $p) => in_array($value, $p->cage->scanCodes(), true)
            );

            if ($pick) {
                $this->resolvePick($pick);

                return;
            }
        }

        // Revisi P0 Item 1 (2026-09-22): barcode/cage_id bukan lagi kolom
        // asli di `cages` (pindah ke `cage_assets`, lihat CageLookupService)
        // -- query lewat relasi cage.cageAsset, bukan langsung ke cage.
        $matches = Pick::query()
            ->whereNull('picked_at')
            ->whereHas('cage', fn ($q) => $q->where('receipt_number', $value)
                ->orWhereHas('cageAsset', fn ($q) => $q->where('kode', $value)->orWhere('barcode', $value)))
            ->whereHas('outboundOrder', fn ($q) => $q->where('status', 'proses'))
            ->with(['cage.product', 'cage.location', 'cage.cageAsset', 'outboundOrder'])
            ->get();

        if ($matches->isEmpty()) {
            $this->feedback('error', 'Barcode cage tidak cocok dengan pick list order manapun yang sedang proses.');

            return;
        }

        if ($matches->count() > 1) {
            $this->ambiguousPicks = $matches
                ->map(fn (Pick $p) => ['pick_id' => $p->id, 'order_no' => $p->outboundOrder->no])
                ->all();
            $this->step = 'disambiguate';
            $this->feedback('idle', null);

            return;
        }

        $this->resolvePick($matches->first());
    }

    /**
     * Driver pilih salah satu kandidat order dari step 'disambiguate'.
     */
    public function chooseAmbiguousPick(int $pickId): void
    {
        $isCandidate = collect($this->ambiguousPicks)->contains('pick_id', $pickId);

        if (! $isCandidate) {
            return;
        }

        // Ambil ulang dari DB (bukan dari $matches lama) -- guard ringan
        // terhadap race condition (cage keburu discan driver lain di
        // tempat lain sebelum dipilih di sini). Guard SESUNGGUHNYA tetap
        // di PartialPickService lewat lockForUpdate.
        $pick = Pick::whereNull('picked_at')
            ->with(['cage.product', 'cage.location', 'cage.cageAsset', 'outboundOrder'])
            ->find($pickId);

        $this->ambiguousPicks = [];

        if (! $pick) {
            $this->step = 'cage';
            $this->feedback('error', 'Pengambilan cage ini sudah dikonfirmasi di perangkat lain untuk order tersebut.');

            return;
        }

        $this->resolvePick($pick);
    }

    protected function resolvePick(Pick $pick): void
    {
        if ($this->outboundOrderId !== $pick->outbound_id) {
            $this->outboundOrderId = $pick->outbound_id;
            unset($this->pendingPicks);
        }

        if ($pick->outboundOrder->dock_finalization) {
            $this->feedback('error', 'Outbound ini menggunakan satu scan loading dock melalui PDA Forklift.');
            $this->resetFlow(keepMessage: true);

            return;
        }

        $orderNo = $pick->outboundOrder->no ?? $this->outboundOrder?->no;

        $this->scannedPickId = $pick->id;
        unset($this->scannedPick, $this->pickBlockReason);
        $this->dusAktual = $pick->dus_rencana;
        $this->kgAktual = $pick->isWeightOnly() ? (float) $pick->net_kg_rencana : null;
        $this->step = 'confirm-dus';
        if ($reason = $this->pickBlockReason) {
            $this->feedback('error', $reason);

            return;
        }
        $this->feedback('success', "Cage {$pick->cage->cage_id} cocok ({$orderNo}). Rencana ambil {$pick->plannedQuantity()} {$pick->quantityUnit()}.");
    }

    public function confirmDus(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->step !== 'confirm-dus') {
            return;
        }
        unset($this->scannedPick, $this->pickBlockReason);
        $pick = $this->scannedPick;

        if (! $pick) {
            $this->feedback('error', 'Pick list sudah berubah. Pindai ulang cage dan coba lagi.');
            $this->resetFlow(keepMessage: true);
            unset($this->pendingPicks);

            return;
        }

        if ($reason = $this->pickBlockReason) {
            $this->feedback('error', $reason);
            $this->resetFlow(keepMessage: true);
            unset($this->pendingPicks);

            return;
        }

        if ($pick->isWeightOnly()) {
            if ($this->kgAktual === null || ! is_finite($this->kgAktual) || $this->kgAktual <= 0
                || $this->kgAktual > min((float) $pick->net_kg_rencana, (float) $pick->cage->net_kg)
                || abs($this->kgAktual - round($this->kgAktual, 2)) > 0.000001) {
                $this->feedback('error', 'Kg aktual harus positif, maksimal 2 desimal, dan tidak melebihi saldo/alokasi.');

                return;
            }
            $this->grossBaru = null;
            $this->step = 'confirm';
            $this->feedback('idle', null);

            return;
        }

        if (! is_numeric($this->dusAktual) || $this->dusAktual < 1 || $this->dusAktual > $pick->cage->jumlah_dus_sisa) {
            $this->feedback('error', "Jumlah dus aktual harus antara 1 dan {$pick->cage->jumlah_dus_sisa}.");

            return;
        }

        if ((int) $this->dusAktual === $pick->cage->jumlah_dus_sisa) {
            // Ambil semuanya -- tidak perlu timbang ulang.
            $this->grossBaru = null;
            $this->step = 'confirm';
            $this->feedback('idle', null);

            return;
        }

        // Partial -- wajib timbang ulang sisa cage dulu.
        $this->step = 'reweigh';
        $this->feedback('idle', null);
    }

    public function confirmReweigh(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->step !== 'reweigh') {
            return;
        }
        if ($this->grossBaru === null) {
            $this->feedback('error', 'Berat kotor sisa cage wajib diisi. Masukkan hasil timbang ulang termasuk tare cage.');

            return;
        }

        if (! is_finite($this->grossBaru) || $this->grossBaru < 0) {
            $this->feedback('error', 'Berat kotor sisa cage harus berupa angka valid dan tidak negatif. Periksa hasil timbang ulang termasuk tare cage.');

            return;
        }

        $this->step = 'confirm';
        $this->feedback('idle', null);
    }

    public function savePick(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->step !== 'confirm') {
            return;
        }
        unset($this->scannedPick, $this->pickBlockReason);
        if ($this->pickBlockReason) {
            $this->feedback('error', $this->pickBlockReason);
            $this->resetFlow(keepMessage: true);

            return;
        }
        $this->finalize($this->grossBaru);
    }

    public function editQuantity(): void
    {
        if ($this->step !== 'confirm') {
            return;
        }
        $this->grossBaru = null;
        $this->step = 'confirm-dus';
        $this->feedback('idle', null);
    }

    public function cancelReweigh(): void
    {
        $this->grossBaru = null;
        $this->step = 'confirm-dus';
        $this->feedback('idle', null);
    }

    protected function finalize(?float $grossBaruSisa): void
    {
        $pick = $this->scannedPick;

        if (! $pick) {
            $this->feedback('error', 'Pick list sudah berubah. Pindai ulang cage dan coba lagi.');
            $this->resetFlow(keepMessage: true);
            unset($this->pendingPicks);

            return;
        }

        try {
            $result = $pick->isWeightOnly()
                ? app(PartialPickService::class)->executeWeight($pick, (float) $this->kgAktual, auth()->user())
                : app(PartialPickService::class)->execute($pick, (int) $this->dusAktual, $grossBaruSisa, auth()->user());
        } catch (\RuntimeException $e) {
            $this->feedback('error', $e instanceof ExpiredStockException ? $e->userMessage : match ($e->getMessage()) {
                'already-picked' => 'Pengambilan cage ini sudah dikonfirmasi sebelumnya (kemungkinan pindai ganda) — tidak diproses ulang.',
                'pick-claimed' => 'Tugas ini dikunci ke PDA. Konfirmasikan melalui Mode PDA pada perangkat yang menyiapkannya.',
                'pick-reported' => 'Kendala menunggu penanganan Admin.',
                'invalid-quantity' => 'Jumlah dus atau berat timbang ulang tidak valid.',
                'invalid-weight' => 'Berat kotor sisa cage harus berupa angka valid dan tidak negatif. Periksa hasil timbang ulang termasuk tare cage.',
                'remaining-weight-zero' => 'Berat bersih sisa harus lebih dari 0 kg karena masih ada dus tersisa. Periksa hasil timbang ulang termasuk tare cage.',
                'remaining-weight-not-reduced' => 'Berat bersih sisa harus lebih kecil dari berat sebelum pengambilan. Periksa hasil timbang ulang termasuk tare cage.',
                'stock-not-pickable' => 'Pengambilan ditolak karena stok cage tidak berstatus Normal (Hold/Damaged). Hubungi admin untuk meninjau pick list.',
                'stock-inaccessible' => 'Cage masih tertutup cage lain. Ambil atau pindahkan cage paling atas terlebih dahulu.',
                'stock-reserved' => 'Pengambilan ditolak karena sebagian stok cage sudah dialokasikan ke pick lain. Kurangi jumlah pengambilan atau hubungi admin untuk meninjau pick list.',
                'stock-busy', 'stock-context-changed' => 'Data stok sedang diproses atau berubah. Pindai ulang cage dan coba lagi.',
                default => 'Gagal mengonfirmasi pengambilan, coba lagi.',
            });
            if (in_array($e->getMessage(), ['invalid-weight', 'remaining-weight-zero', 'remaining-weight-not-reduced'], true)) {
                // Hanya kesalahan timbang boleh dikoreksi tanpa pindai ulang.
                // Guard stok/reservasi/pick usang tetap memakai pemulihan lama.
                $this->step = 'reweigh';

                return;
            }

            $this->resetFlow(keepMessage: true);
            unset($this->pendingPicks);

            return;
        }

        $this->recentPicks->prepend([
            'pick' => $result,
            'cage' => $result->cage,
            'at' => now(),
        ]);

        $this->feedback('success', "Pengambilan {$result->actualQuantity()} {$result->quantityUnit()} dari cage {$result->cage->cage_id} berhasil dikonfirmasi.");
        $this->resetFlow(keepMessage: true);
        unset($this->pendingPicks, $this->pendingPicksQueue);
    }

    protected function feedback(string $status, ?string $message): void
    {
        $this->status = $status;
        $this->message = $message;
        $this->dispatch('scan-fed-back', status: $status);
    }

    protected function resetFlow(bool $keepMessage = false): void
    {
        $this->step = 'cage';
        $this->scannedPickId = null;
        unset($this->scannedPick, $this->pickBlockReason);
        $this->dusAktual = null;
        $this->kgAktual = null;
        $this->grossBaru = null;
        $this->ambiguousPicks = [];

        if (! $keepMessage) {
            $this->status = 'idle';
            $this->message = null;
        }
    }
}
