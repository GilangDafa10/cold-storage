@php($detailId = 'table-row-detail-'.\Illuminate\Support\Str::uuid())
<div
    x-data="{
        entries: [], link: null, modalId: @js($detailId),
        openRow(row) {
            if (row.querySelectorAll(':scope > td').length < 2) return;
            const table = row.closest('table');
            const headers = [...table.querySelectorAll('thead th')];
            this.entries = [...row.querySelectorAll(':scope > td')].map((cell, index) => ({
                label: headers[index]?.innerText.trim() || 'Informasi',
                value: cell.innerText.trim() || '—',
            }));
            this.link = row.querySelector('a[href]')?.href || null;
            this.$dispatch('open-modal', { id: this.modalId });
        }
    }"
    x-on:click="
        const row = $event.target.closest('tr[data-detail-row]');
        if (row && $refs.content.contains(row) && ! $event.target.closest('a,button,input,select,textarea,[contenteditable]')) openRow(row);
    "
    x-on:keydown="
        if ($event.target.matches('tr[data-detail-row]') && ['Enter', ' '].includes($event.key)) {
            $event.preventDefault(); openRow($event.target);
        }
    "
>
    <div x-ref="content">{{ $slot }}</div>
    <x-filament::modal :id="$detailId" heading="Detail data" slide-over width="2xl" sticky-header sticky-footer class="wms-manual-detail" :extra-modal-window-attribute-bag="new \Illuminate\View\ComponentAttributeBag(['class' => 'wms-record-detail-drawer'])">
        <dl class="wms-manual-detail-fields">
            <template x-for="(entry, index) in entries" :key="index">
                <div><dt x-text="entry.label"></dt><dd x-text="entry.value"></dd></div>
            </template>
        </dl>
        <x-slot name="footer">
            <div class="fi-modal-footer-actions">
                <x-filament::button tag="a" x-show="link" x-bind:href="link" target="_blank" rel="noopener">Halaman detail</x-filament::button>
                <x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: modalId })">Tutup</x-filament::button>
            </div>
        </x-slot>
    </x-filament::modal>
</div>
