<div class="pd-tile-scanner">
    <button type="button" class="pd-scan-tile" @click="openCamera()" :disabled="offline || !!pendingScan"><x-heroicon-o-camera /><strong>{{ $label }}</strong><small>Ketuk untuk langsung mulai scan</small></button>
    <button type="button" class="pd-manual-toggle" @click="manualOpen = !manualOpen; if(manualOpen) $nextTick(() => focusInput())" :aria-expanded="manualOpen"><x-heroicon-o-computer-desktop />Ketik kode manual<x-heroicon-o-chevron-down /></button>
    <div x-show="manualOpen" x-cloak><label for="barcode-scan-input">{{ $label }}</label><div class="pd-manual-row"><input id="barcode-scan-input" x-ref="scanInput" placeholder="Pindai atau ketik kode" @keydown.enter.prevent="submit($event.target)" autocomplete="off"><button type="button" class="pd-primary" @click="submit($refs.scanInput)" :disabled="offline || !!pendingScan" aria-label="Lanjut"><x-heroicon-o-arrow-right /></button></div></div>
    {{-- The PDA shell reads alert elements in the DOM, including CSS-hidden ones. --}}
    <template x-if="offline || noResponse">
        <p class="pd-menu-error" role="alert" x-text="offline ? 'Koneksi terputus. Scan belum tersimpan.' : 'Belum ada respons server. Periksa status sebelum mengulang.'"></p>
    </template>
    <div x-show="pendingScan && noResponse" x-cloak><button type="button" class="pd-secondary" @click="resend()" :disabled="offline">Kirim ulang</button><button type="button" class="pd-secondary" @click="confirmed()">Abaikan scan tertunda</button></div>
    @if($message)<p @class(['pd-menu-success' => $status === 'success', 'pd-menu-error' => $status !== 'success']) role="status">{{ $message }}</p>@endif
    @php($scannerTitle = str_contains(strtolower($label), 'lokasi') ? 'Pindai lokasi' : 'Pindai cage')
    @include('components.pda-scanner-dialog', ['scannerOffline' => false])
    <input type="file" x-ref="galleryInput" @change="handleGalleryImage($event)" accept="image/*" hidden><canvas x-ref="galleryCanvas" hidden></canvas>
</div>
