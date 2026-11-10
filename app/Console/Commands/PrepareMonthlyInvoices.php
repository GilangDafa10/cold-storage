<?php

namespace App\Console\Commands;

use App\Services\Billing\BillingBlocked;
use App\Services\MonthlyInvoiceService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class PrepareMonthlyInvoices extends Command
{
    protected $signature = 'invoices:prepare-monthly {--month= : Bulan tagihan YYYY-MM; bawaan bulan sebelumnya (WIB)}';

    protected $description = 'Siapkan draft invoice bulanan seluruh pelanggan tanpa menerbitkannya';

    public function handle(MonthlyInvoiceService $service): int
    {
        $input = $this->option('month');
        if ($input !== null && (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $input))) {
            $this->error('Format bulan harus YYYY-MM, contoh 2026-10.');

            return self::INVALID;
        }
        $month = $input !== null
            ? Carbon::createFromFormat('!Y-m', $input, 'Asia/Jakarta')
            : now('Asia/Jakarta')->subMonthNoOverflow()->startOfMonth();
        try {
            $results = $service->prepare($month);
        } catch (BillingBlocked $error) {
            $this->error($error->getMessage());

            return self::INVALID;
        }
        $counts = $results->countBy('status');
        $this->info('Bulan '.$month->format('Y-m').': '.($counts['ready'] ?? 0).' siap ditinjau, '
            .($counts['blocked'] ?? 0).' tertahan, '.($counts['empty'] ?? 0).' tanpa tagihan, '
            .($counts['issued'] ?? 0).' sudah terbit/lunas, '.($counts['failed'] ?? 0).' gagal.');
        foreach ($results->whereIn('status', ['blocked', 'failed']) as $result) {
            $this->warn('Pelanggan #'.$result->customer_id.': '.implode(' ', $result->messages));
        }

        return ($counts['failed'] ?? 0) > 0 ? self::FAILURE : self::SUCCESS;
    }
}
