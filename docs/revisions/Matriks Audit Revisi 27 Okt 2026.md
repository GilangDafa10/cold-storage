# Matriks Audit Revisi 27 Okt 2026

Acuan: chat client termasuk klarifikasi Ryan terbaru → keputusan revisi yang disetujui/didelegasikan pengguna → spek WMS v1.8. Bukti live adalah snapshot audit sebelumnya pada 27 Oktober, belum implementasi flow baru.

Audit navigasi/akses dilakukan pada Supervisor, Admin, Forklift dan Gate di server live. Form, layanan dan skema juga diperiksa. Pemeriksaan ini tidak menjalankan simpan transaksi, alokasi, pick, gate-out, generate invoice atau cetak fisik. Temuan dari kode diberi referensi K; hasil baca live diberi L.

## Flow besar yang dituju

1. Inbound admin: customer + SKU → scan cage → gross/tare/net + dus opsional + lot + lokasi saran (boleh ganti) → simpan → label berlokasi otomatis tercetak → lanjut cage di layar sama.
2. Putaway forklift: taruh sesuai label → scan cage → OK. Lokasi label menjadi default; hanya jika berbeda pilih lokasi aktual + alasan. STORED dan okupansi peta baru sah setelah konfirmasi.
3. Outbound admin: customer + barang + jumlah/satuan → simpan → FIFO, reservasi dan tugas otomatis. Tanpa tab/langkah Generate Pick List.
4. Forklift: ambil cage sesuai tugas/lokasi → satu scan di loading dock saat dimuat. Salah cage ditolak. Penuh langsung final bila valid; partial isi aktual pada layar sama lalu finalisasi tanpa scan lagi.
5. Kerja | Data tetap untuk Admin/SPV. Gate hanya Pantauan Keluar baca saja; tidak mengonfirmasi scan atau menghambat transaksi.

## Keputusan operasional yang ditetapkan pengguna

- Gate/Security: satu layar kiriman siap dimuat/sudah keluar; lihat order/cage, jumlah/satuan, kendaraan bila ada, operator/waktu. Tanpa ubah data, scan, approval atau akses tarif/invoice.
- Partial berdus: isi dus aktual + gross sisa dari timbang ulang; net sisa = gross sisa − tare; kg keluar = net sebelum − net sisa. Penuh memakai semua saldo cage tanpa timbang sisa.
- Partial tanpa dus: isi kg aktual keluar; kg sisa = saldo sebelum − aktual keluar. Dus tetap kosong. Semua validasi dan finalisasi berlangsung pada layar scan yang sama.
- Sisa tetap cage/lot/tanggal masuk asal. Catat pengeluaran, waktu aktual dan movement satu kali; retry/offline tidak menggandakan event. Histori pick/gate-out lama dipertahankan.
- Izin Tambah customer/SKU aktif untuk Supervisor dan akun Admin utama yang ditunjuk, dikelola Supervisor. Admin lain hanya memilih. Izin berlaku juga pada Master Data dan endpoint, tanpa role baru.
- Wajib cari sebelum quick add. Normalisasi kapital/spasi/titik membantu mengenali PT Sumber Boga vs PT. Sumber Boga; duplikat pasti dicegah, hasil mirip diperiksa, tidak otomatis digabung. SKU dicek per customer.
- Simpan inbound lebih dahulu, lalu kirim cetak otomatis ke printer label terkonfigurasi. Jika gagal, status cetak dan tombol Ulangi tampil tanpa simpan ulang penerimaan.

Snapshot sebelum–sesudah audit terdahulu cocok pada 15 tabel bisnis; pembaruan ini hanya dokumen. Belum ada uji simpan/scan/cetak fisik untuk flow baru.

Dokumen utama: [Revisi 27 Okt 2026.pdf](Revisi%2027%20Okt%202026.pdf) (17 halaman); flow, input/output, prioritas, dependensi dan kriteria uji diselaraskan.

## Prioritas dan gap

| ID | Prioritas | Area | Status sekarang | Bukti |
|---|---|---|---|---|
| M01 | MERAH | Stok tanpa dus | Belum sesuai | K01, K02, K03, DB01 |
| M02 | MERAH | Inbound satu rangkaian | Parsial | L01, K01, K04 |
| M03 | MERAH | Tambah customer / SKU | Belum sesuai | L01, L07, K01, K04, K05 |
| M04 | MERAH | Outbound otomatis | Parsial | L02, K02, K06 |
| M05 | MERAH | Cetak langsung setelah input | Parsial | K04, K06, K07 |
| O01 | ORANGE | Kerja / Data | Belum sesuai | L01, L02, K04, K06 |
| O02 | ORANGE | Pindahkan fungsi Cage | Belum sesuai | L03, L04, L07, K08 |
| O03 | ORANGE | Lokasi 2D kontekstual | Parsial | L04, L08, K01, K09 |
| O04 | ORANGE | Role dan akses Home | Parsial | L07, L08, L09, K10 |
| O05 | ORANGE | Data wajib & kesiapan tarif | Perlu perincian | K01, K04, K05, K11 |
| Y01 | KUNING | Invoice lebih ringkas | Parsial; fondasi tersedia | L06, K11, B01 |
| Y02 | KUNING | Laporan & konsistensi UI | Parsial; fondasi tersedia | L05, K03, K09, K12 |

## M01 — Stok tanpa dus (MERAH)

- Acuan: C03, D03, S §7–8
- Sekarang: Dus wajib di form dan NOT NULL di tabel inti. FIFO kg/ton masih dikonversi menjadi dus.
- Hasil yang dituju: Berat menjadi dasar stok tanpa dus; jumlah dus boleh kosong, bukan 0.
- Perubahan: Perbarui skema, validasi, reservasi, FIFO, partial pick, movement, laporan dan billing terkait.
- Selesai bila: Barang tanpa dus bisa masuk, dialokasikan kg, diambil sebagian, gate-out dan dilacak tanpa dus fiktif.
- Bukti: K01, K02, K03, DB01

## M02 — Inbound satu rangkaian (MERAH)

- Acuan: C01, C06–C07, D01, S §5–6
- Sekarang: Order dan data cage tersedia; tambah cage berada di drawer edit. Tahap putaway menjadi tab sendiri.
- Hasil yang dituju: Customer + SKU → scan cage/berat → lokasi rencana → simpan/label otomatis → scan cage + OK putaway.
- Perubahan: Gabungkan input order + cage dalam Kerja. Simpan progres dan lanjut cage berikutnya dengan customer tetap.
- Selesai bila: Label berlokasi tercetak; lanjut cage di layar sama. Cage tampil pada peta sebagai tersimpan hanya setelah konfirmasi forklift.
- Bukti: L01, K01, K04

## M03 — Tambah customer / SKU (MERAH)

- Acuan: C02, C05, C10, D02, D09
- Sekarang: Master Pelanggan/Produk sudah ada. Select di inbound belum menyediakan create option.
- Hasil yang dituju: Cari wajib → tambah bila belum ada. Izin khusus Admin utama/Supervisor; draft tetap dan master baru terpilih.
- Perubahan: Quick add + cari/cek duplikat nama/kode; izin per akun berlaku di form dan Master. SKU unik per customer.
- Selesai bila: Customer/SKU baru dapat dipakai pada penerimaan yang sama tanpa meninggalkan Kerja.
- Bukti: L01, L07, K01, K04, K05

## M04 — Outbound otomatis (MERAH)

- Acuan: C01, C08–C09, D01, D10–D11, S §7
- Sekarang: Order, FIFO, scan pick dan gate sudah ada; alokasi masih langkah Generate di Pick List.
- Hasil yang dituju: Simpan order → FIFO/tugas otomatis → forklift ambil → satu scan di loading dock mencatat keluar.
- Perubahan: Otomatiskan alokasi; gabungkan pick+keluar dalam satu konfirmasi forklift; partial di layar sama; Gate pantau saja.
- Selesai bila: Tanpa Generate Pick List atau scan Gate kedua; scan salah ditolak; finalisasi valid mencatat aktual, waktu keluar dan movement sekali.
- Bukti: L02, K02, K06

## M05 — Cetak langsung setelah input (MERAH)

- Acuan: C04, C06, D04, S §5,7,11
- Sekarang: Cetak Tanda Terima, Surat Jalan dan barcode aset tersedia sebagai tindakan terpisah di kode.
- Hasil yang dituju: Simpan inbound → label berlokasi otomatis dicetak; dokumen lain tersedia Preview/Cetak/PDF.
- Perubahan: Kirim label sesudah simpan ke printer terkonfigurasi; status gagal/ulang jelas. Dokumen terkait tersedia di Kerja.
- Selesai bila: Label langsung tercetak di workstation siap; gagal cetak tidak menghapus penerimaan. Reprint tak menggandakan transaksi/barcode.
- Bukti: K04, K06, K07

## O01 — Kerja | Data (ORANGE)

- Acuan: D01
- Sekarang: Inbound 2 tab tahap; outbound 4 tab tahap. Detail utama masih drawer.
- Hasil yang dituju: Masing-masing tepat 2 tab utama: tindakan di Kerja, catatan lengkap di tabel Data.
- Perubahan: Satukan tahapan sebagai progres/status; Data punya filter, kolom, ekspor dan tautan Lanjut ke Kerja.
- Selesai bila: Data menampilkan draft/proses/selesai; SKU/cage/berat/lokasi tidak hanya tersembunyi di drawer.
- Bukti: L01, L02, K04, K06

## O02 — Pindahkan fungsi Cage (ORANGE)

- Acuan: D06, S §4.3b,8,11
- Sekarang: Menu Cage masih ada. Warehouse berisi Peta Kamar dan Pindah Lokasi.
- Hasil yang dituju: Aset → Master; stok aktif → Warehouse; riwayat → Inbound/Outbound/Laporan.
- Perubahan: Migrasikan tabel stok, koreksi yang diizinkan, hapus PENDING, cetak ulang dan tautan lama; lalu hilangkan menu.
- Selesai bila: Seluruh fungsi sah tetap tersedia; aset dan siklus isi lama tidak hilang saat sidebar Cage dilepas.
- Bukti: L03, L04, L07, K08

## O03 — Lokasi 2D kontekstual (ORANGE)

- Acuan: C01, C06–C07, D05, S §5–6
- Sekarang: Warehouse 2D/3D ada; mobile memiliki peta 2D. Picker 2D di form penerimaan belum terbukti tersedia.
- Hasil yang dituju: Lokasi rencana dari label menjadi default; putaway cukup scan cage + OK. Pilih 2D hanya jika berubah.
- Perubahan: Simpan lokasi tujuan label; konfirmasi ulang kapasitas/status di PDA. Peta mengikuti aktual, bukan rencana.
- Selesai bila: Lokasi penuh/blocked ditolak; saran berbeda dari aktual butuh alasan; seluruh tampilan konsisten.
- Bukti: L04, L08, K01, K09

## O04 — Role dan akses Home (ORANGE)

- Acuan: C06–C10, D07, D09–D10, S §3
- Sekarang: Portal/task mobile ada. URL Home masih membuka shell backoffice kosong (HTTP 200) bagi Forklift/Gate; resource bisnis yang dicek 403.
- Hasil yang dituju: Admin/SPV satu UI; forklift kerja fisik; Gate satu layar pantauan keluar, tanpa scan atau hak ubah.
- Perubahan: Arahkan portal sesuai tugas; cabut konfirmasi keluar Gate; izin quick add khusus akun; validasi di server.
- Selesai bila: Gate tidak jadi tahap wajib; akun tanpa izin tak bisa menambah master lewat URL/action. Operator tetap di layar perannya.
- Bukti: L07, L08, L09, K10

## O05 — Data wajib & kesiapan tarif (ORANGE)

- Acuan: C02–C10, D02–D04, D11, S §4–5,9
- Sekarang: Lot wajib; tare/gross dan SKU owner divalidasi. Customer baru belum otomatis punya tarif storage.
- Hasil yang dituju: Lot, berat aktual, owner dan tarif terlacak. Partial dus timbang sisa; partial tanpa dus input kg aktual.
- Perubahan: Tentukan kode otomatis/default, tampilkan detail bila relevan dan penanda tarif belum siap; jangan membuat tarif diam-diam.
- Selesai bila: Tidak ada lot/berat/dus fiktif; penerimaan operasional tidak membuat invoice tampak siap bila tarif belum ada.
- Bukti: K01, K04, K05, K11

## Y01 — Invoice lebih ringkas (KUNING)

- Acuan: D08, S §9
- Sekarang: Daftar, Pratinjau, Rincian Tagihan dan filter sudah ada; generate draft berbasis preview ada di kode.
- Hasil yang dituju: Pilih customer/periode → preview → draft → tinjau/terbit sesuai role → cetak.
- Perubahan: Perjelas jalur tindakan dan akses rincian; sesuaikan data kg tanpa mengubah aturan tarif/otorisasi.
- Selesai bila: Rumus, periode, lock invoice, anti-dobel dan gate-out aktual tetap; bandingkan hasil dengan acuan billing.
- Bukti: L06, K11, B01

## Y02 — Laporan & konsistensi UI (KUNING)

- Acuan: D08, S §8
- Sekarang: Stok, inbound/outbound, aging, okupansi, movement dan piutang ada dengan tabel/filter.
- Hasil yang dituju: Pilih laporan → filter → tabel → ekspor/cetak; kosong dus ditampilkan “—”, satuan konsisten.
- Perubahan: Selaraskan kolom kg/dus/reservasi dan status; samakan istilah serta akses dokumen/mobile.
- Selesai bila: Angka stok, movement, 2D/3D dan laporan cocok; ekspor mempertahankan satuan dan nilai kosong.
- Bukti: L05, K03, K09, K12

## Referensi

- **C01**: Chat client: inbound/outbound singkat, PT/berat/dus/lokasi, tanpa langkah pick list manual; 3D disukai.
- **C02**: Chat client: tambah customer dan SKU langsung dari pilihan inbound, tanpa halaman master lain.
- **C03**: Chat client: jumlah dus tidak wajib karena ada barang tanpa dus.
- **C04**: Chat client: input barang, asal, berat lalu langsung cetak agar cepat.
- **C05**: Chat client: main admin menambah customer dan SKU.
- **C06**: Klarifikasi Ryan: admin inbound satu layar; customer/SKU, scan cage, tare otomatis, dus opsional, lokasi saran boleh diganti; simpan langsung label berlokasi lalu lanjut cage.
- **C07**: Klarifikasi Ryan: driver berarti Operator Forklift; putaway sesuai label, scan cage lalu OK; pilih lokasi lain hanya bila berbeda.
- **C08**: Klarifikasi Ryan: admin outbound customer/barang/jumlah lalu simpan; FIFO otomatis, tanpa tab Pick List admin.
- **C09**: Klarifikasi Ryan: forklift satu scan di loading dock menggabungkan ambil+keluar; cage salah ditolak; partial isi aktual di layar sama; tanpa dus pakai kg.
- **C10**: Klarifikasi Ryan: tambah customer/SKU hanya admin utama; wajib cari dahulu untuk mencegah duplikat.
- **D09**: Keputusan desain yang didelegasikan pengguna: izin Tambah customer/SKU untuk Supervisor dan akun Admin utama yang ditunjuk; Admin lain pilih master saja; tanpa role kelima.
- **D10**: Keputusan desain yang didelegasikan pengguna: Gate/Security tetap role mobile, satu layar pantauan baca saja; pemeriksaan fisik tidak menjadi scan/approval sistem kedua.
- **D11**: Keputusan desain yang didelegasikan pengguna: partial dus input dus aktual + gross sisa timbang ulang; partial tanpa dus input kg keluar, sisa dihitung; finalisasi dalam scan loading dock yang sama.
- **D01**: PDF revisi sebelumnya hlm.1–4: Kerja | Data, satu alur, tabel lengkap, hindari drawer.
- **D02**: PDF revisi sebelumnya hlm.2,6: tambah langsung dan peran Admin/SPV.
- **D03**: PDF revisi sebelumnya hlm.5: berat wajib, dus opsional tanpa toggle kemasan.
- **D04**: PDF revisi sebelumnya hlm.5: cetak satu rangkaian; barcode aset permanen.
- **D05**: PDF revisi sebelumnya hlm.7–8: 3D di Warehouse; 2D untuk transaksi, satu sumber stok.
- **D06**: PDF revisi sebelumnya hlm.11–12: hilangkan sidebar Cage setelah fungsi dipindah.
- **D07**: PDF revisi sebelumnya hlm.6: UI Admin/SPV sama, forklift/gate fokus task mobile.
- **D08**: PDF revisi sebelumnya hlm.9–10: invoice/laporan disederhanakan tanpa aturan bisnis baru.
- **S**: Spek_Cold_Storage_WMS_v1.pdf: isi v1.8, 17 September 2026, 16 halaman.
- **B01**: Baseline implementasi yang terdokumentasi: RULES.md (revisi 19 dan 26 Oktober); dipakai menandai perubahan sesudah spek, bukan mengganti hierarki client.
- **L01**: Audit sebelum klarifikasi Ryan: Admin/SPV /cold-storage/admin/inbound-orders; live-initial.json, live-verified.json, live-final-detail.json.
- **L02**: Live Admin + SPV: /cold-storage/admin/outbound-orders dan /pick-list.
- **L03**: Live Admin + SPV: /cold-storage/admin/cages (lihat URL tepat di live-initial.json).
- **L04**: Live Admin + SPV: /cold-storage/admin/room-map.
- **L05**: Live Admin + SPV: /cold-storage/admin/stock-by-location-report; tipe laporan lain tampak di navigasi.
- **L06**: Live Admin + SPV: /cold-storage/admin/invoices dan /invoice-charges.
- **L07**: Live Admin + SPV: Master Data, Pengaturan/Users; produk dan aset juga dibuka langsung.
- **L08**: Live Forklift: portal, tugas, putaway, move, peta; Gate: scan-gate-out, viewport awal 390×844.
- **L09**: Live Forklift/Gate: GET Home 200; inbound, customer, invoice, tarif, settings masing-masing 403.
- **K01**: app/Filament/Support/InboundCageForm.php; app/Services/CreateInboundCage.php.
- **K02**: app/Services/FifoService.php; app/Services/PartialPickService.php.
- **K03**: Skema live cages/picks/stock_movements via query read-only; db-before.json dan db-after.json.
- **DB01**: Kolom cages.jumlah_dus_awal/sisa, picks.dus_rencana, stock_movements.dus masih NOT NULL integer.
- **K04**: InboundOrderResource.php; Pages/ListInboundOrders.php; resources/views/filament/inbound/edit-cage-list.blade.php.
- **K05**: CustomerResource.php dan ProductResource.php; select customer/SKU inbound belum punya createOptionForm.
- **K06**: OutboundOrderResource.php; Pages/CreateOutboundOrder.php; app/Filament/Pages/PickList.php.
- **K07**: Aksi receipt/delivery-note dan CageAssetResource/Pages/ListCageAssets.php.
- **K08**: CageResource.php, CageManagementService.php, CageAssetResource.php, warehouse-tabs.blade.php.
- **K09**: LocationSuggestionService.php, ScanPutaway.php, RoomMap.php, resources/js/pda-room-map.js.
- **K10**: app/UserRole.php; app/Models/User.php; app/Filament/Pages/Dashboard.php; policy resource.
- **K11**: InvoiceResource.php; Pages/ListInvoices.php; RincianTagihan.php; RULES.md bagian billing/akses.
- **K12**: LaporanStockByLocation.php dan halaman laporan; export/print perlu regresi hasil aktual.
