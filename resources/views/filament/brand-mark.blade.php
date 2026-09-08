{{--
    Brand mark sidebar header (2026-09-08, permintaan user: kasih ikon
    kotak di depan teks "Warehouse Management System", contoh referensi
    yang dikasih -- kotak biru rounded + ikon, teks di sampingnya).

    SENGAJA bukan logo perusahaan (Ocean Mega Persada dkk) -- itu sudah
    dicabut total 2026-09-04 atas permintaan user sendiri ("gausah pake
    logo... harusnya ini Warehouse Management System aja... jadi
    bebas"), dan user menegaskan lagi di permintaan ini ("jangan pake
    logo yang tu, itu ga ada hubungannya"). Ikon di bawah generik
    (heroicon-o-archive-box, sudah dipakai juga di PalletTypeResource --
    representasi "penyimpanan" polos, bukan identitas merek tertentu).

    Dirender lewat ->brandLogo() sebagai Htmlable (lihat AdminPanelProvider)
    -- bukan string URL biasa -- supaya bisa gabung ikon+teks dalam satu
    komponen, bukan cuma <img> tunggal. Warna & ukuran di-styling lewat
    class wms-brand-mark-* yang didefinisikan di render hook HEAD_END
    AdminPanelProvider (konsisten dengan pola styling lain di app ini --
    tidak ada build Tailwind custom, jadi class Tailwind mentah baru
    berisiko tidak ke-compile, lihat catatan panjang soal itu di file
    yang sama).
--}}
<div class="wms-brand-mark">
    <span class="wms-brand-mark__icon">
        <x-filament::icon icon="heroicon-o-archive-box" class="wms-brand-mark__icon-svg" />
    </span>
    <span class="wms-brand-mark__text">
        <span>Warehouse</span>
        <span>Management System</span>
    </span>
</div>
