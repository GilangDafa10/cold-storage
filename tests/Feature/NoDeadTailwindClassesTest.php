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
            // Semantic wrappers: layout comes from Filament components, parent
            // grid/child selectors, or the other class on the same element.
            'filament/invoices/lines-relation-manager.blade.php' => ['fi-resource-relation-manager'],
            'filament/resources/outbound-order-resource/pages/list-outbound-orders.blade.php' => ['fi-resource-list-records-page'],
            'filament/widgets/pending-gate-out-alert-widget.blade.php' => ['kent-gateout-alert-widget'],
            'filament/pages/laporan-jatuh-tempo-periode.blade.php' => ['kent-invoice-preview-lines'],
            'filament/pages/rincian-tagihan.blade.php' => ['kent-charge-context-details'],
            'filament/pages/gate-monitor.blade.php' => ['gate-card-progress', 'gate-cargo-list'],
            // Print wrapper styles live in the included pdf.partials.browser-preview view.
            'inbound/cage-label.blade.php' => ['thermal-labels'],
            'filament/pages/pick-list.blade.php' => ['kent-pick-queue', 'kent-pick-customer', 'kent-pick-destination', 'kent-pick-progress'],
            'pda/menus/move.blade.php' => ['pd-move-approved', 'pd-menu-destination'],
            'pda/menus/putaway.blade.php' => ['pd-putaway-approved'],
            // Styles are in the included x-compact-plain-forms component.
            'pda/workspace.blade.php' => ['kent-plain-forms'],
            'pda/login.blade.php' => ['kent-plain-forms'],
            // Semantic hooks; parent layout and descendant classes provide the styling.
            'filament/widgets/activity-timeline-widget.blade.php' => ['kent-activity-timeline', 'kent-daily-movement'],
            'filament/tables/inbound-scalar-column.blade.php' => ['fi-ta-placeholder'],
            // The chevron inherits its dimensions from .pd-profile-menu-item svg.
            'pda/workspace-forklift.blade.php' => ['pd-profile-chevron'],
        ];
    }

    public function test_no_dead_tailwind_utility_classes_in_custom_blade_views(): void
    {
        $cssPath = public_path('css/filament/filament/app.css');
        $this->assertFileExists($cssPath, 'Compiled Filament CSS bundle tidak ketemu -- jalankan build/publish dulu sebelum test ini.');
        $css = file_get_contents($cssPath).$this->compiledPanelCss();
        // PDA and other standalone screens load their own Vite CSS entries.
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
        $styles = [];
        foreach ($manifest as $entry) {
            foreach (array_merge([$entry['file']], $entry['css'] ?? []) as $asset) {
                if (str_ends_with($asset, '.css')) {
                    $styles[$asset] = true;
                }
            }
        }
        foreach (array_keys($styles) as $asset) {
            $css .= file_get_contents(public_path('build/'.$asset));
        }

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
            // Printable labels ship their own inline stylesheet.
            preg_match_all('/<style[^>]*>(.*?)<\/style>/s', $content, $inlineStyles);
            $viewCss = $css.implode('', $inlineStyles[1]);

            // Only the actual class attribute, not :class or :page-class bindings.
            if (! preg_match_all('/(?<![\w:-])class="([^"]*)"/', $content, $matches)) {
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

                    if (! $this->classExistsInCompiledCss($token, $viewCss)) {
                        $failures[] = "{$relPath}: \"{$token}\"";
                    }
                }
            }
        }

        $this->assertEmpty(
            $failures,
            "Class Tailwind berikut dipakai di blade tapi TIDAK ADA di compiled CSS Filament (silent no-op -- HTML-nya render, CSS-nya tidak):\n".implode("\n", $failures)
            ."\n\nPerbaikan: cek CSS bawaan Filament dan hasil build panel. Untuk styling custom, gunakan modul CSS wms di resources/css/wms, lalu jalankan npm run build."
        );
    }

    protected function classExistsInCompiledCss(string $class, string $css): bool
    {
        $escaped = preg_replace('/([.:\/\[\]()%])/', '\\\\$1', $class);
        $pattern = '/\.'.preg_quote($escaped, '/').'(?=[{:,)\s>+~.\[]|$)/';

        return (bool) preg_match($pattern, $css);
    }
}
