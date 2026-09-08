<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Audit sistematis (2026-09-08, permintaan user "cek lagi semua halaman
 * satu-satu"): project ini TIDAK PUNYA build Tailwind custom yang men-scan
 * file blade kita -- CSS yang dimuat (public/css/filament/filament/app.css
 * dkk) di-compile dari SOURCE FILAMENT SENDIRI (lihat catatan panjang di
 * AdminPanelProvider). Class Tailwind literal yang kita tulis sendiri di
 * blade HANYA benar-benar bekerja kalau KEBETULAN sama persis dengan class
 * yang Filament sendiri pakai di komponennya -- kalau tidak, HTML-nya ada,
 * CSS-nya tidak (silent no-op, bukan error yang kelihatan). Bug kelas ini
 * sudah ditemukan & diperbaiki BERULANG KALI sepanjang proyek ini (Laporan
 * Okupansi, Attention Widget, Jatuh Tempo Periode, barcode-scan-input,
 * scan-pick/putaway/gate-out, penimbangan) -- tanpa test permanen, bug yang
 * sama pasti terulang lagi begitu ada yang menulis class Tailwind baru
 * tanpa cek dulu ke compiled CSS.
 *
 * Test ini scan SEMUA file blade custom kita (bukan vendor/ -- itu class
 * semantik fi-* Filament sendiri, kategori bug beda & lebih sulit
 * diverifikasi dengan cara sederhana ini; bukan pdf/ -- itu punya <style>
 * sendiri, tidak pernah baca bundle CSS Filament sama sekali), ekstrak
 * setiap token di atribut class="..." statis (bukan :class="[...]" Alpine/
 * Livewire dinamis), dan pastikan SETIAP token itu benar-benar py punya
 * aturan CSS di compiled bundle -- bukan diasumsikan/ditebak.
 */
class NoDeadTailwindClassesTest extends TestCase
{
    /**
     * File/class tertentu yang SENGAJA dikecualikan -- didokumentasikan
     * di sini KENAPA, supaya tidak jadi celah diam-diam kalau daftar ini
     * bertambah tanpa alasan jelas.
     */
    protected function knownFalsePositives(): array
    {
        return [
            // Class ini disebut literal DI DALAM komentar Blade
            // ({{-- --}}, selalu di-strip dari output) yang menjelaskan
            // KODE LAMA yang sudah diperbaiki -- bukan class yang
            // sungguhan dirender. Lihat resources/views/filament/pages/pengaturan.blade.php
            // baris ~7.
            'filament/pages/pengaturan.blade.php' => ['mt-4'],
        ];
    }

    public function test_no_dead_tailwind_utility_classes_in_custom_blade_views(): void
    {
        $cssPath = public_path('css/filament/filament/app.css');
        $this->assertFileExists($cssPath, 'Compiled Filament CSS bundle tidak ketemu -- jalankan build/publish dulu sebelum test ini.');
        $css = file_get_contents($cssPath);

        $viewsDir = resource_path('views');
        $rii = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($viewsDir));

        $falsePositives = $this->knownFalsePositives();
        $failures = [];

        foreach ($rii as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $path = $file->getPathname();

            if (! str_ends_with($path, '.blade.php')) {
                continue;
            }
            // pdf/ punya <style> sendiri, tidak pernah baca bundle Filament.
            if (str_contains($path, DIRECTORY_SEPARATOR.'pdf'.DIRECTORY_SEPARATOR)) {
                continue;
            }
            // vendor/ (published Filament overrides) pakai class semantik
            // fi-* milik Filament sendiri -- kategori bug beda, butuh
            // verifikasi berbeda (compound selector, JS hook tanpa CSS,
            // dst), di luar cakupan test ini.
            if (str_contains($path, DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR)) {
                continue;
            }
            if (str_ends_with($path, 'welcome.blade.php')) {
                continue;
            }

            $relPath = str_replace($viewsDir.DIRECTORY_SEPARATOR, '', $path);
            $relPath = str_replace(DIRECTORY_SEPARATOR, '/', $relPath);
            $content = file_get_contents($path);

            // Class statis saja -- (?<!:) menolak :class="[...]" (Alpine/
            // Livewire dynamic array binding, sintaks PHP di dalamnya,
            // bukan daftar utility class polos).
            if (! preg_match_all('/(?<!:)\bclass="([^"]*)"/', $content, $matches)) {
                continue;
            }

            foreach ($matches[1] as $classAttr) {
                if (str_contains($classAttr, '{{') || str_contains($classAttr, '@') || str_contains($classAttr, '$')) {
                    continue;
                }

                foreach (preg_split('/\s+/', trim($classAttr)) as $token) {
                    if ($token === '' || str_starts_with($token, 'wms-')) {
                        continue;
                    }

                    if (in_array($token, $falsePositives[$relPath] ?? [], true)) {
                        continue;
                    }

                    if (! $this->classExistsInCompiledCss($token, $css)) {
                        $failures[] = "{$relPath}: \"{$token}\"";
                    }
                }
            }
        }

        $this->assertEmpty(
            $failures,
            "Class Tailwind berikut dipakai di blade tapi TIDAK ADA di compiled CSS Filament (silent no-op -- HTML-nya render, CSS-nya tidak):\n".implode("\n", $failures)
            ."\n\nPerbaikan: cek dulu apakah class-nya benar-benar ada (grep ke public/css/filament/filament/app.css) sebelum dipakai. Kalau tidak ada, pakai inline style atau class custom wms-* (didaftarkan di AdminPanelProvider render hook)."
        );
    }

    protected function classExistsInCompiledCss(string $class, string $css): bool
    {
        $escaped = preg_replace('/([.:\/\[\]()%])/', '\\\\$1', $class);
        $pattern = '/\.'.preg_quote($escaped, '/').'(?=[{:,\s>+~.\[]|$)/';

        return (bool) preg_match($pattern, $css);
    }
}
