# Poin 2 · Isi satu lajur

Sebelum perbaikan, halaman Pindah Lokasi mengizinkan P00219 masuk ke lajur yang rentang tanggal masuknya 8 hari. Sekarang semua petak dan antrean peletakan dalam satu lajur harus memiliki pelanggan dan SKU yang sama. Selisih tanggal masuk paling awal dan paling akhir maksimal 7 hari.

## Hasil pengujian

| Pemeriksaan | Hasil |
| --- | --- |
| Alur Inbound, peletakan PDA, pindah lokasi dan pengembalian cage pada SQLite | 173/173 tes lulus, 1.295 asersi. Jika isi lajur berubah sebelum Admin menekan Simpan, aplikasi memeriksa ulang tujuan dan membatalkan transaksi yang tidak cocok. |
| Aturan lajur pada PostgreSQL 16 dan MySQL 8 | Masing-masing 26/26 tes lulus, 143 asersi. Batas tepat 7 hari diterima dari kedua arah. Lajur lama dengan rentang lebih dari 7 hari menolak cage tambahan meskipun tanggalnya di tengah rentang. |
| Dua pelanggan memesan satu lajur di MySQL 8 | Dua koneksi diuji. Tampilan lama masih menawarkan A01, tetapi pemeriksaan saat simpan membaca reservasi baru pelanggan lain di A02 dan menolak pencampuran. |
| Halaman Pindah Lokasi di Chrome | 2/2 skenario lulus. Dengan data QA pelanggan dan SKU yang sama, P00219 bertanggal 9 November ditolak oleh lajur berisi cage 1 November. Lajur berisi cage 2 November menerima P00219, dan riwayat mencatat tepat satu perpindahan. |

## Hasil setelah deploy

Rilis `17d53d8` aktif pada 24 November 2026. Pemeriksaan health dan login mendapat HTTP 200. Semua 208 tes frontend dan kompilasi 149 template Blade lulus.

Pada PostgreSQL produksi, transaksi baca-saja memeriksa lajur yang berisi stok di petak **1-A11**. Untuk pelanggan dan SKU yang sama, sistem menerima selisih tepat 7 hari dan menolak 8 hari. Mengganti pelanggan atau SKU juga membuat tujuan ditolak.

Saat diperiksa, master lokasi produksi memuat A01 pada beberapa kamar dan belum memuat A02 di blok A. Pengujian dua petak menggunakan data QA 5-A01/5-A02. Chrome menjalankan kode dan aset dari rilis aktif dan kedua skenario lulus.

## Screenshot Chrome setelah deploy

**Selisih 8 hari.** Kedua petak pada lajur 5-A01 dan 5-A02 tidak bisa dipilih.

![Lajur dengan selisih 8 hari ditolak](pascarilis/01-lajur-delapan-hari-ditolak.png)

**Selisih tepat 7 hari.** Cage berhasil dipindahkan ke 5-A03.

![Riwayat perpindahan pada batas 7 hari](pascarilis/02-lajur-tujuh-hari-berhasil.png)

[Hasil browser sebelum deploy](hasil-browser.json) · [Hasil browser sesudah deploy](pascarilis/pascarilis.json)
