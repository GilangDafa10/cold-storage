@if($step === 'truck')
    <span class="wms-intake-step-summary" data-testid="inbound-truck-summary" aria-live="polite">
        <span><x-filament::icon icon="heroicon-o-building-office-2" /><span>{{ $customerName ?: 'Customer belum dipilih' }}</span></span>
        <span><x-filament::icon icon="heroicon-o-truck" /><span x-text="($wire.data.truck_plate || '').trim() || 'Plat belum diisi'">{{ filled($plate) ? $plate : 'Plat belum diisi' }}</span></span>
    </span>
@else
    <span class="wms-intake-step-summary" data-testid="inbound-goods-summary" aria-live="polite">
        <span class="wms-intake-step-condition" x-bind:data-condition="$wire.data.stock_status" data-condition="{{ $condition }}" x-text="$wire.data.stock_status || 'Kondisi belum dipilih'">{{ $condition ?: 'Kondisi belum dipilih' }}</span>
        <span wire:key="inbound-summary-tariffs-{{ md5(json_encode($pricingTypes)) }}" x-data="{ types: @js($pricingTypes) }" x-text="types[$wire.data.pricing_type_id] || 'Tarif belum dipilih'">{{ $pricingTypes[$pricingId] ?? 'Tarif belum dipilih' }}</span>
    </span>
@endif
