# Deployment Cold Storage — PostgreSQL lokal

> Pembaruan server aktif (22 Oktober 2026): gunakan
> **https://151.245.85.180:8100/cold-storage** di `/home/coldstorage`.
> Nginx TLS 8100 memakai pool PHP-FPM `coldstorage` melalui
> `/run/php/coldstorage.sock`, user OS `coldstorage-web` (maksimal 4 worker).
> Web tidak lagi memakai `artisan serve`/PM2. Deploy kode biasa tidak
> merestart web (OPcache memeriksa timestamp setiap request). Untuk perubahan
> konfigurasi FPM saja, reload dengan
> `php-fpm8.3 -t && systemctl reload php8.3-fpm`; request aktif diselesaikan
> oleh worker lama (`process_control_timeout = 60s` di php-fpm.conf). PM2 `cold-storage-queue` tetap untuk pekerjaan antrean.
> Jangan restart PM2 untuk perubahan web. CI/CD GitHub tetap dinonaktifkan.
> Source/vendor diberi ACL baca untuk `coldstorage-web`; `.env` hanya ACL baca
> khusus user tersebut. `storage` dan `bootstrap/cache` memiliki ACL tulis dan
> default ACL agar cache/log yang dibuat CLI tetap dapat diakses FPM.
> Konfigurasi aktif: `deploy/nginx/coldstorage-ip.conf`,
> `deploy/php/cold-storage.conf`, `deploy/php/coldstorage-opcache.ini`.
> Timer sertifikat IP tetap aktif. Rincian port/path pada panduan lama di bawah
> merupakan catatan lingkungan terdahulu, bukan target deploy sekarang.


## Prosedur rilis dan backup host aktif — 24 November 2026

Deploy memakai SHA penuh kandidat yang sudah lulus QA. Jalankan salinan skrip deploy
dari SHA tersebut di luar checkout aktif dengan `APP_DIR`, `DEPLOY_BRANCH` dan
`DEPLOY_SHA` yang sesuai. Skrip membangun vendor dan aset di direktori sementara,
menyimpan graf aset lama untuk PDA, menunggu pekerjaan reservasi antrean selesai
saat maintenance, lalu mengaktifkan kode dan worker. Checkout aktif menunjukkan
SHA rilis. Pemeriksaan HTTP mencakup health dan login. Kegagalan mengembalikan
checkout, vendor, instalasi JS, aset dan cache runtime sebelum worker dilanjutkan.
Jika pemulihan itu sendiri gagal, periksa direktori `.wms-release-*` di root
aplikasi dan status maintenance sebelum membuka layanan.

Periksa migrasi pending terlebih dahulu. Bila ada perubahan skema, uji migrasi
pada restore privat, siapkan backup pra-migrasi dan rencana pemulihan yang
kompatibel dengan versi lama. Jalankan fase skema tersendiri dalam jendela
maintenance yang disetujui. Aktivasi kode memeriksa status migrasi dan tidak
menimpa data dengan snapshot saat rollback.

Timer systemd `coldstorage-db-backup.timer` menjadwalkan backup **02.00 WIB**.
Unit dan pembungkus berasal dari `deploy/systemd/coldstorage-db-backup.*` dan
`deploy/scripts/backup-db.sh`. Pasang pembungkus root-owned ke
`/usr/local/sbin/cold-storage-db-backup` dan kedua unit ke `/etc/systemd/system/`,
kemudian jalankan `systemctl daemon-reload` dan `systemctl enable --now coldstorage-db-backup.timer`.
`systemctl start coldstorage-db-backup.service` menjalankan job yang sama secara
manual. Periksa `journalctl -u coldstorage-db-backup.service`, jadwal timer dan
umur arsip terbaru. Dump memakai koneksi aplikasi lewat akun OS web. Arsip final
hanya tersedia bagi root di `/var/backups/cold-storage-db` setelah pemeriksaan
`pg_restore --list`; retensi file penuh mengikuti `find -mtime +7`. Uji restore
penuh dilakukan ke database baru yang terisolasi dan dicocokkan dengan jumlah
data sumber. Pemulihan dari kehilangan host memerlukan salinan off-host tersendiri.

## Catatan lingkungan terdahulu

Status diverifikasi pada 19 Oktober 2026 (WIB). Dokumentasi ini mencatat
konfigurasi yang sudah diterapkan, bukan instruksi untuk mengulang migrasi
pada setiap deploy.

## Konfigurasi aktif

| Komponen | Konfigurasi |
| --- | --- |
| Website | https://intern.getcore.id/cold-storage |
| Direktori aplikasi | `/home/cold-storage` |
| Database | PostgreSQL 16.15, cluster `16/main` |
| Alamat database | `127.0.0.1:5434` (hanya loopback; juga mendengarkan `::1`) |
| Nama database | `cold_storage_local` |
| Role aplikasi | `cold_storage_app`, tanpa superuser/createdb/createrole |
| Web | Nginx meneruskan request ke proses PM2 `cold-storage`, port 8020 |
| Queue | PM2 `cold-storage-queue`, dijalankan sebagai user OS `faisal` |
| Cache, session, queue | Driver `database`, menggunakan PostgreSQL lokal |

Cluster PostgreSQL 14 di port 5432 dan layanan lain di port 5433 tetap terpisah.
Web saat ini masih menggunakan server PHP built-in di bawah PM2; migrasi ke
PHP-FPM belum dilakukan. Berkas `deploy/nginx/cold-storage.conf` dan
`deploy/php/cold-storage.conf` adalah rancangan, bukan konfigurasi aktif.

## Environment dan deployment

Koneksi aplikasi berada di `.env`; nilai non-rahasia yang diharapkan:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5434
DB_DATABASE=cold_storage_local
DB_USERNAME=cold_storage_app
DB_PASSWORD=REPLACE_WITH_SERVER_SECRET
DB_SSLMODE=prefer
DB_URL=
```

`DB_PASSWORD` di atas hanya placeholder. Kredensial aktual juga disimpan
root-only di `/etc/cold-storage/local-db.env`. `.env` aplikasi dimiliki
`faisal:developers` dengan mode `0640`. Jangan commit `.env`, kredensial,
database dump, atau salinan cache konfigurasi Laravel yang berisi rahasia.
`DB_URL` dikosongkan agar tidak menimpa host/port lokal dengan URL Neon lama.

Deploy kode selanjutnya tetap menggunakan prosedur di
[`deploy/scripts/deploy.sh`](../deploy/scripts/deploy.sh). Jangan mengganti
environment server dengan kredensial development atau Neon lama. Setelah
perubahan environment, bangun ulang config/routes/views cache dan restart
kedua proses PM2 agar queue tidak terus memakai koneksi lama:

```sh
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Jalankan perintah Artisan sebagai akun deployment yang memiliki akses tulis
ke cache runtime. Restart proses sebagai pemilik PM2:

```sh
sudo -u faisal pm2 restart cold-storage cold-storage-queue
sudo -u faisal pm2 save
```

Periksa status cluster dan akses publik setelah deploy:

```sh
pg_lsclusters
curl --fail --silent --show-error --location --max-time 20 \
  -o /dev/null -w 'HTTP %{http_code}\n' \
  https://intern.getcore.id/cold-storage
```

HTTP 200 pada login harus dilengkapi pemeriksaan koneksi aplikasi dan halaman
yang membutuhkan database; endpoint `/up` saja tidak membuktikan database sehat.

Cache khusus `storage/framework/cache/print-settings` harus memakai grup
`developers`, termasuk seluruh subdirektori dan berkasnya. Direktori memakai
setgid (`2770`) agar cache baru mewarisi grup yang dapat diakses akun deploy
`gilang` dan proses web/queue `faisal`. Pada 19 Oktober 2026, cache bergrup
`nogroup` menyebabkan dashboard HTTP 500 (`fileperms(): stat failed`); grup
seluruh cache khusus tersebut diperbaiki menjadi `developers`. Proses PM2 lama
ternyata hanya mewarisi grup `faisal` dan `sudo`, sehingga perubahan grup folder
saja belum memulihkan request web. ACL akses `user:faisal:rwX` pada seluruh cache
dan ACL default `user:faisal:rwx` pada setiap direktorinya mengatasi akses proses
aktif serta cache baru tanpa merestart daemon PM2 yang melayani project lain.
Verifikasi harus melalui URL publik dengan sesi login dan request Livewire;
proses CLI baru melalui `runuser` sudah mendapat grup terbaru sehingga dapat
lulus meskipun proses web lama masih gagal.

## Backup dan restore

Backup harian terpasang di server:

- Program: `/usr/local/sbin/cold-storage-db-backup` (root-only).
- Cron: `/etc/cron.d/cold-storage-db-backup`.
- Waktu: 19.00 UTC, setara 02.00 WIB hari berikutnya.
- Direktori: `/var/backups/cold-storage-db`, mode `0700`.
- Nama: `coldstorage-YYYY-MM-DD_HHMMSS-WIB.dump`.
- Format: custom archive PostgreSQL, tanpa ownership/ACL dari sumber.
- Retensi: berdasarkan umur berkas, menggunakan `find -mtime +7`;
  bukan jaminan tepat tujuh berkas.

Program memakai lock agar backup tidak tumpang tindih, menulis berkas sementara,
memeriksa archive dengan `pg_restore --list`, lalu menerbitkan berkas final.
Pemeriksaan archive ini bukan pengganti uji restore penuh. Backup pertama sudah
berhasil dibuat dan diperiksa; backup berikutnya dapat dipicu administrator:

```sh
sudo /usr/local/sbin/cold-storage-db-backup
```

Untuk uji restore, administrator menyiapkan database baru yang dimiliki role
aplikasi. Pastikan lokasi dump dapat dibaca user OS `postgres` sebelum menjalankan
contoh berikut, dan ganti path berkas dengan backup yang dipilih:

```sh
sudo -u postgres /usr/lib/postgresql/16/bin/createdb \
  -p 5434 --owner=cold_storage_app cold_storage_restore_check
sudo -u postgres /usr/lib/postgresql/16/bin/pg_restore \
  -p 5434 --dbname=cold_storage_restore_check --role=cold_storage_app \
  --exit-on-error --single-transaction --no-owner --no-privileges \
  /path/readable-by-postgres/backup.dump
```

Gunakan konfigurasi QA terpisah untuk memeriksa migration, jumlah data,
foreign key, login, dan transaksi pada hasil restore. Jangan restore ke database
live untuk pengujian. Jika perlu pemulihan production, hentikan aktivitas tulis
web/queue, simpan backup sebelum pemulihan, validasi database pengganti, lalu
pindahkan koneksi dan ulangi pemeriksaan kesehatan. Backup konfigurasi migrasi
awal tersimpan root-only di `/var/backups/cold-storage-cutover.*`; jangan
memulihkan konfigurasi lama tanpa memeriksa apakah tujuannya masih tersedia.

**Backup di luar server belum dikonfigurasi.** Tujuan penyimpanan perlu disepakati
dan proses pengiriman serta pemulihannya perlu diuji. Sisa disk saat migrasi
sekitar 3,6 GiB (91% terpakai), sehingga log, backup, dan pertumbuhan database
perlu dipantau; belum dilakukan penghapusan log historis.

## Migrasi dan hasil pengujian

Neon sebelumnya menolak koneksi dengan pesan kuota akun/proyek terlampaui.
Backup PostgreSQL 16.15 yang diberikan pemilik project berhasil direstore ke
database baru: 31 tabel dan seluruh 65 migration cocok dengan kode. Saat
verifikasi awal terdapat 4 user, 4 pelanggan, 9 cage, 11 inbound, 4 outbound,
dan 3 invoice; angka ini adalah snapshot, bukan nilai tetap yang harus dipenuhi
setelah transaksi berikutnya.

Pemeriksaan live memastikan aplikasi benar-benar terhubung ke
`cold_storage_local` di port 5434, data terbaca, HTTP publik 200, antrean dan
pekerjaan gagal masing-masing 0, serta tidak ditemukan saldo dus negatif.

Pengujian tambahan memakai database QA dan role terpisah, tanpa mengubah
transaksi atau password user live:

- 56 pemeriksaan halaman, 10 drawer, desktop 1440 px dan mobile 390/320 px.
- Login empat role, termasuk penolakan URL yang tidak diizinkan.
- Barcode salah ditolak; peletakan melalui tombol/Enter, pengambilan penuh,
  dan gate-out berhasil. Pemeriksaan database membuktikan status OUT,
  saldo dus 0, serta waktu pick/gate-out tercatat.
- Delapan grafik terinisialisasi; tidak ada page overflow atau error JavaScript.
- Login publik pada desktop/mobile mengembalikan HTTP 200 tanpa aset/font gagal.
- Tiga suite frontend lulus. Suite PHP menggunakan SQLite terisolasi:
  1.109 tes lulus setelah lima tes port lokal yang terhalang sandbox diuji ulang.
  Delapan belas tes konkurensi khusus MySQL dilewati; ini bukan bukti
  pengujian konkurensi PostgreSQL.

Pada QA awal migrasi, `StickyActionsColumnTest` masih mengharapkan kolom aksi
Outbound (`fi-ta-actions-cell`) yang telah digantikan drawer. Tes ini sudah
diselaraskan saat revisi lokasi/gate-out berikutnya. Empat warning pada
pengulangan tes server lokal berasal dari probe koneksi.

Revisi lokasi/gate-out selanjutnya menambah empat migration (total 69) dan tabel
histori perpindahan cage. Jumlah 31 tabel/65 migration di atas menggambarkan
backup sumber sebelum revisi. Rincian lokasi lantai, audit gate-out dan hasil
pengujian terbaru tersedia di [PROGRESS.md](../PROGRESS.md).

## Mode PDA / Offline — pengambilan

Revisi poin 3 menambah satu migration kolom kunci/receipt PDA pada `picks`
(total 70 migration, tetap 32 tabel). Sebelum migration, backup diverifikasi:
`/var/backups/cold-storage-db/coldstorage-2026-10-19_130119-WIB.dump`.

Buka **Outbound → Konfirmasi Pengambilan → Mode PDA / Offline** saat online
menggunakan browser yang sama di PDA. Klik **Perbarui Peta & Pick List**, lalu
**Siapkan di PDA Ini** pada tugas yang akan dikerjakan. Jam yang diselaraskan
adalah jam aplikasi; aplikasi web tidak mengubah pengaturan jam Android.

Saat offline, pilih **Konfirmasi Pengambilan**, pindai barcode, isi jumlah dan
hasil timbang ulang jika parsial, lalu **Simpan Pengambilan di PDA**. Antrean
hanya dihapus sesudah receipt server cocok; sinkronisasi otomatis saat koneksi
kembali atau lewat **Sinkronkan Antrean**. Jika sesi login berakhir, login ulang
pada browser yang sama. Jangan hapus data browser selama antrean belum kosong.

Peta dan pick list adalah snapshot, bukan kondisi real-time saat offline.
Setelah halaman dibuka ulang offline, snapshot dan antrean tetap terbaca, namun
pencatatan baru memerlukan koneksi sebentar untuk menyelaraskan jam kembali.
Tugas tidak dilepas otomatis ketika PDA kehilangan koneksi. **Lepaskan Kunci PDA**
hanya untuk Supervisor, dengan alasan dan pemeriksaan kondisi fisik/antrean pada
PDA asal; kiriman dari kunci lama kemudian ditolak. Konflik stok tetap disimpan
pada antrean untuk diperiksa, bukan dianggap berhasil. Mode ini memerlukan HTTPS
(atau localhost pada QA) dan browser dengan Service Worker serta IndexedDB.

Revisi sesi shift PDA (19 Oktober 2026): dengan driver `database`, akun
Forklift menggunakan `PDA_SESSION_LIFETIME=960` menit idle (16 jam), sedangkan
role lain memakai `SESSION_LIFETIME=120`. Handler sesi mempertahankan sesi PDA
saat pembersihan rutin berlangsung. Cookie login dan jam offline mengikuti
jendela PDA; akun yang dinonaktifkan atau berganti role tidak mendapat jendela
lama. Setelah mengubah konfigurasi ini, perbarui cache konfigurasi aplikasi.
Jika sesi benar-benar habis, klik **Login kembali** dari PDA dan gunakan akun
semula; aplikasi kembali ke Mode PDA dan menyinkronkan antrean yang tersimpan.
Jangan menghapus data browser atau memakai akun lain untuk mengirim antrean lama.

Revisi operator dan kendala PDA (19 Oktober 2026) menambah migration
`2026_10_19_211640_add_pda_pin_to_users_table` dan
`2026_10_19_211641_create_pick_issues_table`. Backup sebelum migration:
`/tmp/cold-pda-operator-before-20261019-211737.dump` (mode 0600).

Supervisor membuka **Pengaturan → Users**, memilih akun **Forklift Driver**,
lalu **Ubah → PIN PDA (6 digit)** dan **Simpan**. Kosongkan PIN saat edit untuk
mempertahankan PIN lama. Buat akun berbeda untuk setiap operator; aplikasi tidak
mengisi PIN production secara otomatis. Operator membuka
`/cold-storage/pda/login`, mengisi username/PIN; **Gunakan password** tersedia.

Di Mode PDA, **Ganti Operator** hanya berjalan online setelah tidak ada form
terbuka, antrean kiriman, atau tugas yang masih disiapkan untuk operator lama.
Jangan menghapus penyimpanan browser untuk memaksa pergantian. Jika ada tugas
yang tidak dapat dikerjakan, gunakan **Lapor Kendala** hanya bila barang belum
diambil; isi alasan, centang pernyataan dan **Simpan Laporan di PDA**. Laporan
masuk antrean offline dan tersinkron saat koneksi kembali. Admin membuka
**Outbound → Pick List**, memilih order, lalu meninjau **Kendala PDA** pada tabel
atau kartu HP. **Ganti Cage** menyelesaikan laporan sambil mengganti alokasi;
**Selesaikan Kendala** memerlukan catatan pemeriksaan jika cage yang sama tetap
dipakai. Operator mengambil tugas kembali setelah penanganan selesai.
