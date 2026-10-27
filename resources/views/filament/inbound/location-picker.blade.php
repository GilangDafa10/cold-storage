<div class="wms-inbound-picker-wrap">
    <script type="application/json" data-inbound-location-source>{!! json_encode(['locations' => $this->locationData, 'selected' => (int)($this->data['planned_location_id'] ?? 0)], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
    <inbound-location-picker wire:ignore class="wms-inbound-picker wms-room-map">
        <div class="wms-inbound-picker-toolbar"><label>Kamar <select data-room-choice><option value="">Semua kamar</option></select></label><button type="button" data-map-reset>Lihat semua</button><p data-pick-feedback role="status">Pilih petak untuk mengganti lokasi tujuan.</p></div>
        <div data-inbound-grid class="wms-room-grid"></div>
        <p class="wms-inbound-map-help">Angka pada petak termasuk cage yang menunggu peletakan. Peta Warehouse tetap menunjukkan posisi aktual.</p>
    </inbound-location-picker>
</div>
