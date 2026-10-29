<div class="fi-resource-relation-manager flex flex-col gap-y-6">
    <x-filament-panels::resources.tabs />
    {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_RELATION_MANAGER_BEFORE, scopes: $this->getRenderHookScopes()) }}
    <div @class(['kent-invoice-table' => $fullTable])>{{ $this->table }}</div>

    @if($fullTable)
        <div x-data="{ recordId: null, recordTitle: '', busy: false, modalId: @js($this->getId().'-confirm-line-delete') }"
            x-on:confirm-invoice-line-delete.window="
                if ($event.detail.component !== @js($this->getId()) || busy) return;
                recordId = $event.detail.recordId;
                recordTitle = $event.detail.title;
                $dispatch('open-modal', { id: modalId });
            ">
            <x-filament::modal :id="$this->getId().'-confirm-line-delete'" width="md" alignment="center"
                icon="heroicon-o-trash" icon-color="danger"
                :extra-modal-window-attribute-bag="new \Illuminate\View\ComponentAttributeBag(['class' => 'kent-charge-delete-confirmation'])">
                <x-slot name="heading"><span x-text="'Hapus ' + recordTitle"></span></x-slot>
                <x-slot name="description">Apakah Anda yakin ingin melakukan ini?</x-slot>
                <x-slot name="footer">
                    <div class="fi-modal-footer-actions flex w-full gap-2">
                        <x-filament::button color="gray" outlined class="flex-1" x-bind:disabled="busy"
                            x-on:click="$dispatch('close-modal', { id: modalId })">Batal</x-filament::button>
                        <x-filament::button color="danger" class="flex-1" x-bind:disabled="busy"
                            x-on:click="
                                if (busy || recordId === null) return;
                                busy = true;
                                try {
                                    await $wire.deleteConfirmedCharge(recordId);
                                    $dispatch('close-modal', { id: modalId });
                                } finally {
                                    busy = false;
                                }
                            ">Hapus</x-filament::button>
                    </div>
                </x-slot>
            </x-filament::modal>
        </div>
    @endif

    {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_RELATION_MANAGER_AFTER, scopes: $this->getRenderHookScopes()) }}
    <x-filament-panels::unsaved-action-changes-alert />
</div>
