<?php

namespace App\Filament\Pages;

use App\Exceptions\ExpiredStockException;
use App\Models\Pick;
use App\Services\GateOutService;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * Layar Scan Gate-Out (screen 16, prd.md §5.4 poin 5) — mobile, dipakai
 * admin/security di pintu keluar. Verifikasi TERAKHIR sebelum cage boleh
 * naik truk: scan barcode -> cocok & status PICKED -> status jadi OUT,
 * lokasi kosong, stock berkurang. Tidak perlu pilih Outbound Order dulu --
 * security cukup scan cage apa pun yang lewat gate (App\Services\GateOutService
 * yang menentukan sah/tidaknya dari status cage itu sendiri).
 *
 * Review 2 R2 (2026-09-07): cage berstatus PARTIAL (sisa cage masih
 * tersimpan di gudang) juga boleh lewat sini kalau ada baris pick-nya yang
 * sudah discan tapi belum gate-out -- lihat komentar GateOutService untuk
 * kenapa status/lokasi cage-nya sendiri TIDAK ikut berubah di kasus itu.
 */
class ScanGateOut extends Page
{
    protected array $extraBodyAttributes = ['class' => 'wms-outbound-screen'];

    protected static ?string $navigationIcon = 'heroicon-o-qr-code';

    protected static ?string $navigationGroup = 'Outbound';

    protected static ?string $navigationLabel = 'Konfirmasi Keluar Gudang';

    protected static ?string $title = 'Konfirmasi Keluar Gudang';

    protected static string $view = 'filament.pages.scan-gate-out';

    /**
     * prd.md §4: Gate/Security "HANYA" Scan Gate-Out — juga dibuka untuk
     * Admin/Supervisor (lihat App\UserRole::canScanGateOut()).
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canScanGateOut() ?? false;
    }

    /** idle | success | error — prop untuk <x-barcode-scan-input> */
    public string $status = 'idle';

    public ?string $message = null;

    public Collection $recentGateOuts;

    public function mount(): void
    {
        $this->recentGateOuts = collect();
    }

    /**
     * Review 3 S15 (2026-09-08): Scan Putaway punya "Menunggu Putaway
     * (n)" dan Scan Pick punya "Pick List — Menunggu Discan (n)", tapi
     * Gate-Out cuma kotak scan kosong -- petugas gate tidak punya cara
     * melihat cage mana yang SEHARUSNYA keluar hari ini, tidak konsisten
     * dengan dua layar scan lainnya. Antrian di sini: Pick yang sudah
     * discan (picked_at terisi) tapi belum gate-out (gateout_at masih
     * kosong) -- SAMA PERSIS kondisi yang dicek GateOutService::execute()
     * sendiri untuk menentukan pick mana yang sah diproses (satu sumber
     * kebenaran soal "apa yang layak gate-out", bukan query terpisah yang
     * bisa divergen). Diurutkan dari yang paling lama menunggu (picked_at
     * paling awal) -- sama pola FIFO dengan antrian di Scan Putaway/Pick.
     */
    #[Computed]
    public function pendingGateOuts(): Collection
    {
        return Pick::query()
            ->whereNotNull('picked_at')
            ->whereNull('gateout_at')
            ->with(['cage.product', 'cage.customer', 'cage.cageAsset', 'outboundOrder'])
            ->orderBy('picked_at')
            ->limit(20)
            ->get();
    }

    /**
     * Kontrak wajib untuk <x-barcode-scan-input>.
     */
    public function scan(string $value): void
    {
        $value = trim($value);

        if ($value === '') {
            return;
        }

        try {
            $pick = app(GateOutService::class)->execute($value, auth()->user());
        } catch (\RuntimeException $e) {
            $this->status = 'error';
            $this->message = $e instanceof ExpiredStockException ? $e->userMessage : match ($e->getMessage()) {
                'not-found' => 'Barcode cage tidak ditemukan.',
                'already-out' => 'Cage ini sudah dikonfirmasi keluar gudang sebelumnya (kemungkinan pindai ganda) — tidak diproses ulang.',
                'not-ready' => 'Cage belum siap keluar gudang (pengambilan belum selesai atau statusnya tidak sesuai).',
                'stock-busy', 'stock-context-changed' => 'Data stok sedang diproses atau berubah. Pindai ulang cage dan coba lagi.',
                default => 'Gagal mengonfirmasi keluar gudang, coba lagi.',
            };
            $this->dispatch('scan-fed-back', status: 'error');

            return;
        }

        $cage = $pick->cage;

        $this->recentGateOuts->prepend([
            'cage' => $cage,
            'pick' => $pick,
            'at' => now(),
        ]);

        $this->status = 'success';
        $this->message = "Cage {$cage->cage_id} berhasil dikonfirmasi keluar gudang dan boleh naik truk.";
        $this->dispatch('scan-fed-back', status: 'success');
    }
}
