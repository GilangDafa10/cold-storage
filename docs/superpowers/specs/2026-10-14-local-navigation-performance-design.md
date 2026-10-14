# Optimasi runtime lokal untuk perpindahan halaman Cold Storage

Tanggal: 14 Oktober 2026.

## Tujuan dan persetujuan

Percepat perpindahan halaman lokal dengan mengaktifkan OPcache khusus proses
server proyek, lalu ukur ulang UI. Pengguna menyetujui pendekatan ini di chat.
Pengguna telah meninjau dokumen tertulis dan meminta "lanjut implementasikan".

Layout, fungsi bisnis, akses role, data transaksi, dan deployment production
tetap sama. Optimasi navigasi SPA merupakan pekerjaan terpisah jika hasil
pengukuran ulang masih menunjukkan kebutuhan tersebut.

## Dasar pengukuran

Baseline pada commit `f5113a6` tersimpan di
`output/performance-local-2026-10-14/`. Mayoritas perpindahan sidebar dan tab
memerlukan sekitar 1,7 sampai 2,4 detik pada browser lokal. Pengukuran mencakup
50 URL atau kasus halaman melalui 53 kombinasi metode UI, masing-masing tiga
sampel, serta 51 target HTTP terautentikasi, masing-masing tiga GET.

PHP lokal belum memuat Zend OPcache. Uji pembanding menggunakan aplikasi,
database, dan versi PHP yang sama dengan OPcache aktif menunjukkan median
pengurangan waktu penerimaan header HTTP sebesar 86,4% antar target. Angka
ini adalah hasil HTTP pembanding, bukan peningkatan waktu perpindahan UI.

## Pendekatan yang dipilih

Sediakan launcher lokal khusus proyek dan perintah Composer untuk menjalankannya.
Launcher memakai binary PHP yang menjalankan perintah tersebut dan router
server bawaan Laravel dengan document root `public`. Tidak mengganti router
dengan aplikasi QA, tidak mengedit vendor, dan tidak membutuhkan dependency baru.

Konfigurasi OPcache diberikan melalui opsi proses PHP, bukan perubahan
`php.ini` global. Pengaturan harus diterapkan pada proses PHP yang benar-benar
melayani HTTP. Memberikan opsi hanya kepada proses induk `artisan serve` tidak
cukup: implementasi Laravel saat ini memulai proses server anak tanpa
meneruskan opsi tersebut.

Mengaktifkan SPA sekaligus tidak dipilih pada tahap ini karena mengubah siklus
navigasi dan memerlukan regresi tambahan untuk form serta scanner. Mengedit
konfigurasi PHP global juga tidak dipilih karena berdampak pada proyek lain.

## Kontrak launcher lokal

- Default hanya mendengarkan `127.0.0.1:8000`. Browser tetap dapat memakai URL
  lokal yang biasa digunakan pengguna. Port loopback alternatif tersedia
  untuk pengujian tanpa mengganggu server yang sedang berjalan.
- Gunakan OPcache dengan `opcache.enable=1` dan `opcache.enable_cli=1` pada
  server yang melayani request. Jika ekstensi belum dimuat, muat ekstensi
  yang tersedia pada instalasi PHP tersebut tanpa path Laragon hardcoded.
- Pertahankan pemeriksaan perubahan file dengan
  `opcache.validate_timestamps=1` dan `opcache.revalidate_freq=0`, agar perubahan
  kode lokal tidak tertahan cache antar request.
- Periksa ketersediaan OPcache dan kebutuhan launcher sebelum server dimulai.
  Jika tidak tersedia, hentikan dengan pesan penyebab dan langkah perbaikan;
  jangan mengklaim mode cepat aktif atau memasang ekstensi secara otomatis.
- Jika port sudah dipakai, laporkan benturan. Jangan menghentikan proses lain
  secara otomatis, berpindah port diam-diam, atau membuka akses jaringan umum.
- Sediakan petunjuk menjalankan, menghentikan, dan kembali ke server biasa.
  Perintah `php artisan serve` yang lama tetap dapat digunakan tanpa perubahan.

Untuk menerapkan optimasi pada port 8000, server lokal lama perlu dihentikan
secara terarah dan diganti dengan launcher baru. Identifikasi ulang proses dan
command line sebelum menghentikannya; jangan memakai PID dari laporan lama
tanpa verifikasi. Jika kepemilikan proses tidak dapat dipastikan, minta pengguna
menghentikan server lama dari terminalnya. Tidak menyentuh proses server remote.

## Batas perubahan

Tidak mengubah `.env`, skema atau isi database, aturan FIFO, alur penimbangan,
scanner, engine billing, layout, interval polling, font, maupun konfigurasi
production. Tidak menjalankan migration, seed, cache konfigurasi production,
atau membersihkan cache aplikasi secara luas sebagai langkah optimasi.

Tidak melakukan commit, push, atau deploy otomatis. Bukti baseline di folder
output tetap disimpan; hasil setelah optimasi memakai berkas atau folder baru.

## Pengujian dan pengukuran ulang

1. Uji launcher pada proses terisolasi: OPcache tersedia atau tidak tersedia,
   konfigurasi timestamp, validasi port, dan benturan port. Jalankan pemeriksaan
   sintaks serta test yang relevan; generator resmi digunakan untuk test baru.
2. Pastikan OPcache benar-benar aktif pada proses HTTP, tanpa menambahkan
   endpoint diagnostik publik permanen. Periksa juga perubahan kode yang aman
   pada fixture terisolasi dapat terlihat antar request.
3. Jalankan ulang 51 target HTTP yang sama dengan tiga sampel per target melalui
   IPv4. Gunakan autentikasi normal dan database lokal yang sama, tanpa operasi
   simpan, generate, scan, atau export. Pisahkan waktu HTTP dari waktu UI.
4. Ulangi pengukuran browser pada sidebar, tab, dan kasus form atau detail yang
   sama dengan tiga sampel. Gunakan viewport desktop 1440 x 900 dan definisi
   waktu yang sama: klik atau pembukaan URL sampai URL tujuan serta heading
   utama terlihat. Tidak menyebut metrik ini sebagai LCP, INP, atau TTI.
5. Periksa login, perpindahan tab, pembukaan form dan tampilan mobile tanpa
   menyimpan transaksi. Jalankan suite regresi pada database test terisolasi,
   bukan database operasional lokal, serta `git diff --check`.
6. Laporkan median sebelum dan sesudah, rentang waktu, error, cakupan yang
   berhasil diulang, serta halaman yang masih lambat. Jika suatu kasus tidak
   dapat diulang, jangan menganggapnya lulus atau memakai kasus berbeda tanpa
   mencatat perubahan perbandingan.

Kredensial hanya digunakan sementara untuk autentikasi; tidak disimpan dalam
launcher, dokumen, log pengujian, atau berkas hasil pengukuran.

## Kriteria selesai tahap ini

Launcher bekerja tanpa perubahan PHP global, OPcache aktif pada server HTTP,
dan perubahan kode lokal tetap terbaca. Pengujian launcher dan regresi yang
dijalankan harus lulus. Laporan sesudah optimasi harus menunjukkan hasil
aktual per halaman; keberhasilan HTTP saja tidak cukup untuk menyatakan UI
sudah lebih cepat.

Tujuan tahap ini adalah penurunan median waktu perpindahan dibanding baseline,
bukan janji tanpa latensi atau jaminan setiap halaman selalu di bawah satu
detik. Bila median UI tidak membaik, tahap ini tidak dinyatakan memenuhi tujuan
performa; analisis bottleneck berikutnya sebelum memperluas patch.

## Pemeriksaan rancangan

Lingkup hanya runtime server lokal dan pembuktian hasilnya. Opsi launcher,
penanganan kegagalan, pembaruan file saat development, pergantian server,
pembandingan metrik, dan rollback telah ditetapkan. Tidak ada perubahan UI,
aturan bisnis, atau asumsi bahwa hasil pengukuran sudah diterapkan.

## Rencana implementasi yang disetujui

Skill writing-plans tidak tersedia; urutan implementasi mengikuti spesifikasi ini.

1. Tambah utility launcher dan skrip CLI, perintah Composer, serta tes yang
   dibuat melalui generator Laravel. Buktikan tes gagal sebelum implementasi.
2. Uji konfigurasi proses HTTP, pemuatan ekstensi, pembaruan file, serta opsi
   dan port yang ditolak. Jalankan formatter dan suite regresi terisolasi.
3. Verifikasi identitas server lokal lama sebelum menggantinya dengan launcher
   baru. Jangan menjalankan pengukuran performa bersamaan dengan full suite.
4. Ukur ulang HTTP dan browser menggunakan kasus baseline yang sama, simpan
   hasil baru, lalu laporkan perbandingan serta cara penggunaan.

## Cara menjalankan setelah implementasi

Hentikan server development lama dengan Ctrl+C di terminal yang menjalankannya.
Dari root proyek, jalankan:

```sh
composer serve:fast
```

Buka `http://localhost:8000/cold-storage/admin`. Perintah hanya menjalankan server
web, bukan queue worker atau Vite. Bila membutuhkan keduanya, jalankan perintah
yang biasa dipakai pada terminal terpisah. `composer dev` yang lama tidak diubah
dan masih menjalankan server biasa, bukan launcher cepat.

Untuk memeriksa kesiapan tanpa menjalankan server:

```sh
composer serve:fast -- --check --port=8010
```

Untuk menggunakan port lain:

```sh
composer serve:fast -- --port=8010
```

Alternatif tanpa Composer adalah `php scripts/serve-local.php` dengan opsi yang
sama. Ctrl+C menghentikan server yang dijalankan dari terminal tersebut. Setelah
berhenti, `php artisan serve` mengembalikan cara menjalankan server biasa.

Launcher tidak memantau perubahan `php.ini` atau environment terminal seperti
wrapper `artisan serve`; restart launcher bila mengubah konfigurasi PHP atau
environment proses. Perubahan kode PHP aplikasi tetap diperiksa setiap request.
Server built-in PHP ini khusus development lokal, bukan pengganti PHP-FPM,
reverse proxy, atau konfigurasi deployment server.

## Hasil implementasi dan verifikasi

Tahap runtime lokal selesai. Utility `app/Support/LocalDevelopmentServer.php`
dan launcher `scripts/serve-local.php` dipakai oleh `composer serve:fast`.
README memuat petunjuk pengguna. Proses server lama yang sudah diverifikasi
diganti dengan launcher ini; server baru aktif pada loopback port 8000.
Pemeriksaan command line proses HTTP menunjukkan seluruh opsi OPcache diterapkan.

Regresi terakhir lulus: 873 tes, 3391 assertion, tanpa failure atau skip,
menggunakan SQLite memory. Tes launcher memeriksa OPcache pada HTTP fixture,
cache hit nyata, perubahan file setelah cache hit, benturan port, opsi yang
ditolak, serta ekstensi yang tidak tersedia. Tes proses OPcache dapat ditandai
skip pada mesin yang tidak menyediakan ekstensi opsional ini; aplikasi lama
tidak memperoleh dependency ekstensi baru. Pemeriksaan Composer, sintaks PHP,
Pint dan diff lulus.

Pengukuran ulang memakai 159 sampel UI untuk 53 kombinasi metode yang sama
dengan baseline dan 153 GET untuk 51 target HTTP. Semua 53 median kasus UI
membaik. Median antar median kasus UI turun dari 1,797 menjadi 0,633 detik;
median pengurangan per kasus adalah 65,34%. Untuk HTTP, median pengurangan
per kasus pada port 8000 adalah 71,60%. Kedua metode tidak menghasilkan error.

Contoh median UI: sidebar Inbound 2,401 menjadi 1,185 detik, tab Peletakan
1,623 menjadi 0,569 detik, tab Daftar Cage 2,168 menjadi 0,806 detik, dan tab
Order/Penimbangan 2,096 menjadi 0,900 detik. Tab Laporan Inbound membaik dari
2,715 menjadi 1,095 detik, tetapi satu sampelnya tetap mencapai 2,958 detik.
Tidak ada janji bahwa semua perpindahan selalu di bawah satu detik.

Pemeriksaan desktop 1440 x 900 dan viewport mobile 390 x 844 menunjukkan tab
aktif konsisten, input peletakan tetap mendapat fokus, serta tidak ada
error atau warning console yang terpantau. Ini bukan UAT scanner fisik.
Tidak ada file tampilan atau fungsi bisnis yang diubah.

Bukti baseline tetap berada di `output/performance-local-2026-10-14/`. Hasil
baru, seluruh sampel, perbandingan per halaman, JUnit final dan screenshot
tersimpan di `output/performance-local-after-2026-10-14/`. Tidak melakukan
commit, push, deploy, atau optimasi SPA pada tahap ini.
