<?php

namespace App\Console\Commands;

use App\Services\CustomerOutboundSpeedService;
use Illuminate\Console\Command;

class ReviewCustomerOutboundSpeeds extends Command
{
    protected $signature = 'customers:review-outbound-speed';

    protected $description = 'Hitung saran kecepatan keluar dari riwayat bulan lalu tanpa mengubah kelas pelanggan';

    public function handle(CustomerOutboundSpeedService $service): int
    {
        $count = $service->generate();
        $this->info($count.' saran pelanggan diperbarui. Menunggu tinjauan Supervisor.');

        return self::SUCCESS;
    }
}
