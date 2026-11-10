<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Customer;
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

    public function complete(Cage $context, int $productId, User $user): void
    {
        abort_unless($user->is_active && $user->role->canAccessBackOffice(), 403);
        app(StockReservationService::class)->run($context->customer_id, function () use ($context, $productId) {
            $cage = Cage::with('product')->lockForUpdate()->findOrFail($context->id);
            $product = Product::findOrFail($productId);
            if (! $cage->product->is_temporary || $product->is_temporary || $product->customer_id !== $cage->customer_id
                || ! in_array($cage->status, [CageStatus::PENDING, CageStatus::STORED, CageStatus::PARTIAL], true)
                || $cage->picks()->exists()) {
                throw ValidationException::withMessages(['product_id' => 'Pilih SKU lengkap milik customer yang sama. Cage yang sudah dialokasikan tidak dapat diganti.']);
            }
            $before = $cage->product_id;
            $cage->update(['product_id' => $product->id]);
            ActivityLogger::record('inbound.lengkapi_sku', 'cages', $cage->id, ['product_id_before' => $before, 'product_id_after' => $product->id]);
        });
    }
}
