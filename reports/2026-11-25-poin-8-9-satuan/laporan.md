# Poin 8 dan 9 · Satuan SKU dari inbound sampai outbound

**Revisi 24 November 2026 · Diuji 25 November 2026**

Sebelum revisi, Admin bisa mengganti satuan baris outbound. Di inbound, SKU dus juga bisa disimpan tanpa jumlah dus. Chrome mereproduksi penerimaan tersebut dengan data uji.

## Aturan yang berlaku

- **Inbound.** Untuk SKU dus, Admin harus mengisi jumlah dus dengan bilangan bulat minimal 1. Jika jumlahnya tidak valid, form mempertahankan isian dan penerimaan belum tercatat. SKU kg dapat diterima berdasarkan berat saja.
- **SKU sementara.** Jika penerimaan belum mencatat dus, Admin mengisi jumlah aktual saat melengkapi SKU menjadi SKU dus. Jumlah itu tercatat pada cage dan mutasi penerimaan yang sama.
- **Outbound.** Satuan setiap baris mengikuti master SKU dan terkunci. Server memeriksa kembali satuan saat order disimpan. Master kg dapat dipesan dalam kg. Order terdahulu tetap menyimpan satuan transaksi aslinya.

## Uji Chrome pascadeploy

Chrome menggunakan kode dan aset yang aktif di server dengan transaksi QA di database terpisah.

| Skenario | Hasil |
| --- | --- |
| SKU dus, jumlah dikosongkan atau diisi 0 | Penerimaan ditolak. Jumlah cage dan mutasi tetap 0. |
| SKU dus, jumlah 10 | Cage tersimpan dengan 10 dus. |
| SKU kg, jumlah dus kosong | Cage tersimpan dengan berat bersih 100 kg dan kolom dus kosong. |
| Satu order dengan kedua SKU | Satuan terkunci pada setiap baris. Order tersimpan dengan 3 dus dan 6,5 kg serta dua tugas pengambilan. |

## Produksi dan regresi

Rilis gabungan `5c653b5` aktif pada 25 November. Pemeriksaan baca-saja di PostgreSQL menemukan 36 SKU dus dan 2 SKU kg. Validator pada kode produksi menolak jumlah kosong, 0, dan 1,5 untuk SKU dus, menerima 12 dus, serta mengizinkan jumlah dus kosong untuk SKU kg.

**Catatan stok lama.** Cage **P00297** di petak **1-E07** masih tersimpan dengan SKU dus. Penerimaan lamanya belum mencatat jumlah dus. Perlu hitung fisik untuk mengetahui jumlah aktual sebelum koreksi.

Sebanyak 130/130 tes outbound dan 118/119 tes inbound lulus. Satu tes lama mengharapkan pesan “Penyimpanan rak ditunda”, sedangkan aplikasi menolak lokasi rak dengan pesan “Lokasi tujuan penuh, diblokir, atau belum dipetakan.” Hasil yang sama terkonfirmasi pada versi sebelum revisi satuan. Saat deploy, 208 tes frontend dan 149 pemeriksaan Blade lulus. Health dan login WMS merespons HTTP 200.

## Screenshot pascadeploy

![Inbound meminta jumlah dus untuk SKU dus](01-dus-wajib.png)

![Outbound mengunci satuan dua baris sesuai master SKU](03-outbound-satuan-sku.png)

[Sebelum perbaikan](00-sebelum-dus-kosong.png) · [Penerimaan SKU kg](02-inbound-kg-tersimpan.png) · [Order tersimpan](04-order-tersimpan.png) · [Hasil Chrome](hasil-chrome.json)
