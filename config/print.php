<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Base PDF Template — Kop, Margin, Header
    |--------------------------------------------------------------------------
    |
    | Dipakai bersama oleh Developer A (Label Cage, Tanda Terima) dan
    | Developer B (Surat Jalan, Invoice) — lihat AGENTS-developer-A.md §7 &
    | AGENTS-developer-B.md §7 titik integrasi no. 4. Jangan hardcode
    | nilai-nilai ini langsung di file Blade cetak (prd.md §5.7).
    |
    | PENTING: ini bukan halaman setting sungguhan — belum ada layar admin
    | untuk mengubah nilai ini dari UI (belum ada di 18 layar manapun secara
    | eksplisit, mungkin masuk bagian pengaturan umum nanti). Untuk sekarang
    | config file ini jadi satu-satunya sumber, supaya tidak ada yang
    | hardcode string kop/margin di banyak file Blade berbeda. Kalau nanti
    | dibuatkan layar setting, tinggal baca dari DB lalu fallback ke sini.
    |
    */

    'company' => [
        'name' => env('PRINT_COMPANY_NAME', 'PT KENT JAKARTA'),
        'address' => env('PRINT_COMPANY_ADDRESS', 'Alamat perusahaan belum diisi'),
        'phone' => env('PRINT_COMPANY_PHONE', ''),
        'logo_path' => env('PRINT_COMPANY_LOGO', null), // path absolut, null = tanpa logo
    ],

    // dalam mm, dibaca oleh layout PDF dasar
    'margin' => [
        'top' => (int) env('PRINT_MARGIN_TOP', 15),
        'right' => (int) env('PRINT_MARGIN_RIGHT', 10),
        'bottom' => (int) env('PRINT_MARGIN_BOTTOM', 15),
        'left' => (int) env('PRINT_MARGIN_LEFT', 10),
    ],

    'paper' => env('PRINT_PAPER_SIZE', 'a4'),

    /*
    |--------------------------------------------------------------------------
    | Label Cage (sticker) — beda format fisik dari dokumen A4 di atas
    |--------------------------------------------------------------------------
    |
    | Ukuran BELUM FINAL — urusan pengadaan label freezer-grade (prd.md
    | §6.3), default masuk akal sampai disepakati. Tetap lewat config, bukan
    | hardcode di Blade (AGENTS-developer-A.md §6).
    |
    */
    'label' => [
        'width_mm' => (float) env('PRINT_LABEL_WIDTH_MM', 100),
        'height_mm' => (float) env('PRINT_LABEL_HEIGHT_MM', 60),
        'margin_mm' => (float) env('PRINT_LABEL_MARGIN_MM', 3),
    ],

    // Label isi cage sesuai brief Kent: label permanen aset tetap memakai print.label.
    'inbound_label' => [
        'width_mm' => 100,
        'height_mm' => 150,
        'margin_mm' => 3,
    ],

    // Revisi P3-8: label barcode lokasi rak. Config TERPISAH dari 'label'
    // (stiker cage) supaya ukuran stiker rak bisa diganti tanpa
    // memengaruhi label cage. Default sementara sama dengan stiker cage
    // (100x60mm) sampai ukuran stiker rak fisik diputuskan.
    'label_location' => [
        'width_mm' => (float) env('PRINT_LABEL_LOCATION_WIDTH_MM', 100),
        'height_mm' => (float) env('PRINT_LABEL_LOCATION_HEIGHT_MM', 60),
        'margin_mm' => (float) env('PRINT_LABEL_LOCATION_MARGIN_MM', 3),
        // batas label per satu PDF (cegah timeout dompdf)
        'max_batch' => 200,
    ],

];
