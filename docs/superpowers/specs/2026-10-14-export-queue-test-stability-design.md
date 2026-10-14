# Perbaikan pengujian sebelum deployment

## Tujuan dan batas

Perbaiki kegagalan export notification serta empat kegagalan full suite yang
ditemukan pada pemeriksaan lokal. Assertion tidak dihapus atau dibuat selalu
benar. Tidak mengubah aturan FIFO, billing, transaksi production, konfigurasi
pengguna, atau proses deployment. Tidak push/deploy dalam pekerjaan ini.

## Bukti awal

- Test export/notifikasi sendiri lulus: 1 test, 10 assertion, memori 90 MB.
- Full suite: 841 test, 5 gagal, memori 166 MB.
- Test export yang sama dengan tekanan memori di atas batas worker juga gagal
  pada assertion database notification.
- Helper berhenti pada `exports.completed_at`, sedangkan notifikasi Filament
  merupakan job terpisah (`ShouldQueue`). Worker default berhenti setelah job
  ketika memori proses mencapai 128 MB.

## Pilihan pendekatan

1. **Direkomendasikan:** helper memproses antrean database test sampai export
   selesai dan seluruh job terkait selesai, dengan batas percobaan, diagnostik
   kegagalan, dan assertion notification tetap dipertahankan.
2. Hanya menaikkan batas memori worker test: mengurangi pemicu, tetapi belum
   memperbaiki definisi selesai yang terlalu dini.
3. Memisahkan/hapus assertion penyimpanan notifikasi: tidak dipilih karena test
   judul/body tidak membuktikan notifikasi tersimpan dan dapat diunduh pengguna.

## Desain helper antrean

- Berlaku hanya pada database pengujian terisolasi.
- Gunakan connection database dan queue default secara eksplisit.
- Proses job dengan jumlah langkah terbatas, termasuk job notifikasi setelah
  ExportCompletion. Jangan berhenti hanya karena completed_at sudah terisi.
- Kondisi sukses: export selesai, tidak ada job tersisa pada antrean test yang
  diperiksa, seluruh baris berhasil, dan tidak ada failed_jobs.
- Ketika batas langkah tercapai atau job gagal, tampilkan sisa job, status
  export dan kegagalan agar assertion caller tetap memberi kegagalan nyata.
- Tambahkan regresi worker berhenti per job/tekanan memori, serta kegagalan
  job yang tidak boleh dianggap selesai. Jangan mengubah exporter production
  menjadi connection database hardcode hanya untuk memenuhi test.

## Empat kegagalan lainnya

### Demo Plug In

SRF mempunyai cage masuk 15 hari sebelum sekarang. Pada awal bulan, histori
masuk dapat berada pada bulan sebelumnya yang belum ditagih. Preview bulan
berjalan benar-benar diblokir oleh aturan urutan bulan dan baris menjadi kosong.

Jadikan fixture test deterministik dan siapkan periode sebelumnya apabila
skenario membutuhkan preview bulan berjalan. Uji juga bahwa bulan sebelumnya
yang belum ditagih tetap memblokir preview. Jangan melemahkan guard billing atau
mengubah data demo production untuk meluluskan test.

### Pemeriksaan Bash

Windows memilih launcher WSL dari PATH yang tidak dapat dijalankan. Pilih Bash
yang dapat digunakan (Git Bash pada Windows, Bash native pada Linux), lalu tetap
lakukan syntax check `bash -n` tanpa mengeksekusi deploy. Bila Bash tidak
tersedia di Windows, laporkan test skipped dengan alasan eksplisit; CI Linux
harus tetap melakukan syntax check dan gagal jika script invalid.

### Identitas perusahaan

Test mewarisi PRINT_COMPANY_NAME dari .env lokal, sehingga memperoleh
`Nama Perusahaan`, bukan fixture `PT KENT JAKARTA`. Tetapkan identitas fixture
khusus lingkungan test; .env pengguna dan identitas production tidak diubah.
Pemeriksaan config/settings dan dokumen tetap dipertahankan.

### Path logo

Path absolut Windows diawali drive letter, bukan `/`. Validasi absolut secara
lintas platform sambil mempertahankan kesamaan dengan path disk public dan
keberadaan file. Jangan menerima path relatif atau URL sebagai pengganti path
filesystem untuk renderer PDF.

## Rencana verifikasi

1. Jalankan targeted test lima area pada SQLite :memory: dan APP_ENV=testing.
2. Jalankan regresi export dengan worker berhenti per job/tekanan memori.
3. Pastikan kegagalan notification/job masih menyebabkan test gagal.
4. Jalankan seluruh suite dan laporkan pass/fail/skipped secara terpisah.
5. Jalankan Pint dan git diff --check pada patch.
6. Tinjau diff untuk memastikan assertion tidak dilemahkan, production tidak
   disentuh, serta patch server percobaan tidak ditimpa atau diasumsikan sama
   dengan perubahan lokal. Setelah disetujui, bot server menjalankan suite pada
   checkout/database test terpisah sebelum deployment.

## Checklist desain

- [x] Konteks, bukti kegagalan dan batas perubahan diperiksa.
- [x] Alternatif serta desain helper direkomendasikan dan disetujui di chat.
- [x] Spesifikasi tertulis dibuat dan diperiksa ulang.
- [x] Review spesifikasi tertulis oleh pengguna (disetujui di chat).
- [x] Rencana implementasi dan patch kode setelah review.
- [x] Verifikasi targeted, full suite, format dan diff.

Self-review: tidak ada penghapusan assertion notification, perubahan rumus
bisnis, akses database production, atau penerapan/deploy otomatis. Tidak ada
kebutuhan visual companion untuk perbaikan test ini.

## Catatan implementasi

- Helper memakai `queue:work database --once --sleep=0 --tries=1` per langkah,
  batas 100 langkah, queue dari konfigurasi database, pemeriksaan failed_jobs,
  dan kondisi selesai berupa completed_at serta antrean kosong. Payload job
  tersisa disertakan ketika batas habis. Pemanggil harus memakai queue database
  sebelum dispatch, agar tidak diam-diam menguji cabang sync/session.
- Empat regresi baru menguji notifikasi lanjutan, export yang sudah completed
  tetapi notifikasi masih pending, notifikasi gagal, serta batas langkah.
- Test e-Faktur yang juga memakai helper diselaraskan ke database queue;
  pemeriksaan notifikasi ditambahkan, bukan dihapus.
- Fixture preview demo dibekukan pada 14 dan 20 Oktober 2026. Periode sebelumnya
  ditagih lewat service normal pada database test. Regresi terpisah memastikan
  preview tetap diblokir ketika periode sebelumnya belum ditagih.
- Identitas fixture ditetapkan hanya di phpunit.xml. Test logo menerima path
  absolut Unix/Windows, tetap memeriksa path disk serta keberadaan file.
- Syntax check memakai Process argv dan Git Bash di Windows. Probe shell yang
  tidak dapat berjalan dilewati, tetapi kegagalan syntax script tetap gagal.
  Linux wajib mempunyai Bash. Script deploy tidak dieksekusi atau diubah.
- Skill writing-plans tidak tersedia; rencana verifikasi dalam spesifikasi ini
  digunakan sebagai fallback. Dokumentasi tidak di-commit sesuai arahan user.

## Pemeriksaan ulang oleh bot server

Setelah patch ini masuk repository, gunakan checkout pengujian terpisah dari
folder aplikasi yang dilayani PM2. Pastikan konfigurasi tidak di-cache dari
production dan seluruh database/queue memakai database test terisolasi.
Jangan menjalankan RefreshDatabase pada database operasional.

```sh
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= \
  DB_QUEUE_CONNECTION=sqlite DB_QUEUE=default QUEUE_CONNECTION=sync \
  php vendor/bin/phpunit
```

Catat commit, hasil test, exit code dan pass/fail/skipped. Bot pernah mencoba
patch pada TestCase, LaporanStockByLocationTest dan CageExporter; periksa diff
tersebut terlebih dahulu dan jangan menimpa perubahan server yang belum
ditinjau. Patch lokal ini tidak mengubah CageExporter/getJobConnection atau
memerlukan perubahan vendor. Deployment dan rekonsiliasi production tetap
langkah terpisah setelah verifikasi dan persetujuan.

## Hasil verifikasi lokal akhir

Lingkungan: PHP 8.3.23, PHPUnit 11.5.56, APP_ENV=testing dan SQLite :memory:.

- Pengujian terarah lima area + regresi helper: 48 test, 225 assertion, PASS.
- e-Faktur + regresi helper setelah penyelarasan: 8 test, 109 assertion, PASS.
- Tekanan memori (alokasi tambahan 140 MB) pada test export asli + regresi
  helper: 5 test, 76 assertion, PASS; pemakaian memori 236 MB.
- Full suite terakhir: **847 test, 3.142 assertion, 0 gagal, 0 skipped**, PASS;
  waktu 3 menit 39,540 detik, memori 168 MB, exit code 0.
- Pint seluruh file PHP yang diubah dan git diff --check: PASS.

Run di atas memiliki overlap; angka targeted bukan tambahan jumlah test unik.
Assertion database notification pada LaporanStockByLocationTest tetap utuh.
Tidak ada file app/, vendor, deploy script, migration atau .env yang diubah.
Tidak dilakukan commit, push, deploy atau rekonsiliasi production.
