# Laporan E2E Cold Storage 20 November 2026

Alur utama yang diuji berhasil menjaga saldo stok, identitas cage, dan nominal invoice. Tiga alur melalui browser selesai: inbound sampai keluar penuh, pembuatan invoice sampai PDF, dan unggah CSV sampai hasil impor. Pengujian integrasi melengkapi kasus keluar sebagian, stok kilogram, pengulangan transaksi, serta pengaman penagihan. Ada dua catatan tampilan di bawah; hasil ini bukan pernyataan bahwa seluruh aplikasi bebas masalah.

## Lingkungan dan cakupan

Pengujian memakai salinan aplikasi dengan 633 berkas app/config/routes/resources/database yang identik dengan sumber live, database SQLite terpisah, akun sintetis, unggahan lokal, serta antrean uji. Browser Chrome mengakses Laravel/Livewire sungguhan di localhost; respons transaksi tidak dipalsukan. Kasus integrasi menggunakan komponen Livewire dan layanan aplikasi dengan tanggal terkontrol.

Delapan tes otomatis lulus dengan 58 assertions: tiga tes perjalanan bisnis baru (46 assertions) dan lima tes importer existing (12 assertions). Ini dihitung terpisah dari pemeriksaan browser dan delapan skenario bisnis berikut.

## Hasil per skenario

| Skenario | Cara pengujian | Hasil aktual | Status |
| --- | --- | --- | --- |
| 1. Masuk sampai keluar penuh | Browser: login Supervisor, pilih pelanggan/SKU, masukkan cage, simpan inbound, scan penerimaan, konfirmasi lokasi, buat outbound 10 dus, konfirmasi muat | Bruto 125,5 kg − tare individual 25,5 kg = 100 kg. PENDING → STORED → OUT. Akhir 0 kg/0 dus; lokasi kosong. Barcode aset salah ditolak sebelum inbound. | Lulus, dengan catatan simpan cepat di bawah |
| 2. Keluar sebagian lalu habis | Integrasi: masuk 100 kg/10 dus tanggal 1 Oktober; keluar 4 dus tanggal 5; timbang sisa, muat, letakkan kembali; keluar 6 dus tanggal 12 | Gerakan keluar 40 kg + 60 kg; saldo akhir 0. Nomor penerimaan, aset, dan tanggal masuk tetap; revisi label meningkat setelah penimbangan sisa. | Lulus |
| 3. Barang berbasis kilogram | Integrasi: masuk 100 kg tanpa dus; keluar 30,25 kg; kembalikan sisa; keluar 69,75 kg | Total keluar tepat 100 kg; jumlah dus tetap kosong, status akhir OUT. | Lulus |
| 4. Selisih timbang di atas toleransi | Integrasi: 100 kg/10 dus, ambil 9 dus; sisa proporsional 10 kg, sisa aktual 12 kg, toleransi 10% | Selisih 20% terhadap sisa menuntut alasan. Tanpa alasan saldo tidak berubah dan tidak ada gerakan OUT. Dengan alasan tercatat, sisa 12 kg/1 dus. | Lulus |
| 5. Pengulangan dan identitas transaksi | Integrasi: kirim inbound ulang dengan token sama, ubah payload token tersebut, timbang dan muat ulang | Inbound identik tidak menduplikasi cage; payload berbeda ditolak. Timbang/muat kedua ditolak. Kasus selesai dengan satu gerakan IN dan satu OUT. | Lulus |
| 6. Penagihan, diskon, dan snapshot | Integrasi: coba tagih sebelum muat selesai, lalu generate invoice Oktober; beri diskon; ubah pengaturan pelanggan dan generate ulang | Penagihan sebelum muat ditahan. Subtotal penyimpanan Rp112.000; diskon Rp12.000; PPN Rp11.000; informasi PPh Rp2.000; total Rp111.000. Invoice tetap satu dan snapshot termin/PPh tetap meski master diubah. | Lulus |
| 7. Invoice dan PDF aktual | Browser: pelanggan uji dengan 100 kg keluar tanggal 5 Oktober; buat draft bulan Oktober dan unduh PDF | Minimum simpan 10 hari × 100 kg × Rp100 = Rp100.000. PPN Rp11.000, PPh informasi Rp2.000, total Rp111.000. Email tagihan dan jatuh tempo 14 November sesuai snapshot. PDF HTTP 200, dua halaman A4 sesuai dua lembar. | Lulus untuk biaya penyimpanan |
| 8. Impor aset valid dan invalid | Browser unggah CSV tiga baris, petakan kolom, ajukan impor; jalankan worker antrean uji lalu periksa database | C00501 tetap C00501/barcode sama, tare 12,5 kg, pemilik Kent. C00502 tare 0 tetap 0, pemilik pelanggan E2E-FLOW. C00503 dengan jenis UNKNOWN ditolak. Hasil: 3 diproses, 2 berhasil, 1 gagal sesuai harapan. Lima tes importer tambahan juga lulus. | Lulus |

Pada skenario 6, subtotal Rp112.000 berasal dari 40 kg × minimum 10 hari × Rp100 ditambah 60 kg × 12 hari × Rp100. PPh dihitung dari subtotal setelah diskon sebelum PPN dan tidak mengurangi total. PPN mengikuti konfigurasi aplikasi uji: tarif 12% dengan DPP 11/12. Angka ini merupakan hasil konfigurasi pengujian, bukan penetapan kebijakan pajak.

Skenario 7 sengaja hanya menyediakan tarif penyimpanan. Aplikasi juga menampilkan peringatan bahwa BM-KG belum memiliki tarif; biaya tersebut tidak dianggap sudah tertagih. Keberhasilan PDF ini tidak mencakup kelengkapan biaya BM pelanggan live.

## Catatan yang perlu ditindaklanjuti

1. **Simpan outbound segera setelah mengisi jumlah.** Pada satu percobaan browser cepat, form menampilkan “jumlah diminta wajib diisi” walaupun preview kemudian menunjukkan 10 dus. Setelah menunggu pembaruan form selesai sebelum menekan Simpan, order berhasil dibuat. Percobaan gagal tidak membuat order. Ini indikasi masalah urutan pembaruan form dan simpan; belum diukur frekuensinya pada interaksi manusia. Perlu pemeriksaan terarah sebelum menyimpulkan penyebab atau memperbaikinya.
2. **Tautan langsung popup invoice.** Membuka `/cold-storage/admin/invoices?action=generate&customer=2&month=2026-10-01` pada aplikasi uji menghasilkan galat JavaScript `table is not defined`; pengulangan juga menghasilkan `isRecordSelected is not defined`. Popup Buat Draft tidak terlihat. Halaman yang sama tanpa parameter `action`, dilanjutkan klik tombol Invoice, berhasil membuat draft dan PDF tanpa galat JavaScript. Temuan terulang pada URL probe ini; belum dipastikan apakah navigasi aplikasi saat ini menghasilkan URL tersebut.

Pada pengujian 20 November, kedua catatan belum diperbaiki karena cakupannya pengujian dan laporan. Perbaikannya selesai pada 21 November sebagaimana dicatat di bagian tindak lanjut. Tidak ditemukan selisih saldo atau invoice ganda pada kasus yang diselesaikan.

## Batas pengujian dan keamanan aplikasi live

- Uji browser memakai akun Supervisor dan tampilan desktop. Seluruh kombinasi hak akses, PDA/perangkat fisik, kamera barcode, printer, offline nyata, dan transaksi serentak PostgreSQL belum tercakup.
- Jadwal otomatis tanggal 1, penerbitan/pelunasan invoice, pengiriman email sungguhan, dan unggahan ke Coretax tidak diuji end to end pada putaran ini.
- Rumus sewa palet bulan kalender serta aturan tarif bertanggal tetap menunggu konfirmasi client, sesuai keputusan pemilik. Data final Kent belum tersedia; semua data uji bersifat sintetis.
- Penyesuaian router dan penyimpanan unggahan hanya dilakukan di lingkungan uji agar browser tidak memakai mekanisme unggahan palsu PHPUnit. Galat konfigurasi unggahan pada percobaan awal sudah diselesaikan di harness; impor akhir berhasil memakai alur unggahan normal.
- Tidak ada transaksi, akun uji, migration, seeder, atau antrean uji yang dijalankan terhadap database produksi. Seluruh 633 berkas runtime yang dipantau tetap identik sebelum/sesudah. Health, login, dan service worker PDA live merespons HTTP 200 setelah pengujian. Tidak ada commit atau push.

## Bukti pemeriksaan

Bukti sementara tersedia di `/tmp/coldstorage-e2e-20261120/`:

- `journey-tests.log`, `journey-junit.xml`, `journey-evidence.json`: tiga tes bisnis dan angka hasilnya.
- `import-tests.log`, `import-junit.xml`: lima tes importer existing.
- `browser-inbound.json`, `browser-putaway.json`, `browser-full-cycle.json`: hasil perjalanan browser sampai saldo nol.
- `browser-billing.json`, `invoice-browser.pdf`, `invoice-browser.txt`, `invoice-browser.png`: invoice tersimpan, PDF, ekstraksi isinya, dan tampilan.
- `browser-import-result.json`, `import-worker.log`: hasil impor beserta alasan penolakan.
- `invoice-link-probe.json`: reproduksi masalah tautan langsung.
- `runtime-after.json`, `live-health.json`: verifikasi sumber dan respons publik live.

Log/screenshot disimpan sebagai bukti lokal sementara; ringkasan hasil di dokumen ini tetap tersedia apabila folder `/tmp` dibersihkan.


## Tindak lanjut 21 November 2026

Kedua temuan telah diperbaiki dan dipasang pada aplikasi live atas permintaan pemilik. Field jumlah outbound kini memperbarui nilai lokal langsung saat diketik, sehingga klik Simpan atau Enter segera setelah input mengirim jumlah terbaru. Pembukaan invoice lewat parameter `action=generate` menyiapkan form sebelum tampilan tabel dimuat, lalu membuka popup setelah komponen popup siap. Pelanggan dan bulan dari tautan tetap terisi; menutup popup tidak membukanya lagi secara otomatis.

Verifikasi: kegagalan simpan cepat direproduksi sebelum perbaikan (permintaan Simpan tidak membawa perubahan jumlah); setelah perbaikan perubahan jumlah ikut dalam permintaan yang sama. Browser klik cepat dan Enter berhasil, popup tetap terbuka saat pemuatan komponen tabel sengaja ditunda 1,2 detik, serta dapat ditutup dan dibuka melalui tombol biasa tanpa galat JavaScript. Dua tes bookmark baru gagal sebelum perbaikan dan lulus sesudahnya. Total 45 tes terkait lulus dengan 332 assertions, termasuk alokasi outbound dan navigasi popup yang sudah ada. Sintaks PHP, pemeriksaan format, dan kompilasi Blade popup yang digunakan kembali lulus.

Pemasangan hanya mengubah dua berkas aplikasi dan satu berkas tes. Sumber runtime lainnya tetap identik; data produksi, rumus billing, dan aset frontend tidak berubah. Health, login, serta service worker live HTTP 200; tautan invoice tanpa sesi tetap menuju login. Bukti dan cadangan sebelum pemasangan: `/tmp/coldstorage-e2e-fixes-20261121/`.
