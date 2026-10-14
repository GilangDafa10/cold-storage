<?php

namespace App\Console\Commands;

use App\Models\Cage;
use App\Models\InvoiceLine;
use App\Models\PricingType;
use App\Models\Setting;
use App\Services\Billing\BillingCalculator;
use App\Services\Billing\BillingInputFactory;
use App\Services\InvoiceGenerationService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class AuditCageBilling extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cold-storage:audit-billing
        {cage : Kode aset fisik (mis. A-0002)}
        {--cycle= : ID siklus isi; wajib jika aset mempunyai beberapa siklus}
        {--month= : Bulan tagihan YYYY-MM, default bulan lalu}
        {--json : Keluarkan hasil JSON untuk bot/server}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Periksa histori, gate-out, ledger lama, dan preview billing satu cage (read-only)';

    /**
     * Execute the console command.
     */
    public function handle(BillingInputFactory $factory, BillingCalculator $calculator, InvoiceGenerationService $billing): int
    {
        $value = $this->option('month') ?? now()->subMonthNoOverflow()->format('Y-m');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
            $this->error('Bulan harus berformat YYYY-MM.');

            return self::FAILURE;
        }
        $month = Carbon::createFromFormat('!Y-m', $value);
        $query = Cage::query()->whereHas('cageAsset', fn ($q) => $q->where('kode', $this->argument('cage')))
            ->with(['cageAsset', 'customer.rateCards.pricingType', 'product', 'pricingType']);
        if ($this->option('cycle') !== null) {
            $query->whereKey($this->option('cycle'));
        }
        $cages = $query->get();
        if ($cages->count() !== 1) {
            $this->error($cages->isEmpty() ? 'Cage/siklus tidak ditemukan.' : 'Aset memiliki beberapa siklus. Pilih --cycle=ID: '.$cages->pluck('id')->implode(', '));

            return self::FAILURE;
        }
        $cage = $cages->first();
        // preview memakai Setting::current(); jangan biarkan command read-only
        // membuat row setting secara implisit pada database yang belum siap.
        if (Setting::query()->whereKey(1)->doesntExist()) {
            $this->error('Pengaturan aplikasi belum tersedia. Lengkapi Pengaturan sebelum audit billing.');

            return self::FAILURE;
        }
        $input = $factory->fromCage($cage);
        $cards = $cage->customer->rateCards->filter(fn ($card) => in_array($card->pricingType->billing_basis, PricingType::STORAGE_BASES, true));
        $typeId = $cage->pricing_type_id;
        if ($typeId === null && $cards->pluck('pricing_type_id')->unique()->count() === 1) {
            $typeId = $cards->first()->pricing_type_id;
        }
        $cards = $typeId !== null ? $cards->where('pricing_type_id', $typeId) : collect();
        $card = $cards->first(fn ($r) => $r->product_id === $cage->product_id)
            ?? $cards->first(fn ($r) => $r->product_id === null);
        $calculated = $card ? $calculator->calculate($input, $factory->rateFrom($card), $month) : [];
        $preview = $billing->previewForCustomer($cage->customer, $month);
        $result = [
            'cage' => $cage->cage_id,
            'cycle_id' => $cage->id,
            'billing_month' => $value,
            'tgl_masuk' => $cage->tgl_masuk->toDateString(),
            'net_kg_saat_ini' => (float) $cage->net_kg,
            'net_kg_masuk' => $input->initialKg,
            'kg_tersimpan_akhir_bulan_billing' => $input->kgAt($month->copy()->endOfMonth()),
            'rate_card_id' => $card?->id,
            'movements' => $factory->auditMovements($cage),
            'calculated_lines_before_ledger' => collect($calculated)->map(fn ($l) => [
                'jenis' => $l->jenisBaris, 'kg' => $l->kg, 'hari' => $l->hari,
                'jumlah' => $l->jumlah, 'deskripsi' => $l->deskripsi,
            ])->all(),
            'recorded_invoice_lines' => InvoiceLine::query()
                ->where(fn ($q) => $q->where('cage_id', $cage->id)->orWhereIn('id', $cage->stockMovements()->whereNotNull('invoice_line_id')->select('invoice_line_id')))
                ->get(['id', 'invoice_id', 'deskripsi', 'kg', 'hari', 'jumlah', 'periode_awal', 'periode_akhir', 'ledger_key'])->toArray(),
            'pending_preview_lines_for_cycle' => collect($preview['lines'])->where('cage_id', $cage->id)->values()->all(),
            'warnings' => $preview['warnings'],
            'blocked' => $preview['blocked'],
            'notes' => [
                'Tanggal keluar billing mengikuti gate-out. OUT tanpa referensi pick memakai tanggal movement.',
                'Baris lama yang sudah ditagih dan ledger tersimpan tidak ditagih ulang. Preview adalah tagihan pending, bukan seluruh biaya historis.',
                'calculated_lines_before_ledger hanya bulan yang diminta; pending_preview juga dapat berisi tunggakan bulan sebelumnya.',
            ],
        ];
        if (! $this->option('json')) {
            $this->info('READ ONLY: tidak ada stok/invoice yang diubah.');
        }
        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
