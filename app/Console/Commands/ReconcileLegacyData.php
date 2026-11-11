<?php

namespace App\Console\Commands;

use App\CageStatus;
use App\FifoMode;
use App\Models\Cage;
use App\Models\InboundOrder;
use App\Models\Pick;
use App\Services\ActivityLogger;
use App\Services\CageCodeGenerator;
use App\Services\FifoGroupingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcileLegacyData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cold-storage:reconcile-legacy
        {--apply : Simpan perubahan; default hanya dry-run}
        {--codes : Isi Code kosong memakai format aktif dan lokasi tersimpan}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Rekonsiliasi status inbound dan metadata FIFO lama tanpa mengubah stok/invoice';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $this->info($apply ? 'APPLY: perubahan dicatat di Log Aktivitas.' : 'DRY RUN: tidak ada data yang disimpan.');
        $counts = ['inbound' => 0, 'fifo' => 0, 'code' => 0, 'skipped' => 0];

        // Saat apply, semua perubahan dan log tersimpan atomik.
        DB::transaction(function () use ($apply, &$counts): void {
            InboundOrder::query()->withCount([
                'cages',
                'cages as pending_cages_count' => fn ($q) => $q->where('status', CageStatus::PENDING),
            ])->when($apply, fn ($q) => $q->lockForUpdate())->orderBy('id')->chunkById(200, function ($orders) use ($apply, &$counts): void {
                foreach ($orders as $order) {
                    if ($order->cages_count === 0) {
                        continue;
                    }
                    $status = $order->pending_cages_count > 0 ? 'proses' : 'selesai';
                    if ($order->status !== $status) {
                        $this->line("Inbound {$order->no}: {$order->status} -> {$status}");
                        $counts['inbound']++;
                        if ($apply) {
                            $order->syncStatusFromCages();
                            ActivityLogger::record('maintenance.reconcile_inbound', 'inbound_orders', $order->id);
                        }
                    }
                }
            });

            Pick::query()->with(['cage.customer', 'cage.product', 'cage.inboundOrder'])
                ->when($apply, fn ($q) => $q->lockForUpdate())
                ->orderBy('id')->chunkById(200, function ($picks) use ($apply, &$counts): void {
                    foreach ($picks as $pick) {
                        if (filled($pick->fifo_mode_snapshot) && filled($pick->fifo_group_key)
                            && filled($pick->fifo_group_label) && filled($pick->fifo_selection_reason)) {
                            continue;
                        }
                        $cage = $pick->cage;
                        if (! $cage?->customer || ! $cage->product || ! $cage->tgl_masuk) {
                            $this->warn("Pick #{$pick->id}: dilewati, sumber kelompok tidak lengkap.");
                            $counts['skipped']++;

                            continue;
                        }
                        $mode = filled($pick->fifo_mode_snapshot) ? FifoMode::tryFrom($pick->fifo_mode_snapshot) : null;
                        if (filled($pick->fifo_mode_snapshot) && $mode === null) {
                            $this->warn("Pick #{$pick->id}: dilewati, mode snapshot tidak dikenal.");
                            $counts['skipped']++;

                            continue;
                        }
                        // Key yang tersimpan juga menjadi bukti mode historis.
                        if ($mode === null && filled($pick->fifo_group_key)) {
                            $mode = match (strstr($pick->fifo_group_key, ':', true)) {
                                'date' => FifoMode::STRICT,
                                'inbound' => FifoMode::INBOUND_ORDER,
                                'week' => FifoMode::CALENDAR_WEEK,
                                'month' => FifoMode::CALENDAR_MONTH,
                                'expiry' => FifoMode::FEFO,
                                'arrival' => FifoMode::ARRIVAL_WINDOW,
                                default => null,
                            };
                            if ($mode === null) {
                                $this->warn("Pick #{$pick->id}: dilewati, key kelompok tidak dikenal.");
                                $counts['skipped']++;

                                continue;
                            }
                        }
                        $historicalModeKnown = $mode !== null;
                        $snapshot = app(FifoGroupingService::class)->snapshot($cage, $mode);
                        if (filled($pick->fifo_group_key) && $pick->fifo_group_key !== $snapshot['fifo_group_key']) {
                            $this->warn("Pick #{$pick->id}: dilewati, key lama berbeda dari data cage.");
                            $counts['skipped']++;

                            continue;
                        }
                        $changes = array_filter($snapshot, fn ($value, $key) => blank($pick->{$key}), ARRAY_FILTER_USE_BOTH);
                        if (blank($pick->fifo_selection_reason)) {
                            $basis = $historicalModeKnown ? 'mode snapshot tersimpan' : 'pengaturan saat rekonsiliasi';
                            $reason = filled($pick->alasan_override)
                                ? 'Override manual: '.$pick->alasan_override
                                : 'alasan pemilihan asli tidak tersedia';
                            $changes['fifo_selection_reason'] = "Data lama: kelompok direkonstruksi dari {$basis}; {$reason}.";
                        } elseif (! $historicalModeKnown && $changes !== []) {
                            $changes['fifo_selection_reason'] = 'Data lama: kelompok direkonstruksi dari pengaturan saat rekonsiliasi; alasan tersimpan: '.$pick->fifo_selection_reason;
                        }
                        if ($changes !== []) {
                            $this->line("Pick #{$pick->id}: ".$snapshot['fifo_group_label'].' (rekonstruksi data lama)');
                            $counts['fifo']++;
                            if ($apply) {
                                $pick->update($changes);
                                ActivityLogger::record('maintenance.reconcile_fifo', 'picks', $pick->id);
                            }
                        }
                    }
                });

            if ($this->option('codes')) {
                Cage::query()->where(fn ($q) => $q->whereNull('nomor_code')->orWhere('nomor_code', ''))
                    ->where('status', '!=', CageStatus::PENDING)
                    ->with(['location', 'product', 'cageAsset'])->orderBy('id')
                    ->when($apply, fn ($q) => $q->lockForUpdate())
                    ->chunkById(200, function ($cages) use ($apply, &$counts): void {
                        foreach ($cages as $cage) {
                            if (! $cage->location || ! $cage->product || ! $cage->cageAsset || ! $cage->tgl_masuk) {
                                $this->warn("Cage cycle #{$cage->id}: Code dilewati, sumber tidak lengkap.");
                                $counts['skipped']++;

                                continue;
                            }
                            $this->line("Code {$cage->cage_id} / cycle #{$cage->id}: format aktif, lokasi tersimpan, qty awal.");
                            $counts['code']++;
                            if ($apply) {
                                app(CageCodeGenerator::class)->assign($cage);
                                ActivityLogger::record('maintenance.reconcile_code', 'cages', $cage->id);
                            }
                        }
                    });
            }
        });

        $this->info("Ringkasan: inbound={$counts['inbound']}, fifo={$counts['fifo']}, code={$counts['code']}, dilewati={$counts['skipped']}.");

        return self::SUCCESS;
    }
}
