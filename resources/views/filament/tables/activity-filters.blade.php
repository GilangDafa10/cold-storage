@php
    $from = data_get($this->tableFilters, 'waktu.dari');
    $until = data_get($this->tableFilters, 'waktu.sampai');
    $periodLabel = collect([$from, $until])->filter()->map(fn ($date) => strtotime($date) !== false ? date('d/m/y', strtotime($date)) : '…')->join(' – ');
@endphp
<div class="kent-inbound-filters kent-activity-filters" role="group" aria-label="Filter Log Aktivitas">
    <x-filament-tables::search-field placeholder="Cari pengguna, kode aksi, atau tabel" debounce="350ms" />
    <x-filament::input.wrapper><x-filament::input.select id="activity-role" wire:model.live="tableFilters.role.value" aria-label="Role">
        <option value="">Semua role</option>
        @foreach ($this->getTable()->getFilter('role')->getOptions() as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
    </x-filament::input.select></x-filament::input.wrapper>
    <div class="kent-activity-period" x-data="{ custom: false, from: '', until: '', error: '', busy: false }">
        <x-filament::dropdown placement="bottom-end" width="sm" :shift="true" wire:key="{{ $this->getId() }}.activity-period">
            <x-slot name="trigger">
                <button type="button" class="kent-activity-period-trigger" aria-label="Periode aktivitas" aria-pressed="{{ $from || $until ? 'true' : 'false' }}"
                    x-on:click="custom = false; error = ''; from = $wire.tableFilters.waktu?.dari ?? ''; until = $wire.tableFilters.waktu?.sampai ?? ''">
                    <span>{{ $periodLabel ?: 'Periode' }}</span><x-heroicon-o-calendar-days />
                </button>
            </x-slot>
            <div class="kent-activity-period-body">
                <div class="kent-activity-period-presets" role="group" aria-label="Pilihan periode">
                    @foreach (['7d' => '7 hari', '1m' => '1 bulan', '90d' => '90 hari', '1y' => '1 tahun'] as $value => $label)
                        <button type="button" wire:click="applyActivityPeriod('{{ $value }}')" wire:loading.attr="disabled" wire:target="applyActivityPeriod" x-on:click="close">{{ $label }}</button>
                    @endforeach
                </div>
                <button type="button" class="kent-activity-period-custom" x-on:click="custom = true" :aria-expanded="custom">Custom tanggal</button>
                <div class="kent-activity-period-dates" x-show="custom" x-cloak>
                    <div>
                        <label for="activity-from">Dari</label>
                        <x-filament::input.wrapper><x-filament::input type="date" id="activity-from" x-model="from" x-bind:max="until || null" aria-label="Tanggal awal aktivitas" /></x-filament::input.wrapper>
                    </div>
                    <div>
                        <label for="activity-until">Sampai</label>
                        <x-filament::input.wrapper><x-filament::input type="date" id="activity-until" x-model="until" x-bind:min="from || null" aria-label="Tanggal akhir aktivitas" /></x-filament::input.wrapper>
                    </div>
                    <p class="kent-activity-period-error" role="alert" x-show="error" x-text="error"></p>
                    <x-filament::button x-bind:disabled="busy" x-on:click="
                        if (!from || !until) { error = 'Pilih tanggal awal dan akhir.'; return; }
                        if (from > until) { error = 'Tanggal akhir harus setelah atau sama dengan tanggal awal.'; return; }
                        error = ''; busy = true;
                        try { await $wire.applyActivityPeriod('custom', from, until); close(); } finally { busy = false; }
                    ">Terapkan</x-filament::button>
                </div>
            </div>
        </x-filament::dropdown>
    </div>
    <x-filament::input.wrapper><x-filament::input.select id="activity-kind" wire:model.live="tableFilters.aksi.value" aria-label="Jenis aktivitas">
        <option value="">Semua aktivitas</option>
        @foreach ($this->getTable()->getFilter('aksi')->getOptions() as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
    </x-filament::input.select></x-filament::input.wrapper>
    <x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="resetActivityFilters" wire:loading.attr="disabled" class="kent-inbound-reset">Reset</x-filament::button>
</div>
