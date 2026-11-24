# Poin 6 · Dahulukan cage yang paling dekat kedaluwarsa

**25 November 2026 · Rilis `9a9cf80`**

Saat Admin membuat order satu dus dalam mode FIFO harian, sistem sebelumnya memilih **P06001** yang masuk lebih dulu dan tanggal kedaluwarsanya kosong. Ada dua cage lain yang bisa diambil untuk SKU yang sama.

| Cage uji | Tanggal masuk | Kedaluwarsa |
| --- | --- | --- |
| P06001 | 18 November | Kosong |
| P06002 | 20 November | 20 Desember |
| **P06003** | 24 November | **28 November** |

Sekarang order baru memakai stok layak dengan tanggal kedaluwarsa terdekat terlebih dahulu. Cage tanpa tanggal mendapat giliran setelah stok bertanggal. Jika tanggalnya sama atau semuanya kosong, sistem memakai aturan FIFO pelanggan atau SKU dan memeriksa akses ke cage.

## Hasil uji

- **Admin dan PDA.** Setelah deploy, order satu dus memilih **P06003**. PDA menerima scan cage yang sama dan mencatatnya di transit. Chrome memakai kode dan aset rilis dengan data QA terpisah. Hasilnya nol galat JavaScript dan nol mutasi stok keluar.
- **Batas tanggal.** Cage yang kedaluwarsa hari ini masih bisa dipilih. Cage yang sudah lewat tanggal dikeluarkan dari alokasi.
- **Order dus, kg, dan ton.** Jika satu cage kurang, sistem mengambil sisanya dari cage dengan tanggal terdekat berikutnya. Tes juga mencakup stok yang sudah dipesan, lokasi terhalang, dan pengecualian manual oleh Supervisor.
- **Cage yang wajib diambil.** Saat tanggal sama, pengaman untuk cage yang terlalu lama tertimbun tetap berlaku. Jika cage wajib sudah dipesan, hitung ulang order mempertahankannya meskipun datang stok baru yang lebih dekat kedaluwarsa.
- **Regresi.** 289 tes lulus dengan 1.682 asersi.
- **Produksi.** Lima rencana pengambilan pada stok nyata memiliki pilihan tanggal yang bisa dibandingkan. Kelimanya menempatkan tanggal terdekat lebih dulu. Pemeriksaan PostgreSQL berjalan dalam transaksi baca-saja.
- **Deploy.** 208 tes frontend dan 149 pemeriksaan templat Blade lulus. Health dan login WMS merespons HTTP 200.

## Screenshot

![Admin mendapat cage P06003 untuk order satu dus](01-alokasi-admin.png)

[Sebelum perbaikan](00-sebelum-alokasi.png) · [Tanggal kedaluwarsa pada detail cage](02-kedaluwarsa-cage.png) · [Scan PDA](03-scan-pda.png) · [Data uji sebelum](sebelum.json) · [Data uji sesudah](pascarilis.json)
