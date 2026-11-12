<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReceiptNumberGenerator
{
    public function generate(): string
    {
        do {
            // Database identity allocation is concurrent-safe, without locking a shared counter row.
            $number = DB::table('receipt_number_allocations')->insertGetId([]);
            if ($number > 99999999) {
                throw ValidationException::withMessages(['receipt_number' => 'Nomor penerimaan sudah mencapai batas. Hubungi Supervisor.']);
            }
            $code = 'R'.str_pad((string) $number, 8, '0', STR_PAD_LEFT);
        } while (DB::table('cage_assets')->where('kode', $code)->orWhere('barcode', $code)->exists());

        return $code;
    }
}
