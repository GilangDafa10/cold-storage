<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Product;
use Illuminate\Validation\ValidationException;

class MasterDataIdentity
{
    public static function customer(string $name): string
    {
        return hash('sha256', preg_replace('/[\s.]+/u', '', mb_strtolower(trim($name))));
    }

    public static function sku(string $code): string
    {
        return hash('sha256', mb_strtolower(preg_replace('/\s+/u', ' ', trim($code))));
    }

    public static function customerMatches(string $search): string
    {
        $term = mb_strtolower(preg_replace('/[\s.]+/u', '', trim($search)));
        if (mb_strlen($term) < 2) {
            return 'Ketik minimal 2 karakter untuk mencari.';
        }
        $names = Customer::whereRaw("LOWER(REPLACE(REPLACE(nama, '.', ''), ' ', '')) LIKE ?", ['%'.$term.'%'])
            ->orderBy('nama')->limit(8)->pluck('nama');

        return $names->isEmpty() ? 'Belum ditemukan. Periksa ejaan sebelum menambah.' : $names->implode(' · ').'. Jika sudah ada, batalkan dan pilih pelanggan tersebut.';
    }

    public static function productMatches(?int $customerId, string $search): string
    {
        if (! $customerId) {
            return 'Pilih pelanggan pemilik terlebih dahulu.';
        }
        if (mb_strlen(trim($search)) < 2) {
            return 'Ketik minimal 2 karakter untuk mencari.';
        }
        $term = '%'.mb_strtolower(trim($search)).'%';
        $names = Product::where('customer_id', $customerId)
            ->where(fn ($q) => $q->whereRaw('LOWER(kode) LIKE ?', [$term])->orWhereRaw('LOWER(deskripsi) LIKE ?', [$term]))
            ->orderBy('kode')->limit(8)->pluck('kode');

        return $names->isEmpty() ? 'Belum ditemukan untuk pelanggan ini.' : $names->implode(' · ').'. Jika sudah ada, batalkan dan pilih SKU tersebut.';
    }

    public static function validateCustomer(string $name, ?int $except = null): void
    {
        $key = self::customer($name);
        $duplicates = Customer::query()->when($except, fn ($q) => $q->whereKeyNot($except))
            ->where(fn ($q) => $q->where('name_identity', $key)->orWhereNull('name_identity'))
            ->get(['id', 'nama']);
        if ($duplicates->contains(fn ($row) => self::customer($row->nama) === $key)) {
            throw ValidationException::withMessages(['nama' => 'Pelanggan dengan nama yang sama sudah terdaftar. Cari dan gunakan pelanggan tersebut.']);
        }
    }

    public static function validateSku(int $customerId, string $code, ?int $except = null): void
    {
        $key = self::sku($code);
        $duplicates = Product::query()->where('customer_id', $customerId)
            ->when($except, fn ($q) => $q->whereKeyNot($except))
            ->where(fn ($q) => $q->where('sku_identity', $key)->orWhereNull('sku_identity'))
            ->get(['id', 'kode']);
        if ($duplicates->contains(fn ($row) => self::sku($row->kode) === $key)) {
            throw ValidationException::withMessages(['kode' => 'Kode SKU sudah terdaftar untuk pelanggan ini. Cari dan gunakan produk tersebut.']);
        }
    }
}
