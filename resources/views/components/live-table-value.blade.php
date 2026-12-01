@props(['expression'])
<span x-data="{
    get displayValue() { return ({{ $expression }}); },
    get missing() { return ['', '-', '–', '—'].includes(String(this.displayValue ?? '').trim()); }
}">
    <span x-text="missing ? '' : displayValue"></span>
    <template x-if="missing"><x-table-empty /></template>
</span>
