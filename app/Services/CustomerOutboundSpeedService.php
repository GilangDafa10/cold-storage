<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerSpeedReview;
use App\Models\Pick;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class CustomerOutboundSpeedService
{
    /** Closed observation window ending on the last day of the previous month (WIB). */
    public function generate(?User $actor = null): int
    {
        if ($actor !== null) {
            $this->authorize($actor);
        }
        $setting = Setting::current();
        $days = (int) ($setting->speed_history_days ?? 90);
        $end = now('Asia/Jakarta')->startOfMonth();
        $start = $end->copy()->subDays($days);
        $thresholds = [
            'fast_monthly' => (float) ($setting->speed_fast_monthly ?? 4),
            'slow_monthly' => (float) ($setting->speed_slow_monthly ?? 1),
            'fast_days' => (int) ($setting->speed_fast_days ?? 30),
            'slow_days' => (int) ($setting->speed_slow_days ?? 90),
        ];
        $count = 0;
        foreach (Customer::orderBy('id')->lazyById(100) as $customer) {
            app(StockReservationService::class)->run($customer->id, function () use ($customer, $days, $start, $end, $thresholds, &$count) {
                $customer = $customer->fresh();
                $review = CustomerSpeedReview::where('customer_id', $customer->id)
                    ->whereDate('period_end', $end->copy()->subDay())->lockForUpdate()->first();
                if ($review && in_array($review->status, ['approved', 'dismissed'], true)) {
                    return;
                }
                // Actual exits only; multiple cages / partial picks in one order count as one shipment.
                $picks = Pick::whereHas('outboundOrder', fn ($q) => $q->where('customer_id', $customer->id))
                    ->whereNotNull('picked_at')->where('gateout_at', '>=', $start)->where('gateout_at', '<', $end)
                    ->where('net_kg_keluar', '>', 0)->with('cage')->get();
                $valid = $picks->filter(fn (Pick $pick) => $pick->cage && $pick->cage->customer_id === $customer->id
                    && $pick->gateout_at->greaterThanOrEqualTo($pick->cage->tgl_masuk));
                $orders = $valid->pluck('outbound_id')->unique()->count();
                $monthly = $orders * 30 / $days;
                $kg = (float) $valid->sum('net_kg_keluar');
                $average = $kg > 0 ? $valid->sum(fn (Pick $pick) => $pick->cage->tgl_masuk->diffInSeconds($pick->gateout_at) / 86400 * (float) $pick->net_kg_keluar) / $kg : null;
                $suggested = $average === null ? null : match (true) {
                    $monthly >= $thresholds['fast_monthly'] && $average < $thresholds['fast_days'] => 'fast',
                    $monthly < $thresholds['slow_monthly'] && $average > $thresholds['slow_days'] => 'slow',
                    default => 'medium',
                };
                $values = [
                    'customer_id' => $customer->id, 'period_start' => $start->toDateString(), 'period_end' => $end->copy()->subDay()->toDateString(),
                    'history_days' => $days, 'outbound_count' => $orders, 'outbounds_per_month' => $monthly,
                    'average_storage_days' => $average, 'baseline_speed' => $customer->outbound_speed,
                    'suggested_speed' => $suggested, 'thresholds' => $thresholds,
                    'status' => $suggested === null ? 'insufficient' : 'pending',
                ];
                if ($review && collect($values)->every(fn ($value, $key) => match ($key) {
                    'period_start', 'period_end' => $review->$key->toDateString() === $value,
                    'outbounds_per_month', 'average_storage_days' => $value === null ? $review->$key === null : abs((float) $review->$key - $value) < 0.0001,
                    default => $value == $review->$key,
                })) {
                    return;
                }
                $review ??= new CustomerSpeedReview;
                $review->fill($values)->save();
                ActivityLogger::record('customer.speed_suggested', 'customers', $customer->id, ['review_id' => $review->id, 'suggested' => $suggested, 'period_end' => $values['period_end']]);
                $count++;
            });
        }

        return $count;
    }

    public function decide(Customer $customer, int $reviewId, bool $approve, User $actor): void
    {
        $this->authorize($actor);
        app(StockReservationService::class)->run($customer->id, function () use ($customer, $reviewId, $approve, $actor) {
            $current = $customer->fresh();
            $review = CustomerSpeedReview::where('customer_id', $current->id)->lockForUpdate()->findOrFail($reviewId);
            if ($review->status !== 'pending' || ! $review->suggested_speed
                || CustomerSpeedReview::where('customer_id', $current->id)->where('id', '>', $review->id)->exists()) {
                throw ValidationException::withMessages(['review' => 'Saran sudah ditinjau atau diganti. Muat ulang daftar pelanggan.']);
            }
            if ($approve && $current->outbound_speed !== $review->baseline_speed) {
                throw ValidationException::withMessages(['review' => 'Kecepatan pelanggan telah diubah manual. Hitung ulang saran sebelum menyetujui.']);
            }
            if ($approve) {
                $current->update(['outbound_speed' => $review->suggested_speed]);
            }
            $review->update(['status' => $approve ? 'approved' : 'dismissed', 'reviewed_at' => now(), 'reviewed_by' => $actor->id]);
            ActivityLogger::record('customer.speed_reviewed', 'customers', $current->id, [
                'review_id' => $review->id, 'decision' => $review->status, 'before' => $review->baseline_speed, 'suggested' => $review->suggested_speed,
            ]);
        });
    }

    public static function summary(CustomerSpeedReview $review): string
    {
        $average = $review->average_storage_days === null ? 'belum ada barang keluar' : number_format($review->average_storage_days, 1, ',', '.').' hari simpan';

        return $review->period_start->format('d/m/Y').' – '.$review->period_end->format('d/m/Y').' · '
            .$review->outbound_count.' pengiriman · '.number_format($review->outbounds_per_month, 2, ',', '.').'/bulan · '.$average;
    }

    private function authorize(User $actor): void
    {
        $actor = $actor->fresh();
        abort_unless($actor?->is_active && $actor->role?->canManageUsersAndRates(), 403);
    }
}
