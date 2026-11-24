<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Models\Setting;
use App\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class PickOverrideService
{
    /** A required pick stays required after its blockers are relocated. */
    public function requiresBuriedCage(Pick $pick): bool
    {
        $cage = $pick->cage;
        if (! $cage || ! $cage->location_id || ! in_array($cage->status, [CageStatus::STORED, CageStatus::PARTIAL], true)
            || $cage->stock_status !== 'Normal' || $cage->in_transit_at || $cage->return_pending_at
            || $cage->product?->is_temporary || app(StockEligibilityService::class)->isExpired($cage)
            || ($pick->isWeightOnly() ? (float) $cage->net_kg : (float) $cage->jumlah_dus_sisa) < $pick->plannedQuantity()) {
            return false;
        }
        if ($pick->fifo_buried_required) {
            return true;
        }
        $access = app(StackAccessibilityService::class);
        $overdue = $access->overdueBurials($access->buildStacks(collect([$cage])), today()->toDateString(), Setting::maxBuriedDays());

        return isset($overdue[$cage->id]);
    }

    public function candidates(Pick $pick): Builder
    {
        if ($this->requiresBuriedCage($pick)) {
            return Cage::query()->whereRaw('1 = 0');
        }
        $query = app(StockEligibilityService::class)->excludeExpired(Cage::query())
            ->where('customer_id', $pick->outboundOrder->customer_id)
            ->where('product_id', $pick->outboundLine->product_id)
            ->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL])
            ->whereHas('location', fn ($q) => $q->accessibleFromAisle())
            ->where('stock_status', 'Normal')
            ->whereNull('return_pending_at')->whereNull('in_transit_at')->whereHas('product', fn ($q) => $q->where('is_temporary', false))
            ->when($pick->isWeightOnly(), fn ($q) => $q->whereNull('jumlah_dus_sisa')->where('net_kg', '>', 0), fn ($q) => $q->where('jumlah_dus_sisa', '>', 0))
            ->whereKeyNot($pick->cage_id)
            ->withAllocatedDus()->withAllocatedKg()
            ->with(['location', 'cageAsset', 'customer', 'product', 'inboundOrder']);

        if (auth()->user()?->role !== UserRole::SUPERVISOR) {
            $candidates = (clone $query)->get();
            $groups = app(FifoGroupingService::class)->metadataFor($candidates->concat([$pick->cage]));
            $originalGroup = $groups[$pick->cage_id];
            $query->whereKey($candidates->reject(fn (Cage $cage) => $this->requiresSupervisorOverride($originalGroup, $groups[$cage->id]))->modelKeys());
        }

        return $query;
    }

    private function requiresSupervisorOverride(array $original, array $replacement): bool
    {
        return $replacement['group_order'] > $original['group_order'] || $replacement['order'] > $original['order'];
    }

    public function replace(Pick $pick, int $cageId, string $reason): Pick
    {
        abort_unless(auth()->user()?->role?->canAccessBackOffice() ?? false, 403);
        $reason = trim($reason);
        validator(['alasan_override' => $reason], ['alasan_override' => 'required|string|min:5|max:1000'])->validate();

        $context = Pick::query()->with('outboundOrder:id,customer_id')->find($pick->id);
        if (! $context) {
            throw ValidationException::withMessages(['cage_id' => 'Pick list sudah berubah. Muat ulang halaman dan coba lagi.']);
        }

        try {
            return app(StockReservationService::class)->run($context->outboundOrder->customer_id, function () use ($pick, $cageId, $reason, $context): Pick {
                $freshPick = Pick::query()->lockForUpdate()->find($pick->id);
                if (! $freshPick) {
                    throw new \RuntimeException('stock-context-changed');
                }
                if ($freshPick->room_prepared_at || $freshPick->picked_at !== null || $freshPick->gateout_at !== null) {
                    throw ValidationException::withMessages(['cage_id' => 'Pick sudah dikonfirmasi dan tidak dapat diganti.']);
                }
                if ($freshPick->pda_device_id !== null) {
                    throw ValidationException::withMessages(['cage_id' => 'Tugas masih dikunci ke PDA. Selesaikan atau lepaskan tugas melalui Mode PDA terlebih dahulu.']);
                }

                $order = OutboundOrder::query()->lockForUpdate()->findOrFail($freshPick->outbound_id);
                $line = OutboundLine::query()->lockForUpdate()->findOrFail($freshPick->outbound_line_id);
                if ($order->customer_id !== $context->outboundOrder->customer_id) {
                    throw new \RuntimeException('stock-context-changed');
                }
                $freshPick->setRelation('outboundOrder', $order);
                $freshPick->setRelation('outboundLine', $line);

                // Hitung reservasi setelah lock cage diperoleh, agar tidak memakai
                // hasil subquery lama saat request lain selesai sambil menunggu lock.
                $candidateContext = Cage::find($cageId);
                $original = Cage::findOrFail($freshPick->cage_id);
                app(FloorLaneService::class)->lockLocations([$candidateContext?->location_id, $original->location_id]);
                $original = Cage::query()->lockForUpdate()->findOrFail($freshPick->cage_id);
                $freshPick->setRelation('cage', $original);
                if ($this->requiresBuriedCage($freshPick)) {
                    throw ValidationException::withMessages(['cage_id' => 'Pengaman FIFO mewajibkan cage ini diambil. Pindahkan penghalangnya terlebih dahulu.']);
                }
                $candidate = Cage::query()->lockForUpdate()->find($cageId);
                if ($candidate && $candidate->location_id !== $candidateContext?->location_id) {
                    throw new \RuntimeException('stock-context-changed');
                }
                $reserved = $candidate && $candidate->customer_id === $order->customer_id && $candidate->product_id === $line->product_id
                    ? ($freshPick->isWeightOnly()
                        ? app(StockReservationService::class)->pendingKg([$candidate->id], lock: true)
                        : app(StockReservationService::class)->pendingDus([$candidate->id], lock: true))
                    : [];
                if (! $candidate || $candidate->return_pending_at || $candidate->in_transit_at || $candidate->product?->is_temporary || $candidate->id === $freshPick->cage_id
                    || $candidate->customer_id !== $freshPick->outboundOrder->customer_id
                    || $candidate->product_id !== $freshPick->outboundLine->product_id
                    || ! in_array($candidate->status, [CageStatus::STORED, CageStatus::PARTIAL], true)
                    || $candidate->stock_status !== 'Normal'
                    || ($freshPick->isWeightOnly() !== ($candidate->jumlah_dus_sisa === null))
                    || round(max(0, ($freshPick->isWeightOnly() ? (float) $candidate->net_kg : $candidate->jumlah_dus_sisa) - ($reserved[$candidate->id] ?? 0)), 2) < $freshPick->plannedQuantity()) {
                    throw ValidationException::withMessages([
                        'cage_id' => 'Cage harus milik customer dan SKU yang sama, stok Normal, belum keluar, dan qty tersedia cukup setelah reservasi.',
                    ]);
                }

                if (app(StockEligibilityService::class)->isExpired($candidate)) {
                    throw ValidationException::withMessages([
                        'cage_id' => app(StockEligibilityService::class)->expiredMessage($candidate),
                    ]);
                }

                $access = app(StackAccessibilityService::class);
                if (! $access->isSideAccessible($candidate, $access->buildStacks(collect([$candidate])))) {
                    throw ValidationException::withMessages(['cage_id' => 'Cage di petak belakang masih terhalang petak depan. Kosongkan jalurnya dahulu.']);
                }

                $grouping = app(FifoGroupingService::class);
                $groups = $grouping->metadataFor(collect([$original, $candidate]));
                $exception = $this->requiresSupervisorOverride($groups[$original->id], $groups[$candidate->id]);
                if ($exception && auth()->user()->role !== UserRole::SUPERVISOR) {
                    throw ValidationException::withMessages(['cage_id' => 'Hanya Supervisor yang dapat memilih kelompok FIFO lebih baru atau menurunkan prioritas kedaluwarsa. Alasan wajib diisi.']);
                }
                $freshPick->update([
                    'cage_id' => $candidate->id,
                    ...(! $freshPick->isWeightOnly() && $freshPick->net_kg_rencana !== null ? [
                        'net_kg_rencana' => round((float) $candidate->net_kg * $freshPick->dus_rencana / $candidate->jumlah_dus_sisa, 2),
                    ] : []),
                    'alasan_override' => $reason,
                    'fifo_buried_required' => false,
                    'fifo_selection_reason' => ($exception ? 'Pengecualian FIFO oleh Supervisor: ' : 'Override manual: ').$reason,
                    ...$grouping->snapshotFromMetadata($groups[$candidate->id]),
                ]);
                foreach ($freshPick->issues()->whereNull('resolved_at')->get() as $issue) {
                    $issue->update(['resolved_at' => now(), 'resolved_by' => auth()->id(), 'resolution' => 'Diganti ke '.$candidate->cage_id.': '.$reason]);
                    ActivityLogger::record('outbound.pda_issue_resolved', 'pick_issues', $issue->id);
                }
                ActivityLogger::record('outbound.override_cage', 'picks', $freshPick->id, [
                    'previous_cage_id' => $original->id, 'previous_cage_code' => $original->cage_id, 'previous_entry_date' => $original->tgl_masuk->toDateString(),
                    'replacement_cage_id' => $candidate->id, 'replacement_cage_code' => $candidate->cage_id, 'replacement_entry_date' => $candidate->tgl_masuk->toDateString(),
                    'previous_fifo_group' => $groups[$original->id]['key'], 'replacement_fifo_group' => $groups[$candidate->id]['key'],
                    'previous_expiry_date' => $original->expiry_date?->toDateString(), 'replacement_expiry_date' => $candidate->expiry_date?->toDateString(),
                    'fifo_exception' => $exception, 'reason' => $reason,
                ]);

                return $freshPick;
            });
        } catch (\RuntimeException $exception) {
            if (! in_array($exception->getMessage(), ['stock-busy', 'stock-context-changed'], true)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['cage_id' => 'Data stok sedang diproses atau berubah. Muat ulang pick list dan coba lagi.']);
        }
    }
}
