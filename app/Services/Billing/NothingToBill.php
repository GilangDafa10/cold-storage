<?php

namespace App\Services\Billing;

/** Dilempar di dalam transaksi pembuatan invoice bila SEMUA baris ternyata sudah ditagih (invoice kosong dibatalkan). */
class NothingToBill extends \RuntimeException {}
