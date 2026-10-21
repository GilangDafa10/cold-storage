<?php

namespace App\Models\Concerns;

use App\Models\OrderDateCorrection;
use App\Services\ActivityLogger;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

trait GuardsOrderDateCorrections
{
    protected ?string $dateCorrectionReason = null;

    protected ?array $pendingDateCorrection = null;

    public function setDateCorrectionReasonAttribute(?string $value): void
    {
        $this->dateCorrectionReason = trim($value ?? '');
    }

    public function getDateCorrectionReasonAttribute(): ?string
    {
        return $this->dateCorrectionReason;
    }

    protected function movesOrderDateBackwards(): bool
    {
        return $this->exists && $this->isDirty('tanggal')
            && $this->getRawOriginal('tanggal') !== null && $this->tanggal !== null
            && $this->tanggal->lt(Carbon::parse($this->getRawOriginal('tanggal'))->startOfDay());
    }

    public function save(array $options = [])
    {
        if (! $this->movesOrderDateBackwards()) {
            return parent::save($options);
        }

        return $this->getConnection()->transaction(function () use ($options) {
            $current = static::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            if ($current->tanggal->toDateString() !== Carbon::parse($this->getRawOriginal('tanggal'))->toDateString()) {
                throw ValidationException::withMessages(['data.tanggal' => 'Tanggal order sudah berubah. Muat ulang sebelum melakukan koreksi.']);
            }

            return parent::save($options);
        });
    }

    public static function bootGuardsOrderDateCorrections(): void
    {
        static::updating(function ($order): void {
            $order->pendingDateCorrection = null;
            if (! $order->movesOrderDateBackwards()) {
                return;
            }
            $user = auth()->user();
            abort_unless($user?->role?->canAccessBackOffice() && $user->is_active, 403);
            validator(['data' => ['date_correction_reason' => $order->dateCorrectionReason]], [
                'data.date_correction_reason' => ['required', 'string', 'min:5', 'max:1000'],
            ], ['data.date_correction_reason.required' => 'Isi alasan koreksi tanggal mundur.',
                'data.date_correction_reason.min' => 'Alasan koreksi minimal 5 karakter.'])->validate();
            $order->pendingDateCorrection = [
                'order_type' => $order::class, 'order_id' => $order->getKey(),
                'old_date' => Carbon::parse($order->getRawOriginal('tanggal'))->toDateString(),
                'new_date' => $order->tanggal->toDateString(), 'reason' => $order->dateCorrectionReason,
                'user_id' => $user->id, 'actor_name' => $user->name, 'recorded_at' => now(),
            ];
        });
        static::updated(function ($order): void {
            if ($order->pendingDateCorrection === null) {
                return;
            }
            $correction = OrderDateCorrection::create($order->pendingDateCorrection);
            ActivityLogger::record('order.date_correction', 'order_date_corrections', $correction->id);
            $order->pendingDateCorrection = null;
            $order->dateCorrectionReason = null;
        });
    }
}
