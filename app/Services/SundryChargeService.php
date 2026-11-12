<?php

namespace App\Services;

use App\Models\InboundOrder;
use App\Models\OutboundOrder;
use App\Models\RateCard;
use App\Models\SundryCharge;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SundryChargeService
{
    public function options(InboundOrder|OutboundOrder $order): array
    {
        return RateCard::where('customer_id', $order->customer_id)->whereNull('product_id')
            ->whereHas('pricingType', fn ($q) => $q->where('billing_basis', 'transaction')->where('trigger', 'sundries'))
            ->with('pricingType')->get()->mapWithKeys(fn (RateCard $rate) => [$rate->id => $rate->pricingType->nama.' · Rp '.number_format((float) $rate->tarif, 2, ',', '.').' / '.$rate->pricingType->unit])->all();
    }

    public function add(InboundOrder|OutboundOrder $order, array $data, User $actor): SundryCharge
    {
        $this->authorize($actor);
        $data = Validator::make($data, [
            'request_token' => 'required|uuid', 'rate_card_id' => 'required|integer',
            'quantity' => 'required|numeric|min:0.01|max:1000000|decimal:0,2',
            'occurred_on' => 'required|date_format:Y-m-d|before_or_equal:today',
        ])->validate();

        return app(StockReservationService::class)->run($order->customer_id, function () use ($order, $data, $actor) {
            $source = $order->newQuery()->lockForUpdate()->findOrFail($order->id);
            if ($source->customer_id !== $order->customer_id) {
                throw ValidationException::withMessages(['rate_card_id' => 'Pelanggan order berubah. Muat ulang halaman.']);
            }
            $column = $order instanceof InboundOrder ? 'inbound_id' : 'outbound_id';
            if ($existing = SundryCharge::where('request_token', $data['request_token'])->first()) {
                if ($source->id !== $existing->$column || $existing->customer_id !== $source->customer_id
                    || $existing->rate_card_id !== (int) $data['rate_card_id']
                    || (float) $existing->quantity !== (float) $data['quantity']
                    || $existing->occurred_on->toDateString() !== $data['occurred_on']) {
                    throw ValidationException::withMessages(['rate_card_id' => 'Permintaan Sundries berubah. Buka ulang formulir.']);
                }

                return $existing;
            }
            if ($data['occurred_on'] < $source->tanggal->toDateString()) {
                throw ValidationException::withMessages(['occurred_on' => 'Tanggal layanan tidak boleh sebelum tanggal order.']);
            }
            $rate = RateCard::whereKey($data['rate_card_id'])->where('customer_id', $source->customer_id)
                ->whereNull('product_id')->with('pricingType')->lockForUpdate()->first();
            if (! $rate || $rate->pricingType?->billing_basis !== 'transaction' || $rate->pricingType?->trigger !== 'sundries'
                || ! in_array($rate->pricingType->unit, ['Item', 'KG', 'Kejadian'], true)) {
                throw ValidationException::withMessages(['rate_card_id' => 'Pilih tarif Sundries pelanggan ini dengan satuan Item, KG, atau Kejadian.']);
            }
            if ((float) $rate->tarif < 0 || (float) $rate->tarif > 999999999) {
                throw ValidationException::withMessages(['rate_card_id' => 'Tarif Sundries di luar batas. Periksa master tarif.']);
            }
            if ((float) $data['quantity'] * (float) $rate->tarif > 9999999999999.99) {
                throw ValidationException::withMessages(['quantity' => 'Jumlah biaya Sundries melebihi batas nominal.']);
            }
            $charge = SundryCharge::create([
                'request_token' => $data['request_token'], 'customer_id' => $source->customer_id, $column => $source->id,
                'pricing_type_id' => $rate->pricing_type_id, 'rate_card_id' => $rate->id,
                'description' => $rate->pricingType->nama, 'unit' => $rate->pricingType->unit,
                'quantity' => $data['quantity'], 'rate' => $rate->tarif,
                'amount' => round((float) $data['quantity'] * (float) $rate->tarif, 2),
                'occurred_on' => $data['occurred_on'], 'created_by' => $actor->id,
            ]);
            ActivityLogger::record('sundries.add', 'sundry_charges', $charge->id, ['order' => $source->no, 'amount' => $charge->amount]);

            return $charge;
        });
    }

    public function cancel(InboundOrder|OutboundOrder $order, int $id, User $actor): void
    {
        $this->authorize($actor);
        app(StockReservationService::class)->run($order->customer_id, function () use ($order, $id) {
            $column = $order instanceof InboundOrder ? 'inbound_id' : 'outbound_id';
            $charge = SundryCharge::where('customer_id', $order->customer_id)->where($column, $order->id)->lockForUpdate()->findOrFail($id);
            if ($charge->invoice_line_id) {
                throw ValidationException::withMessages(['sundries' => 'Sundries sudah masuk invoice. Koreksi melalui rincian invoice oleh Supervisor.']);
            }
            if (! $charge->cancelled_at) {
                $charge->update(['cancelled_at' => now()]);
                ActivityLogger::record('sundries.cancel', 'sundry_charges', $charge->id);
            }
        });
    }

    private function authorize(User $actor): void
    {
        $actor = $actor->fresh();
        abort_unless($actor?->is_active && $actor->role?->canAccessBackOffice(), 403);
    }
}
