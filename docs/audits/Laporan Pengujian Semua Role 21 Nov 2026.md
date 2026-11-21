# Laporan pengujian semua role — 21 November 2026

**Hasil: seluruh role sudah diuji; skenario yang dijalankan lulus.** Pengujian mencakup empat role aplikasi dengan lima akun terpisah: Supervisor, Admin, Forklift Kamar, Forklift Dock, dan Gate/Security. Dua akun Forklift diperlukan karena kewenangan dan pekerjaannya berbeda.

Hasil ini mendukung penyerahan untuk **UAT bersama client**. Ini bukan klaim bahwa seluruh kombinasi fitur, perangkat fisik, dan kondisi produksi sudah teruji. Keputusan rumus billing serta master data client yang sebelumnya ditunda tetap belum diselesaikan oleh pengujian ini.

## Lingkungan dan perlindungan live

- Transaksi browser dijalankan melalui Chrome pada salinan aplikasi dengan database SQLite, akun, sesi, unggahan, dan antrean terpisah. Data pelanggan dan tarif seluruhnya sintetis.
- Sebanyak **633 berkas sumber runtime** salinan uji cocok dengan checkout live dan tetap tidak berubah setelah pengujian. Manifest build frontend juga identik.
- Alamat aset lingkungan uji disamakan dengan alamat yang dipublikasikan service worker live sebelum penilaian akhir offline.
- Tidak membuat akun/transaksi pada database produksi, menjalankan migrasi produksi, mengganti kode aplikasi, atau deploy. Perubahan repository pada pekerjaan ini hanya laporan ini dan catatan PROGRESS. Tidak commit/push.

## Hasil per role melalui browser

| Role / profil | Skenario yang benar-benar dijalankan | Hasil |
|---|---|---|
| Admin | Login; inbound dengan barcode salah lalu benar; bruto 125,5 kg dan tara individual 25,5 kg menghasilkan neto 100 kg/10 dus; membuat outbound 10 dus; membuat draft invoice dan membuka PDF | Lulus |
| Admin — batas kewenangan | Akses user, tarif, dan pengaturan ditolak; tombol penerbitan draft tidak tersedia | Lulus |
| Supervisor | Login; akses user, tarif, dan pengaturan; menyiapkan draft bulanan, meninjau nominal, menerbitkan invoice, membuka PDF | Lulus |
| Forklift Kamar | Login PIN; peletakan dengan antrean offline; reload offline; sinkronisasi; pindah lokasi; scan pengambilan dari kamar untuk outbound | Lulus |
| Forklift Dock | Login PIN; scan barcode salah ditolak; scan benar untuk pemuatan; koneksi diputus saat pengiriman transaksi; reload offline; sinkronisasi setelah online | Lulus |
| Gate / Security | Login PIN; mencari kendaraan; membuka detail pengiriman pada tampilan ponsel; melihat perubahan 0/1 menjadi 1/1 cage dimuat; akses PDF invoice ditolak | Lulus |

Pemeriksaan akses halaman Supervisor pada tabel di atas memakai permintaan HTTP dengan sesi login browser. CRUD seluruh master data tidak dijalankan melalui browser. Operasi bisnis yang disebutkan sebagai membuat, memindah, memuat, dan menerbitkan dilakukan melalui UI aplikasi.

### Siklus barang lintas role

Satu cage C00991 / receipt R00000002 diproses berurutan:

1. **Admin menerima barang:** neto 100 kg, 10 dus, status PENDING.
2. **Forklift Kamar meletakkan barang saat offline:** satu transaksi tersimpan di antrean perangkat; database masih PENDING. Setelah reload offline, antrean tetap satu. Setelah online, status STORED pada lokasi 1-01-01.
3. **Forklift Kamar memindahkan lokasi:** 1-01-01 → 1-01-02; stok tetap 100 kg/10 dus, riwayat perpindahan tercatat.
4. **Admin membuat outbound:** OUT-261121-0001, 10 dus, satu pick, kendaraan B 1234 E2E.
5. **Gate sebelum pemuatan:** detail pengiriman menunjukkan 0 dari 1 cage dimuat.
6. **Forklift Kamar menyiapkan barang:** barcode salah tidak mengubah transaksi. Barcode benar mencatat petugas Kamar dan waktu persiapan; lokasi dilepas, tetapi stok masih 100 kg/10 dus dan waktu keluar masih kosong.
7. **Forklift Dock memuat:** barcode salah ditolak. Pada barcode benar, tugas berhasil dikunci saat online, lalu koneksi diputus ketika transaksi hendak dikirim. Antrean satu tetap tersedia setelah reload offline; stok server belum berkurang dan waktu keluar belum tercatat.
8. **Sinkronisasi Dock:** antrean menjadi nol, stok menjadi 0 kg/0 dus, status OUT, dan petugas keluar adalah akun Dock. Tercatat tepat **satu** movement OUT, tetap satu setelah reload.
9. **Gate setelah pemuatan:** detail menunjukkan 1 dari 1 cage dimuat, status selesai, jumlah aktual 10 dus, dan petugas Dock.

Gate pada versi aplikasi ini **hanya memantau**. Pencatatan pemuatan/keluar dilakukan Forklift Dock; Gate tidak memerlukan tombol persetujuan keluar.

### Invoice dan pemisahan kewenangan

Admin berhasil membuat draft dan mengambil PDF, tetapi tidak memperoleh tombol penerbitan. Supervisor kemudian memproses draft bulanan, meninjau, dan menerbitkannya menjadi status `terbit`.

Fixture awal belum memiliki tarif BM yang cocok sehingga peringatan tarif muncul. Tarif BM sintetis Rp50/kg kemudian dilengkapi pada database uji. Supervisor memproses ulang draft bulanan sehingga BM masuk sebelum penerbitan. Nilai PDF akhir:

| Komponen | Nominal |
|---|---:|
| Penyimpanan | Rp100.000 |
| Bongkar muat | Rp5.000 |
| Subtotal | Rp105.000 |
| PPN | Rp11.550 |
| Informasi PPh 23, 2% | Rp2.100 |
| Total invoice | **Rp116.550** |

PPh 23 tampil sebagai informasi dan tidak mengurangi total, sesuai keputusan pemilik sebelumnya. Nominal/tarif uji bukan master tarif final client.

## Pengujian otomatis dan akses

**250 tes PHP / 1.368 assertions lulus, tanpa gagal atau skip.** Lima berkas tes JavaScript terkait PDA juga lulus. Angka ini berasal dari pengujian pada sesi ini, tidak dijumlahkan dengan pengujian historis.

| Kelompok tes PHP | Jumlah tes |
|---|---:|
| ComprehensiveRoleAccess, RoleAccess, RolePortal | 121 |
| AdminBillingPermissions, MasterCreationPermission, AdminUsersAccess | 13 |
| GateMonitor | 14 |
| PdaOffline, PdaPutawayOffline | 45 |
| PdaDeviceBinding, PdaOperatorAndIssue, PdaSession | 32 |
| ZonedForklift, LoadingDock | 25 |
| **Total** | **250** |

Cakupan tambahan otomatis meliputi pembatasan API/aksi langsung, role atau akun tidak aktif, pembagian zona, penguncian perangkat/tugas, sesi offline, pergantian operator, laporan kendala, pengiriman ulang tanpa pengurangan stok ganda, partial dan timbang ulang, transaksi kilogram, serta penahanan billing sebelum pemuatan tersinkron. Skenario partial/kilogram pada sesi ini diuji otomatis; perjalanan browser lintas role memakai pengeluaran penuh 10 dus.

Setelah login kelima akun, **45 dari 45 pemeriksaan akses URL** sesuai ekspektasi: sembilan halaman × lima akun. Pemeriksaan memakai sesi browser masing-masing dan HTTP 200/403, terpisah dari pengujian interaksi UI. Halaman yang diperiksa: inbound, outbound, invoice, user, tarif, pengaturan, pantauan keluar, menu PDA peletakan, dan pindah lokasi.

## Temuan dan batas hasil

- **Tidak ditemukan bug aplikasi baru pada skenario akhir yang dijalankan.** Alur browser akhir tidak mencatat galat JavaScript atau respons server 5xx.
- Percobaan offline awal sempat gagal memuat CSS karena alamat aset harness berbeda dari live. Setelah disamakan dengan service worker publik live, reload offline dan pemulihan antrean berhasil. Ini diklasifikasikan sebagai konfigurasi alat uji, bukan bug aplikasi.
- Ada penyesuaian assertion skrip: nama kolom database outbound dan menunggu sinkronisasi otomatis ketika koneksi kembali. Hasil akhir dikonfirmasi dari keadaan database serta antrean, tanpa membuat ulang transaksi outbound. Log percobaan tetap disimpan agar jejak pengujian dapat ditelusuri.
- Browser menggunakan Chrome desktop dengan ukuran layar ponsel untuk Forklift/Gate. Scanner HID, kamera PDA asli, cetak printer, Wi-Fi gudang, dan ketahanan offline selama satu shift belum diuji secara fisik. Scan browser menggunakan input kode dan tombol/Enter; bukan pemindaian kamera nyata.
- SQLite terisolasi tidak membuktikan perilaku konkurensi PostgreSQL produksi di bawah beban banyak operator. Tidak dilakukan uji beban atau transaksi bisnis pada live.
- Seluruh role tercakup, tetapi bukan seluruh operasi CRUD setiap menu atau seluruh kemungkinan kombinasi data. Scheduler, pengiriman email nyata, dan integrasi eksternal tidak diuji ulang pada sesi ini.
- Rumus sewa palet bulan kalender, aturan tarif bertanggal, dan master data final tetap menunggu client sesuai keputusan sebelumnya. Tidak diubah demi meluluskan tes.

## Bukti pengujian

Direktori bukti lokal: `/tmp/coldstorage-roles-20261121/`. Ini lokasi sementara server, bukan arsip permanen; file sesi/akun uji di dalamnya tidak untuk dibagikan kepada client.

| Bukti | Berkas |
|---|---|
| Ringkasan kesesuaian runtime, jumlah tes, dan saldo akhir | `verification.json` |
| Hasil PHP | `roles-junit.xml`, `zones-junit.xml`, `roles-tests.log`, `zones-tests.log` |
| Hasil JavaScript | `js-tests.log` |
| Matriks akses lima akun | `access.json` |
| Admin inbound/outbound | `admin-inbound-result.json`, `admin-outbound-result.json` |
| Forklift peletakan/perpindahan | `room-putaway-result.json`, `room-move-result.json` |
| Kamar → Dock → Gate | `zoned-flow-result.json`, `zoned-flow.log` |
| Invoice | `browser-billing.json`, `supervisor-billing-result.json`, `supervisor-invoice.pdf` |
| Screenshot | `room-offline-reload.png`, `room-move.png`, `dock-offline.png`, `gate-before.png`, `gate-after.png`, `supervisor-review.png` |

**Rekomendasi:** lanjutkan UAT client dengan kelima profil tersebut. Sebelum operasional final, selesaikan keputusan/data client yang tertunda dan lakukan uji perangkat serta jaringan di gudang.
