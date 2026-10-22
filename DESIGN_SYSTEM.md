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

Mengikuti pengukuran browser Site v14 pada 20 Oktober 2026: judul halaman memakai Outfit 600; judul kartu/bagian dan angka KPI memakai Outfit 500. Body/UI memakai Inter 400–600; label KPI Inter 400. Data/kode memakai JetBrains Mono 400–500, tabular numerals. Font Latin variable di-host lokal pada aplikasi (`resources/fonts/kent`, beserta lisensi OFL), dibundel Vite; tidak ada request font eksternal pada panel.

| Peran | Ukuran / line-height / weight |
|---|---|
| Display | 44 / 52 · 500 |
| H1 · Judul halaman | 32 / 40 · 600 |
| H2 · Judul bagian Home | 24 / 32 · 500 |
| H3 · Judul kartu | 22 / 30 · 500 |
| Angka KPI Home | 28 / 34 · 500 (mobile 26 / 32) |
| Label KPI Home | 13 / 18 · 400 |
| Keterangan KPI Home | 12 / 18 · 400 |
| Body · Teks utama | 16 / 24 · 400 |
| Small · Pendukung | 14 / 20 · 400 |
| Label · Navigasi | 14 / 20 · 500 |
| Label · Form | 12 / 18 · 500 |
| Input · Form desktop | 13 / 20 · 400 |
| Bantuan · Form | 11 / 16 · 400 |
| Eyebrow · Kategori | 12 / 18 · 600 |
| Mono · Kode & angka | 13 / 20 · 400 |

Gunakan satu H1 per halaman; subheading mengikuti struktur isi. Tracking judul halaman -0.03em, judul kartu -0.02em, angka KPI -0.025em, teks isi normal. Angka KPI memakai Text (#203735), label memakai Text secondary (#4B6260), dan keterangan memakai Text muted (#607674). Ikon/badge peringatan tetap mengikuti warna status. Usulan format Indonesia: 2.400,50 kg; Rp18.750.000; 15 Oktober 2026; −18,4 °C. Format aplikasi existing harus ditinjau sebelum migrasi.

## Fondasi

Spacing: 4, 8, 12, 16, 24, 32, 48, 64 px.
Radius: kontrol 18 px, kartu 22 px, modal 26 px, pill 999 px.
Padding kartu 24–28 px; gap kontrol 8–12 px; gap bagian 32–48 px. Pengecualian Home sesuai opsi Grid ringkas yang dipilih 20 Oktober 2026: enam kartu terpisah, padding 16 px (HP 14 px), radius 16 px, gap kartu 12 px, gap isi 8 px dan tinggi minimum 120 px. Sparkline pada kartu dihapus; bar okupansi 48 × 4 px berada di samping keterangannya. Label snapshot diringkas; satuan kg lebih kecil dan nol desimal yang tidak perlu tidak ditampilkan, pecahan hingga dua desimal tetap terbaca. Kartu rounded terasa melayang dengan bayangan lembut; input dan tombol semi-pill; textarea rounded 18 px; border default sangat halus. Focus dan error tetap jelas.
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
- Laporan tetap tabel langsung; pencarian/filter/kolom/ekspor/pagination, aksi invoice, scan, dan form tetap komponen aplikasi. Home mengikuti komposisi yang disetujui 20 Oktober 2026: enam KPI; Aktivitas Gudang di kiri dan ringkasan Okupansi Kapasitas/Status Invoice di kanan; Status Cage di kiri dan Arus Barang di kanan; Perlu Perhatian paling bawah. Grafik tren terpisah, Total Invoice, tabel berat pelanggan dan aktivitas terbaru tidak ditampilkan di Home.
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

Pada viewport di bawah 1100 px, antrean menjadi bagian yang dapat dibuka-tutup di atas form, tertutup secara default agar scanner segera terlihat. Input mono mengikuti standar form ringkas: 13/20 px di desktop, 16/24 px pada HP/perangkat sentuh; tombol Lanjut serta target sentuh minimal 44 px; kamera/galeri berada di Cara lain. Klik Lanjut dan Enter memakai fungsi submit scanner yang sama. Validasi stok, izin, HID, decode kamera/galeri, feedback/offline, simpan lokasi sesuai saran, alasan override, pengambilan parsial, dan pencatatan gate-out tetap mengikuti proses server yang sudah ada. Font, warna, header, serta navigasi Garis Minimal mengikuti sistem ini.

## Lokasi lantai dan audit keluar — 19 Oktober 2026

Inbound menyediakan tab Peta Kamar dan Pindah Lokasi. Peta mengikuti baris/kolom fisik, dapat digulir horizontal pada layar kecil, dengan warna kosong/terisi/penuh/blocked. Detail tumpukan memakai drawer kanan yang sama dengan detail tabel. Lokasi lama ditampilkan terpisah sebagai belum dipetakan; kode lama tetap dapat dipindai setelah pemetaan.

Tinjauan invoice memakai panel amber pada Perlu Perhatian, maksimal tiga record pada Home. Peringatan keluar terlambat mengikuti komposisi Home di bawah. Gate-out menampilkan form tanggal/jam aktual serta alasan untuk Supervisor; waktu input dipisahkan dari waktu kejadian. Tinjauan tagihan menautkan invoice terkait dan mencatat hasil pemeriksaan tanpa mengubah nominalnya otomatis.

### Pop-up notifikasi

Notifikasi memakai dropdown di bawah lonceng (`bottom-end`), lebar maksimal
384 px dan dibatasi viewport pada HP. Sudut 22 px, latar Surface, bayangan
mengambang, tanpa backdrop. Daftar scroll di dalam panel; header, aksi dan
pagination tetap terlihat. Klik luar/Escape/tombol tutup menutup pop-up;
Escape/tombol tutup mengembalikan fokus ke lonceng. Data dan aksi tetap
menggunakan notifikasi database Filament.

## Komposisi Home — 20 Oktober 2026

Enam kartu: cage tersimpan, okupansi, inbound, outbound, berat masuk dan berat keluar. Desktop memakai enam kolom mulai 1280 px, tablet tiga kolom dan HP dua kolom (satu di bawah 360 px). Tepat di bawah enam kartu terdapat kanban Kolom beralas. Dua baris grafik berada setelah kanban: baris operasional dua kolom mulai 1024 px; baris inventory memakai komposisi tiga kolom di desktop sesuai catatan di bawah.

Aktivitas Gudang memakai dua bar jumlah order inbound/outbound dan dua line cage dibuat/pick terkonfirmasi. Satu sumbu jumlah, satuan kejadian dijelaskan pada tooltip; detail putaway mengikuti status cage sekarang menurut tanggal masuk. Arus Barang memakai dua bar kg masuk/keluar dan line selisih kg per bucket, bukan saldo stok. Keduanya mengikuti filter periode.

Status Cage satu-satunya donut di Home; total/count pilihan berada di tengah dan legend vertikal memuat jumlah dan dapat dipilih dengan keyboard. Pemilihan legend menyorot potongan tanpa mengubah penyebut atau proporsi. Okupansi adalah kapasitas slot terbatas yang tidak diblokir; rincian lokasi kosong/sebagian/penuh tersedia pada modul lokasi, dan tidak ditampilkan lagi sebagai accordion di Home. Invoice adalah satu bar bertumpuk berdasarkan jumlah Draft/Terbit/Lunas seluruh periode. Snapshot tidak mengikuti filter tanggal.

Expired dan mendekati expiry tersedia di Perlu Perhatian. Header kolom menunjukkan total database; tautan di bawah dua record memakai format jumlah ditampilkan/total View More →.

Pengambilan yang belum dikonfirmasi keluar gudang tampil sebagai satu baris accordion amber di atas enam kartu, tertutup saat pertama dibuka. Judul menampilkan total database; detail memuat maksimal lima pengambilan tertua dan tautan konfirmasi keluar. Baris hanya terlihat bila ada pengambilan melewati ambang layanan (default 120 menit), diperbarui setiap 60 detik, dan tidak diulang di Perlu Perhatian. Enter/Space membuka atau menutup; Escape menutup dan mengembalikan fokus ke judul.

Kanban Kolom beralas tidak memiliki panel putih luar atau heading tambahan. Urutan: Stok Expired, Cage Hold / Damaged, Mendekati Expiry, Invoice Belum Lunas. Setiap kolom memakai alas netral, jumlah total Outfit pada header, dan kartu Surface yang menaut ke detail asli. Setiap kolom memuat maksimal dua record terbaru tanpa toggle atau teks jumlah di atas kartu. Satu tautan di bawah kartu memakai format 2/total View More → (atau jumlah aktual bila kurang dari dua) dan langsung menuju daftar sesuai kategori. Filter Perlu Perhatian pada daftar cage mengikuti aturan expired/Hold–Damaged/expiry tujuh hari; invoice menuju status Terbit. Grid menyamakan tinggi kolom dan kedua baris kartu, dengan footer sejajar dan isi tetap membungkus pada HP. Desktop empat kolom mulai 1024 px, dua kolom pada 360–1023 px, satu kolom di bawah 360 px; tanpa gulir horizontal. Peringatan peninjauan invoice tetap dipertahankan.

Grafik Home memakai ujung atas bar membulat 9 px dengan dasar rata dan tanpa stroke. Line Aktivitas Gudang dan Arus Barang memakai interpolasi kubik monoton agar melengkung tanpa melewati nilai ekstrem antar-titik; titik data tetap terlihat. Card Home tidak memakai garis pemisah di bawah header; grid pada area grafik tetap dipertahankan.

Baris Aktivitas Gudang–ringkasan memakai dua lebar kolom yang sama. Tumpukan Okupansi Kapasitas dan Status Invoice memiliki dua baris sama tinggi dengan jarak 24 px; pada desktop tinggi gabungannya mengikuti grafik kiri agar tepi atas dan bawah sejajar. Header keduanya mengikuti font dan padding grafik: 24 px desktop, 16 px sisi horizontal pada HP. Accordion rincian lokasi dihapus dari Home.

Baris inventory Home: Status Cage 30%, Arus Barang 50%, Activity 20% mulai 1280 px, dengan gap 24 px dan tinggi card sejajar. Native grid memakai dua kolom pada tablet 768–1279 px dengan Activity membentang penuh di bawahnya; HP ditumpuk sesuai urutan. Status Cage memakai donut ringkas dengan legend vertikal yang menyorot status tanpa mengubah proporsi. Activity menampilkan empat log database terbaru (urut waktu lalu ID), referensi catatan asli dan waktu; detail native membuka petugas serta waktu lengkap, dan tautan bawah menuju Log Aktivitas. Polling 60 detik menjaga data baru, detail yang terbuka dipertahankan selama itemnya masih ada. Marker internal seeder tidak termasuk timeline. Activity adalah snapshot terbaru dan tidak mengikuti filter periode grafik.

Home dimulai dengan filter 7 Hari saat dibuka melalui URL dasarnya. Pilihan periode tidak disimpan di sesi; pilihan aktif tetap dapat diubah selama halaman terbuka dan parameter periode eksplisit pada URL mengikuti perilaku native Filament.

Daftar Inbound Order mempertahankan status tabs yang menyatu dengan tabel: Semua, Perlu ditimbang, Putaway, Selesai. Bubble jumlah pada keempat tab memakai latar hijau lembut #d6e9df dan angka hijau tua #064635, baik aktif maupun tidak aktif (pilihan pengguna, 21 Oktober 2026); bentuk, ukuran dan posisi tab tetap. Toolbar langsung berisi pencarian, tanggal inbound (satu tanggal), Reset; tanpa dropdown status. Teks petunjuk klik baris dan garis pemisah di atas toolbar dihapus; tab memakai status order asli: draft → Perlu ditimbang, proses → Putaway, selesai → Selesai. Filter memakai state/query tabel native dan saling digabung; Reset menghapus search/tanggal, mengaktifkan Semua dan mengembalikan pagination. Baris desktop 44 px, padding isi 8 px, font 13/20; header 10 px. Pada tablet toolbar dua kolom, pada HP satu kolom agar tanggal utuh; tabel tetap dapat digulir horizontal. Drawer detail beserta izin tindakan dipertahankan. Perubahan hanya pada daftar Inbound Order.

Pill kolom Status pada tabel memakai latar yang lebih tegas: warning/Proses amber #ffdfa0 dengan teks #7a4800, gray/Draft abu kehijauan #e0e7e7 dengan teks #415654, success/Selesai hijau #c7e8d5 dengan teks #145c38. Palet mengikuti warna semantik native di kolom status, melalui token --wms-status-*. Ukuran, bentuk pill dan bubble jumlah pada tab tetap. Kontras teks ketiganya minimal 5,92:1.

Tombol tambah pada daftar Inbound berlabel `+ Inbound Order` dan membuka modal tengah ringkas, bukan navigasi ke halaman tambah (pilihan Modal ringkas, 21 Oktober 2026). Pelanggan membentang penuh; field lain dua kolom mulai 640 px dan satu kolom pada HP. Layanan tambahan selalu terbuka, tanpa accordion, dengan Plug In dan Overtime langsung dapat diisi. Desktop memakai lebar maksimal 600 px, input 40 px dengan teks 13/20 px, label 12/18 px dan gap field 14 px. Header memakai judul 22/28 px; radius input 11 px. Pada HP/perangkat sentuh, input tetap 44 px dengan teks 16 px, padding sisi 18 px dan gap 12 px. Header dan footer modal tetap terlihat ketika form digulir; Batal berada sebelum Simpan inbound. Simpan menutup modal dan memperbarui daftar tanpa redirect; validasi, nomor otomatis dan log aktivitas tetap melalui backend aplikasi.

Header kolom pada tabel Inbound Order memakai latar Selected yang sama dengan menu Inbound aktif di sidebar, judul hijau brand dengan bobot 600 yang diratakan ke tengah, dan garis horizontal tipis 1 px di atas serta bawah header. Header tetap rapat 10/14 px; gaya tabel modul lain tidak diubah.

Isi kolom daftar Inbound Order rata tengah melalui alignment native Filament, kecuali Pelanggan tetap rata kiri. Judul seluruh kolom tetap rata tengah.

Footer pagination Inbound Order mengikuti konsep Nomor ringan: dropdown jumlah baris berbentuk kotak di kiri tanpa teks /halaman, diikuti rentang hasil (angka awal–akhir tebal) dan total, lalu nomor halaman rata kanan. Nomor halaman tanpa bingkai kelompok atau garis vertikal; halaman aktif memakai Selected. Halaman pertama/terakhir dan tetangga halaman aktif tetap dapat diakses, dengan elipsis untuk jarak yang dilewati. Dropdown, angka dan jumlah hasil mengikuti paginator database native; pada HP navigasi membungkus ke baris berikutnya bila perlu, target sentuh 44 px. Daftar modul lain mempertahankan pagination sebelumnya.

## Standar form seluruh aplikasi — 21 Oktober 2026

### Drawer Inbound — Kartu lembut (pilihan pengguna, 21 Oktober 2026)

Detail Inbound memakai drawer melayang 620 px dengan header/footer sticky, label 12/18 px,
nilai 13/20 px, dan gap 12 px. Ringkasan order selalu terbuka tanpa panel tambahan.
Pengiriman dan dokumen, Layanan tambahan, Cage dalam order, serta Catatan waktu
menjadi kartu native Filament yang bisa dibuka-tutup masing-masing, awalnya
tertutup. Kartu bersudut 13 px, header sekitar 60 px, ikon 32 px beralas Selected;
header yang terbuka mendapat latar hijau lembut. Tidak memakai deskripsi baris
kedua pada kartu tertutup. Pada HP drawer memenuhi lebar layar dan tombol bawah
memiliki tinggi minimal 44 px. Detail, edit, penimbangan, detail cage serta
pratinjau dokumen dalam alur Inbound memakai jarak 16 px dari atas/kanan/bawah
di desktop, 8 px pada HP. Keempat sudut membulat (22 px desktop, 18 px HP)
dengan bayangan lembut; tinggi mengikuti 100dvh dikurangi dua kali jarak tepi.
Lebar juga menyisakan jarak di kiri pada layar kecil. Area isi dapat digulir
dan header/footer tetap berada di dalam bingkai melayang.

Ubah membuka form dalam drawer bertumpuk pada daftar yang sama; Simpan/Batal
kembali ke detail order. Form memakai validasi dan komponen field resource yang
sama, dengan Ringkasan selalu terbuka dan dua kartu lain dapat dilipat. Ini
menggantikan keputusan layanan tambahan selalu terbuka khusus untuk drawer
edit; modal tambah Inbound tetap menampilkan layanan tambahan langsung.

Cage dalam order memuat workspace penimbangan yang sudah ada. Tambah Cage,
detail cage, serta pratinjau label memakai drawer dan dapat kembali ke order.
Tanda terima juga mempunyai pratinjau drawer, Cetak melalui dialog browser,
serta Unduh PDF tanpa navigasi SPA. Dokumen menggunakan template cetak yang
sama, termasuk salinan, berat inbound asli dan peringatan identitas perusahaan.
Tautan nomor Inbound pada detail cage di dalam drawer tidak membuka halaman.
Hak akses dan aksi Hapus mengikuti aturan sebelumnya.

Gaya modal Inbound ringkas menjadi standar semua form halaman, modal dan drawer: input desktop 40 px, teks 13/20 px, label 12/18 px, bantuan 11/16 px, radius 11 px, gap grid 14 px dan jarak kolom 16 px. Textarea mempertahankan jumlah baris/autosize dengan tipografi yang sama. Bagian form memakai padding 14–16 px, judul bagian 14/20 px dan header modal 22/28 px. Lebar halaman, modal, drawer dan repeater tetap mengikuti kebutuhan masing-masing.

Pada HP atau pointer sentuh, input menjadi 44 px dengan teks 16/24 px; gap HP 12 px dan padding modal 18 px. Pilihan, validasi, indikator wajib, tombol hapus repeater, toggle/checkbox, unggah file dan kalender tetap komponen native. Layanan tambahan Inbound tetap langsung terbuka.

Token `--wms-form-*` berada di `resources/css/wms/tokens.css`; aturan utama `resources/css/wms/patterns/forms.css` diimpor terakhir oleh admin.css, setelah pola scan. Form sederhana scan/perpindahan/pratinjau tagihan/peta mengikuti ukuran yang sama. Login PIN dan workspace PDA memakai komponen Blade bersama `compact-plain-forms`; checkbox tetap 18 px dengan label bertarget 44 px. Perubahan tema tidak mengubah binding, submit, autentikasi, antrean PDA atau aturan bisnis.

## Standar tabel seluruh panel — 20 Oktober 2026

Gaya daftar Inbound sekarang menjadi standar bersama untuk Outbound, Invoice, seluruh tabel Laporan, Master Data, Users, Log Aktivitas, dan tabel relasi. Header Selected, judul brand bobot 600 rata tengah, garis atas/bawah 1 px, padding 10/14 px. Isi 13/20 px dengan padding 8/14 px dan tinggi minimum 44 px; teks panjang tetap membungkus. Alignment native semua kolom rata tengah; nama pelanggan, termasuk relasi bertingkat pada laporan dan nama pada master pelanggan, tetap rata kiri. Formatter, agregat, query, role dan tindakan native tetap mengikuti modul.

Toolbar native memakai pencarian yang mengisi ruang kiri serta kontrol filter di kanan; padding 12/20 px dan kontrol 40 px (44 px pada perangkat sentuh). Kebutuhan filter dan tombol ekspor masing-masing modul dipertahankan; Inbound tetap memakai toolbar search/tanggal/Reset yang disepakati.

Pagination tabel memakai partial bersama `filament.tables.pagination`: dropdown kotak tanpa keterangan visual /halaman, rentang angka tebal dan total hasil di kiri, nomor halaman ringan di kanan. Halaman pertama/terakhir dan tetangga aktif tetap terlihat, dengan elipsis dan penanda halaman aktif Selected. Label aksesibilitas dropdown dipertahankan. Pagination tanpa total dan pagination non-tabel memakai kontrol native yang sesuai. Pada HP navigasi membungkus bila perlu dengan target sentuh 44 px. Header dan kepadatan tabel operasional manual/pratinjau invoice memakai warna serta ukuran teks bersama; PDF/cetakan mengikuti templat masing-masing.

## Menu Cage dan Warehouse — 20 Oktober 2026

Daftar Cage dan Peta Kamar dipisahkan dari tab Inbound menjadi menu utama operasional: Cage menuju daftar siklus isi cage; Warehouse menuju Peta Kamar. Urutan sidebar: Home, Inbound, Cage, Warehouse, Outbound, Laporan, Invoicing, Master Data; Pengaturan tetap di footer. Cage memakai ikon archive-box dan Warehouse building-storefront mengikuti komponen ikon native.

Inbound menyisakan Order & Penimbangan serta Konfirmasi Peletakan sesuai akses role. Cage tidak menampilkan tab Inbound, termasuk halaman Detail Cage. Warehouse memiliki tab Peta Kamar dan Pindah Lokasi; kedua halaman menyorot menu Warehouse dan memakai breadcrumb Warehouse. Rute lama dan tautan detail tetap berlaku. Cage hanya terlihat bagi role back office; Warehouse mengikuti izin peletakan yang sudah ada (Admin/Supervisor/Forklift), Gate tidak memperoleh akses baru. Menu aktif tunggal dan drawer navigasi HP tetap mengikuti Filament.

## Keterangan di bawah judul halaman — 20 Oktober 2026

Setiap halaman panel yang menampilkan konten memiliki satu keterangan singkat tepat di bawah H1, sesuai fungsi halaman. Keterangan memakai getSubheading native Filament, Inter 14/22 px, warna Muted, dan jarak atas 8 px mengikuti contoh Outbound Order. Deskripsi yang sudah ada dipertahankan; delapan halaman yang sebelumnya kosong (daftar/buat/edit Inbound, Peta Kamar, Pindah Lokasi, Penimbangan legacy, Konfirmasi Pengambilan dan Konfirmasi Keluar Gudang) dilengkapi. Halaman InboundHub hanya mengalihkan ke tujuan role sehingga tidak membutuhkan header tersendiri.

Pada lebar di bawah 768 px, area judul/keterangan memakai satu baris penuh dalam flex header; tombol aksi berpindah ke baris berikutnya dan dapat membungkus agar kata pada keterangan tidak terpotong. Desktop mempertahankan tombol di kanan. Wording tetap berfokus pada tugas pengguna, tanpa detail implementasi.

Halaman Cage: setelah kartu ringkasan langsung status tabs dan toolbar pencarian/filter. Petunjuk cakupan ringkasan serta judul/deskripsi tambahan di dalam tabel dihapus sesuai permintaan; keterangan utama di bawah judul Daftar Cage tetap ada.

## Peta Kamar 2D/3D — 20 Oktober 2026

Pembaruan Peta Kamar diambil selektif dari origin/main d202d43. Warehouse tetap menu mandiri dengan tab Peta Kamar/Pindah Lokasi dan keterangan di bawah judul yang sudah disepakati. Peta membuka seluruh kamar, menyediakan pencarian kode lokasi/cage, pilihan kamar, mode 3D/2D, zoom/reset/layar penuh, detail lokasi di samping dan drawer cage per level. Denah serta bentuk wadah mengikuti implementasi sumber; data status, kapasitas dan level berasal dari database. Lokasi tanpa koordinat tidak diberi posisi buatan; kamar di luar denah dapat dipilih tersendiri.

CSS peta berada di resources/css/wms/pages/room-map.css, diimpor hanya melalui entry resources/js/room-map.js; Three.js dimuat dinamis khusus halaman ini. Stylesheet admin dan entry dashboard tidak berubah. Bentuk palet memakai helper presentasi PalletType::mapShape. Command pemetaan/penomoran, seeder tambahan dan perubahan scan dari commit sumber tidak termasuk integrasi UI ini; tidak ada perubahan kode lokasi, barcode, kapasitas atau stok.


Peta Kamar memuat aset khusus halaman melalui stack styles di head. Link CSS
memakai blocking=render agar navigasi SPA menunggu gaya sebelum menampilkan
konten; ikon juga mempunyai ukuran intrinsik 20 px sebagai fallback. Konfigurasi
Vite diklon khusus pemanggilan ini, sehingga atribut aset halaman lain tidak
berubah. Tampilan awal dan Reset membingkai bangunan gudang dengan padding
3%; area halaman depan tidak lagi menentukan jarak kamera. Kamar terpilih dan
fokus cage mempertahankan margin sebelumnya, serta pan/zoom tetap tersedia.


Daftar Cage memberi lebar minimum 240 px untuk Code dan 220 px untuk
Pelanggan melalui atribut kolom native Filament. Code tetap rata tengah,
Pelanggan rata kiri, dan keduanya tetap membungkus. Tabel dapat digulir di
area tabel pada layar kecil. Ringkasan kartu Cage belum diganti; tiga konsep
sebelumnya masih menunggu pilihan pengguna.


## Kartu ringkas Cage dan denah 2D — 20 Oktober 2026

Kartu ringkasan Cage mengikuti konsep Kartu ringkas yang dipilih pengguna:
enam kartu setara, tinggi desktop 100 px, padding 12 px, sudut 14 px, label
13/18 px, angka Outfit 27/30 px serta ikon kecil di kanan angka. Pilihan aktif
memakai Selected dan border brand. Setiap kartu adalah tombol filter status
native activeTab; tab status terpisah di bawahnya dihapus. Angka tetap mengikuti
pencarian/filter di seluruh halaman tabel, tanpa dibatasi kartu aktif, sehingga
status lain tetap dapat dibandingkan dan dipilih. Pada tablet/HP kartu menjadi
tiga kolom; HP memakai padding 10 px dan angka 24/28 px. Header, isi tabel,
lebar Code/Pelanggan, drawer serta pagination tetap mengikuti standar sebelumnya.

Mode 2D Warehouse mengambil renderer denah tampak atas dari origin/main
99ce98e: susunan enam kamar, Ante Room dan Loading Dock, petak titik lantai
dengan kode, jumlah/kapasitas, status dan indikator terpakai. CSS denah tetap
khusus entry room-map; tidak mengambil seluruh silverline upstream. Klik atau
Enter/Space memilih lokasi/kamar, zoom/geser dan reset bekerja di denah; detail
cage mengikuti level nyata. Kamar di luar denah tetap dapat dipilih melalui
pilihan kamar. Default desktop tetap 3D; HP/perangkat sentuh membuka 2D.
Mode 3D menyediakan tombol kembali dari fokus lokasi ke kamar, lalu ke semua
kamar (pembaruan repo 21 Oktober 2026). Rotasi horizontal dibatasi −90° sampai
90° untuk tampak depan dan samping (13b8c12). Sudut kamera dekat, CSS di head
dan ukuran ikon yang sudah diperbaiki. Data 2D/3D memakai record lokasi dan cage
yang sama di database; tidak ada data contoh atau angka status di dalam renderer.


## Penuntasan checklist handover — 21 Oktober 2026

Form edit Inbound (termasuk drawer) dan Outbound menampilkan alasan koreksi
ringkas. Alasan wajib 5–1000 karakter bila tanggal dimundurkan; server
membatasi koreksi ke Admin/Supervisor aktif dan mencatat tanggal lama/baru,
alasan, aktor dan waktu secara atomik. Rincian dapat dibaca di Log Aktivitas.
Dropdown pelanggan pada drawer tetap searchable dan memakai opsi yang sudah
dimuat agar validasi tidak memicu request Choices setelah drawer ditutup.
Layout, kartu, ukuran form, warna status serta drawer melayang tetap.

Semua 81 titik live memakai kode Kamar–Baris–Kolom, koordinat administratif
lengkap dan kapasitas awal 10 cage (tetap dapat diubah per titik, termasuk 12).
ID lokasi, referensi cage dan titik bernomor lama dipertahankan; 58 kode lama
menjadi alias barcode. A/B dipetakan ke Kamar 1/2; grid DMO1–DMO3 ditambahkan
pada baris kosong di Kamar 1–3 sesuai delegasi pemilik. Ini pemetaan data,
bukan pengukuran posisi fisik gudang.

Akses live memakai https://151.245.85.180:8100/cold-storage; HTTP lama
mengalihkan otomatis. Mode PDA memakai IndexedDB, meminta penyimpanan
persisten bila didukung, dan memerlukan konteks HTTPS. Tugas/kiriman
bertahan setelah browser/perangkat dinyalakan ulang; kiriman hanya dihapus
sesudah receipt cocok. Setelah boot ulang offline, hubungkan sebentar
sebelum mencatat pengambilan baru untuk menyelaraskan jam server. PIN wajib
untuk akun Forklift baru; satu akun live yang belum memiliki PIN sudah
mendapat PIN acak personal, disimpan sebagai hash.


## Standar semua drawer — 21 Oktober 2026

Drawer Inbound menjadi acuan global melalui patterns/drawers.css, dimuat
setelah aturan form. Semua fi-modal-slide-over-window memakai lebar maksimal
620 px, gap 16 px di desktop/8 px pada layar kecil, sudut 22/18 px, header
dan footer terpisah serta isi yang bisa digulir. Label 12/18 px, nilai dan
placeholder 13/20 px, tombol footer 40 px desktop/44 px HP. Warna status
memakai token pill Inbound yang sama. Kartu bagian memakai sudut 13 px.

KentTable, tabel manual dan drawer detail cage Warehouse memakai ukuran
2xl yang dibatasi standar bersama. Detail Warehouse dua kolom pada desktop
dan satu kolom di HP. Aturan berlaku pada Cage, pelanggan, lokasi, Outbound,
invoice, laporan, log aktivitas, penimbangan, dokumen dan drawer berikutnya
yang memakai komponen native yang sama. Alur dan otorisasi tetap mengikuti
modul masing-masing.
