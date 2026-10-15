<x-filament-panels::page>
    <aside class="wms-settings-notice" aria-label="Tentang pengaturan">
        <x-heroicon-o-adjustments-horizontal aria-hidden="true" />
        <div>
            <h2>Konfigurasi operasional gudang</h2>
            <p>Pilih kategori untuk mengubah pengaturan. Tombol Simpan Pengaturan menyimpan seluruh kategori sekaligus.</p>
        </div>
        <span class="wms-settings-role">Supervisor / Owner</span>
    </aside>

    <form wire:submit="save" class="wms-settings-form">
        {{ $this->form }}

        <div class="wms-settings-actions">
            <div class="wms-settings-save-note">
                <span wire:dirty wire:target="data" class="wms-settings-dirty" role="status">Perubahan belum disimpan</span>
                <p>Perubahan diterapkan setelah Anda menyimpan pengaturan.</p>
            </div>
            <x-filament::button type="submit" icon="heroicon-o-check" wire:target="save" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="save">Simpan Pengaturan</span>
                <span wire:loading wire:target="save">Menyimpan…</span>
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
