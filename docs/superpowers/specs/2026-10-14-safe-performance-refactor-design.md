# Optimasi navigasi export dan query Cold Storage

Tanggal: 14 Oktober 2026.

## Tujuan dan persetujuan

Percepat navigasi admin, hilangkan query referensi per baris pada export
movement, dan batasi penggunaan memori PDF interaktif. Pengguna menyetujui
rancangan lima revisi di chat, termasuk penjelasan batas PDF 500 baris data.
Dokumen ini menjadi acuan review sebelum implementasi.

Pekerjaan dilakukan di checkout lokal. Tidak mengubah skema database, formula
billing atau FIFO, kalkulasi penimbangan, maupun data transaksi operasional.
Tidak melakukan commit, push, deploy, atau perubahan konfigurasi server.

## Konteks dan temuan

- Checkout awal bersih pada commit `806e484`. Composer meminta Laravel 12 dan
  Filament v3; versi dependency yang ada dipertahankan, tanpa upgrade atau
  downgrade untuk menyesuaikan judul audit yang menyebut Laravel 11.
- Panel admin belum mengaktifkan SPA. Tab inbound sudah memakai
  `wire:navigate`, sedangkan tab laporan dan invoice mengandalkan komponen
  Filament. Perilaku hasil render komponen harus diperiksa sesudah SPA aktif.
- Scanner shared memiliki listener keyboard, timer, animasi dan stream kamera,
  tetapi belum memiliki lifecycle `destroy()` untuk pelepasan komponen.
- `StockMovement::referenceLabel()` melakukan lookup model per baris.
  `preloadReferenceLabels()` sudah tersedia untuk batch laporan, tetapi
  exporter masih memanggil lookup individual.
- Job export Filament mengambil record per chunk dari query yang diserialisasi.
  Eager loading harus tetap bekerja setelah melewati antrean, bukan hanya
  ketika query dijalankan di proses halaman.
- Tujuh action PDF mengambil seluruh hasil filter dengan `get()` tanpa batas.
- Migration dan model menunjukkan `stock_movements.tanggal`, `cages.tgl_masuk`,
  tanggal inbound/outbound order, dan `invoices.billing_month` bertipe `date`.
  `picks.picked_at` bertipe waktu dan tidak termasuk penggantian langsung.
- Pencarian pemanggil komponen quick-link, alias dan dynamic component hanya
  menemukan referensi internal pada file orphan yang diminta dihapus.

Baseline regresi terakhir pada checkout ini adalah 873 tes dan 3391 assertion
lulus. Hasil sesudah patch harus dilaporkan dari pengujian baru, bukan memakai
angka baseline sebagai bukti patch telah lulus.

## Navigasi SPA dan lifecycle JavaScript

Tambahkan `->spa()` pada konfigurasi panel di
`app/Providers/Filament/AdminPanelProvider.php`. Pertahankan URL, akses role,
layout, label, polling, dan struktur menu. Tidak membuat shell UI baru atau
memodifikasi vendor.

Periksa tautan sidebar, tab shared dan tombol halaman. Jika suatu tab shared
tidak mendapat navigasi SPA dari komponen Filament pada versi terpasang,
tambahkan dukungan di komponen aplikasi yang bersangkutan. Download PDF,
Excel, cetak dan tautan eksternal tetap memakai mekanisme download/tab yang
sesuai; tidak dipaksa menjadi navigasi halaman SPA.

Perbaikan scanner dilakukan pada `resources/views/components/barcode-scan-input.blade.php`,
yang dipakai bersama oleh peletakan, pengambilan dan keluar gudang:

- Mount memasang listener hanya untuk instance yang aktif. Destroy melepas
  listener keyboard serta membersihkan timer dan animation frame milik instance.
- Hentikan seluruh stream kamera milik instance, termasuk stream sementara
  saat enumerasi kamera. Respons async yang selesai setelah teardown tidak
  boleh membuka kembali kamera, memfokuskan elemen lama atau mengirim scan baru.
- Bersihkan resource audio milik instance bila masih aktif. Pertahankan alur
  gesture pengguna yang diperlukan untuk bunyi scanner.
- Dependensi decoder dan inisialisasi global tidak dipasang berulang saat
  navigasi. Jangan menghapus resource milik instance lain.
- Pertahankan debounce, guard scan ganda, feedback, fallback kamera/galeri,
  penanganan offline dan idempotensi backend. Tidak mengubah workflow scan
  atau nama/properti reactive yang digunakan oleh pemanggil.

Periksa juga modal, form reactive dan script panel agar navigasi berulang tidak
menambah listener global atau meninggalkan callback ke komponen yang sudah hilang.
SPA bukan alasan untuk mengganti perhitungan atau menyimpan data otomatis.

## Referensi movement tanpa query per baris

Target utama adalah `app/Filament/Exports/StockMovementExporter.php` dan
`app/Models/StockMovement.php`. Gunakan eager loading referensi per chunk yang
kompatibel dengan serialisasi query Filament. Label membaca relasi yang sudah
dimuat; pemakaian individual tanpa eager loading tetap memiliki fallback lama.

Karena `ref_type` historis mencampur nama class inbound dan literal `pick`,
jangan memperkenalkan morph map global atau menulis ulang nilai database.
Gunakan relasi referensi eksplisit, dengan pemilihan label tetap berdasarkan
`ref_type` seperti perilaku saat ini. Tidak memakai callback query yang hanya
bekerja sebelum query masuk antrean atau cache statis seluruh export.

Kontrak label harus tetap sama:

- Referensi kosong menghasilkan `null`, dan exporter menampilkan `-`.
- Referensi inbound yang tersedia menampilkan nomor inbound order.
- Referensi pick yang tersedia menampilkan nomor outbound order terkait.
- Model rujukan hilang tetap menampilkan `Inbound Order #id` atau `Pick #id`.
- Tipe lain tetap menampilkan `tipe #id`, bukan melempar error atau memilih
  model lain yang kebetulan memiliki primary key sama.

Pertahankan kontrak hasil `preloadReferenceLabels()` yang dipakai laporan.
Relasi cage asset yang diperlukan oleh accessor Cage Number juga dimuat agar
perbaikan referensi tidak meninggalkan lookup per baris pada identitas cage.
Jumlah query referensi harus tetap terbatas per chunk saat jumlah row meningkat.

## Batas PDF interaktif 500 baris data

Batas berlaku pada action Export PDF di tujuh halaman berikut:

1. `LaporanStockByLocation`
2. `LaporanAgingStock`
3. `LaporanMovementLog`
4. `LaporanOkupansi`
5. `LaporanOutbound`
6. `LaporanInbound`
7. `LaporanPiutang`

Gunakan satu guard shared agar batas dan pesan konsisten. Ambil paling banyak
501 record dari salinan query hasil filter: 500 record yang diizinkan ditambah
satu record untuk mendeteksi kelebihan. Jangan mengambil semua data terlebih
dahulu lalu menghitung atau memotong collection di PHP.

Jika ada lebih dari 500 record, batalkan PDF sebelum renderer dijalankan dan
tampilkan notifikasi: hasil melebihi batas; persempit filter atau gunakan
Export Excel melalui antrean yang sudah tersedia. Tidak menjalankan export
antrean secara otomatis dan tidak menambahkan format CSV baru.

Jika hasil maksimal 500 record, gunakan seluruh hasil tersebut dengan isi,
filter, format, total dan urutan query PDF yang berlaku saat ini. Pertahankan
perilaku hasil kosong yang sudah ada. Batas tidak mengikuti pagination layar.

Yang dihitung adalah baris data utama laporan, bukan halaman PDF, header,
subtotal atau footer. Tidak ada penghapusan data, PDF parsial diam-diam, atau
perubahan batas Excel. Cetak invoice, label cage, tanda terima dan surat jalan
individual tidak terkena batas ini.

Pilihan 1000 baris tidak digunakan karena pengguna menyetujui batas 500 yang
lebih konservatif untuk PDF interaktif. Mewajibkan filter tanggal pada semua
laporan juga tidak dipilih karena tidak semua laporan mempunyai dimensi tanggal
yang sama, misalnya okupansi posisi saat ini.

## Perbandingan langsung pada kolom date

Ganti `whereDate` menjadi perbandingan `where` langsung pada kolom `date` yang
terverifikasi di target berikut:

- Filter `tgl_masuk` pada `LaporanStockByLocation`.
- Filter `tanggal` pada `LaporanMovementLog`.
- Lookup `billing_month` pada `LaporanJatuhTempoPeriode`.
- Lookup bulan invoice dan cutoff tanggal order pada `InvoiceGenerationService`.

Normalisasi nilai batas menjadi tanggal `Y-m-d`, termasuk ketika input berasal
dari Carbon. Gunakan rentang setara yang mempertahankan hari awal/akhir
inklusif: tanggal akhir memakai `< hari berikutnya`, dan lookup satu tanggal
memakai `>= tanggal` serta `< hari berikutnya`. Regresi menunjukkan SQLite
menyimpan sebagian cast tanggal sebagai string dengan waktu `00:00:00`;
perbandingan `<= tanggal` atau `= tanggal` saja dapat melewatkan baris tersebut.
Rentang langsung bekerja untuk penyimpanan tanggal maupun midnight tanpa
membungkus kolom dengan fungsi SQL. Kondisi null, cutoff, urutan bulan billing,
ledger dan seluruh formula tetap sama.

Jangan mengganti semua `whereDate` secara mekanis. Filter `picked_at` pada
laporan outbound dan timestamp lain tetap memakai semantik waktu yang ada.
Tidak menambahkan index atau migration; pemanfaatan index pada server belum
dinyatakan terbukti tanpa pemeriksaan query plan di server.

## Cleanup komponen orphan

Ulangi pemeriksaan referensi sebelum menghapus
`resources/views/components/wms-quick-link-card.blade.php`, termasuk registrasi
alias dan pemanggilan dynamic component. Hapus hanya file ini bila tetap tidak
ada pemanggil. File sudah tracked Git sehingga dapat dipulihkan dari riwayat.
Tidak membersihkan CSS, komponen atau file lain di luar lingkup.

## Verifikasi yang diwajibkan

Sebelum menjalankan tes, jalankan `php artisan optimize:clear` di proyek lokal.
Pastikan konfigurasi cached tidak mengarahkan suite ke database operasional.
Tes menggunakan environment testing dan SQLite `:memory:`, dengan session,
cache dan queue test terisolasi. Tidak membersihkan cache atau menjalankan
migration pada server deployed.

Tambahkan regresi menggunakan generator resmi Laravel untuk test baru:

- SPA aktif dan tautan navigasi sesuai mode panel; role, URL dan state tab
  tidak berubah.
- Navigasi berulang antar halaman scan melepas listener/resource lama dan
  tidak menggandakan pengiriman scan. Uji timer, async callback dan media
  stream dengan mock pada lingkungan test, tanpa meminta izin kamera pengguna.
- Export queue movement mempertahankan isi label dan fallback, termasuk
  referensi hilang, kosong dan tipe tidak dikenal. Ukur query pada record
  dengan referensi berbeda, bukan hanya banyak row yang memakai satu referensi.
- Query export tetap valid sesudah serialisasi dan worker memproses chunk;
  assertion bukan hanya terhadap helper standalone.
- Ketujuh laporan mengizinkan hasil 500 data dan menolak 501 sebelum render
  PDF. Uji filter mempersempit dataset yang besar menjadi hasil yang diizinkan,
  tanpa download parsial dan tanpa membatasi Export Excel.
- Perubahan query date mempertahankan hasil pada batas hari dan bulan,
  akhir bulan, tahun kabisat serta lookup invoice lama/null yang relevan.
  Regresi billing dan FIFO tetap dijalankan.

Jalankan `php artisan test` untuk full suite dan `npm run build`. Jumlah tes
tidak boleh turun karena tes dihapus atau dinonaktifkan untuk melewati audit.
Laporkan pass, failure, error dan skip aktual. Jalankan Pint pada PHP yang
berubah, pemeriksaan sintaks dan `git diff --check`.

Lakukan QA browser lokal desktop/mobile dalam satu pass gabungan dan maksimal
satu pass konfirmasi setelah koreksi: sidebar/tab, back/forward, login/session,
form reactive, modal input/export, fokus scanner, pindah keluar/masuk layar
scan serta download dengan fixture test. Browser production tidak dipakai
untuk menyimpan atau memproses transaksi uji.

Ukur navigasi lokal dengan metode yang konsisten terhadap baseline bila alat
tersedia. Angka performa harus menyebut metode, cakupan, sampel yang gagal
diukur dan overhead alat. Tidak mengklaim uji scanner fisik atau perbaikan
performa deployed dari patch yang baru diuji lokal.

## Kriteria selesai dan batas hasil

Lima revisi diterapkan sesuai kontrak di atas, suite regresi dan build lulus,
serta hasil QA dan batas verifikasi dicatat. Tidak ada perubahan dependency,
skema, formula, transaksi, layout atau deployment yang tidak diminta.

Patch ini bukan janji bahwa seluruh kelambatan server selesai. Pengukuran
deployed sebelumnya menunjukkan Pratinjau Tagihan menunggu sekitar 10,84 detik
sampai header HTTP; penggantian query date dan SPA belum tentu menghilangkan
biaya preview semua customer. Profiling runtime/SQL server tetap pekerjaan
terpisah; jangan memperluas refactor engine tanpa temuan dan persetujuan baru.

Perintah development yang tersedia tetap `composer serve:fast` atau
`php scripts/serve-local.php`; `composer serve` belum terdaftar. Tidak mengganti
konfigurasi production dengan launcher development.

## Pemeriksaan spesifikasi

Batas 500 berarti record data utama dan berlaku hanya pada tujuh PDF laporan.
Guard bekerja sebelum rendering dan tidak menghasilkan dokumen parsial.
Refactor export mencakup jalur antrean, sementara tanggal dan referensi
historis mempertahankan semantik. Batas perubahan serta kriteria verifikasi
menjadi acuan implementasi dan hasil pengujian di bawah.

Spesifikasi disetujui pengguna untuk implementasi. Skill writing-plans tidak
tersedia pada sesi ini; rencana implementasi biasa yang mengikuti spesifikasi
ini digunakan sebagai fallback.

## Implementasi dan bukti pengujian

SPA diaktifkan pada panel admin. Scanner shared sekarang melepas listener HID,
timer, frame kamera, stream dan audio saat Alpine teardown. Callback kamera,
decoder dan galeri yang terlambat tidak mengirim scan dari halaman lama.
Interval jam topbar juga dilepas saat teardown; listener posisi sidebar
diregistrasi sekali dan mengikuti event `livewire:navigated`.

Exporter StockMovement memakai eager loading relasi referensi dan cage asset
yang bertahan melewati serialisasi queue. Guard PDF shared membaca maksimal
501 baris sebelum rendering. Komponen quick link orphan dihapus; file dapat
dipulihkan dari Git. Tidak ada migration atau perubahan formula bisnis.

Tes khusus mencakup tujuh PDF pada 500, 501 dan nol baris; filter yang
memperkecil dataset; export Excel antrean 501 baris; query referensi konstan
pada chunk dengan ID berbeda; fallback historis; serta tanggal awal/akhir
dan cutoff transaksi. Hasil rinci full suite dan pengukuran disimpan pada
`output/safe-performance-refactor-2026-10-14/`. Output pengujian tidak
di-commit; spesifikasi ini juga tidak di-commit otomatis.

Hasil full suite: 901 tes, 3.651 assertion, nol failure/error/skip. Runner
melaporkan 897 PASS dan empat warning pada tes launcher lokal
`LocalDevelopmentServerTest` saat memeriksa koneksi ke port kosong. Delapan
tes lifecycle JavaScript lulus. Build Vite, Pint, pemeriksaan sintaks PHP
dan `git diff --check` lulus; detector UI tidak menemukan masalah pada file
yang diubah.

QA lokal desktop dan mobile mencakup ketiga scanner, fokus otomatis,
Back/Forward, modal Tambah Cage dan hasil reactive 120 − 20 = 100 kg,
modal Excel yang dibatalkan, serta unduhan PDF laporan. Tidak ada transaksi
lokal yang disimpan melalui UI; kamera/HID fisik belum diuji.

Pengukuran sidebar mencakup 17 menu, satu sampel per menu: median 2,074 detik
dan rentang 1,277–3,044 detik. Pada tiga pasangan uji halaman Lokasi,
median SPA 2,461 detik dan reload penuh 3,106 detik. Angka mencakup overhead
alat browser dan hasil berpasangan bervariasi. Peningkatan seluruh halaman
terhadap baseline sebelumnya belum terbukti; performa deployed tidak diukur
ulang dalam implementasi ini. Satu batch pengukuran sebelumnya terputus oleh
timeout alat dan metrik yang tidak tersimpan tidak digunakan untuk perbandingan.
