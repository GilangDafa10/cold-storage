<?php

namespace App\Console\Commands;

use App\Services\IncompleteSkuReminderService;
use Illuminate\Console\Command;

class RemindIncompleteSkus extends Command
{
    protected $signature = 'sku:remind-incomplete';

    protected $description = 'Kirim pengingat harian SKU sementara ke notifikasi aplikasi Admin dan Supervisor';

    public function handle(IncompleteSkuReminderService $service): int
    {
        $result = $service->send();
        $this->info($result['total'].' cage belum lengkap SKU; '.$result['sent'].' pengingat baru disimpan.');

        return self::SUCCESS;
    }
}
