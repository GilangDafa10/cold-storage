# Poin 5 · Pengaman FIFO untuk cage tertimbun

**Revisi 24 November 2026 · Rilis 25 November 2026 · `b0af7d8`**

Sebelum revisi, Pengaturan belum memiliki batas umur tertimbun. Pada order uji satu dus, sistem memilih cage atas walaupun cage bawah yang lebih tua telah tertutup selama 31 hari.

Supervisor kini dapat mengubah **Batas umur tertimbun** di **Pengaturan → Operasional**. Nilai awalnya **30 hari**. Sistem menghitung hari kalender sejak cage mulai tertutup dalam tumpukan saat ini. Dalam kelompok FIFO/FEFO yang sama, tepat pada batasnya sistem masih boleh memilih cage yang mudah dijangkau. Setelah batas terlampaui, cage tertua yang memenuhi syarat wajib didahulukan. Cage berstatus Hold, rusak, kedaluwarsa, dan jumlah yang telah dipesan untuk order lain tetap mengikuti aturan kelayakan stok.

## Hasil uji

| Pemeriksaan | Hasil |
| --- | --- |
| Pengaturan | Pada data QA, Supervisor menyimpan 40 hari, memuat ulang, lalu mengembalikan nilainya ke 30. |
| Outbound pada hari ke-30 | Untuk permintaan 1 dus pada kelompok yang sama, sistem memilih cage **P00225** di level 2. |
| Outbound pada hari ke-31 | Sistem memilih **P00211** di level 1. PDA Kamar menampilkan langkah memindahkan P00225 ke **5-A03** sebelum mengambil P00211. Setelah penghalang dipindahkan lewat UI, server menerima scan P00211 dan mencatatnya di transit untuk ditimbang Admin. |
| Perlindungan alokasi | Sesudah penghalang dipindahkan, hitung ulang pick list dan edit jumlah order tetap memakai cage wajib. Supervisor juga tidak dapat menggantinya selama cage masih memenuhi syarat. |
| Regresi | 267/267 tes lulus dengan 1.576 asersi, mencakup FIFO dus dan kg/ton, reservasi, perubahan order, Pengaturan, pilih cage, PDA, dan konfirmasi keluar. |
| Produksi | Nilai aktif 30 hari. Saat diperiksa, ada 7 cage tertutup dan semuanya masih di bawah atau tepat pada batas. Simulasi waktu baca-saja pada stok petak **1-E01** menunjukkan cage bawah belum wajib pada hari ke-30 dan menjadi pilihan pertama pada hari ke-31. |
| Rilis | Backup pra-migrasi dan uji maju-mundur kedua migrasi pada salinan privat PostgreSQL berhasil. Sebanyak 208 tes frontend dan 149 pemeriksaan templat Blade lulus. Health dan login merespons HTTP 200. |

Chrome menjalankan kode dan aset rilis dengan stok QA terpisah. Uji pengambilan memakai order satu dus untuk pelanggan dan SKU yang sama. Jika order membutuhkan cage atas dan bawah sekaligus, operator bisa membawa cage atas ke transit lewat tugasnya sendiri, lalu mengambil cage bawah. Uji alur ini mencatat tepat 80 dus keluar untuk dua pick masing-masing 40 dus.

## Screenshot setelah deploy

![Pengaturan Operasional dengan batas umur tertimbun 30 hari](01-pengaturan-30-hari.png)

![PDA pada hari ke-31 menampilkan urutan bongkar lalu ambil cage tertua](03-pda-bongkar-hari-31.png)

[PDA tepat 30 hari](02-pda-tepat-30-hari.png) · [PDA setelah bongkar dan scan](04-pda-scan-setelah-bongkar.png) · [Hasil Chrome](hasil-chrome.json)
