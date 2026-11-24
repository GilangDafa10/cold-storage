<div>
    @vite(['resources/js/presentation-scan.js', 'resources/js/outbound-label-print.js'])
    <admin-weigh-scanner></admin-weigh-scanner>
    <outbound-label-print data-component-id="{{ $this->getId() }}">
        <div data-label-frame wire:ignore></div>
    </outbound-label-print>
    <x-filament-actions::modals />
</div>
