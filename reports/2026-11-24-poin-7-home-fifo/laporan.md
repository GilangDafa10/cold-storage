# Poin 7 · Peringatan cage tertimbun lama di Home Supervisor

**Revisi 24 November 2026 · Rilis 25 November 2026**

Sebelum perbaikan, Home Supervisor menampilkan 0 kasus meski cage P00211 sudah tertimbun 31 hari di petak 5-A01. Setelah perbaikan, **Home → Perlu perhatian** menampilkan satu peringatan per cage. Supervisor bisa melihat kode, petak, dan lama tertimbun, lalu membuka detail cage lewat tombol panah.

## Hasil uji Chrome setelah deploy

Pengujian menggunakan kode dan aset rilis dengan stok QA terpisah. P00211 berada di bawah P00225 di petak 5-A01.

| Skenario | Hasil |
| --- | --- |
| Tepat 30 hari, batas 30 | Belum ada peringatan. |
| Hari ke-31, batas 30 | Supervisor melihat **Cage tertimbun lama · P00211 · 5-A01 · 31 hari**. Panah membuka detail P00211. |
| Batas dinaikkan ke 31, lalu dikembalikan ke 30 | Peringatan hilang saat tepat di batas dan muncul kembali saat umur tertimbun melewatinya. |
| Home Admin pada hari ke-31 | Ada 0 peringatan cage tertimbun. |
| P00225 dipindahkan dari atas P00211 ke petak 5-A03 | Peringatan P00211 hilang saat Home dimuat ulang. |

## Pemeriksaan produksi

Rilis `1ba6178` aktif dengan batas **30 hari**. Saat diperiksa pada 25 November, ada **7 cage tertimbun** dengan tanggal yang diketahui. Semuanya masih dalam batas. Pada simulasi waktu baca-saja di PostgreSQL produksi, Home Supervisor menampilkan cage di **1-E01** tepat saat usianya mencapai **31 hari**. Pada hari ke-30, cage tersebut belum muncul. Pengujian ini mempertahankan jam, pengaturan, dan stok operasional gudang.

Sebanyak **121 tes Home dan FIFO lulus** dengan 647 asersi, termasuk hitungan per cage, daftar beberapa halaman dan tumpukan lama tanpa nomor level. Saat deploy, 208 tes frontend dan 149 pemeriksaan Blade lulus. Halaman login dan health WMS merespons HTTP 200.

## Screenshot pengujian

![Home Supervisor menampilkan peringatan 31 hari untuk P00211 di 5-A01](02-home-31-hari.png)

[Home pada hari ke-30](01-home-30-hari.png) · [Detail P00211](03-detail-cage.png) · [Home setelah bongkar](04-home-setelah-bongkar.png) · [Hasil Chrome](hasil-chrome.json)
