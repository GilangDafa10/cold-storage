{{--
    Brand mark sidebar (2026-09-28, permintaan user): logo PT Kent Coldstorage
    Jakarta menggantikan brand generik ikon+teks "Warehouse Management System"
    (keputusan generik 2026-09-04/08 SENGAJA dibalik oleh permintaan eksplisit
    ini -- user mengirim logo & meminta nama sesuai gambar).

    Logo tetap memakai latar putih. Tema shell terang dan ukuran logo
    didefinisikan di resources/css/wms/shell.css. Teks alternatif
    mempertahankan nama perusahaan untuk pembaca layar.
--}}
<div class="wms-brand-mark">
    <div class="wms-brand-mark__logo-wrapper">
        <img src="{{ asset('images/logo-pt-kent.png') }}" srcset="{{ asset('images/logo-pt-kent-128.webp') }}" width="128" height="128" alt="{{ filament()->getBrandName() }}" class="wms-brand-mark__img">
    </div>
    <div class="wms-brand-mark__text">
        <span class="wms-brand-mark__title">PT Kent ColdStorage</span>
        <span class="wms-brand-mark__subtitle">Jakarta</span>
    </div>
</div>

