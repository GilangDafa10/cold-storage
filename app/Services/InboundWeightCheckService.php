<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class InboundWeightCheckService
{
    public function cartonCount(Product $product, mixed $value, string $field = 'jumlah_dus'): ?int
    {
        validator(Arr::undot([$field => $value]), [
            $field => ['bail', $product->outboundUnit() === 'dus' ? 'required' : 'nullable', 'numeric', 'integer', 'min:1', 'max:2147483647'],
        ], [$field.'.required' => 'Isi jumlah dus untuk SKU satuan dus.'])->validate();

        return filled($value) ? (int) $value : null;
    }

    public function assess(?Product $product, ?int $cartons, float $netKg): array
    {
        $reference = (float) ($product?->berat_per_dus ?? 0);
        $tolerance = max(0, min(100, (float) (Setting::forPrintConfig()?->inbound_weight_tolerance_percent ?? 10)));
        $actual = $cartons > 0 ? $netKg / $cartons : null;
        $checkable = $cartons > 0 && $netKg > 0 && $reference > 0 && ! $product?->is_temporary;
        $minimum = max(0, $reference * (1 - $tolerance / 100));
        $maximum = $reference * (1 + $tolerance / 100);
        // Compare total measured kg, retaining the scale's stored 0.01 kg precision.
        $outside = $checkable && ($netKg < $minimum * $cartons - .005 || $netKg > $maximum * $cartons + .005);
        $message = match (true) {
            ! $cartons => 'Barang tanpa dus; pemeriksaan berat per dus tidak diperlukan.',
            $reference <= 0 || $product?->is_temporary => 'Berat acuan SKU belum tersedia. Pemeriksaan per dus belum dapat dilakukan; penerimaan tetap dapat disimpan.',
            $netKg <= 0 => 'Isi berat kotor dan tare untuk memeriksa berat per dus.',
            default => 'Hasil '.number_format($actual, 2).' kg/dus; acuan '.number_format($reference, 2).' kg/dus. Rentang '.number_format($minimum, 2).'–'.number_format($maximum, 2).' kg/dus (toleransi '.rtrim(rtrim(number_format($tolerance, 2, '.', ''), '0'), '.').'%).',
        };

        return compact('checkable', 'actual', 'reference', 'tolerance', 'minimum', 'maximum', 'outside', 'message');
    }

    public function validate(?Product $product, ?int $cartons, float $netKg, ?string $reason): array
    {
        $result = $this->assess($product, $cartons, $netKg);
        if ($result['outside'] && mb_strlen(trim($reason ?? '')) < 5) {
            throw ValidationException::withMessages(['weight_variance_reason' => 'Berat per dus di luar toleransi. Periksa berat dan jumlah dus. Jika hasil timbang benar, isi alasan minimal 5 karakter. '.$result['message']]);
        }

        return $result;
    }
}
