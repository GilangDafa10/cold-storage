<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\CageLocationMovement;
use App\Models\InboundOrder;
use App\Models\InvoiceLine;
use App\Models\User;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CageManagementService
{
    public const FIELDS = ['lot_no', 'expiry_date', 'stock_status'];

    public function revision(Cage $cage): string
    {
        return hash('sha256', json_encode($cage->only([...self::FIELDS, 'status', 'updated_at']), JSON_THROW_ON_ERROR));
    }

    public function editBlockReason(Cage $cage): ?string
    {
        return in_array($cage->status, [CageStatus::PICKED, CageStatus::OUT], true)
            ? 'Cage sudah diambil atau keluar gudang; data siklus ini tidak dapat diubah.' : null;
    }

    public function deleteBlockReason(Cage $cage): ?string
    {
        if ($cage->putaway_claim_token) {
            return 'Tugas peletakan masih dikunci operator.';
        }
        if ($cage->status !== CageStatus::PENDING || $cage->location_id !== null || $cage->placed_at !== null
            || $cage->stack_position !== null || $cage->tgl_keluar !== null || $cage->tgl_tertagih_sampai !== null) {
            return 'Hanya cage yang masih menunggu peletakan dan belum diproses yang dapat dihapus.';
        }
        if ($cage->picks()->exists() || CageLocationMovement::where('cage_id', $cage->id)->exists()) {
            return 'Cage sudah terkait pengambilan atau perpindahan lokasi dan tidak dapat dihapus.';
        }
        $movements = $cage->stockMovements()->get();
        if ($cage->billingPeriods()->exists() || InvoiceLine::where('cage_id', $cage->id)
            ->orWhereIn('stock_movement_id', $movements->modelKeys())->exists()
            || $movements->contains(fn ($row) => $row->invoice_line_id !== null || $row->handling_invoice_line_id !== null)) {
            return 'Cage sudah terkait tagihan dan tidak dapat dihapus.';
        }
        if ($movements->count() > 1 || $movements->contains(fn ($row) => $row->tipe !== 'IN'
            || $row->ref_type !== InboundOrder::class || (int) $row->ref_id !== (int) $cage->inbound_id
            || (int) $row->dus !== (int) $cage->jumlah_dus_awal || (float) $row->net_kg !== (float) $cage->net_kg)
            || (int) $cage->jumlah_dus_awal !== (int) $cage->jumlah_dus_sisa) {
            return 'Cage memiliki perubahan stok; riwayatnya tidak dapat dihapus.';
        }

        return null;
    }

    public function save(Cage $context, array $input, User $user): Cage
    {
        Gate::forUser($user)->authorize('update', $context);
        $data = validator(Arr::only($input, [...self::FIELDS, 'revision', 'reason']), [
            'lot_no' => 'required|string|max:255',
            'expiry_date' => 'nullable|date_format:Y-m-d',
            'stock_status' => 'required|in:Normal,Hold,Damaged',
            'revision' => 'required|string|size:64',
            'reason' => 'nullable|string|min:5|max:1000',
        ])->validate();

        return $this->withStock($context, function (Cage $cage) use ($data, $user): Cage {
            Gate::forUser($user)->authorize('update', $cage);
            if ($reason = $this->editBlockReason($cage)) {
                throw ValidationException::withMessages(['lot_no' => $reason]);
            }
            if (! hash_equals($this->revision($cage), $data['revision'])) {
                throw ValidationException::withMessages(['lot_no' => 'Data cage berubah. Tutup form dan buka kembali sebelum menyimpan.']);
            }
            $before = $cage->only(self::FIELDS);
            $cage->fill(Arr::only($data, self::FIELDS));
            if ($cage->isDirty(['expiry_date', 'stock_status']) && $cage->picks()->whereNull('picked_at')->exists()) {
                throw ValidationException::withMessages(['stock_status' => 'Cage sedang dialokasikan. Selesaikan atau batalkan alokasi sebelum mengubah kondisi atau kedaluwarsa.']);
            }
            if ($cage->isDirty()) {
                $cage->save();
                ActivityLogger::record('cage.update', 'cages', $cage->id, [
                    'cage_code' => $cage->cage_id, 'before' => $before, 'after' => $cage->only(self::FIELDS), 'reason' => $data['reason'] ?? null,
                ]);
            }

            return $cage;
        });
    }

    public function delete(Cage $context, User $user, ?string $reason = null): void
    {
        Gate::forUser($user)->authorize('delete', $context);
        validator(['reason' => $reason], ['reason' => 'nullable|string|min:5|max:1000'])->validate();
        $this->withStock($context, function (Cage $cage) use ($user, $reason): void {
            Gate::forUser($user)->authorize('delete', $cage);
            if ($reason = $this->deleteBlockReason($cage)) {
                throw ValidationException::withMessages(['cage' => $reason]);
            }
            $order = $cage->inboundOrder()->lockForUpdate()->first();
            ActivityLogger::record('cage.delete', 'cages', $cage->id, [
                'cage_code' => $cage->cage_id, 'cage_asset_id' => $cage->cage_asset_id,
                'inbound_id' => $cage->inbound_id, 'before' => $cage->getAttributes(),
                'movements' => $cage->stockMovements()->get()->toArray(),
                'reason' => $reason,
            ]);
            $cage->stockMovements()->delete();
            $cage->delete();
            if ($order) {
                if ($order->cages()->doesntExist()) {
                    $order->update(['status' => 'draft']);
                } else {
                    $order->syncStatusFromCages();
                }
            }
        });
    }

    private function withStock(Cage $context, Closure $operation): mixed
    {
        try {
            return app(StockReservationService::class)->run($context->customer_id, function () use ($context, $operation) {
                CageAsset::whereKey($context->cage_asset_id)->lockForUpdate()->firstOrFail();
                $cage = Cage::whereKey($context->id)->lockForUpdate()->firstOrFail();

                return $operation($cage);
            });
        } catch (\RuntimeException $error) {
            if ($error->getMessage() !== 'stock-busy') {
                throw $error;
            }
            throw ValidationException::withMessages(['cage' => 'Data stok sedang diproses. Coba kembali.']);
        }
    }
}
