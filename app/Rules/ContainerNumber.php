<?php

namespace App\Rules;

use App\Models\Setting;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ContainerNumber implements ValidationRule
{
    public function __construct(private readonly ?string $unchangedValue = null) {}

    public static function normalize(?string $value): ?string
    {
        $value = trim($value ?? '');
        if ($value === '') {
            return null;
        }
        $compact = preg_replace('/[\s-]+/u', '', strtoupper($value));

        return preg_match('/^[A-Z]{4}[0-9]{7}$/D', $compact) ? $compact : $value;
    }

    /** ISO 6346 Annex A: letter values skip 11/22/33; weights increase from 2^0 to 2^9. */
    public static function checkDigit(string $prefixAndSerial): int
    {
        if (! preg_match('/^[A-Z]{3}[UJZ][0-9]{6}$/D', $prefixAndSerial)) {
            throw new \InvalidArgumentException('Kode pemilik, kategori, atau nomor seri kontainer tidak valid.');
        }
        $sum = 0;
        foreach (str_split($prefixAndSerial) as $index => $character) {
            $value = ctype_digit($character) ? (int) $character : ord($character) - 55;
            if (! ctype_digit($character)) {
                $value += intdiv($value, 11);
            }
            $sum += $value * (1 << $index);
        }

        return ($sum % 11) % 10;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value) || ($this->unchangedValue !== null && $value === $this->unchangedValue) || ! Setting::containerValidationEnabled()) {
            return;
        }
        $number = self::normalize((string) $value);
        if (! preg_match('/^[A-Z]{3}[UJZ][0-9]{7}$/D', $number ?? '')) {
            $fail('Nomor kontainer harus 4 huruf dan 7 angka, dengan huruf keempat U, J, atau Z. Contoh: MNBU3649018.');

            return;
        }
        if ((int) $number[10] !== self::checkDigit(substr($number, 0, 10))) {
            $fail('Angka kontrol nomor kontainer tidak sesuai. Periksa kembali nomor pada kontainer atau surat jalan.');
        }
    }
}
