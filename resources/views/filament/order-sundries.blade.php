@if($orderId && $this->currentOrder)
    <section class="rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900" aria-label="Sundries order">
        <div class="flex items-center justify-between gap-3">
            <strong>Sundries</strong>
            {{ $this->addSundryAction }}
        </div>
        @forelse($this->currentOrder->sundryCharges as $charge)
            <div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-3">
                <div>
                    <p>{{ $charge->description }} · {{ $charge->quantity }} {{ $charge->unit }} × Rp {{ number_format((float) $charge->rate, 2, ',', '.') }}</p>
                    <p class="text-sm text-gray-500">{{ $charge->occurred_on->format('d/m/Y') }} · {{ $charge->cancelled_at ? 'Dibatalkan' : ($charge->invoice_line_id ? 'Masuk invoice' : 'Belum ditagih') }}</p>
                </div>
                <div class="flex items-center gap-3">
                    <strong>Rp {{ number_format((float) $charge->amount, 2, ',', '.') }}</strong>
                    @if(!$charge->cancelled_at && !$charge->invoice_line_id)
                        <x-filament::icon-button icon="heroicon-o-trash" color="danger" label="Batalkan Sundries" tooltip="Batalkan Sundries" wire:click="mountAction('cancelSundry', {charge: {{ $charge->id }}})" />
                    @endif
                </div>
            </div>
        @empty
            <p class="mt-2 text-sm text-gray-500">Belum ada biaya tambahan pada order ini.</p>
        @endforelse
    </section>
@endif
