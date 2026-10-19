# Kent Design System — Silverline + Outfit

Status: arah visual dipilih pengguna pada 15 Oktober 2026; diintegrasikan ke panel Laravel/Filament live pada 16 Oktober 2026, mengikuti prototipe publik versi 14.
Pilihan: Silverline / Outfit + Inter / comfortable.

## Arah

Silver menjadi latar utama, hijau menjadi penunjuk tindakan. Permukaan yang ringan dan angka tabular membantu membaca data dengan cepat.

Identitas bersumber dari logo PT Kent Coldstorage Jakarta. Hijau dominan #034431 dan silver #ABB4B4 diambil dari gambar; shade, tint, serta warna semantik adalah turunan antarmuka. Jangan ubah proporsi atau warna logo. Letakkan logo asli pada bidang putih dengan clear space minimal 16 px.

## Warna

| Token | HEX | Fungsi |
|---|---|---|
| Brand | #07513D | Tombol utama dan pilihan aktif |
| Brand hover | #034431 | Hover tombol utama |
| On brand | #FFFFFF | Teks tombol |
| Brand tint | #DCEAE5 | Latar pilihan |
| Canvas | #E9EDEF | Latar workspace |
| Surface | #FAFBFC | Kartu dan tabel |
| Raised | #F1F4F5 | Panel sekunder |
| Text | #203735 | Isi dan judul utama |
| Text secondary | #4B6260 | Deskripsi pendukung |
| Text muted | #607674 | Metadata |
| Border | #DEE5E7 | Pemisah |
| Success | #236746 / #E1EEE6 | Selesai, tersimpan |
| Warning | #7D591A / #F7EFD9 | Perlu perhatian |
| Danger | #A83C3C / #F7E8E8 | Gagal, destruktif |
| Info | #315E7A / #E3EDF4 | Informasi dan progres |

## Tipografi

Heading: Outfit, weight 600. Body/UI: Inter, weight 400–600. Data/kode: JetBrains Mono, weight 400–500, tabular numerals. Font Latin variable di-host lokal pada aplikasi (`resources/fonts/kent`, beserta lisensi OFL), dibundel Vite; tidak ada request font eksternal pada panel.

| Peran | Ukuran / line-height / weight |
|---|---|
| Display | 44 / 52 · 600 |
| H1 · Judul halaman | 32 / 40 · 600 |
| H2 · Judul bagian | 28 / 36 · 600 |
| H3 · Judul kartu | 22 / 30 · 600 |
| H4 · Subheading | 18 / 26 · 600 |
| Body · Teks utama | 16 / 24 · 400 |
| Small · Pendukung | 14 / 20 · 400 |
| Label · Form & navigasi | 14 / 20 · 500 |
| Eyebrow · Kategori | 12 / 18 · 600 |
| Mono · Kode & angka | 13 / 20 · 400 |

Gunakan satu H1 per halaman; subheading mengikuti struktur isi. Tracking heading -0.03em, teks isi normal. Usulan format Indonesia: 2.400,50 kg; Rp18.750.000; 15 Oktober 2026; −18,4 °C. Format aplikasi existing harus ditinjau sebelum migrasi.

## Fondasi

Spacing: 4, 8, 12, 16, 24, 32, 48, 64 px.
Radius: kontrol 18 px, kartu 22 px, modal 26 px, pill 999 px.
Padding kartu 24–28 px; gap kontrol 8–12 px; gap bagian 32–48 px. Kartu rounded terasa melayang dengan bayangan lembut; input dan tombol semi-pill; textarea rounded 18 px; border default sangat halus. Focus dan error tetap jelas.
Kontrol: 44 px; baris data: 56 px.
Target sentuh pada alur scan minimal 44 × 44 px.
Icon outline 16/20/24 px, stroke 1.5–2 px.
Motion 150–220 ms ease-out; hormati prefers-reduced-motion.

## Pola komponen

- Primary: satu tindakan utama per area. Secondary untuk filter/cancel; ghost untuk navigasi ringan.
- Disabled berbeda secara visual dan tidak interaktif. Focus ring 2 px dengan offset 3 px.
- Field selalu memiliki label. Tanda required harus disertai validasi. Error dekat field, terhubung melalui aria-describedby dan aria-invalid.
- Status selalu memiliki teks/ikon; jangan bergantung pada warna saja.
- Tabel: judul kolom lugas, angka rata kanan, metadata sekunder, kode mono, selectable row berlabel.
- Empty state: jelaskan kondisi dan beri tindakan selanjutnya.
- Dialog: title dan label aksesibel, focus trap, Escape untuk tutup, kembalikan fokus ke pemicu.
- Sidebar: expanded dan rail; preferensi lokal diingat; mobile memakai drawer.
- Mobile: stack kolom, tabel scroll horizontal, navigasi dapat diakses, kontrol tetap nyaman.

## Kontras terhitung

Teks primary/button: 9.32:1. Teks utama/surface: 12.22:1. Muted/surface: 4.67:1. Ini perhitungan pasangan warna, bukan audit aksesibilitas menyeluruh. Target body text >=4.5:1.

## Header utama

Pilihan: Workspace Terstruktur. Baris atas berisi tombol sidebar, pencarian global, notifikasi, dan profil. Baris berikutnya menampilkan breadcrumb, judul halaman, deskripsi, serta satu aksi utama. Home memakai filter Hari Ini, 7 Hari, 30 Hari, dan 1 Tahun; default 7 Hari. Logo asli ditampilkan utuh pada bidang putih, dengan ukuran yang terbaca.

## Handoff

Gunakan `resources/css/wms/tokens.css` sebagai sumber token runtime panel dan `resources/css/wms/silverline.css` untuk pola komponen. Spesimen `.kent-ui` tetap tersedia di `design-system/style.css`. Integrasi server memakai komponen Filament asli untuk tabel, form, pencarian, role, dan aksi; jangan mengubah aturan bisnis saat memperbarui tema.

## Acuan tersimpan

Pilihan disepakati dari prototipe publik: https://kent-coldstorage-concept.jessica-24-15.chatgpt.site/?theme=silverline&font=outfit#design-system

- Pedoman utama: `DESIGN_SYSTEM.md`.
- CSS tetap: `design-system/style.css`, berlingkup `.kent-ui`.
- Dokumen `DESIGN.md` mencatat UI yang telah diimplementasikan sebelumnya. Arah visual untuk implementasi berikutnya mengikuti dokumen ini.
- Tahap ini menyimpan keputusan desain; stylesheet server dimuat melalui `resources/css/wms/admin.css`.

## Implementasi server — 16 Oktober 2026

- Runtime tokens: `resources/css/wms/tokens.css`; tema panel: `resources/css/wms/silverline.css`; font: `resources/css/wms/fonts.css`. Entry Vite tetap tunggal tanpa Tailwind kedua. `design-system/style.css` tetap acuan spesimen desain.
- Sidebar berisi satu tautan per modul, dari navigasi Filament yang sudah disaring sesuai role. Tujuan tambahan Master Data/Outbound/Pengaturan tersedia melalui tab modul. Satu kontrol sidebar di dekat pencarian; logo asli bukan tombol collapse.
- Garis Minimal untuk navigasi antarhalaman; tab status menyatu dengan permukaan tabel. Label status mengikuti nilai aplikasi yang asli, bukan status fiktif pada prototipe.
- Laporan tetap tabel langsung; pencarian/filter/kolom/ekspor/pagination, aksi invoice, scan, dan form tetap komponen aplikasi. Dashboard mempertahankan delapan KPI, jenis grafik, daftar perhatian, dan dua tabel asli.
- Deployment ini tidak memerlukan migrasi atau perubahan data bisnis.

## Penyelarasan layout utama v14 — 16 Oktober 2026

Sidebar desktop expanded 240 px, logo 112 px, kategori Operasional dan Pengelolaan mengikuti hak akses, serta Pengaturan di footer. Mode ringkas mengalokasikan 120 px untuk panel mengambang selebar 94 px dengan label di bawah ikon; transisi lebar 220 ms mengikuti konten dan dinonaktifkan pada reduced motion. Mobile mempertahankan drawer native 240 px.

Topbar desktop dimulai 28 px dari atas dan tepi konten; pencarian global maksimal 480 px, petunjuk Ctrl K/⌘ K, indikator sesi aktif, notifikasi dan avatar. Breadcrumb, heading Outfit 32/40, deskripsi dan aksi berada di baris berikutnya. Home menampilkan filter periode, Analisis stok dan Buat inbound berdasarkan izin. Mobile menyusun filter dan aksi ke baris berikutnya.

Pencarian, dialog, menu akun dan navigasi Livewire tetap native. Shortcut pencarian bertahan sesudah navigasi SPA dan menghormati dialog aktif. Autofokus scanner tidak mengambil fokus dari kontrol lain yang sedang digunakan. Angka contoh dan klaim kesehatan operasional dari prototipe tidak disalin ke aplikasi.

## Detail baris tabel — 16 Oktober 2026

Klik sel/baris membuka drawer kanan maksimal 512 px, memakai sudut kiri membulat dan sisi kanan tegak. Header/footer tetap terlihat, isi dapat digulir. Detail mempertahankan format dan izin data; tombol tindakan baris ada pada footer. Tindakan massal dan ekspor tetap pada toolbar. Data baca saja tidak mendapat tombol perubahan. Konfirmasi/policy aksi operasional dipertahankan. Enter/Space dan Escape didukung; tautan/input dalam baris tidak dialihkan. Tabel HTML pada alur scan/pratinjau menggunakan detail teks yang sudah tampil, tanpa mengubah proses scan.

## Sidebar acuan Site v14 — 16 Oktober 2026

Sidebar terbuka 240 px, padding 24/12/16/14 px, logo asli dalam bidang putih 110 px (radius 22 px), baris menu 46 px dengan teks 14 px dan ikon outline 20 px. Home memakai grid; Operasional dan Pengelolaan memakai label kategori. Menu aktif menggunakan brand tint.

Sidebar ciut berupa rail melayang selebar 94 px di dalam kolom 120 px: offset 14 px di kiri/atas/bawah dan gutter kanan 12 px, radius 26 px, logo 60 px, baris menu 64 px, serta label 11/16 px di bawah ikon. Pengaturan tetap di footer bila diizinkan oleh role; data contoh/badge prototipe tidak disalin sebagai data live. Satu tombol di dekat pencarian mengontrol sidebar; HP tetap memakai drawer native dan mendukung Escape.

## Scan operasional — Antrean & Detail

Pilihan pengguna: konsep 2, Antrean & Detail. Konfirmasi Peletakan, Konfirmasi Pengambilan, dan Konfirmasi Keluar Gudang memakai komponen `scan-workbench`: satu permukaan rounded 22 px, antrean berlatar Raised di kiri (36%) dan area proses di kanan (64%). Langkah aktif melekat pada judul proses, tanpa baris stepper terpisah. Antrean pengambilan/gate-out tetap tabel dengan metadata digabung per cage agar seluruh informasi muat; riwayat sesi dan drawer detail dipertahankan.

Pada viewport di bawah 1100 px, antrean menjadi bagian yang dapat dibuka-tutup di atas form, tertutup secara default agar scanner segera terlihat. Input mono 20 px, tombol Lanjut serta target sentuh minimal 44 px; kamera/galeri berada di Cara lain. Klik Lanjut dan Enter memakai fungsi submit scanner yang sama. Validasi stok, izin, HID, decode kamera/galeri, feedback/offline, simpan lokasi sesuai saran, alasan override, pengambilan parsial, dan pencatatan gate-out tetap mengikuti proses server yang sudah ada. Font, warna, header, serta navigasi Garis Minimal mengikuti sistem ini.

## Lokasi lantai dan audit keluar — 19 Oktober 2026

Inbound menyediakan tab Peta Kamar dan Pindah Lokasi. Peta mengikuti baris/kolom fisik, dapat digulir horizontal pada layar kecil, dengan warna kosong/terisi/penuh/blocked. Detail tumpukan memakai drawer kanan yang sama dengan detail tabel. Lokasi lama ditampilkan terpisah sebagai belum dipetakan; kode lama tetap dapat dipindai setelah pemetaan.

Peringatan keluar terlambat dan tinjauan invoice memakai panel amber, maksimal tiga record pada Home. Gate-out menampilkan form tanggal/jam aktual serta alasan untuk Supervisor; waktu input dipisahkan dari waktu kejadian. Tinjauan tagihan menautkan invoice terkait dan mencatat hasil pemeriksaan tanpa mengubah nominalnya otomatis.
