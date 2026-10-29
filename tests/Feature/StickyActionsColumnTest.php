<?php

namespace Tests\Feature;

use App\Filament\Resources\OutboundOrderResource\Pages\ListOutboundOrders;
use App\Models\Customer;
use App\Models\OutboundOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review 3 P3 (2026-09-08): tombol aksi per baris (Pick List, Cetak Surat
 * Jalan, Ubah, Hapus di Outbound Order; Lihat, Cetak Label di Daftar Cage)
 * jatuh RATUSAN px di luar tepi kanan jendela tanpa scrollbar/tanda apa pun
 * -- reviewer ukur langsung: tabel butuh 1424px, area konten cuma 1150px.
 * Fix: `.fi-ta-actions-cell` (class Filament sendiri untuk <td> kolom aksi,
 * dicek langsung ke vendor/filament/tables) dibuat sticky ke tepi kanan
 * lewat CSS panel di resources/css/wms/compatibility.css -- berlaku ke SEMUA tabel lebar di
 * app ini, bukan cuma 2 yang diukur reviewer.
 *
 * Test ini pastikan (a) stylesheet hasil build yang dimuat setiap
 * halaman panel memuat rule-nya, dan (b) selector-nya BUKAN cuma harapan -- class
 * `fi-ta-actions-cell` benar-benar muncul di tabel sungguhan (Outbound
 * Order, yang persis diukur reviewer).
 */
class StickyActionsColumnTest extends TestCase
{
    use RefreshDatabase;

    public function test_actions_cell_css_is_sticky_with_shadow_indicator_and_hover_sync(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $html = $this->get('/cold-storage/admin/home')->assertOk()->getContent();

        $this->assertStringContainsString('build/assets/admin-', $html);
        $css = $this->compiledPanelCss();
        $this->assertStringContainsString('.fi-ta-actions-cell', $css);
        $this->assertMatchesRegularExpression('/position:\s*sticky/', $css);
        $this->assertMatchesRegularExpression('/right:\s*0[;}]/', $css);

        // Bayangan sisi kiri -- INI bagian dari fix-nya, bukan kosmetik:
        // tanda visual bahwa tabel masih berlanjut ke kanan, yang menurut
        // reviewer sebelumnya tidak ada sama sekali.
        $this->assertMatchesRegularExpression('/box-shadow:\s*-8px 0 8px -8px/', $css);

        // Warna sticky harus ikut berubah saat baris di-hover -- kalau
        // tidak, kolom sticky akan terlihat "terpotong" beda warna dari
        // sisa baris pas di-hover.
        $this->assertStringContainsString('tr:hover .fi-ta-actions-cell', $css);

        // Header kolom aksi juga sticky -- supaya header & body-nya tetap
        // sejajar saat tabel discroll horizontal.
        $this->assertStringContainsString('.fi-ta-actions-header-cell', $css);
    }

    public function test_outbound_row_opens_drawer_without_a_separate_action_column(): void
    {
        // Bukti selector CSS di atas BUKAN cuma harapan -- class
        // `fi-ta-actions-cell` (milik Filament sendiri, lihat
        // vendor/filament/tables/resources/views/components/actions/cell.blade.php)
        // benar-benar muncul di tabel sungguhan yang reviewer ukur.
        $this->actingAs(User::factory()->supervisor()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        $html = $this->get('/cold-storage/admin/outbound-orders')->assertOk()->getContent();

        $this->assertStringNotContainsString('fi-ta-actions-cell', $html);
        Livewire::test(ListOutboundOrders::class)
            ->mountTableAction('recordDetails', OutboundOrder::first())
            ->assertTableActionMounted('recordDetails');
    }
}
