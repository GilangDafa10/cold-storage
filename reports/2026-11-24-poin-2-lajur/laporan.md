# Poin 2 · Isi satu lajur

Sebelum perbaikan, halaman Pindah Lokasi mengizinkan P00219 masuk ke lajur yang rentang tanggal masuknya 8 hari. Sekarang semua petak dan antrean peletakan dalam satu lajur harus memiliki pelanggan dan SKU yang sama. Selisih tanggal masuk paling awal dan paling akhir maksimal 7 hari.

## Hasil pengujian

| Pemeriksaan | Hasil |
| --- | --- |
| Alur Inbound, peletakan PDA, pindah lokasi dan pengembalian cage pada SQLite | 173/173 tes lulus, 1.295 asersi. Jika isi lajur berubah sebelum Admin menekan Simpan, aplikasi memeriksa ulang tujuan dan membatalkan transaksi yang tidak cocok. |
| Aturan lajur pada PostgreSQL 16 dan MySQL 8 | Masing-masing 26/26 tes lulus, 143 asersi. Batas tepat 7 hari diterima dari kedua arah. Lajur lama dengan rentang lebih dari 7 hari menolak cage tambahan meskipun tanggalnya di tengah rentang. |
| Dua pelanggan memesan satu lajur di MySQL 8 | Dua koneksi diuji. Tampilan lama masih menawarkan A01, tetapi pemeriksaan saat simpan membaca reservasi baru pelanggan lain di A02 dan menolak pencampuran. |
| Halaman Pindah Lokasi di Chrome | 2/2 skenario lulus. Dengan data QA pelanggan dan SKU yang sama, P00219 bertanggal 9 November ditolak oleh lajur berisi cage 1 November. Lajur berisi cage 2 November menerima P00219, dan riwayat mencatat tepat satu perpindahan. |

## Screenshot pengujian Chrome

**Selisih 8 hari.** Kedua petak pada lajur 5-A01 dan 5-A02 tidak bisa dipilih.

![Lajur dengan selisih 8 hari ditolak](01-lajur-delapan-hari-ditolak.png)

**Selisih tepat 7 hari.** Cage berhasil dipindahkan ke 5-A03.

![Riwayat perpindahan pada batas 7 hari](02-lajur-tujuh-hari-berhasil.png)

[Detail hasil browser](hasil-browser.json)
