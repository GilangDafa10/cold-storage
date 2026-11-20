@if($orderId && $this->currentOrder)
    @php
        $charges = $this->currentOrder->sundryCharges;
        $activeCharges = $charges->whereNull('cancelled_at');
    @endphp
    <section class="wms-sundries" aria-label="Sundries order" wire:key="outbound-sundries-{{ $orderId }}"
        x-data="{ open: $wire.entangle('sundryDetailsOpen') }">
        <header class="wms-sundries-header">
            <h2>Sundries <span class="wms-sundries-count" aria-label="{{ $activeCharges->count() }} biaya aktif">{{ $activeCharges->count() }}</span></h2>
            <div class="wms-sundries-total" aria-live="polite">
                @if($activeCharges->isNotEmpty())
                    <strong>Rp {{ number_format((float) $activeCharges->sum('amount'), 2, ',', '.') }}</strong>
                @else
                    <span>{{ $charges->isEmpty() ? 'Belum ada biaya tambahan' : 'Tidak ada biaya aktif' }}</span>
                @endif
            </div>
            <x-filament::button type="button" color="primary" size="sm" wire:click="beginSundry" wire:loading.attr="disabled" wire:target="beginSundry" aria-controls="outbound-sundry-form" :aria-expanded="$showSundryForm ? 'true' : 'false'">+ Tambah</x-filament::button>
            <x-filament::icon-button icon="heroicon-o-chevron-down" color="gray" label="Buka atau tutup rincian Sundries"
                class="wms-sundries-toggle" x-on:click="open = !open" x-bind:aria-expanded="open.toString()" aria-controls="outbound-sundry-details" />
        </header>
        <div id="outbound-sundry-details" x-show="open" x-cloak>
            <div class="wms-sundries-items">
                @forelse($charges as $charge)
                    <div class="wms-sundries-item" wire:key="sundry-{{ $charge->id }}">
                        <div class="wms-sundries-copy">
                            <strong>{{ $charge->description }}</strong>
                            <p>{{ number_format((float) $charge->quantity, 2, ',', '.') }} {{ $charge->unit }} × Rp {{ number_format((float) $charge->rate, 2, ',', '.') }} · {{ $charge->occurred_on->format('d/m/Y') }}</p>
                        </div>
                        <span class="wms-sundries-status" data-status="{{ $charge->cancelled_at ? 'cancelled' : ($charge->invoice_line_id ? 'invoiced' : 'pending') }}">{{ $charge->cancelled_at ? 'Dibatalkan' : ($charge->invoice_line_id ? 'Masuk invoice' : 'Belum ditagih') }}</span>
                        <strong class="wms-sundries-amount">Rp {{ number_format((float) $charge->amount, 2, ',', '.') }}</strong>
                        <div class="wms-sundries-item-action">
                            @if(!$charge->cancelled_at && !$charge->invoice_line_id)
                                <x-filament::icon-button icon="heroicon-o-trash" color="danger" label="Batalkan Sundries" tooltip="Batalkan Sundries" wire:click="mountAction('cancelSundry', {charge: {{ $charge->id }}})" />
                            @endif
                        </div>
                    </div>
                @empty
                    @if(!$showSundryForm)
                        <p class="wms-sundries-empty">Biaya yang ditambahkan akan tampil di sini.</p>
                    @endif
                @endforelse
            </div>
            @if($showSundryForm)
                <form id="outbound-sundry-form" class="wms-sundries-form" wire:submit="saveSundry">
                    @php($options = app(\App\Services\SundryChargeService::class)->options($this->currentOrder))
                    <h3>Tambah biaya</h3>
                    <div class="wms-sundries-fields">
                        <div>
                            <label for="sundry-service">Layanan</label>
                            <x-filament::input.wrapper :valid="!$errors->has('sundryData.rate_card_id')">
                                <x-filament::input.select id="sundry-service" wire:model="sundryData.rate_card_id" required aria-describedby="sundry-rate-error">
                                    <option value="">Pilih layanan</option>
                                    @foreach($options as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                            @error('sundryData.rate_card_id')<p id="sundry-rate-error" class="wms-sundries-error" role="alert">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="sundry-quantity">Jumlah</label>
                            <x-filament::input.wrapper :valid="!$errors->has('sundryData.quantity')">
                                <x-filament::input id="sundry-quantity" type="number" min="0.01" max="1000000" step="0.01" required wire:model="sundryData.quantity" aria-describedby="sundry-quantity-error" />
                            </x-filament::input.wrapper>
                            @error('sundryData.quantity')<p id="sundry-quantity-error" class="wms-sundries-error" role="alert">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    @if(!$options)<p class="wms-sundries-help">Belum ada layanan. Minta Supervisor menambahkan tarif Sundries untuk pelanggan ini.</p>@endif
                    <div class="wms-sundries-form-footer">
                        <div class="wms-sundries-date">
                            <label for="sundry-date">Tanggal layanan</label>
                            <x-filament::input.wrapper :valid="!$errors->has('sundryData.occurred_on')">
                                <x-filament::input id="sundry-date" type="date" required wire:model="sundryData.occurred_on" :min="$this->currentOrder->tanggal->toDateString()" :max="today()->toDateString()" aria-describedby="sundry-date-error" />
                            </x-filament::input.wrapper>
                            @error('sundryData.occurred_on')<p id="sundry-date-error" class="wms-sundries-error" role="alert">{{ $message }}</p>@enderror
                        </div>
                        <div class="wms-sundries-form-actions">
                            <x-filament::button type="button" color="gray" wire:click="dismissSundry" wire:loading.attr="disabled" wire:target="saveSundry">Batal</x-filament::button>
                            <x-filament::button type="submit" color="primary" wire:loading.attr="disabled" wire:target="saveSundry">Simpan biaya</x-filament::button>
                        </div>
                    </div>
                    @error('sundryData.request_token')<p class="wms-sundries-error" role="alert">{{ $message }}</p>@enderror
                </form>
            @endif
        </div>
    </section>
@endif
