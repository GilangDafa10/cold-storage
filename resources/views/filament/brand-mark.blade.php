{{--
    Brand mark sidebar (2026-09-28, permintaan user): logo PT Kent Coldstorage
    Jakarta menggantikan brand generik ikon+teks "Warehouse Management System"
    (keputusan generik 2026-09-04/08 SENGAJA dibalik oleh permintaan eksplisit
    ini -- user mengirim logo & meminta nama sesuai gambar).

    Logo hijau tua berlatar putih sedangkan sidebar navy gelap, jadi logo
    ditaruh di KARTU PUTIH membulat (class wms-brand-mark, gayanya di render
    hook HEAD_END AdminPanelProvider). Nama perusahaan sudah ada di dalam
    gambar; teks alternatif (alt) memuat nama yang sama untuk pembaca layar.
--}}
<div class="wms-brand-mark">
    <div class="wms-brand-mark__logo-wrapper">
        <img src="{{ asset('images/logo-pt-kent.png') }}" alt="{{ filament()->getBrandName() }}" class="wms-brand-mark__img">
    </div>
    <div class="wms-brand-mark__text">
        <span class="wms-brand-mark__title">PT Kent ColdStorage</span>
        <span class="wms-brand-mark__subtitle">Jakarta</span>
    </div>
</div>

