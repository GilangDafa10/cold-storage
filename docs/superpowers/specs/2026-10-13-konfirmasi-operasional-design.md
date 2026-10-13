# Desain Epic 2 — Istilah Konfirmasi Operasional

Tanggal: 13 Oktober 2026
Status: Disetujui untuk perencanaan implementasi

## Tujuan

Mengganti istilah teknis berbasis aktivitas pemindaian dengan istilah yang menjelaskan hasil pekerjaan petugas:

- `Scan Putaway` menjadi **Konfirmasi Peletakan**;
- `Scan Pick` menjadi **Konfirmasi Pengambilan**;
- `Scan Gate-Out` atau `Gate-Out` menjadi **Konfirmasi Keluar Gudang**.

Perubahan hanya berlaku pada bahasa yang dilihat pengguna. Alur operasional, akses role, route, struktur data, dan kode internal tetap dipertahankan.

## Prinsip perubahan

Istilah baru harus menjelaskan tujuan proses, bukan perangkat atau metode input. Pemindaian barcode tetap menjadi cara utama menjalankan proses, tetapi nama layar tidak lagi menggunakan kata `Scan`.

Perubahan diterapkan secara konsisten pada:

- label navigasi;
- judul halaman;
- heading dan nama antrean;
- petunjuk penggunaan;
- empty state;
- pesan berhasil dan gagal;
- label activity log;
- teks laporan atau dokumen yang memang ditujukan kepada pengguna;
- teks bantuan pada halaman lain yang merujuk ke proses tersebut.

Komentar pengembang, nama test, dan dokumentasi teknis lama tidak wajib diganti kecuali memengaruhi assertion teks antarmuka.

## Konfirmasi Peletakan

Halaman yang saat ini diimplementasikan oleh `ScanPutaway` tetap menggunakan class, file view, dan route yang sama.

Perubahan antarmuka mencakup:

- menu dan judul halaman: **Konfirmasi Peletakan**;
- antrean `Menunggu Putaway` menjadi **Menunggu Peletakan**;
- empty state menggunakan istilah `menunggu peletakan`;
- riwayat sesi menggunakan judul **Berhasil Diletakkan Sesi Ini** atau padanan ringkas yang konsisten;
- pesan sukses menyatakan bahwa cage berhasil diletakkan pada lokasi;
- pesan kesalahan yang saat ini memakai `putaway` diganti dengan bahasa `peletakan`.

Alur tetap: scan cage, pilih atau scan lokasi, validasi kapasitas, lalu simpan lokasi cage.

## Konfirmasi Pengambilan

Halaman yang saat ini diimplementasikan oleh `ScanPick` tetap menggunakan class, view, service, dan route yang sama.

Perubahan antarmuka mencakup:

- menu dan judul halaman: **Konfirmasi Pengambilan**;
- heading daftar menunggu menggunakan istilah **Menunggu Pengambilan**;
- instruksi dan empty state tidak lagi memakai `Scan Pick` atau `menunggu discan` sebagai nama proses;
- pesan sukses menyatakan jumlah barang atau cage yang berhasil dikonfirmasi pengambilannya;
- pesan gagal menggunakan istilah `pengambilan`.

Istilah `Pick List` tetap dipertahankan bila merujuk pada nama dokumen atau daftar kerja, bukan nama proses scan.

## Konfirmasi Keluar Gudang

Halaman yang saat ini diimplementasikan oleh `ScanGateOut` tetap menggunakan class, view, service, dan route yang sama.

Perubahan antarmuka mencakup:

- menu dan judul halaman: **Konfirmasi Keluar Gudang**;
- antrean `Siap Gate-Out` menjadi **Siap Keluar Gudang**;
- empty state memakai istilah `menunggu keluar gudang`;
- riwayat sesi menjadi **Berhasil Keluar Gudang Sesi Ini**;
- pesan berhasil menyatakan bahwa cage telah dikonfirmasi keluar dari gudang;
- pesan gagal dan scan ganda menggunakan istilah `sudah keluar gudang` atau `belum siap keluar gudang`.

Kolom laporan yang menunjukkan waktu aktual barang keluar boleh menggunakan **Keluar Gudang**. Nama field database seperti `gateout_at` tidak berubah.

## Activity log

Kode aktivitas disimpan tanpa perubahan:

- `putaway.scan`;
- `outbound.pick`;
- `outbound.gate_out`.

Hanya label yang ditampilkan oleh `ActivityLogger::label()` yang berubah:

- `putaway.scan` → `Konfirmasi Peletakan`;
- `outbound.pick` → `Konfirmasi Pengambilan`;
- `outbound.gate_out` → `Konfirmasi Keluar Gudang`.

Dengan demikian riwayat yang sudah tersimpan tetap dapat ditampilkan tanpa migrasi data.

## Navigasi dan URL

Label sidebar berubah, tetapi slug dan route tetap:

- route halaman `ScanPutaway` tetap memakai slug saat ini;
- route halaman `ScanPick` tetap memakai slug saat ini;
- route halaman `ScanGateOut` tetap memakai slug saat ini.

Tidak diperlukan redirect baru. Bookmark, perangkat genggam, dan tautan yang sudah tersimpan tetap bekerja.

Susunan menu dan pengelompokan tidak berubah.

## Hak akses

Aturan role tidak berubah:

- Forklift Driver dapat mengakses Konfirmasi Peletakan dan Konfirmasi Pengambilan;
- Gate/Security dapat mengakses Konfirmasi Keluar Gudang;
- back office tetap mengikuti akses yang berlaku saat ini.

Perubahan label tidak boleh membuka atau menutup akses baru.

## Kompatibilitas teknis

Tidak berubah:

- nama class dan namespace;
- nama file dan Blade view;
- route dan slug;
- service serta method domain;
- enum dan lifecycle cage;
- kolom database;
- kode activity log;
- format Stock Movement;
- proses billing;
- logika FIFO dan Pick List.

Istilah teknis `putaway`, `pick`, dan `gate-out` boleh tetap berada di source code internal selama tidak tampil sebagai nama proses kepada pengguna.

## Pengujian

Pengujian antarmuka memastikan:

- sidebar menampilkan ketiga istilah baru;
- judul setiap halaman menggunakan istilah baru;
- heading antrean, empty state, dan riwayat sesi memakai istilah baru;
- pesan sukses, gagal, dan scan ganda memakai istilah baru;
- activity log menampilkan label baru untuk kode lama;
- route lama tetap dapat diakses;
- matriks akses role tidak berubah;
- proses peletakan, pengambilan, dan keluar gudang tetap menghasilkan perubahan database yang sama.

Assertion test lama yang memeriksa copy antarmuka diperbarui. Nama method test teknis tidak perlu diubah bila tidak memengaruhi keterbacaan hasil.

## Di luar cakupan Epic 2

- perubahan route atau slug;
- rename class, service, method, file, atau tabel;
- migrasi kode activity log;
- perubahan alur scan barcode;
- perubahan status cage;
- toleransi FIFO;
- prioritas posisi cage dalam tumpukan;
- perubahan desain Pick List selain terminologi yang merujuk proses pengambilan;
- perubahan billing.

## Kriteria penerimaan

Epic 2 selesai bila pengguna melihat istilah **Konfirmasi Peletakan**, **Konfirmasi Pengambilan**, dan **Konfirmasi Keluar Gudang** secara konsisten di seluruh alur utama, sementara semua URL, hak akses, input barcode, serta efek bisnis ketiga proses tetap berfungsi seperti sebelumnya.
