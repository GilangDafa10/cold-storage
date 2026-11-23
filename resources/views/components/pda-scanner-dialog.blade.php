<div class="pd-full-scanner pd-scanner-compact" role="dialog" aria-modal="true"
    @if($scannerOffline) id="pda-camera-dialog" aria-labelledby="pda-camera-title" hidden
    @else x-show="cameraOpen" x-cloak aria-label="{{ $scannerTitle }} — barcode dan QR" @keydown.escape.window="if(cameraOpen) closeCamera()" @endif>
    <header>
        <button type="button" aria-label="Kembali" @if($scannerOffline) id="pda-camera-close" @else @click="closeCamera()" @endif><x-heroicon-o-arrow-left /></button>
        <div><strong @if($scannerOffline) id="pda-camera-title" @endif>{{ $scannerTitle }}</strong><small>Barcode &amp; QR</small></div>
    </header>
    <div class="pd-scanner-view">
        <video autoplay playsinline muted @if($scannerOffline) id="pda-video" @else x-ref="videoEl" @endif></video>
        @unless($scannerOffline)<canvas x-ref="canvasEl" hidden></canvas>@endunless
        <div class="pd-scanner-guide" aria-hidden="true"><i></i><i></i><i></i><i></i><span></span></div>
    </div>
    <footer class="pd-scanner-panel">
        <h2 @if($scannerOffline) id="pda-camera-heading" @endif>{{ $scannerTitle }}</h2>
        <p class="pd-scanner-hint">Posisikan barcode / QR di dalam bingkai.</p>
        @if($scannerOffline)
            <p id="pda-camera-status" class="pd-scanner-feedback" role="status" hidden></p>
        @else
            <p class="pd-scanner-feedback" role="status" x-show="scanError || galleryError || scanning || pendingScan" x-text="scanError || galleryError || (pendingScan ? 'Memeriksa kode ke server…' : 'Membaca kode…')"></p>
            @if($message && $status === 'error')<p class="pd-menu-error" role="alert">{{ $message }}</p>@endif
        @endif
        <div class="pd-scanner-controls">
            <button type="button" class="pd-scanner-flash"
                @if($scannerOffline) id="pda-camera-flash" disabled aria-pressed="false" aria-label="Flash tidak tersedia"
                @else @click="toggleTorch()" :disabled="!torchAvailable" :aria-pressed="torchOn" :aria-label="torchAvailable ? (torchOn ? 'Matikan flash' : 'Nyalakan flash') : 'Flash tidak tersedia'" @endif>
                <x-heroicon-o-bolt /><span>Flash<small aria-live="polite" @if($scannerOffline) id="pda-camera-flash-state" @else x-text="torchAvailable ? (torchOn ? 'Nyala' : 'Mati') : 'Tak tersedia'" @endif>{{ $scannerOffline ? 'Tak tersedia' : '' }}</small></span>
            </button>
            <button type="button" class="pd-scanner-gallery"
                @if($scannerOffline) data-pick-gallery
                @else @click="triggerGallery()" :disabled="galleryDecoding || !!pendingScan" @endif>
                <x-heroicon-o-photo /><span @if($scannerOffline) id="pda-camera-gallery-label" @else x-text="galleryDecoding ? 'Membaca…' : 'Pilih dari galeri'" @endif>{{ $scannerOffline ? 'Pilih dari galeri' : '' }}</span>
            </button>
        </div>
    </footer>
</div>
