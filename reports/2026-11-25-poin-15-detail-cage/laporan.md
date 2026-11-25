# Poin 15 · Status dan lokasi di Detail Cage

**25 November 2026 · Rilis `eae5de1`**

Sebelum revisi, halaman detail P00255 menampilkan **Tersimpan** dan **Lokasi belum tersedia**. Forklift sudah mengambil cage dari **1-A01** untuk permintaan **8 dus**. Saldo masih **40 dus** dan tugas menunggu timbang Admin.

Detail Cage kini menampilkan tahap pekerjaan dan lokasi saat itu. Daftar Warehouse, halaman detail, dan panel detail Admin maupun Forklift memakai penanda transit dan antrean timbang yang sama.

## Hasil uji

Pada pemeriksaan baca-saja pukul 07.36 WIB setelah deploy, detail **P00255 di produksi** menampilkan **Menunggu timbang Admin** dan **Area transit**. Saldo tercatat 40 dus.

Chrome memakai kode dan aset rilis dengan data QA terpisah. Dalam simulasi, cage uji kembali ke petak **5-B01**.

| Kejadian di QA | Tampilan Detail Cage | Saldo dan pergerakan |
| --- | --- | --- |
| Forklift mengambil cage untuk pesanan 8 dari 40 dus | Menunggu timbang Admin · Area transit | 40 dus, belum ada pergerakan keluar |
| Forklift mengambil cage utuh | Di transit · Area transit | Pesanan utuh tidak masuk antrean timbang |
| Admin selesai menimbang sisa | Menunggu peletakan kembali · Area transit | 32 dus, satu pergerakan keluar |
| Forklift menempatkan sisa kembali di petak | Sebagian Diambil · 5-B01 | Tetap 32 dus dan satu pergerakan keluar |

Pengujian juga mencakup cage yang menunggu peletakan awal, stok tersimpan yang belum memiliki lokasi, dan cage yang sudah keluar. **84 tes** lulus di SQLite dengan **1.090 asersi** dan **41 tes** lulus di PostgreSQL dengan **431 asersi**.

Saat deploy, 210 tes frontend dan 150 pemeriksaan Blade lulus. Health dan login WMS merespons HTTP 200.

## Screenshot

![Detail cage yang sedang menunggu timbang dan berada di area transit](01-menunggu-timbang.png)

[Sebelum perbaikan](00-sebelum-status.png) · [Cage utuh di transit](03-transit-cage-utuh.png) · [Sisa menunggu kembali](04-menunggu-kembali.png) · [Sesudah kembali ke petak](05-kembali-ke-petak.png) · [Data uji Chrome](hasil-chrome.json)
