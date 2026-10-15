<x-filament-panels::page>
    <x-laporan-tabs active="piutang" />

    @include('filament.partials.report-context', [
        'unit' => 'invoice',
        'scope' => 'Hanya invoice berstatus Terbit yang disertakan. Draft dan Lunas tidak masuk piutang; umur mengikuti tanggal jatuh tempo invoice.',
    ])

    {{ $this->table }}
</x-filament-panels::page>
