<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * User minta "Overview" jadi item PALING ATAS di tiap sub-menu grup
 * sidebar (2026-09-02). `navigationSort = -1` (nilai sebelumnya)
 * TERNYATA tidak cukup -- itu JUGA nilai default Filament untuk item
 * MANA PUN yang tidak eksplisit set `navigationSort` sama sekali (lihat
 * `NavigationItem::getSort()` di vendor -- `?? -1`), jadi "Overview"
 * cuma SERI dengan semua item lain yang tidak pernah di-set, dan kalah
 * di tie-break. Dinaikkan ke -2 di 6 *Overview page (lihat komentar
 * lengkap di InboundOverview.php) -- test ini mengunci urutannya supaya
 * tidak kebobol lagi kalau suatu saat ada halaman baru ditambah dengan
 * navigationSort default (yang juga -1).
 */
class NavigationOverviewOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_is_the_first_item_in_every_group_that_has_one(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $groups = collect(filament()->getNavigation());

        foreach (['Inbound', 'Outbound', 'Putaway', 'Invoicing', 'Master Data', 'Laporan'] as $groupLabel) {
            $group = $groups->first(fn ($g) => $g->getLabel() === $groupLabel);
            $this->assertNotNull($group, "Grup navigasi '{$groupLabel}' tidak ditemukan.");

            $labels = Collection::make($group->getItems())->map(fn ($item) => $item->getLabel());

            $this->assertSame('Overview', $labels->first(), "Item pertama di grup '{$groupLabel}' harusnya 'Overview', dapat: ".$labels->implode(' | '));
        }
    }
}
