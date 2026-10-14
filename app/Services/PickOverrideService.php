<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Pick;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PickOverrideService
{
    public function candidates(Pick $pick): Builder
    {
        return Cage::query()
            ->where('customer_id', $pick->outboundOrder->customer_id)
            ->where('product_id', $pick->outboundLine->product_id)
            ->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL])
            ->where('stock_status', 'Normal')
            ->where('jumlah_dus_sisa', '>', 0)
            ->whereKeyNot($pick->cage_id)
            ->withAllocatedDus()
            ->with(['location', 'cageAsset']);
    }

    public function replace(Pick $pick, int $cageId, string $reason): Pick
    {
        abort_unless(auth()->user()?->role?->canAccessBackOffice() ?? false, 403);
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['alasan_override' => 'Alasan override wajib diisi.']);
        }

        return DB::transaction(function () use ($pick, $cageId, $reason): Pick {
            $freshPick = Pick::query()->lockForUpdate()->findOrFail($pick->id);
            if ($freshPick->picked_at !== null || $freshPick->gateout_at !== null) {
                throw ValidationException::withMessages(['cage_id' => 'Pick sudah dikonfirmasi dan tidak dapat diganti.']);
            }

            // Hitung reservasi setelah lock cage diperoleh, agar tidak memakai
            // hasil subquery lama saat request lain selesai sambil menunggu lock.
            $candidate = Cage::query()->lockForUpdate()->find($cageId);
            if (! $candidate || $candidate->id === $freshPick->cage_id
                || $candidate->customer_id !== $freshPick->outboundOrder->customer_id
                || $candidate->product_id !== $freshPick->outboundLine->product_id
                || ! in_array($candidate->status, [CageStatus::STORED, CageStatus::PARTIAL], true)
                || $candidate->stock_status !== 'Normal'
                || $candidate->qty_available < $freshPick->dus_rencana) {
                throw ValidationException::withMessages([
                    'cage_id' => 'Cage harus milik customer dan SKU yang sama, stok Normal, belum keluar, dan qty tersedia cukup setelah reservasi.',
                ]);
            }

            $freshPick->update([
                'cage_id' => $candidate->id,
                'alasan_override' => $reason,
                'fifo_selection_reason' => 'Override manual: '.$reason,
                ...app(FifoGroupingService::class)->snapshot($candidate),
            ]);
            ActivityLogger::record('outbound.override_cage', 'picks', $freshPick->id);

            return $freshPick;
        }, 3);
    }
}
