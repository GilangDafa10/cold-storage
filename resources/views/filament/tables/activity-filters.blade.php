<div class="kent-inbound-filters kent-activity-filters" role="group" aria-label="Filter Log Aktivitas">
    <x-filament-tables::search-field placeholder="Cari pengguna, kode aksi, atau tabel" debounce="350ms" />
    <div>
        <label for="activity-role" class="kent-activity-filter-label">Role</label>
        <x-filament::input.wrapper><x-filament::input.select id="activity-role" wire:model.live="tableFilters.role.value" aria-label="Role">
            <option value="">Semua role</option>
            @foreach ($this->getTable()->getFilter('role')->getOptions() as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
        </x-filament::input.select></x-filament::input.wrapper>
    </div>
    <div>
        <label for="activity-from" class="kent-activity-filter-label">Tanggal dari</label>
        <x-filament::input.wrapper><x-filament::input type="date" id="activity-from" wire:model.live="tableFilters.waktu.dari" aria-label="Tanggal dari" /></x-filament::input.wrapper>
    </div>
    <div>
        <label for="activity-until" class="kent-activity-filter-label">Tanggal sampai</label>
        <x-filament::input.wrapper><x-filament::input type="date" id="activity-until" wire:model.live="tableFilters.waktu.sampai" aria-label="Tanggal sampai" /></x-filament::input.wrapper>
    </div>
    <div>
        <label for="activity-kind" class="kent-activity-filter-label">Jenis aktivitas</label>
        <x-filament::input.wrapper><x-filament::input.select id="activity-kind" wire:model.live="tableFilters.aksi.value" aria-label="Jenis aktivitas">
            <option value="">Semua aktivitas</option>
            @foreach ($this->getTable()->getFilter('aksi')->getOptions() as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
        </x-filament::input.select></x-filament::input.wrapper>
    </div>
    <x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="resetActivityFilters" wire:loading.attr="disabled" class="kent-inbound-reset">Reset</x-filament::button>
</div>
