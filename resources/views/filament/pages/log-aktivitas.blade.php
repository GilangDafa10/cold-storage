<x-filament-panels::page>
    <activity-read-feedback>
        <div wire:ignore class="kent-activity-feedback" aria-live="polite">
            <div data-activity-read-error hidden role="alert">
                <p>Data aktivitas gagal diperbarui. Hasil yang terlihat masih memakai pembaruan sebelumnya.</p>
                <x-filament::button type="button" data-activity-retry icon="heroicon-o-arrow-path">Coba lagi</x-filament::button>
            </div>
        </div>
        {{ $this->table }}
    </activity-read-feedback>
</x-filament-panels::page>
