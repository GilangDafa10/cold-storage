<x-filament-tables::table>
    <x-slot name="header">
        @foreach($columns as $column)
            <x-filament-tables::header-cell :name="$column->getName()" :alignment="$column->getAlignment()" :sort-direction="null">
                {{ $column->getLabel() }}
            </x-filament-tables::header-cell>
        @endforeach
        @if($showActions)<th><span class="sr-only">Aksi</span></th>@endif
    </x-slot>
    <tr><td colspan="{{ count($columns) + ($showActions ? 1 : 0) }}">
        <x-filament-tables::empty-state
            :heading="$searching ? 'Tidak ada hasil pencarian' : 'Belum ada baris tagihan'"
            :description="$searching ? 'Coba kata kunci lain atau kosongkan pencarian untuk melihat semua baris.' : 'Baris tagihan akan muncul setelah invoice dibuat atau baris manual ditambahkan.'"
            icon="heroicon-o-document-text" />
    </td></tr>
</x-filament-tables::table>
