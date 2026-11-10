<?php

use App\Console\Commands\PrepareMonthlyInvoices;
use App\Console\Commands\RemindIncompleteSkus;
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
