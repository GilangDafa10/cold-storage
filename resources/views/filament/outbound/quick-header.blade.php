<x-filament-panels::header class="quick-page-heading" :heading="$this->getHeading()" :subheading="$this->getSubheading()">
    <x-slot name="extraActions">
        <div class="quick-switch inline-flex items-center" role="group" aria-label="Tampilan Outbound Cepat">
            <button type="button" x-ref="scaleButton" aria-controls="quick-scale" aria-pressed="true"
                x-bind:aria-pressed="view === 'scale'" x-on:click="view = 'scale'">
                <x-heroicon-o-scale class="h-4 w-4" aria-hidden="true" /> Meja timbang
            </button>
            <button type="button" aria-controls="quick-truck" aria-pressed="false"
                x-bind:aria-pressed="view === 'truck'" x-on:click="view = 'truck'">
                <x-heroicon-o-truck class="h-4 w-4" aria-hidden="true" /> Per truk
            </button>
        </div>
    </x-slot>
</x-filament-panels::header>
