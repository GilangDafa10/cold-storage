# Poin 8 · Satuan outbound mengikuti master SKU

**25 November 2026 · Rilis `cbe9680`**

Sebelumnya Admin bisa memilih kg untuk SKU dus. Sekarang satuan di Outbound terisi dari **Master Data → Produk → Satuan SKU** dan terkunci pada setiap baris. SKU dus keluar per dus, SKU kg keluar per kg. Satuan ton yang sudah didukung juga mengikuti master.

## Hasil uji

| Skenario | Hasil |
| --- | --- |
| Pilih SKU dus lalu ganti ke SKU kg | Satuan ikut berubah dan tetap terkunci. Jumlah sebelumnya dikosongkan. |
| Simpan satu order dengan dua SKU | Order QA tersimpan dengan 6,5 kg dan 3 dus pada dua baris terpisah. Sistem membuat dua tugas pengambilan. |
| Master berubah saat form terbuka | Simpan ditolak dengan pesan pada baris terkait. Order dan reservasi belum terbentuk. |
| Buka order dan draf lama | Koreksi tujuan mempertahankan satuan historis. Saat draf dipulihkan atau order disalin, perubahan satuan meminta pengisian ulang jumlah. |
| Kirim satuan yang berbeda dari master | Server menolak. SKU sementara dan SKU tanpa satuan yang dikenali juga belum bisa dipakai untuk permintaan baru. |

Chrome memakai kode dan aset rilis dengan database QA terpisah untuk pengujian simpan. PostgreSQL produksi diperiksa dalam transaksi baca-saja. Master aktif berisi 36 SKU dus, 2 SKU kg, dan 2 SKU sementara. Empat baris order lama memiliki satuan berbeda dari master sekarang dan tetap memakai satuan historisnya.

**Tes otomatis.** Sebanyak 169 tes alur terkait lulus di SQLite dan 40 tes lulus di PostgreSQL terisolasi. Setelah penggabungan dengan rilis surat jalan, 10 tes satuan dan dokumen pengiriman lulus. Tes khusus skenario outbound pada data contoh juga lulus. Satu tes data contoh gudang yang lebih luas gagal pada versi sebelum dan sesudah revisi karena tiga tanggal masuk di satu lajur melebihi rentang tujuh hari.

**Deploy.** 208 tes frontend dan 149 pemeriksaan Blade lulus. Health dan halaman login WMS sama-sama merespons HTTP 200.

## Screenshot

![Order QA dengan dua SKU, masing-masing terkunci pada kg dan dus](03-dua-satuan.png)

[Sebelum perbaikan](00-sebelum.png) · [SKU dus](01-sku-dus.png) · [SKU kg](02-sku-kg.png) · [Master produk](04-master-produk.png) · [Hasil uji Chrome](hasil-browser.json)
