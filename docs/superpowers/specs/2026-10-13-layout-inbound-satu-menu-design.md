# Desain Layout Inbound — Satu Menu, Tiga Tab

Tanggal: 13 Oktober 2026  
Status: Disetujui secara konsep, menunggu tinjauan spesifikasi tertulis

## Tujuan

Merapikan navigasi Inbound menjadi satu item sidebar tanpa mengubah fungsi, validasi, status, permission, route operasional, atau aturan bisnis yang sudah selesai direvisi.

Ketika pengguna membuka **Inbound**, area kerja menampilkan navigasi internal untuk berpindah di antara:

1. **Inbound Order & Penimbangan**;
2. **Konfirmasi Peletakan**;
3. **Daftar Cage**.

Setiap pilihan membuka konten halaman yang sudah ada. Penggabungan ini adalah penggabungan navigasi dan layout, bukan penggabungan ketiga proses menjadi satu komponen besar.

## Pendekatan yang dipilih

### Dipilih: halaman tetap terpisah dengan tab bersama

`InboundOrderResource`, `ScanPutaway`, dan `CageResource` tetap menjadi pemilik logika dan kontennya masing-masing. Satu komponen Blade `inbound-tabs` menghubungkan ketiganya menggunakan URL resmi Filament.

Pendekatan ini dipilih karena:

- tidak memindahkan atau menduplikasi logika bisnis;
- tidak mengubah state Livewire pada halaman scan;
- filter, pencarian, aksi tabel, form, dan permission lama tetap bekerja;
- URL lama tetap dapat dibuka langsung;
- risiko regresi jauh lebih rendah daripada membuat satu komponen Livewire besar.

### Tidak dipilih: satu komponen Livewire berisi seluruh fitur

Pendekatan ini dapat mengganti konten tanpa navigasi halaman, tetapi mengharuskan tabel resource, form order, relation manager, dan alur scan hidup dalam satu state. Risiko konflik state, permission, serta regresinya tidak sebanding dengan manfaat visualnya.

### Tidak dipilih: menyematkan halaman dengan iframe atau pemuatan HTML dinamis

Pendekatan ini mengurangi perubahan kode awal, tetapi menghasilkan navigasi ganda, masalah tinggi konten, fokus scanner, aksesibilitas, dan riwayat browser. Karena itu tidak digunakan.

## Struktur navigasi

Sidebar hanya menampilkan satu item pada grup Inbound:

```text
Inbound
└── Inbound
```

Item lama berikut disembunyikan dari sidebar, tetapi route dan class-nya tidak dihapus:

- `Inbound Order`;
- `Konfirmasi Peletakan`;
- `Daftar Cage`.

Item **Inbound** baru menjadi induk visual dan tetap tersorot aktif ketika pengguna berada pada:

- daftar, buat, atau edit Inbound Order;
- Konfirmasi Peletakan;
- daftar atau detail Cage.

URL sidebar diarahkan berdasarkan role:

- Admin/Supervisor menuju daftar Inbound Order;
- Forklift Driver menuju Konfirmasi Peletakan.

Dengan demikian, penyederhanaan sidebar tidak memperluas permission dan tidak menghilangkan pintu masuk driver forklift.

## Navigasi tab

Komponen `inbound-tabs` menggunakan tab Filament yang konsisten dengan modul Laporan dan Invoice.

Untuk Admin/Supervisor, tab yang tampil:

```text
[ Inbound Order & Penimbangan ] [ Konfirmasi Peletakan ] [ Daftar Cage ]
```

Untuk Forklift Driver, hanya tab **Konfirmasi Peletakan** yang ditampilkan karena dua halaman lain tetap tidak boleh diakses.

Tab aktif mengikuti halaman yang sedang dibuka. Tautan menggunakan navigasi Filament agar perpindahan terasa sebagai pergantian konten dalam satu area kerja, sementara URL tetap dapat disalin, dimuat ulang, dan digunakan oleh tombol kembali browser.

## Penempatan tab

Tab ditampilkan pada bagian paling atas konten di:

- halaman daftar Inbound Order;
- halaman Konfirmasi Peletakan;
- halaman Daftar Cage.

Halaman create/edit Inbound Order dan detail Cage tetap mempertahankan layout operasionalnya. Item sidebar **Inbound** tetap aktif pada halaman turunan tersebut, sehingga konteks modul tidak hilang. Pengguna kembali ke halaman daftar untuk berpindah tab.

## Batas perubahan

Perubahan hanya mencakup:

- registrasi satu item sidebar Inbound;
- menyembunyikan tiga item lama dari sidebar;
- komponen tab Inbound bersama;
- wrapper view untuk dua halaman resource list;
- penyisipan tab pada view Konfirmasi Peletakan;
- active state dan responsivitas tab;
- test struktur sidebar, active state, akses role, dan render tab.

Perubahan tidak mencakup:

- database atau migration;
- field, query, filter, action, atau tabel bisnis;
- proses tambah cage dan penimbangan;
- proses scan/konfirmasi peletakan;
- lifecycle Cage;
- FIFO, Pick List, Outbound, billing, atau laporan;
- perubahan URL lama.

## Responsivitas dan aksesibilitas

- Tab dapat digulir horizontal pada layar sempit tanpa memotong label.
- State aktif tidak hanya dibedakan dengan warna, tetapi juga atribut aktif komponen Filament.
- Label tab menggunakan istilah operasional yang sudah disepakati.
- Fokus keyboard dan perilaku tautan mengikuti komponen Filament.
- Tidak ada form scan yang dipindahkan ke halaman admin lain.

## Pengujian

### Struktur sidebar

- grup Inbound hanya mempunyai satu item bernama `Inbound`;
- total item sidebar berkurang dua, dari 19 menjadi 17;
- item Inbound aktif pada seluruh route ketiga area;
- tiga route lama tetap dapat dibuka langsung.

### Tab

- Admin/Supervisor melihat tiga tab;
- Forklift Driver hanya melihat Konfirmasi Peletakan;
- tab aktif sesuai halaman;
- setiap tab menunjuk ke URL lama yang benar;
- daftar Inbound Order, Konfirmasi Peletakan, dan Daftar Cage tetap merender konten sebelumnya.

### Regresi

- test Inbound Order dan Tambah Cage tetap lulus;
- test Scan Putaway tetap lulus;
- test Cage Resource tetap lulus;
- test role access tetap lulus;
- tidak ada dead Tailwind class baru.

## Kriteria penerimaan

Revisi dianggap selesai apabila sidebar hanya memiliki satu item Inbound, Admin/Supervisor dapat berpindah di antara tiga konten melalui tab internal, Forklift Driver tetap dapat langsung bekerja pada Konfirmasi Peletakan tanpa memperoleh akses tambahan, dan seluruh fungsi lama tetap memberikan hasil yang sama.
