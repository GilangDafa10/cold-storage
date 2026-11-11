<x-filament-panels::page>
    <form wire:submit="save" class="wms-settings-form"
        x-data="{
            baseline: null,
            snapshot(data) {
                const values = { ...data };
                for (const key of Object.keys(values)) {
                    const value = values[key];
                    if (key === 'room_storage_rules') {
                        values[key] = Object.values(value || {}).map(rule => [
                            String(rule.chamber ?? ''), String(rule.size ?? 'unclassified'),
                            String(rule.halal_policy ?? 'unclassified'), Object.values(rule.categories || {}).map(String).sort(),
                        ]).sort((a, b) => a[0].localeCompare(b[0]));
                        continue;
                    }
                    // File-upload IDs can change while the saved path stays the same.
                    values[key] = key === 'company_logo_path'
                        ? (typeof value === 'object' ? Object.values(value || {}) : value ? [value] : []).map(String).sort()
                        : String(value ?? '');
                }
                return JSON.stringify(Object.keys(values).sort().map(key => [key, values[key]]));
            },
            get hasChanges() { return this.baseline !== this.snapshot($wire.data); },
        }"
        x-init="baseline = snapshot($wire.data)"
        x-on:settings-saved.window="baseline = snapshot($event.detail.data)">
        {{ $this->form }}

        <div class="wms-settings-actions" x-show="hasChanges" x-cloak>
            <x-filament::button type="submit" icon="heroicon-o-check" wire:target="save" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="save">Simpan Pengaturan</span>
                <span wire:loading wire:target="save">Menyimpan…</span>
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
