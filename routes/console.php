<?php

use App\Console\Commands\PrepareMonthlyInvoices;
use App\Console\Commands\ReleaseIdlePdaLocks;
use App\Console\Commands\RemindIncompleteSkus;
use App\Console\Commands\ReviewCustomerOutboundSpeeds;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Billing follows WIB, independent of the host timezone. Never auto-issue.
Schedule::command(PrepareMonthlyInvoices::class)
    ->monthlyOn(1, '00:10')->timezone('Asia/Jakarta')->withoutOverlapping(180)
    ->appendOutputTo(storage_path('logs/monthly-invoices.log'));

// In-app reminders only, one notification per recipient per WIB date.
Schedule::command(RemindIncompleteSkus::class)
    ->dailyAt('08:00')->timezone('Asia/Jakarta')->withoutOverlapping(30)
    ->appendOutputTo(storage_path('logs/incomplete-skus.log'));

// Suggestions only: the customer class changes exclusively after Supervisor approval.
Schedule::command(ReviewCustomerOutboundSpeeds::class)
    ->monthlyOn(1, '01:00')->timezone('Asia/Jakarta')->withoutOverlapping(120)
    ->appendOutputTo(storage_path('logs/customer-outbound-speeds.log'));

// Release only PDA ownership; stock and accepted offline receipts are preserved.
Schedule::command(ReleaseIdlePdaLocks::class)->everyMinute()->withoutOverlapping(5);
