<x-filament-panels::page>
    <form wire:submit="save">
        {{ $this->form }}

        {{--
            User lapor (2026-09-03) tombol Simpan kelihatan "ngambang" --
            sebelumnya cuma <x-filament::button class="mt-4"> rata kiri
            langsung di bawah Section terakhir, tidak kelihatan sebagai
            bagian dari form. Dikasih garis pemisah (warna sama dengan
            border sidebar/topbar di AdminPanelProvider, BUKAN warna
            baru) + rata kanan, pola action-bar standar (tombol primer
            di kanan-bawah form), bukan cuma nempel di bawah field
            terakhir.
        --}}
        <div class="flex justify-end mt-6 pt-6" style="border-top: 1px solid rgba(28, 25, 23, 0.08);">
            <x-filament::button type="submit">
                Simpan
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
