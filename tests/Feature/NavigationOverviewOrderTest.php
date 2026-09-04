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
 *
 * Sidebar consolidation (2026-09-04, user minta sidebar dirampingkan):
 * group "Putaway" (dulu cuma 2 item: Overview + Scan Putaway) digabung
 * ke group "Inbound" -- lihat komentar lengkap di PutawayOverview.php.
 * PutawayOverview navigationLabel-nya diganti jadi 'Overview Putaway'
 * (bukan 'Overview' lagi) supaya tidak dobel sama Overview milik Inbound
 * sendiri yang tetap dikunci di posisi teratas grup. Daftar grup di bawah
 * dikurangi dari 6 jadi 5.
 */
class NavigationOverviewOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_is_the_first_item_in_every_group_that_has_one(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $groups = collect(filament()->getNavigation());

        foreach (['Inbound', 'Outbound', 'Invoicing', 'Master Data', 'Laporan'] as $groupLabel) {
            $group = $groups->first(fn ($g) => $g->getLabel() === $groupLabel);
            $this->assertNotNull($group, "Grup navigasi '{$groupLabel}' tidak ditemukan.");

            $labels = Collection::make($group->getItems())->map(fn ($item) => $item->getLabel());

            $this->assertSame('Overview', $labels->first(), "Item pertama di grup '{$groupLabel}' harusnya 'Overview', dapat: ".$labels->implode(' | '));
        }
    }

    public function test_putaway_group_no_longer_exists_and_its_pages_live_under_inbound(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $groups = collect(filament()->getNavigation());

        $this->assertNull($groups->first(fn ($g) => $g->getLabel() === 'Putaway'), "Grup 'Putaway' seharusnya sudah digabung ke 'Inbound', tapi masih ditemukan berdiri sendiri.");

        $inboundGroup = $groups->first(fn ($g) => $g->getLabel() === 'Inbound');
        $this->assertNotNull($inboundGroup, "Grup navigasi 'Inbound' tidak ditemukan.");

        $labels = Collection::make($inboundGroup->getItems())->map(fn ($item) => $item->getLabel());

        $this->assertTrue($labels->contains('Overview Putaway'), "Grup 'Inbound' harusnya berisi 'Overview Putaway', dapat: ".$labels->implode(' | '));
        $this->assertTrue($labels->contains('Scan Putaway'), "Grup 'Inbound' harusnya berisi 'Scan Putaway', dapat: ".$labels->implode(' | '));
    }
}
