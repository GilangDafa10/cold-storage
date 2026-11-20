# Style Format

**Acuan tampilan WMS Cold Storage · Ditetapkan 20 November 2026**

Dokumen ini merangkum style Home yang sudah disepakati dan diterapkan, serta token form yang tersedia di aplikasi. Gunakan sebagai acuan saat membuat atau merevisi tampilan agar antarbagian terasa satu style. Dokumen ini tidak berarti semua menu lama sudah diseragamkan.

Ukuran di bawah adalah ukuran CSS pada zoom browser 100%. Konversi `rem` menggunakan dasar 16px. Ukuran layar dan zoom dapat mengubah ukuran yang terlihat pada screenshot.

## 1. Ketetapan utama

| Elemen | Ketetapan |
|---|---|
| Karakter tampilan | Compact, rapi, ringan, dan tetap mudah dibaca |
| Kartu utama | Rounded **18px**, border **1px**, permukaan putih lembut |
| Judul kartu utama | **Outfit 22px / 30px**, weight **500** |
| Subjudul kartu | **Inter 14px / 20px**, weight **400**, warna muted |
| Isi tabel operasional | **Inter 13px / 20px** |
| Kode order/cage pada Forklift dan kanban | **JetBrains Mono 13px / 20px**, weight **600** |
| Header kartu Home | Padding **12px atas–bawah × 16px kiri–kanan** |
| Jarak antarkartu dalam satu kelompok Home | **16px** |
| Jarak antarbagian utama halaman | **24px** |
| Hover baris | Hijau lembut **#E2ECE7** |
| Aksi utama | Hijau **#07513D** |

Notasi `22px / 30px` berarti ukuran font 22px dan tinggi baris 30px.

## 2. Font dan hierarki teks

### Keluarga font

| Font | Penggunaan | Token |
|---|---|---|
| **Outfit** | Judul halaman, judul kartu utama, angka ringkasan | `--wms-font-heading` |
| **Inter** | Isi, label, tombol, tabel, status, keterangan | `--wms-font-body` |
| **JetBrains Mono** | Identitas order/cage dan referensi kode | `--wms-font-mono` |

### Ukuran berdasarkan fungsi

| Fungsi | Font | Ukuran / tinggi baris | Weight |
|---|---|---|---|
| Judul halaman standar | Outfit | 32px / 40px | 600 |
| Judul kartu utama Home | Outfit | 22px / 30px | 500 |
| Subjudul kartu, jika diperlukan | Inter | 14px / 20px | 400 |
| Label kartu ringkasan Home | Inter | 14px / 21px | 500 |
| Angka utama tiga kartu ringkasan Home | Outfit | 40px / 44px | 500 |
| Nilai okupansi | Outfit | 28px / 32px | 500 |
| Angka cage pada Pergerakan hari ini | Outfit | 29px / 36px | 500 |
| Judul kasus Perlu perhatian | Inter | 14px / 21px | 500 |
| Isi tabel Forklift dan Pergerakan hari ini | Inter | 13px / 20px | 400 |
| Nama aktivitas pada timeline | Inter | 13px / 20px | 500 |
| Judul kategori kanban | Inter | 14px / 21px | 600 |
| Kode pada kartu kanban dan nomor order Forklift | JetBrains Mono | 13px / 20px | 600 |
| Pelanggan/produk pada kartu kecil kanban | Inter | 12px / 19px | 500 untuk pelanggan; 400 untuk produk |
| Referensi kasus, waktu, dan keterangan ringkas Home | Inter | 12px / 18px | 400 |
| Badge status Home | Inter | 12px / 18px | 500; kanban 600 |
| Badge jumlah di samping judul kartu | Inter | 13px / 20px | 500 |

- Judul utama memakai letter-spacing sekitar `-0.02em`; kode dan isi memakai jarak huruf normal.
- Ukuran isi mengikuti fungsi komponen. Teks di kartu kecil boleh lebih kecil daripada isi kartu utama.
- Pertahankan font isi ketika layar menyempit. Atur ulang kolom atau bungkus teks terlebih dahulu.
- Judul kelompok field dalam form mengikuti style form, bukan otomatis judul kartu utama 22px.

## 3. Warna

### Warna dasar

| Fungsi | Warna | Token |
|---|---|---|
| Latar halaman | `#E9EDEF` | `--wms-canvas` |
| Permukaan kartu putih lembut | `#FAFBFC` | `--wms-panel` |
| Teks utama | `#203735` | `--wms-ink` |
| Teks sekunder | `#4B6260` | `--wms-text-soft` |
| Keterangan/subjudul | `#607674` | `--wms-muted` |
| Border dan pemisah | `#DEE5E7` | `--wms-line` |
| Hijau utama | `#07513D` | `--wms-brand` |
| Hijau lebih gelap | `#034431` | `--wms-brand-ink` |
| Latar pilihan aktif/hijau lembut | `#DCEAE5` | `--wms-selected` |
| Latar baris saat hover/fokus | `#E2ECE7` | `--wms-row-hover` |
| Permukaan netral tambahan | `#F1F4F5` | `--wms-surface-muted` |

“Kartu putih” mengacu pada `#FAFBFC`, bukan penggantian bebas ke warna putih lain.

### Warna badge status

| Makna | Latar | Teks | Token dasar |
|---|---|---|---|
| Kendala, expired, damaged, lewat batas waktu | `#FFD6D6` | `#8C2525` | `--wms-status-danger-*` |
| Perlu diperiksa, hold, mendekati expiry, status menunggu | `#FFDFA0` | `#7A4800` | `--wms-status-warning-*` |
| Berhasil/selesai | `#C7E8D5` | `#145C38` | `--wms-status-success-*` |
| Informasi | `#D0E8FF` | `#174F7C` | `--wms-status-info-*` |
| Netral | `#E0E7E7` | `#415654` | `--wms-status-gray-*` |

Panel peringatan yang lebih luas menggunakan latar `#F7EFD9`, teks `#7D591A`, dan border `#E5CE9F`. Ini berbeda dari badge status kecil.

Status tetap memiliki teks yang jelas. Warna membantu membedakan status; pengguna tidak perlu menebak artinya dari warna saja. Badge status Home tidak memakai titik dekoratif di depan teks.

### Okupansi

- Terisi: hijau `#07513D`.
- Sisa kapasitas: kuning `#F3C64E` (`--wms-header-yellow-bg`).
- Tinggi garis visualisasi: **7px**, ujung rounded penuh.
- Label angka mengikuti jenis perhitungannya: persentase kapasitas atau jumlah lokasi terisi/total lokasi.

## 4. Rounded, border, dan bayangan

| Elemen | Radius | Acuan |
|---|---|---|
| Kartu utama Home: ringkasan, okupansi, perhatian, Forklift, Activity, Pergerakan, kolom kanban | **18px** | `--wms-radius-control` |
| Kartu kecil di dalam kolom kanban | **12px** | `--wms-radius-md` |
| Kotak total Masuk/Keluar di Pergerakan hari ini | **12px** | `--wms-radius-md` |
| Badge jumlah dan status Home | **7px** | Pola badge Home |
| Tombol ikon panah Perlu perhatian | **8px** | `--wms-radius-sm` |
| Input form | **11px** | `--wms-form-radius` |
| Tombol teks umum | **18px** | Style tombol umum; konteks form/toolbar dapat memakai ukuran komponennya |
| Dropdown umum | **18px** | Style dropdown bersama |
| Notifikasi | **18px** | Style panel notifikasi |
| Avatar, tombol ikon bulat, ujung progress | **999px / lingkaran** | Hanya untuk elemen yang memang berbentuk bulat |

- Border kartu utama: **1px solid #DEE5E7**.
- Garis pemisah baris: **1px**, memakai warna border yang sama.
- Tab berbentuk folder yang menyatu dengan panel (tab status operasional dan kategori Pengaturan) tidak memakai garis horizontal sepanjang sambungan tab–panel. Hilangkan border atas panel dan garis dasar baris tab; pertahankan bentuk/warna tab aktif, border samping/bawah panel, serta pemisah baris tabel. Berlaku juga pada pembungkus tab Pantauan Keluar.
- Kartu utama Home dan kartu kanban tidak memakai bayangan berat.
- Panel mengambang seperti notifikasi boleh memakai bayangan lembut; contoh yang sudah digunakan: `0 8px 24px rgba(26, 51, 49, 0.06)`.
- Token radius panel **22px** masih tersedia untuk komponen lain. Jangan memakainya sebagai pengganti radius **18px** kartu utama Home.

## 5. Spacing dan padding

### Skala jarak bersama

| Token | Ukuran |
|---|---|
| `--wms-space-1` | 4px |
| `--wms-space-2` | 8px |
| `--wms-space-3` | 12px |
| `--wms-space-4` | 16px |
| `--wms-space-5` | 20px |
| `--wms-space-6` | 24px |
| `--wms-space-8` | 32px |

### Penerapan Home

| Hubungan/area | Ukuran |
|---|---|
| Padding header kartu utama | 12px vertikal × 16px horizontal |
| Padding tiga kartu ringkasan | 16px di semua sisi |
| Padding kartu okupansi | 12px vertikal × 16px horizontal |
| Jarak kolom ringkasan kiri–kanan | 16px |
| Jarak tiga kartu ringkasan yang bertumpuk | 16px |
| Jarak okupansi ke Perlu perhatian | 16px |
| Jarak Activity ke Pergerakan hari ini | 16px |
| Jarak antarbagian utama halaman | 24px |
| Jarak judul Forklift ke badge jumlah | 8px |
| Judul kasus ke referensi pada Perlu perhatian | 3px |
| Nama aktivitas ke referensi/waktu | 2px |
| Jarak judul–subjudul pada pola header yang menggunakan `gap-y-1` | 4px |
| Jarak badge status ke tombol panah | 8px |
| Jarak antaritem timeline | Padding bawah 12px; item terakhir tanpa padding bawah |
| Padding isi pasangan Activity/Pergerakan | 16px horizontal dan bawah; tanpa padding atas tambahan |
| Padding kolom kanban | 12px |
| Jarak antarkolom kanban | 14px desktop/tablet; 12px ponsel |
| Jarak antarkartu kecil kanban | 10px |
| Padding kartu kecil kanban | 13px vertikal × 12px horizontal; ponsel 11px × 9px |
| Jarak kode ke badge/antarbadge dalam baris atas kanban | 6px |

Jarak 2px, 3px, 6px, 10px, dan 14px di atas merupakan pola komponen yang sudah dipakai. Untuk layout baru, utamakan skala token bersama; gunakan pengecualian hanya jika mengikuti pola komponen yang sama.

Subjudul hanya ditampilkan jika memberi informasi yang diperlukan. **Perlu perhatian tidak memiliki subjudul “Hal yang perlu ditindaklanjuti”.** Jangan menambahkan ruang pengganti setelah teks tersebut dihapus.

## 6. Tabel dan baris

- Header tabel rata tengah, vertikal sejajar tengah, dengan latar hijau lembut dan teks hijau utama.
- Isi teks deskriptif rata kiri; angka jumlah/berat rata kanan, kecuali komponen yang memang ditetapkan center.
- Forklift: Cage, Operator, dan Status rata tengah. Nomor Order dan Pelanggan tetap mengikuti susunan tabel yang sudah diterapkan.
- Pergerakan hari ini: header **Pelanggan / Cage / Berat (kg)** seluruhnya center; isi Pelanggan rata kiri, jumlah dan berat rata kanan.
- Tabel Forklift: tinggi header **30px**; tinggi dasar sel isi **44px**, padding **4px vertikal × 8px horizontal**. Baris boleh bertambah tinggi jika teks membungkus.
- Tabel Pergerakan hari ini: padding sel **8px vertikal**.
- Hover dan fokus di dalam baris memakai `--wms-row-hover`, termasuk pilihan dropdown yang mendukung pola ini.
- Tabel lebar boleh memakai scroll horizontal pada pembungkusnya di ponsel. Halaman keseluruhan tidak ikut melebar.

## 7. Tombol, ikon, dan interaksi

| Elemen | Ukuran/pola |
|---|---|
| Tombol teks umum | Tinggi minimum 44px; Inter 14px / 20px, weight 500; padding horizontal 18px |
| Tombol dalam form | Tinggi dasar 40px; Inter 13px / 20px; mengikuti style form |
| Tombol panah Perlu perhatian, desktop | 28 × 28px; rounded 8px |
| Ikon di dalam tombol panah | 16 × 16px |
| Tombol panah Perlu perhatian pada perangkat sentuh | 44 × 44px |
| Ikon kalender/panah kecil di footer kanban | 14 × 14px |
| Indikator fokus keyboard | Outline hijau utama 2px; offset 2–3px sesuai komponen |

- Gunakan keluarga ikon Heroicons/komponen Filament yang sudah tersedia.
- Aksi utama seperti Tambah atau membuat penerimaan/outbound memakai hijau utama. Aksi berbahaya mengikuti warna serta pola aksinya sendiri.
- Tombol panah Perlu perhatian berada **di paling kanan**, sejajar dengan badge pada baris aksi yang sama. Pada layar sempit, kelompok aksi boleh pindah baris sebagai satu kelompok.
- Tombol ikon tetap mempunyai nama aksesibel yang menjelaskan tujuan klik.
- Baris/kartu yang dapat diklik mempunyai hover dan fokus yang jelas; klik membuka detail item yang benar.

## 8. Form

Form memiliki skala compact tersendiri. Gunakan token berikut ketika merevisi form, tanpa memperkecil teks Home agar menyerupai label form.

| Elemen | Ketetapan | Token |
|---|---|---|
| Font | Inter | `--wms-font-body` |
| Label | 12px / 18px; weight 500 | `--wms-form-label-size`, `--wms-form-label-line-height` |
| Isi input | 13px / 20px | `--wms-form-input-size`, `--wms-form-input-line-height` |
| Helper | 11px; hanya untuk keterangan pendukung | `--wms-form-helper-size` |
| Tinggi pembungkus kontrol | 40px | `--wms-form-control-height` |
| Tinggi input internal | 38px | `--wms-form-input-height` |
| Rounded | 11px | `--wms-form-radius` |
| Jarak dasar field | 14px | `--wms-form-gap` |
| Jarak antarkolom | 16px | `--wms-form-column-gap` |

- Pada pola form Inbound yang sudah disetujui, jarak label ke kontrol **6px** dan kelompok baris memakai jarak **16px**.
- Field sejajar memakai tinggi, padding, dan alignment label yang sama.
- Panah dropdown mempunyai ruang dari border. Pola dropdown Inbound yang disesuaikan memakai inset kanan **14px** dan ruang teks kanan **44px**.
- Kontrol sentuh mengikuti penyesuaian ukuran komponen, dengan target interaksi 44px jika diperlukan.

## 9. Layout dan responsivitas Home

| Area | Ketetapan |
|---|---|
| Ringkasan utama di atas 900px | Kiri 30%: tiga kartu bertumpuk; kanan 70%: okupansi dan Perlu perhatian |
| Tinggi ringkasan desktop | Total kolom kiri dan kanan sama tinggi |
| Ringkasan pada lebar 900px ke bawah | Satu kolom; urutan informasi dipertahankan |
| Activity dan Pergerakan hari ini | Dua kolom sama lebar dan tinggi; satu kolom pada lebar 767px ke bawah |
| Kanban pada lebar minimal 1024px | Empat kolom |
| Kanban pada 640–1023px | Dua kolom |
| Kanban pada lebar maksimal 639px | Satu kolom |
| Isi kanban | Tinggi mengikuti isi; tanpa baris kosong tambahan yang dipaksakan |

- Jangan memaksa kartu okupansi menjadi tinggi untuk memenuhi ruang kosong; keseimbangan mengikuti kelompok kanan secara keseluruhan.
- Nama pelanggan, nomor order, dan badge boleh membungkus tanpa keluar kartu.
- Kode kanban memiliki ruang minimum **8ch** agar tidak terjepit oleh beberapa badge.
- Pola Perlu perhatian menampilkan maksimum lima kasus per halaman. Timeline menampilkan lima aktivitas terbaru.
- Periksa paling sedikit desktop, tablet, dan ponsel; contoh lebar yang dipakai saat verifikasi Home: 1440, 1024, 768, 390, dan 320px.

## 10. Aturan penerapan

1. Gunakan style berdasarkan **fungsi komponen**: kartu utama, kartu kecil, badge, tombol, dan input mempunyai ukuran masing-masing.
2. Elemen setara memakai font, radius, warna, dan spacing yang sama. Perbedaan antarjenis komponen harus disengaja.
3. Utamakan komponen Filament dan utility Tailwind yang benar-benar tersedia dalam aset halaman.
4. Gunakan token bersama untuk warna, jarak, font, dan radius. Nilai dalam tabel adalah acuan visual; implementasi mengacu pada token jika tersedia.
5. Class custom dipakai untuk kebutuhan komponen yang spesifik atau pola berulang, dengan selector terbatas pada komponennya.
6. Periksa hasil CSS yang benar-benar dimuat browser. Deklarasi lama dapat ditimpa aturan yang lebih spesifik; jangan mengambil nilai dari aturan lama saja.
7. Perubahan tampilan tetap memeriksa hover, fokus, teks panjang, keadaan kosong, serta layar sempit yang relevan.
8. Teks label yang sekarang digunakan tetap dipertahankan sesuai keputusan pemilik; penyeragaman bahasa bukan bagian dari ketetapan ini.
9. Perubahan di luar dokumen ini mengikuti keputusan terbaru pemilik, lalu perbarui acuan agar tidak muncul standar yang berbeda-beda.

### Penerapan Warehouse

- Panel Peta Kamar, panel detail lokasi, tiga langkah Pindah Lokasi, riwayat perpindahan dan pembungkus tabel Detail Cage memakai radius **18px**, border **1px #DEE5E7**, dan permukaan **#FAFBFC**.
- Header panel memakai padding **12px vertikal × 16px horizontal**; isi/kontrol memakai padding **16px**. Jarak panel dalam satu kelompok **16px**. Judul riwayat dan panel detail lokasi mengikuti **Outfit 22px / 30px, weight 500**; judul langkah form tetap memakai skala form.
- Tombol teks utama memakai radius **18px**, Inter **14px / 20px**, weight **500**, minimum **44px**. Input memakai radius **11px**, skala form desktop dan penyesuaian sentuh. Tabel riwayat memakai tinggi baris minimum **44px**, Inter **13px / 20px**; identitas cage memakai JetBrains Mono dengan weight **600**.
- Penanda peta merupakan pola khusus yang sudah disetujui: kontur mengikuti objek, label level/kode di bawahnya, seluruh barang tetap solid. Warna level ungu/oranye/biru dan kartu level berwarna penuh dipertahankan; warna level bukan badge status.
- Kartu level tetap memakai ukuran/padding yang telah disetujui. Pilihan aktif ditandai satu garis **2px di dalam kartu**, fokus keyboard **3px di dalam kartu**, tanpa outline luar yang menabrak kartu lain. Tinggi/scroll panel dan fungsi zoom peta mengikuti kebutuhan visualisasi.

### Penerapan Invoicing

- Kartu ringkasan, panel tabel dan rincian memakai radius **18px**, border **1px #DEE5E7**, dan permukaan **#FAFBFC**. Sambungan tab folder tetap tanpa garis horizontal; sudut yang bersambung mengikuti bentuk tab. Jarak dalam kelompok **16px**, antarbagian utama **24px**.
- Angka ringkasan Pratinjau dan total Rincian Tagihan memakai **Outfit 28px / 32px, weight 500**. Judul komponen tagihan mengikuti **Outfit 22px / 30px, weight 500**, subjudul **Inter 14px / 20px**, header **12px × 16px**. Isi tabel **Inter 13px / 20px**; nominal/jumlah/berat rata kanan dan deskripsi rata kiri, header tetap center.
- Sesuai arahan pemilik, tombol aksi memakai mint **#DCEAE5** dengan teks/ikon **#07513D**, termasuk tombol header dan popup. Tombol teks memakai radius **18px**; tombol ikon **8px**, ukuran **36px** desktop dan **44px** pada layar sempit/perangkat sentuh. Tombol header minimum **44px**, font **Inter 14px / 20px**; tombol form tetap mengikuti skala form. Input memakai radius **11px**.
- Kartu peringatan luas memakai token panel peringatan, sedangkan badge status tetap memakai palet status. Komposisi tabel dan alur Invoice dipertahankan sesuai kebutuhan modul; ukuran ringkasan dan layout Home tidak disalin seluruhnya.

## 11. Sumber implementasi

Path berikut relatif terhadap root repository `/home/coldstorage`:

| Sumber | Isi |
|---|---|
| `resources/css/wms/tokens.css` | Warna, skala spacing, ukuran teks, radius, dan token form |
| `resources/css/wms/silverline.css` | Keluarga font, style umum, tabel, kanban, dan pasangan Activity/Pergerakan |
| `resources/css/wms/pages/dashboard.css` | Layout Home, geometri kartu final, Forklift, perhatian, dan okupansi |
| `resources/css/wms/patterns/forms.css` | Penyesuaian kontrol dan tipografi form |
| `resources/css/wms/pages/inbound-work.css` | Pola khusus form Inbound dan dropdown terkait |
| `resources/css/wms/pages/warehouse-style.css` | Penyamaan panel, tombol, form dan tabel Warehouse; pengecualian penanda/kartu level dipertahankan |
| `resources/css/wms/admin.css` | Urutan pemuatan stylesheet admin |
| `RULES.md` §0.1 | Aturan implementasi styling repository |

Nilai komponen Home pada dokumen ini mengikuti penyesuaian final setelah cascade CSS, termasuk revisi header tabel center, penghapusan subjudul Perlu perhatian, dan penyamaan font nomor order Forklift dengan kode kanban.
