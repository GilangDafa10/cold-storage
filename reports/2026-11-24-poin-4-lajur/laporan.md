# Poin 4 · Kiriman SKU yang sama lewat 7 hari

**24 November 2026 · Rilis `f3f77b5`**

Inbound mempertahankan lajur yang sesuai hingga selisih tanggal masuk tepat 7 hari. Saat rentang tanggal terlama hingga terbaru dalam satu lajur melewati 7 hari, kiriman diarahkan ke lajur lain. Perhitungan mencakup stok fisik dan cage yang sudah memesan petak.

## Temuan dan perbaikan

- Draft yang dibuka kembali pada hari ke-8 masih menampilkan tujuan hari sebelumnya. Sekarang tujuan dan pratinjau label diperbarui bersamaan.
- Jika isi lajur berubah saat Admin mengisi form, **Simpan & Cetak** menampilkan alasan dan tujuan baru. Admin bisa memeriksanya sebelum menyimpan kembali. Jika semua lajur tidak tersedia, tujuan dikosongkan dan penerimaan belum tercatat.
- Saran tujuan melewati petak belakang bila akses depannya terkunci untuk peletakan PDA offline. Pilihan SKU dari browser juga dikenali dengan benar pada batas tepat 7 hari.

## Hasil uji

| Pemeriksaan | Hasil |
| --- | --- |
| Layar Inbound di Chrome | Pada data QA yang sama, tanggal masuk 17 dan 24 November masih bisa memakai **5-A02**. Pada 25 November, kedua petak lajur lama terkunci dan **5-A04** menjadi tujuan. |
| Simpan & Cetak di Chrome | Dua skenario sesudah deploy lulus pada kode dan aset rilis dengan SQLite QA terpisah. Pada form yang masih terbuka, klik pertama meminta Admin memeriksa tujuan baru. Klik kedua menyimpan satu penerimaan untuk P00219. Kedua salinan label di browser mencantumkan **5-A04**. Cage lama P00211 tetap di **5-A02**. |
| Rekomendasi di PostgreSQL produksi | Dengan stok tertua 21 November, simulasi tanggal 28 November tetap memakai **1-A11**. Untuk 29 November, saran kiriman baru dan perhitungan ulang rencana lama sama-sama memberi **5-A27**. Kedua tujuan terpilih lolos validasi. Seluruh pemeriksaan memakai transaksi baca-saja. |
| Tes otomatis | Seluruh 61 tes Inbound dan alur lajur lulus (544 asersi). Dari keseluruhan 128 tes PHP yang dijalankan, 127 lulus. Satu tes lama terkait teks penolakan rak juga gagal pada versi sebelum perbaikan. Rak tetap ditolak. |
| Deploy | 208 tes frontend lulus, 149 templat Blade lolos pemeriksaan, serta health dan login merespons HTTP 200. |

## Screenshot

![Draft hari ke-8 memakai tujuan baru 5-A04](02-draf-delapan-hari.png)

[Draft sebelum perbaikan](00-sebelum-draf-kedaluwarsa.png) · [Tujuan pada selisih 7 hari](01-inbound-tujuh-hari.png) · [Label dengan tujuan baru](03-label-lajur-baru.png) · [Data uji Chrome](hasil-chrome.json)
