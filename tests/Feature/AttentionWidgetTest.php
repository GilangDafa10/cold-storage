<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\AttentionWidget;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AttentionWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function makeCage(array $overrides = []): Cage
    {
        $customer = $overrides['customer'] ?? Customer::create(['kode' => 'C'.rand(100000, 999999), 'nama' => 'PT Uji '.Str::uuid()]);
        $product = $overrides['product'] ?? Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet '.rand(100000, 999999), 'tare_kg' => 20]);
        $order = $overrides['inboundOrder'] ?? InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        unset($overrides['customer'], $overrides['product'], $overrides['inboundOrder']);

        $defaults = [
            'cage_id' => 'CG-'.rand(1000000, 9999999),
            'barcode' => 'CG-'.rand(1000000, 9999999),
            'inbound_id' => $order->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pallet->id,
            'gross_kg' => 120,
            'tare_kg' => 20,
            'net_kg' => 100,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED,
            'stock_status' => 'Normal',
            'tgl_masuk' => now()->toDateString(),
        ];

        return Cage::create(array_merge($defaults, $overrides));
    }

    public function test_lists_hold_and_damaged_cages_excluding_normal_and_out(): void
    {
        $this->actingAs(User::factory()->create());

        $hold = $this->makeCage(['stock_status' => 'Hold']);
        $damaged = $this->makeCage(['stock_status' => 'Damaged']);
        $this->makeCage(['stock_status' => 'Normal']);
        // OUT tidak dihitung -- sudah keluar gudang, bukan urusan Perlu
        // Perhatian yang masih di gudang.
        $this->makeCage(['stock_status' => 'Hold', 'status' => CageStatus::OUT]);

        $cages = Livewire::test(AttentionWidget::class)->get('holdDamagedCages');

        $this->assertCount(2, $cages);
        $this->assertEqualsCanonicalizing(
            [$hold->id, $damaged->id],
            $cages->pluck('id')->all()
        );
    }

    public function test_lists_cages_expiring_within_seven_days_only(): void
    {
        $this->actingAs(User::factory()->create());

        $soon = $this->makeCage(['expiry_date' => now()->addDays(3)->toDateString()]);
        $this->makeCage(['expiry_date' => now()->addDays(30)->toDateString()]);
        $this->makeCage(['expiry_date' => null]);

        $cages = Livewire::test(AttentionWidget::class)->get('nearExpiryCages');

        $this->assertCount(1, $cages);
        $this->assertSame($soon->id, $cages->first()->id);
    }

    public function test_expired_stock_list_excludes_empty_out_pending_and_expiring_today(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $expired = $this->makeCage(['expiry_date' => today()->subDay(), 'stock_status' => 'Hold']);
        $this->makeCage(['expiry_date' => today()]);
        $this->makeCage(['expiry_date' => today()->subDay(), 'status' => CageStatus::OUT]);
        $this->makeCage(['expiry_date' => today()->subDay(), 'status' => CageStatus::PENDING]);
        $this->makeCage(['expiry_date' => today()->subDay(), 'jumlah_dus_sisa' => 0]);

        $cages = Livewire::test(AttentionWidget::class)->get('expiredCages');
        $this->assertSame([$expired->id], $cages->pluck('id')->all());
    }

    public function test_lists_unpaid_terbit_invoices_excluding_draft_and_lunas(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji '.Str::uuid()]);

        $older = Invoice::create([
            'customer_id' => $customer->id, 'metode' => 'Storage - Pallet',
            'periode_awal' => now()->subMonths(2), 'periode_akhir' => now()->subMonth(),
            'subtotal' => 100000, 'ppn' => 0, 'total' => 100000, 'status' => 'terbit',
        ]);
        Invoice::create([
            'customer_id' => $customer->id, 'metode' => 'Storage - Pallet',
            'periode_awal' => now()->subMonth(), 'periode_akhir' => now(),
            'subtotal' => 200000, 'ppn' => 0, 'total' => 200000, 'status' => 'draft',
        ]);
        Invoice::create([
            'customer_id' => $customer->id, 'metode' => 'Storage - Pallet',
            'periode_awal' => now()->subMonth(), 'periode_akhir' => now(),
            'subtotal' => 300000, 'ppn' => 0, 'total' => 300000, 'status' => 'lunas',
        ]);

        $invoices = Livewire::test(AttentionWidget::class)->get('oldestUnpaidInvoices');

        $this->assertCount(1, $invoices);
        $this->assertSame($older->id, $invoices->first()->id);
    }

    public function test_home_shows_at_most_five_latest_unpaid_invoices(): void
    {
        $this->actingAs(User::factory()->create());
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji '.Str::uuid()]);
        $created = collect();

        foreach ([1, 4, 2, 6, 3, 5] as $daysAgo) {
            $created->push(Invoice::create([
                'customer_id' => $customer->id, 'metode' => 'Storage - Pallet',
                'periode_awal' => now()->subMonth(), 'periode_akhir' => now(),
                'jatuh_tempo' => now()->addDays($daysAgo),
                'subtotal' => 100000, 'ppn' => 0, 'total' => 100000, 'status' => 'terbit',
            ])->forceFill(['created_at' => now()->subDays($daysAgo)]));
            $created->last()->save();
        }

        $invoices = Livewire::test(AttentionWidget::class)->get('oldestUnpaidInvoices');

        $this->assertSame($created->sortByDesc('created_at')->take(5)->pluck('id')->values()->all(), $invoices->pluck('id')->all());
    }

    public function test_hidden_from_roles_without_back_office_access(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());

        $this->assertFalse(AttentionWidget::canView());
    }

    public function test_expiry_totals_are_preserved_when_lists_only_show_five_records(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        foreach (range(1, 7) as $index) {
            $this->makeCage(['expiry_date' => today()->addDay()]);
        }
        foreach (range(1, 6) as $index) {
            $this->makeCage(['expiry_date' => today()->subDay()]);
        }

        $widget = Livewire::test(AttentionWidget::class);
        $this->assertSame(7, $widget->get('totals')['near']);
        $this->assertSame(6, $widget->get('totals')['expired']);
        $this->assertCount(5, $widget->get('nearExpiryCages'));
        $this->assertCount(5, $widget->get('expiredCages'));
        $widget->assertSee('5/7 View More')->assertSee('5/6 View More')->assertDontSee('Tampilkan 1 lainnya');
    }

    public function test_expiry_categories_show_earliest_dates_first_with_stable_ties(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $expired = collect();
        $near = collect();
        foreach ([1, 3, 7, 2, 7, 5] as $index => $days) {
            $expired->push($this->makeCage(['expiry_date' => today()->subDays($days)]));
            $near->push($this->makeCage(['expiry_date' => today()->addDays($days)]));
            foreach ([$expired->last(), $near->last()] as $cage) {
                $cage->forceFill(['created_at' => now()->subDays($index)])->save();
            }
        }
        $widget = Livewire::test(AttentionWidget::class);
        foreach (['expiredCages' => $expired, 'nearExpiryCages' => $near] as $property => $records) {
            $this->assertSame($records->sortBy([['expiry_date', 'asc'], ['id', 'asc']])->take(5)->pluck('id')->values()->all(), $widget->get($property)->pluck('id')->all());
        }
        $this->assertSame(6, $widget->get('totals')['expired']);
        $this->assertSame(6, $widget->get('totals')['near']);
    }

    public function test_overlapping_cages_keep_category_counts_and_show_both_conditions(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $expired = $this->makeCage(['stock_status' => 'Hold', 'expiry_date' => today()->subDay()]);
        $near = $this->makeCage(['stock_status' => 'Damaged', 'expiry_date' => today()->addDays(7)]);
        $empty = $this->makeCage(['stock_status' => 'Hold', 'expiry_date' => today()->subDay(), 'jumlah_dus_sisa' => 0]);
        $weightOnly = $this->makeCage(['stock_status' => 'Damaged', 'expiry_date' => today()->subDay(), 'jumlah_dus_sisa' => null, 'net_kg' => 100]);
        foreach ([$expired, $near, $empty, $weightOnly] as $index => $cage) {
            $code = 'P'.str_pad((string) ($index + 219), 5, '0', STR_PAD_LEFT);
            $asset = CageAsset::create(['kode' => $code, 'barcode' => $code, 'pallet_type_id' => $cage->pallet_type_id]);
            $cage->update(['cage_asset_id' => $asset->id]);
        }
        $widget = Livewire::test(AttentionWidget::class);
        $this->assertSame(['expired' => 2, 'hold' => 4, 'near' => 1, 'invoice' => 0], $widget->get('totals'));
        $this->assertSame([$weightOnly->id, $empty->id, $near->id, $expired->id], $widget->get('holdDamagedCages')->pluck('id')->all());
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$widget->html());
        $xpath = new \DOMXPath($dom);
        foreach ([
            ['expired', $expired, ['Expired', 'Hold']], ['hold', $expired, ['Hold', 'Expired']],
            ['near', $near, ['Segera expiry', 'Damaged']], ['hold', $near, ['Damaged', 'Segera expiry']],
            ['hold', $empty, ['Hold']], ['hold', $weightOnly, ['Damaged', 'Expired']],
        ] as [$category, $cage, $expected]) {
            $badges = $xpath->query("//section[@data-category='{$category}']//button[@aria-label='Lihat detail {$cage->cage_id}']//span[@class='wms-kanban-badge']");
            $this->assertSame($expected, array_map(fn ($badge) => trim($badge->textContent), iterator_to_array($badges)));
        }
    }

    public function test_view_more_links_open_the_matching_category_without_an_expand_control(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $widget = Livewire::test(AttentionWidget::class)->assertDontSee('Tampilkan 1 lainnya');
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$widget->html());
        $xpath = new \DOMXPath($dom);
        foreach (['expired', 'hold', 'near', 'invoice'] as $category) {
            $links = $xpath->query("//section[@data-category='{$category}']//a[contains(@class, 'wms-kanban-more')]");
            $this->assertSame(1, $links->length);
            $this->assertStringContainsString('0/0 View More', $links->item(0)->textContent);
            parse_str(parse_url($links->item(0)->getAttribute('href'), PHP_URL_QUERY), $params);
            if ($category === 'invoice') {
                $this->assertSame('terbit', $params['activeTab']);
                $this->assertSame('terbit', $params['tableFilters']['status']['value']);
            } else {
                $this->assertSame('all', $params['activeTab']);
                $this->assertSame($category, $params['tableFilters']['attention']['value']);
            }
        }
    }

    public function test_rows_open_the_correct_cage_and_invoice_in_a_drawer(): void
    {
        $this->actingAs(User::factory()->create());

        $hold = $this->makeCage(['stock_status' => 'Hold']);

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji '.Str::uuid()]);
        $invoice = Invoice::create([
            'customer_id' => $customer->id, 'metode' => 'Storage - Pallet',
            'periode_awal' => now()->subMonth(), 'periode_akhir' => now(),
            'subtotal' => 100000, 'ppn' => 0, 'total' => 100000, 'status' => 'terbit',
        ]);

        $html = Livewire::test(AttentionWidget::class)->html();

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        $xpath = new \DOMXPath($dom);
        foreach (['hold' => ['cage', $hold->id], 'invoice' => ['invoice', $invoice->id]] as $category => [$kind, $id]) {
            $card = $xpath->query("//section[@data-category='{$category}']//button[contains(@class,'wms-kanban-card')]")->item(0);
            $this->assertNotNull($card);
            $this->assertStringContainsString('open-record-drawer', $card->getAttribute('x-on:click'));
            $this->assertStringContainsString("kind: '{$kind}'", $card->getAttribute('x-on:click'));
            $this->assertStringContainsString("id: {$id}", $card->getAttribute('x-on:click'));
        }
    }

    /**
     * Empty state sekarang punya pesan positif + ikon check ("Semua
     * cage aman", dst) menggantikan "Tidak ada." polos -- pastikan
     * benar-benar muncul begitu ketiga daftar kosong, bukan cuma
     * div kosong.
     */
    public function test_empty_state_shows_reassuring_message(): void
    {
        $this->actingAs(User::factory()->create());

        $html = Livewire::test(AttentionWidget::class)->html();

        $this->assertStringContainsString('Semua cage aman.', $html);
        $this->assertStringContainsString('Tidak ada yang mendekati expiry.', $html);
        $this->assertStringContainsString('Tidak ada piutang menunggak.', $html);
    }

    /**
     * Bug ditemukan & diperbaiki bersamaan dengan Laporan Okupansi
     * (2026-09-08, akar masalah sama persis): `lg:grid-cols-3` TIDAK ADA
     * di compiled CSS Filament, jadi 3 seksi (Cage Hold/Damaged,
     * Mendekati Expiry, Invoice Belum Lunas) tidak pernah sejajar di
     * layar lebar -- selalu bertumpuk 1 kolom. Diganti class custom
     * `wms-attention-grid` (aturan grid-template-columns sungguhan,
     * didefinisikan di resources/css/wms/compatibility.css, termasuk media
     * query @media (min-width: 1024px) supaya beberapa kolom cuma aktif di
     * layar lebar). Widget sendiri cuma bisa dites pakai CLASS-nya
     * (aturan CSS-nya didaftarkan di level Panel, bukan widget --
     * dicek terpisah via full page request ke Dashboard, satu-satunya
     * halaman yang merender widget ini).
     */
    public function test_uses_working_custom_grid_class_not_dead_tailwind_lg_grid_cols(): void
    {
        $this->actingAs(User::factory()->create());

        $html = Livewire::test(AttentionWidget::class)->html();

        $this->assertStringContainsString('wms-attention-grid', $html);
        $this->assertStringNotContainsString('grid grid-cols-1 gap-6 lg:grid-cols-3', $html);
    }

    public function test_dashboard_page_serves_the_attention_grid_css_rule_with_media_query(): void
    {
        $this->actingAs(User::factory()->create());

        $response = $this->get(Dashboard::getUrl());

        $response->assertOk();
        $response->assertSee('build/assets/admin-', false);
        $css = $this->compiledPanelCss();
        $this->assertStringContainsString('.wms-attention-grid', $css);
        $this->assertMatchesRegularExpression('/@media\s*\(min-width:\s*1024px\)/', $css);
        $this->assertMatchesRegularExpression('/grid-template-columns:\s*repeat\(2,\s*minmax\(0,\s*1fr\)\)/', $css);
    }
}
