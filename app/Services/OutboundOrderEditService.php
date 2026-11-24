<?php

namespace App\Services;

use App\Models\OutboundOrder;
use App\Models\Product;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class OutboundOrderEditService
{
    private const HEADER = ['customer_id', 'tanggal', 'date_correction_reason', 'tujuan', 'no_kendaraan', 'status', 'plugin_jam', 'overtime_jam'];

    /** @return array{order: OutboundOrder, regenerate: bool} */
    public function save(OutboundOrder $order, array $input): array
    {
        $context = OutboundOrder::findOrFail($order->id);
        if ($context->dock_finalization) {
            unset($input['status']);
        }
        $header = array_replace($context->only(self::HEADER), Arr::only($input, self::HEADER));
        Validator::make(['data' => $header], [
            'data.customer_id' => ['required', 'integer', 'exists:customers,id'],
            'data.tanggal' => ['required', 'date'],
            'data.tujuan' => ['nullable', 'string', 'max:255'],
            'data.no_kendaraan' => ['nullable', 'string', 'max:255'],
            'data.status' => ['required', 'in:draft,proses,selesai'],
            'data.plugin_jam' => ['nullable', 'numeric', 'min:0'],
            'data.overtime_jam' => ['nullable', 'numeric', 'min:0'],
        ])->validate();
        $customerIds = array_unique([(int) $context->customer_id, (int) $header['customer_id']]);
        sort($customerIds);

        return $this->withCustomers($customerIds, function () use ($context, $input, $header) {
            $fresh = OutboundOrder::whereKey($context->id)->lockForUpdate()->firstOrFail();
            if ($fresh->customer_id !== $context->customer_id) {
                throw ValidationException::withMessages(['data.customer_id' => 'Data order berubah. Muat ulang halaman dan coba lagi.']);
            }
            if (isset($input['edit_revision']) && ! hash_equals($fresh->editRevision(), (string) $input['edit_revision'])) {
                throw ValidationException::withMessages(['data.edit_revision' => 'Order sudah diperbarui operator lain. Isian Anda tetap ada; muat ulang order dan periksa perubahan sebelum menyimpan kembali.']);
            }
            $existing = $fresh->lines()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $picks = $fresh->picks()->orderBy('id')->lockForUpdate()->get();
            $rows = $input['lines'] ?? $existing->mapWithKeys(fn ($line) => ['record-'.$line->id => $line->only(['id', 'product_id', 'qty_diminta', 'uom'])])->all();
            Validator::make(['data' => ['lines' => $rows]], [
                'data.lines' => ['required', 'array', 'min:1'],
                'data.lines.*' => ['array'],
                'data.lines.*.product_id' => ['required', 'integer'],
                'data.lines.*.qty_diminta' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99', 'decimal:0,2'],
                'data.lines.*.uom' => ['required', 'in:dus,kg,ton'],
            ])->validate();
            $normalized = [];
            $seen = [];
            foreach ($rows as $key => $row) {
                if ($row['uom'] === 'dus' && (float) $row['qty_diminta'] !== floor((float) $row['qty_diminta'])) {
                    throw ValidationException::withMessages(["data.lines.{$key}.qty_diminta" => 'Jumlah dus harus berupa bilangan bulat.']);
                }
                $keyId = is_string($key) && str_starts_with($key, 'record-') ? substr($key, 7) : null;
                $id = $row['id'] ?? $keyId;
                if ($id !== null && (! ctype_digit((string) $id) || ! $existing->has((int) $id)
                    || isset($seen[(int) $id]) || ($keyId !== null && (string) $id !== $keyId))) {
                    throw ValidationException::withMessages(['data.lines' => 'Identitas baris tidak valid. Muat ulang halaman.']);
                }
                if ($id !== null) {
                    $seen[(int) $id] = true;
                }
                $normalized[] = ['id' => $id === null ? null : (int) $id, 'product_id' => (int) $row['product_id'],
                    'qty_diminta' => number_format((float) $row['qty_diminta'], 2, '.', ''), 'uom' => $row['uom']];
            }
            $before = $existing->map(fn ($line) => ['id' => $line->id, 'product_id' => (int) $line->product_id,
                'qty_diminta' => number_format((float) $line->qty_diminta, 2, '.', ''), 'uom' => $line->uom])->values()->all();
            $sorted = $normalized;
            usort($sorted, fn ($a, $b) => ($a['id'] ?? 0) <=> ($b['id'] ?? 0));
            $changed = (int) $header['customer_id'] !== $fresh->customer_id || $before !== $sorted;
            if ($changed && $picks->contains(fn ($pick) => $pick->picked_at !== null || $pick->room_prepared_at !== null)) {
                throw ValidationException::withMessages(['data.lines' => OutboundOrder::STOCK_LOCK_MESSAGE]);
            }
            $validProducts = Product::where('customer_id', $header['customer_id'])->whereIn('id', array_column($normalized, 'product_id'))->pluck('id')->all();
            foreach ($normalized as $row) {
                if (! in_array($row['product_id'], $validProducts, true)) {
                    throw ValidationException::withMessages(['data.lines' => 'Produk pada setiap baris harus milik customer order.']);
                }
            }

            if ($changed && $picks->contains(fn ($pick) => $pick->picked_at === null && $pick->pda_device_id !== null)) {
                throw ValidationException::withMessages(['data.lines' => 'Tugas masih dikunci ke PDA. Selesaikan atau lepaskan kunci sebelum mengubah permintaan.']);
            }
            if ($changed && $fresh->picks()->whereHas('issues', fn ($q) => $q->whereNull('resolved_at'))->exists()) {
                throw ValidationException::withMessages(['data.lines' => 'Tangani laporan kendala sebelum mengubah permintaan.']);
            }
            $regenerate = $changed && $picks->isNotEmpty();
            if ($changed) {
                $fresh->picks()->whereNull('picked_at')->delete();
            }
            // Hanya field yang dikirim boleh menimpa header terkini; snapshot
            // form yang tidak memuat field disabled tidak menghapus struktur.
            $fresh->fill(Arr::only($input, self::HEADER));
            $fresh->customer_id = (int) $header['customer_id'];
            $fresh->save();
            if ($changed) {
                foreach ($existing as $line) {
                    if (! isset($seen[$line->id])) {
                        $line->delete();
                    }
                }
                foreach ($normalized as $row) {
                    $attributes = Arr::except($row, ['id']);
                    $attributes['fifo_warning'] = null;
                    if ($row['id'] === null) {
                        $fresh->lines()->create($attributes);
                    } else {
                        $existing[$row['id']]->update($attributes);
                    }
                }
            }

            if ($fresh->dock_finalization && ($changed || $picks->isEmpty())) {
                $requiredCages = $picks->whereNull('picked_at')->where('fifo_buried_required', true)->pluck('fifo_buried_required', 'cage_id')->all();
                app(OutboundDispatchService::class)->allocate($fresh, $requiredCages);
                $regenerate = false;
            }

            return ['order' => $fresh->fresh(), 'regenerate' => $regenerate];
        });
    }

    private function withCustomers(array $ids, Closure $operation): mixed
    {
        $id = array_shift($ids);

        return app(StockReservationService::class)->run($id, fn () => $ids === [] ? $operation() : $this->withCustomers($ids, $operation));
    }
}
