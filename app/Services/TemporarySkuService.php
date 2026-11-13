<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class TemporarySkuService
{
    public function forCustomer(int $customerId, User $user): Product
    {
        abort_unless($user->is_active && $user->role->canAccessBackOffice(), 403);

        return app(StockReservationService::class)->run($customerId, function () use ($customerId) {
            Customer::whereKey($customerId)->lockForUpdate()->firstOrFail();
            $existing = Product::where('customer_id', $customerId)->where('is_temporary', true)->first();
            if ($existing) {
                return $existing;
            }
            $code = 'BELUM DIKETAHUI';
            // Preserve a real product that happens to use the proposed name.
            if (Product::where('customer_id', $customerId)->where('sku_identity', MasterDataIdentity::sku($code))->exists()) {
                $code = 'BELUM DIKETAHUI '.bin2hex(random_bytes(3));
            }
            $product = Product::create(['customer_id' => $customerId, 'kode' => $code,
                'deskripsi' => 'BELUM DIKETAHUI', 'uom' => 'kg', 'is_temporary' => true]);
            ActivityLogger::record('inbound.sku_sementara', 'products', $product->id);

            return $product;
        });
    }

    public function complete(Cage $context, int $productId, User $user): Cage
    {
        return $this->updateDestination($context, $productId, $user);
    }

    /** Repair a pending destination after an earlier SKU completion; never move physical stock. */
    public function recheckPendingDestination(Cage $context, User $user): Cage
    {
        return $this->updateDestination($context, null, $user);
    }

    private function updateDestination(Cage $context, ?int $productId, User $user): Cage
    {
        $user = $user->fresh();
        abort_unless($user?->is_active && $user->role?->canAccessBackOffice(), 403);

        return app(StockReservationService::class)->run($context->customer_id, function () use ($context, $productId) {
            $preview = Cage::with(['product', 'location'])->findOrFail($context->id);
            $before = $preview->only(['product_id', 'planned_location_id', 'location_id', 'status']);
            $product = $productId === null ? $preview->product : Product::findOrFail($productId);
            if ($preview->customer_id !== $context->customer_id || $product->customer_id !== $preview->customer_id
                || $product->is_temporary || ($productId !== null && ! $preview->product->is_temporary)
                || ! in_array($preview->status, [CageStatus::PENDING, CageStatus::STORED, CageStatus::PARTIAL], true)
                || ($productId === null && $preview->status !== CageStatus::PENDING) || $preview->picks()->exists()) {
                throw ValidationException::withMessages(['product_id' => 'Pilih SKU lengkap milik customer yang sama. Cage yang sudah dialokasikan tidak dapat diganti.']);
            }
            $this->assertUnclaimed($preview);
            $preview->product_id = $product->id;
            $preview->setRelation('product', $product);
            $destination = $preview->status === CageStatus::PENDING
                ? app(LocationSuggestionService::class)->suggest($preview) : $preview->location;
            if (! $destination) {
                throw ValidationException::withMessages(['product_id' => 'Belum ada lokasi yang sesuai untuk SKU ini. Siapkan lokasi yang sesuai sebelum melengkapi SKU.']);
            }
            // Follow the same customer → location/lane → cage lock order as putaway.
            $locations = app(FloorLaneService::class)->lockLocations([$preview->planned_location_id, $preview->location_id, $destination->id]);
            $cage = Cage::with('product')->lockForUpdate()->findOrFail($context->id);
            if ($cage->customer_id !== $context->customer_id || $cage->only(array_keys($before)) !== $before || $cage->picks()->exists()) {
                throw ValidationException::withMessages(['product_id' => 'Data cage berubah. Muat ulang sebelum melengkapi SKU.']);
            }
            $this->assertUnclaimed($cage);
            $cage->product_id = $product->id;
            $cage->setRelation('product', $product);
            $destination = $locations->get($destination->id);
            try {
                if (! $destination || ! Location::whereKey($destination->id)->compatibleWith($cage)->exists()) {
                    throw ValidationException::withMessages(['product_id' => 'Lokasi tidak sesuai customer, SKU, atau zona penyimpanan.']);
                }
                app(FloorLaneService::class)->assertDestination($destination, $cage, 'product_id');
                if ($cage->status === CageStatus::PENDING) {
                    if ($destination->status === 'blocked' || $destination->kolom === null || ! $destination->canReceive($cage->id)) {
                        throw ValidationException::withMessages(['product_id' => 'Lokasi tujuan sudah penuh, dikunci, atau tidak tersedia.']);
                    }
                    $destination->assertCageWeight($cage, 'product_id');
                    $cage->fill(['planned_location_id' => $destination->id, 'planned_location_code' => $destination->kode]);
                }
            } catch (ValidationException $error) {
                throw ValidationException::withMessages(['product_id' => 'SKU/tujuan belum diubah. '.collect($error->errors())->flatten()->first()]);
            }
            $previousCode = $cage->getOriginal('planned_location_code');
            $cage->save();
            if ($productId !== null) {
                ActivityLogger::record('inbound.lengkapi_sku', 'cages', $cage->id, [
                    'product_id_before' => $before['product_id'], 'product_id_after' => $product->id,
                    'location_before' => $previousCode, 'location_after' => $cage->planned_location_code,
                ]);
            }
            if ($before['planned_location_id'] !== $cage->planned_location_id) {
                ActivityLogger::record('inbound.tujuan', 'cages', $cage->id, [
                    'source' => $productId === null ? 'sku_destination_recheck' : 'sku_completed',
                    'previous_location_code' => $previousCode, 'location_code' => $cage->planned_location_code,
                ]);
            }

            return $cage->fresh();
        });
    }

    private function assertUnclaimed(Cage $cage): void
    {
        if ($cage->putaway_claim_token || $cage->putaway_device_id || $cage->return_pending_at || $cage->in_transit_at) {
            throw ValidationException::withMessages(['product_id' => 'Cage masih disiapkan atau dikunci Forklift. Selesaikan penanganan tugas dan antrean offline sebelum mengubah SKU/tujuannya.']);
        }
    }
}
