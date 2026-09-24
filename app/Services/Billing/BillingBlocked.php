<?php

namespace App\Services\Billing;

/** Generate invoice ditolak oleh aturan penagihan (bulan belum berakhir, bulan sebelumnya belum di-generate). */
class BillingBlocked extends \RuntimeException {}
