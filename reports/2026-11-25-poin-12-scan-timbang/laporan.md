# Poin 12 · Scan cage untuk timbang sebagian

**25 November 2026 · Rilis `1c6852c`**

Sebelumnya, scan cage **P00912** yang sedang menunggu timbang 8 dus ditolak di Inbound karena cage masih terisi. Sekarang Admin cukup memindai label. Jendela **Timbang sisa cage** langsung menampilkan cage dan jumlah yang harus diambil. Admin mengisi berat sisa di halaman yang sama.

## Hasil uji

| Alur | Hasil |
| --- | --- |
| Scan dari Inbound | Jendela terbuka dengan **P00912** dan **8 dus**. Draf penerimaan **P00913**, termasuk berat **212 kg**, tetap tersimpan saat scan dilakukan dengan kolom berat aktif. |
| Scan dari Home | Nomor penerimaan **R00000001** pada label membuka tugas P00912 yang sama. |
| Kirim hasil timbang | Dari stok awal 40 dus, timbang dengan berat kotor sisa 340 kg menyisakan **32 dus / 320 kg neto**. Pemindaian ulang sesudah timbang tidak membuka tugas atau mencatat pengambilan kedua. |
| Cage biasa dan label lama | Cage kosong bisa dipakai untuk Inbound. Uji aplikasi juga memastikan label penerimaan yang sudah ditutup tidak membuka tugas milik penerimaan berikutnya. Jika satu cage punya dua tugas aktif, Admin diminta memilih tugas di Outbound. |

Screenshot diambil di Chrome menggunakan kode dan aset rilis aktif, dengan akun dan stok QA terpisah. Scan disimulasikan sebagai ketukan keyboard diikuti Enter. Scanner fisik di meja timbang belum diuji.

Di produksi, pemeriksaan baca-saja mencocokkan keempat kode label dari dua cage yang sedang menunggu ke tugas yang benar. **P00255** menunggu **8 dus** dan **P00298** menunggu **20 kg**.

Setelah alur konfirmasi muat yang sudah aktif digabungkan, **64 tes aplikasi** lulus dengan **537 asersi**. Saat deploy, **210 tes frontend** dan **150 pemeriksaan Blade** lulus. Health dan login WMS merespons HTTP 200.

## Screenshot

![Scan dari Inbound membuka jendela timbang dengan cage dan 8 dus terisi](01-scan-dari-inbound.png)

[Sebelum revisi](00-sebelum-scan-inbound.png) · [Scan dari Home](02-scan-dari-home.png) · [Setelah timbang](03-timbang-tersimpan.png) · [Data uji Chrome](hasil-chrome.json)
