@php($detailId = 'table-row-detail-'.\Illuminate\Support\Str::uuid())
<div
    x-data="{
        entries: [], modalId: @js($detailId),
        openRow(row) {
            if (row.querySelectorAll(':scope > td').length < 2) return;
            const table = row.closest('table');
            const headers = [...table.querySelectorAll('thead th')];
            this.entries = [...row.querySelectorAll(':scope > td')].map((cell, index) => ({
                label: headers[index]?.innerText.trim() || 'Informasi',
                value: cell.querySelector(':scope > .wms-empty-value') ? null : cell.innerText.trim(),
            }));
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
                <div><dt x-text="entry.label"></dt><dd><x-live-table-value expression="entry.value" /></dd></div>
            </template>
        </dl>
    </x-filament::modal>
</div>
