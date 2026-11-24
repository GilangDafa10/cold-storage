# Poin 11 · Nomor order otomatis di Konfirmasi muat

**25 November 2026 · Rilis `b7eac5b`**

Sebelumnya, saat Admin membuka **Konfirmasi muat** untuk pengambilan sebagian yang sudah ditimbang, nomor order hanya muncul di petunjuk. Kolomnya kosong. Sekarang aplikasi mengisi kolom itu dari order milik tugas yang dipilih. Admin memeriksa nomornya dan menekan **Kirim** setelah barang dimuat.

## Hasil uji

Chrome menggunakan kode dan aset produksi dengan data QA terpisah.

| Alur | Hasil |
| --- | --- |
| Outbound → Proses | Nomor **OUT-261125-0001** langsung terisi. Admin menekan Kirim tanpa mengetik. Pemuatan tercatat dan saldo sisa tetap 32 dus. |
| Outbound → Daftar Transaksi → Proses tugas | Setelah Admin menutup panel order pertama dan membuka order kedua, kolom berisi **OUT-261125-0002**. Kirim berhasil dan saldo sisa tetap 37 dus. |
| Buka konfirmasi cage utuh | Kolom **Scan cage** masih kosong dan wajib diisi dengan barcode cage. |
| Nomor salah atau tugas milik order lain | Pengujian aplikasi memastikan konfirmasi ditolak. Membuka ulang tugas mengisi kembali nomor order yang benar. |

Kedua order sebagian masing-masing mencatat satu pergerakan keluar. Chrome mencatat nol galat JavaScript. Sebanyak **77 tes aplikasi** lulus dengan **513 asersi**. Saat deploy, **208 tes frontend** dan **149 pemeriksaan Blade** lulus. Health dan halaman login WMS merespons HTTP 200.

## Screenshot pascadeploy

![Nomor order langsung terisi saat konfirmasi muat](01-nomor-order-otomatis.png)

[Sebelum perbaikan](00-sebelum-nomor-kosong.png) · [Pemuatan tercatat](02-pemuatan-tercatat.png) · [Order kedua di Daftar Transaksi](03-nomor-order-dari-daftar.png) · [Scan cage utuh](04-cage-utuh-scan.png) · [Data uji Chrome](hasil-chrome.json)
