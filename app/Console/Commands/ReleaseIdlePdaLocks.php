<?php

namespace App\Console\Commands;

use App\Services\PdaDeviceService;
use Illuminate\Console\Command;

class ReleaseIdlePdaLocks extends Command
{
    protected $signature = 'pda:release-idle';

    protected $description = 'Lepaskan kunci PDA dan tugas setelah batas waktu tanpa aktivitas operator';

    public function handle(PdaDeviceService $service): int
    {
        $this->info($service->releaseInactive().' PDA tidak aktif dilepas.');

        return self::SUCCESS;
    }
}
