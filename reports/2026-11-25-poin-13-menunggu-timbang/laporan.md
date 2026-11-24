# Poin 13 · Antrean Menunggu timbang

**25 November 2026 · Rilis `f362e6f`**

Sebelumnya, halaman **Outbound → Proses** tidak menampilkan tugas timbang dari order lain. Sekarang daftar **Menunggu timbang** muncul di atas formulir saat ada cage parsial yang sudah disiapkan Forklift Kamar. Tugas yang paling lama menunggu tampil lebih dulu.

Tombol **Timbang** membuka jendela untuk cage pada baris tersebut. Kode cage dan jumlah rencana sudah terisi. Setelah Admin menekan **Kirim**, baris itu hilang. Draf order yang sedang diketik tetap tersimpan.

## Hasil uji

- **Chrome setelah deploy.** Pada data QA, Admin memilih baris kedua, P13002 untuk 3 dus. Setelah disimpan, hanya P13001 untuk 8 dus yang tersisa. Setelah kedua cage ditimbang, daftar hilang, tujuan pengiriman pada draf tetap terisi, dan cage utuh P13003 tetap berisi 40 dus.
- **Layar ponsel.** Pada lebar 390 px, tugas baru P13004 muncul sendiri dalam 14,43 detik setelah disiapkan Forklift Kamar. Tombol **Timbang** terlihat penuh dan halaman tidak bergeser ke samping.
- **Regresi.** 88 tes lulus dengan 1.015 asersi. Cakupannya meliputi stok dus dan kg, label sisa, pemuatan, serta dua Admin yang membuka tugas yang sama. Percobaan ulang memberi pemberitahuan dan stok hanya berkurang sekali.
- **Produksi.** Saat diperiksa, PostgreSQL mencatat dua tugas menunggu timbang. Daftar baru memuat dua tugas yang sama. Pemeriksaan ini hanya membaca data.
- **Deploy.** 208 tes frontend dan 149 pemeriksaan templat Blade lulus. Health dan login WMS merespons HTTP 200.

## Screenshot

![Antrean dua cage di atas formulir Outbound](01-daftar-menunggu.png)

[Sebelum perbaikan](00-sebelum-daftar.png) · [Jendela timbang baris kedua](02-timbang-baris-terpilih.png) · [Satu cage tersisa](03-satu-cage-tersisa.png) · [Antrean habis](04-antrean-habis.png) · [Tampilan ponsel](05-antrean-ponsel.png)

[Data uji sebelum](sebelum.json) · [Data uji sesudah](pascarilis.json)
