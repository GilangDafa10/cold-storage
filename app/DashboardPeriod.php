<?php

namespace App;

use Illuminate\Support\Carbon;

/**
 * Rentang waktu yang bisa dipilih user di Dashboard/Home (2026-09-04,
 * permintaan user: "jangan today aja, bisa di set hari ini 7 hari 1
 * bulan 1 tahun").
 *
 * SATU sumber kebenaran untuk: opsi filter yang tampil di layar
 * (App\Filament\Pages\Dashboard::filtersForm()), rentang tanggal yang
 * dipakai widget angka & chart (lewat trait
 * App\Filament\Widgets\Concerns\HasDashboardPeriod), DAN rentang
 * pembanding "periode sebelumnya". Sengaja enum di App\ (bukan array
 * konstanta di salah satu widget) supaya keempat pemakainya tidak bisa
 * mencong sendiri-sendiri -- pola yang sama dengan App\CageStatus.
 *
 * Catatan penting soal 1 tahun: rentangnya BUKAN 365 hari mundur, tapi
 * 12 bulan kalender mundur sampai awal bulan (mis. hari ini 4 Sep 2026 ->
 * mulai 1 Okt 2025). Itu supaya bucket chart-nya pas 12 batang bulanan
 * penuh, bukan 13 batang dengan bulan pertama & terakhir terpotong
 * separuh (yang bikin batang pertama selalu kelihatan "anjlok" padahal
 * cuma periodenya yang lebih pendek).
 */
enum DashboardPeriod: string
{
    case TODAY = 'today';
    case WEEK = '7d';
    case MONTH = '30d';
    case YEAR = '1y';

    public static function default(): self
    {
        // 7 hari, BUKAN hari ini -- chart dengan satu titik data tidak
        // memberi informasi apa pun saat pertama halaman dibuka, dan
        // keluhan awal user memang "jangan today aja". "Hari Ini" tetap
        // ada sebagai pilihan pertama di filter.
        return self::WEEK;
    }

    /**
     * Nilai filter datang dari state form Livewire (bisa null saat
     * pertama render, bisa string apa pun kalau user mengutak-atik
     * payload) -- selalu dinormalkan lewat sini, jangan `from()` mentah
     * yang melempar ValueError.
     */
    public static function fromFilter(mixed $value): self
    {
        return (is_string($value) ? self::tryFrom($value) : null) ?? self::default();
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $period) => [$period->value => $period->label()])
            ->all();
    }

    /** Label pendek untuk tombol filter & akhiran judul kartu ("Inbound 7 Hari"). */
    public function label(): string
    {
        return match ($this) {
            self::TODAY => 'Hari Ini',
            self::WEEK => '7 Hari',
            self::MONTH => '30 Hari',
            self::YEAR => '1 Tahun',
        };
    }

    /** Label panjang untuk judul chart / subjudul halaman. */
    public function rangeLabel(): string
    {
        return match ($this) {
            self::TODAY => 'Hari Ini',
            self::WEEK => '7 Hari Terakhir',
            self::MONTH => '30 Hari Terakhir',
            self::YEAR => '12 Bulan Terakhir',
        };
    }

    /** Label pembanding di deskripsi kartu angka. */
    public function comparisonLabel(): string
    {
        return match ($this) {
            self::TODAY => 'dari kemarin',
            self::WEEK => 'dari 7 hari sebelumnya',
            self::MONTH => 'dari 30 hari sebelumnya',
            self::YEAR => 'dari 12 bulan sebelumnya',
        };
    }

    public function start(): Carbon
    {
        return match ($this) {
            self::TODAY => today(),
            self::WEEK => today()->subDays(6),
            self::MONTH => today()->subDays(29),
            self::YEAR => today()->startOfMonth()->subMonthsNoOverflow(11),
        };
    }

    /**
     * Akhir rentang selalu akhir HARI INI. `endOfDay()` (bukan `today()`
     * polos) supaya kolom bertipe datetime (`picks.picked_at`) ikut
     * kehitung sampai transaksi terakhir hari ini, bukan cuma yang
     * kebetulan jam 00:00:00. Kolom bertipe date (`tanggal`, `tgl_masuk`)
     * tetap aman dibandingkan ke nilai ini di SQLite maupun Postgres.
     */
    public function end(): Carbon
    {
        return today()->endOfDay();
    }

    /** Awal rentang pembanding — sepanjang rentang utama, digeser mundur. */
    public function previousStart(): Carbon
    {
        return match ($this) {
            self::TODAY => today()->subDay(),
            self::WEEK => today()->subDays(13),
            self::MONTH => today()->subDays(59),
            self::YEAR => $this->start()->subMonthsNoOverflow(12),
        };
    }

    public function previousEnd(): Carbon
    {
        return $this->start()->subDay()->endOfDay();
    }

    /** 'day' | 'month' — satuan satu batang/titik di chart. */
    public function bucketUnit(): string
    {
        return $this === self::YEAR ? 'month' : 'day';
    }

    public function bucketCount(): int
    {
        return match ($this) {
            self::TODAY => 1,
            self::WEEK => 7,
            self::MONTH => 30,
            self::YEAR => 12,
        };
    }

    /**
     * Daftar bucket chart, urut kronologis (paling lama duluan).
     * `key` dipakai untuk mencocokkan baris data (hasil format tanggal
     * yang sama), `label` yang tampil di sumbu X.
     *
     * @return array<int, array{key: string, label: string}>
     */
    public function buckets(): array
    {
        $start = $this->start();

        return collect(range(0, $this->bucketCount() - 1))
            ->map(function (int $offset) use ($start): array {
                if ($this->bucketUnit() === 'month') {
                    $at = $start->copy()->addMonthsNoOverflow($offset);

                    return ['key' => $at->format('Y-m'), 'label' => $at->translatedFormat('M y')];
                }

                $at = $start->copy()->addDays($offset);

                return ['key' => $at->toDateString(), 'label' => $at->translatedFormat('j M')];
            })
            ->all();
    }

    /** Format kunci bucket untuk satu tanggal, dipakai saat mengelompokkan baris. */
    public function bucketKeyFor(Carbon $date): string
    {
        return $this->bucketUnit() === 'month' ? $date->format('Y-m') : $date->toDateString();
    }
}
