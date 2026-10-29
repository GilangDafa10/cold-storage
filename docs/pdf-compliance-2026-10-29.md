# Perbaikan dan pembuktian terhadap PDF 27 Oktober 2026

Acuan: `Cold Storage 27 Okt 2026.pdf`, 17 halaman, ditambah keputusan UI pemilik pada 28–29 Oktober. Seluruh transaksi uji menggunakan SQLite memori atau database browser privat; tidak memakai data produksi.

## Perubahan aplikasi

| Temuan | Hasil |
| --- | --- |
| Dus tidak diisi berubah menjadi 0 pada dokumen inbound | Tanda Terima (baris dan total) serta Laporan Inbound PDF menampilkan `—` ketika tidak ada jumlah dus. Angka 0 yang benar-benar tercatat tetap 0; total untuk cage berdus tetap dijumlahkan. Tidak mengubah saldo atau riwayat stok. |
| Cari dahulu belum diterapkan pada menu Master Data | Tambah pelanggan dan produk mewajibkan pencarian, menampilkan hasil yang sudah ada, dan menggunakan pencarian yang sama dengan quick-add inbound. SKU dibatasi pelanggan pemilik; mengganti pemilik mengosongkan pencarian. Berlaku untuk popup maupun halaman create langsung. Form edit tidak mewajibkan pencarian. Pencegahan duplikat dan hak akses tetap berlaku. |
| Cetak masih memerlukan dialog browser | Disiapkan launcher Chrome khusus Windows dengan tahap setup printer dan mode cetak otomatis. Aktivasi pada workstation menunggu printer yang sebenarnya. Browser biasa tetap menggunakan dialog. |
| Risiko pada antrean cetak | Event/klik ganda selama label masih diproses digabungkan. Timeout atau navigasi membatalkan frame yang tertunda; font/frame yang selesai terlambat tidak mencetak diam-diam setelah timeout. Cetak ulang setelah proses selesai tetap tersedia. Pesan tidak mengklaim kertas sudah keluar berdasarkan `afterprint`. |

Panduan dan batas penggunaan launcher: [Cetak label Windows](windows-label-printing.md). Tidak ada integrasi sensor/spooler printer dari aplikasi web; kertas habis atau printer offline tetap diperiksa pada Windows/perangkat.

## Bukti pengujian

- Kasus dokumen: seluruh cage tanpa dus, campuran tanpa dus/berdus, seluruh cage berdus, angka nol eksplisit, dan order kosong. Preview dan endpoint PDF diuji; query laporan dan data asli tetap konsisten.
- Master: pencarian wajib pada popup dan URL create langsung, normalisasi nama pelanggan, duplikat SKU per pemilik, SKU tanpa berat per dus, serta edit/hak akses. Browser memverifikasi hasil pencarian dan popup pada lebar 390/1440 px tanpa error JavaScript.
- Build Vite dan 8 suite frontend lulus. Suite tambahan mencakup otomatisasi label, antrean serial, duplikasi event, kegagalan label/print, font terlambat, timeout, navigasi, dan pembatasan origin.
- Chrome nyata dengan `--kiosk-printing` dan printer PDF virtual: dua cage tersimpan menghasilkan dua label tanpa klik konfirmasi; cetak ulang menghasilkan satu salinan cage kedua. Ketiga file berisi satu halaman, cage dan tujuan benar, berat 100 kg serta teks Tanpa dus. Setelah cetak ulang tetap dua cage, satu inbound order, dua movement IN.
- Barcode Code128 pada PDF hasil cetak otomatis dirasterisasi 300 dpi dan dibaca kembali dengan ZXing menjadi `PRINT-001`. Ini pembuktian keterbacaan digital, bukan ketahanan stiker di gudang dingin.
- Browser forklift: tugas disiapkan online, koneksi diputus saat scan, satu kiriman tersimpan. Server menerima kiriman saat tersambung, tetapi balasannya sengaja dihilangkan. Antrean bertahan, retry memakai event ID dan waktu kejadian yang sama, lalu kosong setelah balasan diterima. Database menghasilkan tepat satu movement OUT, saldo 0, status OUT, dan waktu muat tetap waktu kejadian.
- Pengujian terintegrasi backend mencakup partial berdus dan tanpa dus, timbang sisa, validasi dua desimal kg, FIFO/reservasi, hak akses, waktu muat melewati akhir bulan, dan invoice dari riwayat stok.

**Hasil akhir backend:** 1.550 kasus ditemukan; 1.532 lulus, 18 dilewati, 0 failure/error, 11.732 assertions. Durasi 10 menit 15,896 detik. Semua kasus yang dilewati adalah pengujian MySQL khusus di bawah. Kegagalan lama ditriase: fixture nama customer berulang diperbaiki; ekspektasi navigasi, drawer, Gate dan form order disesuaikan dengan alur yang sudah disetujui; locale Indonesia ditetapkan dalam phpunit.xml agar pengujian tidak bergantung pada `.env`. Pemeriksaan CSS membaca bundle halaman mandiri dan style label, serta mengecualikan wrapper semantik secara eksplisit. Tidak ada validasi produksi yang dilonggarkan untuk meloloskan tes.

## Yang belum dapat dinyatakan terbukti

1. Launcher pada Windows sebenarnya, driver/model printer, ukuran media, hasil fisik, sensor/kertas habis, dan pemulihan spooler. Pemilik mengonfirmasi Windows; model/koneksi printer belum diketahui.
2. Scanner/PDA fisik, kualitas Wi-Fi di chamber, dan bahan/ketahanan label. Simulasi putus koneksi di browser tidak menggantikan uji lokasi.
3. Kesesuaian presisi/toleransi dengan timbangan gudang. Kode menguji presisi 0,01 kg; kebijakan toleransi operasional belum diberikan.
4. Rekonsiliasi nominal terhadap contoh Excel billing yang disepakati. Pemilik menyatakan contoh Excel belum tersedia; kelulusan fixture billing bukan rekonsiliasi Excel nyata.
5. Delapan belas kasus `StockReservationConcurrencyTest` memerlukan instance MySQL uji khusus pada port nonoperasional. Tidak dijalankan terhadap database produksi dan tidak diganti dengan SQLite sebagai bukti locking konkurensi.

## Penerapan

Perubahan source dan entry aset `inbound-work.js` sudah diterapkan pada checkout live. Dua puluh dua entry manifest lain dan aset lama dipertahankan. Halaman login Supervisor/Forklift dan aset baru merespons HTTP 200; isi aset live cocok dengan hasil build. Tujuh tes regresi khusus (107 assertions) dijalankan ulang dari checkout terpasang memakai database SQLite memori dan cache/view privat, semuanya lulus. Tidak ada migrasi atau transaksi uji pada database produksi. Launcher belum dijalankan pada komputer Windows gudang.
