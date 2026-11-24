# Poin 14 · Konfirmasi muat setelah timbang

**25 November 2026**

Sebelumnya, **Kirim** menyimpan hasil timbang dan menutup jendela. Untuk mencatat pemuatan, Admin harus membuka order dan memilih **Konfirmasi muat**. [Sebelum revisi](00-sebelum-sesudah-kirim.png)

Sekarang jendela yang sama menampilkan nomor order, cage, dan jumlah aktual. **Dus sudah naik truk** mencatat pemuatan untuk tugas yang baru ditimbang. Untuk SKU satuan kg, tombolnya **Barang sudah naik truk**. **Nanti** menyimpan hasil timbang dan membiarkan pemuatan menunggu.

## Hasil uji setelah deploy

Chrome menguji rilis `cef38c0` dengan tiga order QA di database terpisah.

- **Langsung muat.** Setelah **Kirim** untuk P14001, jendela menampilkan order yang benar dan 8 dus. Satu klik mencatat pemuatan 8 dus (80 kg). Saldo tetap 32 dus (320 kg), dengan satu pengurangan stok dan satu catatan muat. [Timbang](02-timbang-sebelum-kirim.png) · [Konfirmasi dalam jendela yang sama](03-konfirmasi-di-jendela-timbang.png) · [Hasil muat](04-hasil-muat-order.png)
- **Tunda.** Untuk P14002, Admin memilih **Nanti** setelah menimbang 3 dus. Order tetap menunggu muat dengan saldo 37 dus. Cage utuh P14003 tetap berisi 40 dus. [Hasil setelah memilih Nanti](05-ditunda-menunggu-muat.png)
- **Regresi.** 84 tes PHP lulus, termasuk draf order yang sedang dibuka, pengulangan **Kirim**, dan dua Admin yang mencoba memuat tugas yang sama. Saat deploy, 208 tes frontend dan 149 pemeriksaan Blade lulus. Halaman login dan health WMS merespons HTTP 200.

[Konfirmasi terpisah sebelum revisi](01-sebelum-konfirmasi-terpisah.png) · [Data uji sebelum](sebelum.json) · [Data uji setelah deploy](pascarilis.json)
