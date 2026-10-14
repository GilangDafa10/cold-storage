# Penutupan revisi software: tab inbound dan periode invoice

Tanggal: 14 Oktober 2026.

## Persetujuan dan batas pekerjaan

Pengguna menyetujui rancangan di chat: patch lokal tab inbound, regresi
status tab dan akses role, serta regresi periode invoice baru pada database
dan UI. Layout, aturan bisnis, vendor, dan data production tidak diubah.

Pengguna meninjau spesifikasi dan memberi instruksi "lanjut implementasikan"
di chat. Rancangan tertulis disetujui; hasil aktual dicatat setelah verifikasi.

## Temuan dan baseline

- `resources/views/components/inbound-tabs.blade.php` menggunakan komponen
  Filament yang mengisi `aria-selected` dengan boolean. Pada hasil render,
  nilai aktif dapat menjadi nama atribut, bukan string `true`/`false`.
- Tab order dan peletakan sudah mempunyai `aria-current="page"` saat aktif;
  Daftar Cage belum mempunyai penanda yang setara.
- `InvoiceGenerationService::toPlanLine()` memetakan periode dari
  `BillingLine` ke kolom `periode_awal` dan `periode_akhir`. Model mengizinkan
  penyimpanan serta date cast; relation manager menampilkan kedua kolom.
- Baseline terarah pada SQLite memory: 27 test dan 124 assertion lulus
  (`InboundNavigationTest`, `InvoiceLineStrukturTest`, dan
  `InvoiceGenerationServiceTest`). Ini hasil sebelum patch, bukan full suite.
- Periode kosong pada invoice production lama tidak menjadi dasar untuk
  mengarang periode atau mengganti rumus billing. Tidak ada bukti bug engine
  dari baseline dan pemeriksaan jalur kode saat ini.

## Pilihan implementasi

Pendekatan yang disetujui adalah override atribut dari komponen aplikasi.
Override global komponen Filament tidak dipilih karena dampaknya mencakup
halaman di luar inbound. Tidak mengedit vendor atau memperbarui dependency.

## Rancangan patch tab inbound

1. Ketiga item mengirim `aria-selected` sebagai string `true` ketika aktif
   dan `false` ketika tidak aktif. Nilai tidak dikirim sebagai boolean HTML.
2. Ketiga item memakai `aria-current="page"` hanya ketika aktif; atribut
   tidak ada pada item lain. Tambahkan penanda ini pada Daftar Cage.
3. Pertahankan properti `active` untuk kelas visual Filament, URL tujuan,
   `wire:navigate`, pembatasan role, label desktop/mobile, jumlah tab, CSS
   dan struktur layout yang ada.
4. Uji hasil HTML yang sudah dirender, bukan hanya keberadaan ekspresi Blade.
   Scope assertion pada `data-testid="inbound-tabs"` agar state komponen
   Filament lain tidak menyebabkan false positive.
5. Uji halaman order, peletakan dan cage dengan Admin/Supervisor; masing-masing
   hanya satu item aktif dan URL item tersebut sesuai halaman. Driver hanya
   melihat peletakan. Hak akses Gate/Security tetap menolak halaman inbound.

Perbaikan ini menutup temuan nilai/state atribut pada komponen yang diperiksa.
Bukan klaim audit WCAG penuh, sertifikasi pembaca layar, atau penggantian
seluruh pola widget tab Filament.

## Rancangan regresi invoice

- Periksa periode awal/akhir baris storage baru sesudah generate lewat service
  normal pada database test. Cakupan: storage harian keluar, storage harian
  sisa, storage bulanan, serta storage sisa hari yang relevan dengan fixture.
- Assert tanggal konkret berdasarkan fixture dan aturan billing yang berlaku,
  termasuk cut-off gate-out. Assert nilai yang disimpan sesudah model di-load
  ulang; tidak cukup memeriksa object kalkulator atau preview saja.
- Periksa baris invoice baru pada relation manager: tanggal periode tampil
  sesuai format yang ada, selain qty, hari dan nominal. Baris manual/transaksi
  tidak diwajibkan memiliki periode storage yang tidak relevan.
- Pertahankan assertion nominal, idempotensi dan referensi movement yang ada.
  Bila regresi mengungkap bug, laporkan penyebab dan lingkup patch sebelum
  memperluas perubahan engine. Tidak melakukan backfill invoice historis.

## Verifikasi yang diwajibkan

1. Tambahkan regresi nilai ARIA; jalankan sebelum patch untuk membuktikan test
   mendeteksi temuan render yang ada. Regresi tanggal dapat langsung lulus
   jika jalur invoice baru memang sudah benar.
2. Terapkan patch kecil pada komponen inbound dan ulang suite terarah.
3. Jalankan full suite dengan `APP_ENV=testing`, SQLite `:memory:` dan queue
   database test terisolasi. Tidak memakai database operasional atau file
   konfigurasi production yang di-cache.
4. Jalankan Pint pada PHP yang diubah, `git diff --check`, dan detector
   Impeccable pada target UI yang diubah. Tinjau temuan dalam konteks.
5. Periksa render/state navigasi dan layout desktop/mobile dengan data test
   terisolasi jika browser lokal tersedia. Jika tidak tersedia, laporkan
   batas verifikasi; jangan menganggap test HTML sebagai UAT perangkat fisik.
6. Laporkan file berubah, pass/fail/skip terbaru, dan pekerjaan operasional
   yang tetap di luar lingkup. Jangan menyamakan patch lokal dengan deployed.

## Kriteria selesai bagian software pada lingkup ini

- Nilai `aria-selected` hasil render valid dan konsisten dengan item aktif.
- Penanda halaman aktif tersedia pada ketiga item; akses role tidak berubah.
- Regresi invoice baru menunjukkan periode tersimpan serta tampil pada UI.
- Suite terarah dan full suite lulus, format dan diff bersih.
- Tidak ada perubahan rumus, pilihan cage, qty, stok, invoice production,
  `.env`, migration, vendor atau deployment script.

## Pekerjaan di luar patch ini

Backup/restore server, persetujuan dan apply rekonsiliasi legacy, keputusan
backfill Code, pengisian identitas/tarif bisnis, UAT perangkat fisik dan sign-off
klien adalah tindak lanjut operasional. Tidak dijalankan pada pekerjaan ini.
Tidak melakukan push, deploy, atau perubahan data server.

## Self-review spesifikasi

Lingkup hanya dua target: state aksesibilitas inbound dan pembuktian periode
invoice baru. Tidak ada desain visual baru, perubahan aturan billing, asumsi
periode historis, atau klaim implementasi/deploy selesai. Alternatif, lokasi
patch, kriteria sukses, sumber assertion dan batas verifikasi sudah dinyatakan.

## Rencana implementasi setelah persetujuan

Skill writing-plans tidak tersedia pada sesi ini; rencana ini menjadi fallback.

1. Tambah assertion DOM HTML pada InboundNavigationTest untuk enam kombinasi
   Admin/Supervisor dan tiga halaman, Driver serta Gate/Security. Jalankan
   test ini sebelum patch dan rekam kegagalan atribut ARIA yang diharapkan.
2. Kirim string eksplisit aria-selected pada ketiga tab; tambahkan aria-current
   Daftar Cage. Jangan mengubah properti active atau vendor.
3. Perkuat InvoiceLineStrukturTest dengan periode storage persisten, tanggal
   gate-out yang berbeda dari pick, serta tanggal terformat pada kolom UI.
4. Jalankan suite terarah, full suite terisolasi, Pint, detector dan diff check.
   Periksa render lokal desktop/mobile bila tersedia tanpa data production.
5. Catat hasil aktual, batas verifikasi dan status patch lokal; tidak melakukan
   commit, push atau deploy tanpa instruksi terpisah dari pengguna.
