<?php

namespace App\Filament\Pages;

use App\Models\Customer;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\RateCard;
use Filament\Pages\Page;

/**
 * Overview halaman pertama untuk grup menu Master Data.
 *
 * Menampilkan ringkasan jumlah record utama dan tautan cepat ke
 * masing-masing resource master data.
 */
class MasterDataOverview extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Overview';

    protected static ?int $navigationSort = -1;

    protected static ?string $title = 'Overview Master Data';

    protected static string $view = 'filament.pages.master-data-overview';

    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    public int $totalCustomers;

    public int $totalProducts;

    public int $totalPalletTypes;

    public int $totalLocations;

    public int $totalRateCards;

    public function mount(): void
    {
        $this->totalCustomers = Customer::count();
        $this->totalProducts = Product::count();
        $this->totalPalletTypes = PalletType::count();
        $this->totalLocations = Location::count();
        $this->totalRateCards = RateCard::count();
    }
}
