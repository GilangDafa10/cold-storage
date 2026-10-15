@php($eligibility = app(\App\Services\StockEligibilityService::class))
<div class="space-y-1 text-sm">
    <div>Expiry: {{ $cage->expiry_date?->format('d/m/Y') ?? '-' }}</div>
    <div class="font-medium" @if ($eligibility->isExpired($cage)) style="color: rgb(var(--danger-700));" @endif>{{ $eligibility->expiryLabel($cage) }}</div>
    <div>Kondisi: {{ $cage->stock_status }}</div>
</div>
