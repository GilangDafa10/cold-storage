<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Pick;
use App\Models\Setting;
use App\Models\User;
use App\Services\Billing\BillingBlocked;
use App\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class PendingGateOutService
{
    public const BILLING_BLOCKED = 40901;

    public const REVIEW_BLOCKED = 40902;

    public function outstandingReviews(?int $customerId = null, ?Carbon $month = null): Builder
    {
        return Pick::where('gateout_invoice_review', true)->whereNull('gateout_invoice_reviewed_at')
            ->when($customerId, fn ($q) => $q->whereHas('outboundOrder', fn ($o) => $o->where('customer_id', $customerId)))
            ->when($month, fn ($q) => $q->where('gateout_at', '<=', $month->copy()->endOfMonth()->endOfDay()));
    }

    public function query(?int $customerId = null, ?Carbon $month = null): Builder
    {
        return Pick::query()->whereNotNull('picked_at')->whereNull('gateout_at')
            ->when($customerId, fn ($q) => $q->whereHas('outboundOrder', fn ($order) => $order->where('customer_id', $customerId)))
            ->when($month, fn ($q) => $q->where('picked_at', '<=', $month->copy()->endOfMonth()->endOfDay()));
    }

    public function warningMinutes(): int
    {
        return max(1, (int) (Setting::forPrintConfig()?->gateout_warning_minutes ?? 120));
    }

    public function overdue(): Builder
    {
        return $this->query()->where('picked_at', '<=', now()->subMinutes($this->warningMinutes()));
    }

    public function assertBillable(Customer $customer, Carbon $month): void
    {
        $unconfirmedDock = Pick::whereNull('picked_at')->whereNotNull('pda_device_id')->where('pda_claimed_at', '<=', $month->copy()->endOfMonth()->endOfDay())
            ->whereHas('outboundOrder', fn ($q) => $q->where('customer_id', $customer->id)->where('dock_finalization', true))->exists();
        if ($unconfirmedDock) {
            throw new BillingBlocked('Invoice diblokir: ada tugas loading dock yang masih disiapkan di PDA. Sinkronkan hasil muat atau lepaskan tugas yang belum dikerjakan sebelum menghitung tagihan.', self::BILLING_BLOCKED);
        }
        $query = $this->query($customer->id, $month);
        $count = (clone $query)->count();
        if (! $count) {
            if ($this->outstandingReviews($customer->id, $month)->exists()) {
                throw new BillingBlocked('Invoice diblokir: ada tanggal keluar yang memerlukan peninjauan tagihan lama. Supervisor perlu memeriksa invoice terkait dan mencatat hasil peninjauan.', self::REVIEW_BLOCKED);
            }

            return;
        }
        $codes = (clone $query)->with('cage.cageAsset')->orderBy('picked_at')->limit(3)->get()->map(fn ($pick) => $pick->cage?->cage_id ?? '#'.$pick->id)->implode(', ');
        throw new BillingBlocked("Invoice diblokir: {$count} pengambilan belum dikonfirmasi keluar gudang ({$codes}). Selesaikan konfirmasi dan waktu keluar sebenarnya terlebih dahulu.", self::BILLING_BLOCKED);
    }

    public function acknowledgeReview(Pick $context, User $user, string $note): void
    {
        abort_unless($user->role === UserRole::SUPERVISOR, 403);
        validator(['note' => $note], ['note' => 'required|string|min:5|max:1000'])->validate();
        app(StockReservationService::class)->run($context->outboundOrder->customer_id, function () use ($context, $user, $note) {
            $pick = $this->outstandingReviews()->whereKey($context->id)->lockForUpdate()->firstOrFail();
            $pick->update(['gateout_invoice_reviewed_at' => now(), 'gateout_invoice_reviewed_by' => $user->id, 'gateout_invoice_review_note' => trim($note)]);
            ActivityLogger::record('invoicing.review_exit', 'picks', $pick->id);
        });
    }
}
