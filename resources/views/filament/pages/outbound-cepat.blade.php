<x-filament-panels::page x-data="quickOutboundDesk">
    @vite('resources/js/quick-outbound-scan.js')

    <quick-outbound-scan class="wms-outbound-quick grid min-w-0 gap-4" data-component-id="{{ $this->getId() }}"
        x-effect="restoreShipment($wire.loadedOrder?.shipment ?? $wire.partialPick?.shipment)"
        x-on:quick-preview-state="previewReady = $event.detail.ready">
        @php
            $pickUnit = $scannedCage['pick_unit'] ?? null;
            $pickBalance = $scannedCage['pick_balance'] ?? null;
            $cartons = $scannedCage['cartons'] ?? ($pickUnit === 'dus' ? $pickBalance : null);
            $waitingLoad = $partialPick && ! $partialPick['loaded'];
            $canPick = $wholeScan && ! $partialPick && $pickUnit !== null && $pickBalance > 0;
            $canPickPart = $canPick && $pickBalance > ($pickUnit === 'dus' ? 1 : 0.01);
            if ($partialPick) {
                $format = fn ($value) => \Illuminate\Support\Number::format($value, maxPrecision: 2, locale: 'id');
                $summary = fn ($boxes, $kg) => ($boxes === null ? '' : $format($boxes).' dus · ').$format($kg).' kg';
                $taken = $summary($partialPick['taken_cartons'], $partialPick['taken_kg']);
                $remaining = $summary($partialPick['remaining_cartons'], $partialPick['remaining_kg']);
            }
        @endphp
        <section class="quick-card quick-shipping-card" aria-labelledby="quick-shipping" wire:ignore>
            <div class="quick-card-head">
                <div>
                    <h2 id="quick-shipping">Data pengiriman</h2>
                    <p class="quick-note">Isi identitas truk sekali untuk pengiriman ini.</p>
                </div>
                <x-heroicon-o-truck class="h-5 w-5 text-gray-400" aria-hidden="true" />
            </div>
            <div class="quick-shipping">
                @foreach (['plate' => 'Plat truk', 'destination' => 'Tujuan', 'customerReference' => 'PO / surat jalan customer'] as $field => $label)
                    <div class="quick-shipping-text">
                        <label for="quick-{{ $field }}">{{ $label }} @if ($field === 'customerReference')<span>(opsional)</span>@endif</label>
                        <x-filament::input.wrapper>
                            <x-filament::input id="quick-{{ $field }}" x-model="{{ $field }}" :required="$field !== 'customerReference'" x-bind:readonly="Boolean($wire.loadedOrder || $wire.partialPick)" type="text" maxlength="255" autocomplete="off" />
                        </x-filament::input.wrapper>
                    </div>
                @endforeach
                @foreach (['plugin_jam' => 'Plug-in', 'overtime_jam' => 'Lembur'] as $field => $label)
                    <div>
                        <label for="quick-{{ $field }}">{{ $label }}<span class="sr-only"> (jam)</span></label>
                        <x-filament::input.wrapper suffix="jam">
                            <x-filament::input id="quick-{{ $field }}" x-model="{{ $field === 'plugin_jam' ? 'pluginHours' : 'overtimeHours' }}"
                                x-bind:readonly="Boolean($wire.loadedOrder || $wire.partialPick)" data-scan-quantity type="number" min="0" step="0.25" inputmode="decimal" value="0" />
                        </x-filament::input.wrapper>
                    </div>
                @endforeach
            </div>
        </section>

        <div class="quick-card quick-scan-card">
            <label for="quick-cage-barcode">Barcode cage</label>
            <x-filament::input.wrapper inline-prefix class="items-center">
                <x-slot name="prefix">
                    <button type="button" class="flex h-11 w-11 items-center justify-center rounded-lg text-primary-600"
                        aria-label="Buka kamera untuk scan barcode cage" aria-haspopup="dialog"
                        x-on:click="$dispatch('quick-open-camera')">
                        <x-heroicon-o-qr-code class="h-5 w-5" aria-hidden="true" />
                    </button>
                </x-slot>
                <x-filament::input id="quick-cage-barcode" type="text" autocomplete="off" maxlength="255"
                    data-quick-cage-input x-ref="barcode" aria-describedby="quick-scan-status" placeholder="Scan atau ketik barcode lalu Enter" />
            </x-filament::input.wrapper>
            <x-barcode-scan-input :camera-only="true" label="Pindai barcode cage" wire:ignore
                x-on:quick-open-camera.window="openCamera(() => $el.closest('quick-outbound-scan').loadCameraDecoder())" />
            <p id="quick-scan-status" data-quick-scan-status role="status" aria-atomic="true">{{ $scanStatus }}</p>
        </div>

        <outbound-delivery-print class="block" data-component-id="{{ $this->getId() }}">
            @if ($loadedOrder)
                <section class="quick-card" data-quick-order-summary aria-labelledby="quick-order-title">
                    <div class="quick-card-head">
                        <h2 id="quick-order-title">{{ $loadedOrder['plate'] }} <span class="quick-note">· {{ count($loadedOrder['cages']) }} cage dimuat</span></h2>
                        <x-filament::badge :color="$loadedOrder['closed'] ? 'success' : 'gray'">{{ $loadedOrder['closed'] ? 'Order selesai' : 'Order terbuka' }}</x-filament::badge>
                    </div>
                    <p class="quick-note">{{ $loadedOrder['no'] }} · {{ $loadedOrder['customer'] }}</p>
                    <div class="flex flex-wrap gap-2">
                        @if ($loadedOrder['closed'])
                            <x-filament::button type="button" color="gray" icon="heroicon-o-printer" data-reprint-url="{{ $loadedOrder['url'] }}">
                                Cetak ulang surat jalan
                            </x-filament::button>
                            <x-filament::button tag="a" :href="$this->getUrl()" icon="heroicon-o-truck" data-quick-new>
                                Mulai truk baru
                            </x-filament::button>
                        @else
                            @if ($addingCage)
                                <x-filament::button type="button" color="gray" wire:click="cancelAdd"
                                    wire:loading.attr="disabled" data-quick-cancel>Batalkan penambahan</x-filament::button>
                            @else
                                <x-filament::button type="button" color="gray" icon="heroicon-o-plus" data-quick-add :disabled="$waitingLoad"
                                    wire:loading.attr="disabled"
                                    x-on:click="await $wire.addCage(); view = 'scale'; $nextTick(() => $refs.barcode.focus())">
                                    Tambah cage lain ke order ini
                                </x-filament::button>
                            @endif
                            <x-filament::button type="button" icon="heroicon-o-printer" data-quick-finish :disabled="$wholeScan || $waitingLoad"
                                wire:click="finishOrder" wire:loading.attr="disabled">
                                Selesai &amp; cetak SJ
                            </x-filament::button>
                        @endif
                    </div>
                    @if ($loadedOrder['closed'])
                        <p class="quick-note">Surat jalan SJ-{{ $loadedOrder['no'] }}</p>
                        <p class="quick-print-status" data-print-status wire:ignore hidden role="status"></p>
                    @endif
                </section>
            @endif
            <div data-label-frame wire:ignore></div>
        </outbound-delivery-print>



        <section id="quick-scale" class="quick-bench" x-show="view === 'scale' && (!$wire.loadedOrder || $wire.addingCage || ($wire.partialPick &amp;&amp; !$wire.partialPick.loaded))" aria-label="Meja timbang">
            <div @class(['quick-card', 'quick-identity', 'quick-identity-empty' => ! $scannedCage])>
                <h2 class="quick-caption"><x-heroicon-o-cube class="h-5 w-5" aria-hidden="true" /> Cage di timbangan</h2>
                <div x-show="previewReady" data-quick-scale-preview>
                    @if ($scannedCage)
                    <p class="quick-title">{{ $scannedCage['code'] ?? 'Belum ada cage' }}</p>
                    @if (filled($scannedCage['product'] ?? null))
                        <p>{{ $scannedCage['product'] }}</p>
                    @endif
                    @include('filament.partials.quick-cage-metadata')
                    <dl class="quick-balance">
                        <dt>{{ $partialPick ? 'Sisa cage setelah timbang' : ($scannedCage && ! $wholeScan ? 'Jumlah keluar' : 'Saldo sebelum ambil') }}</dt>
                        <dd><x-table-value :value="$remaining ?? $scannedCage['balance'] ?? null" /></dd>
                    </dl>
                    @if ($partialPick)
                        <p class="quick-note">Sisa cage sudah diteruskan ke Peletakan.</p>
                    @endif
                    @else
                        <div class="quick-empty">
                            <x-heroicon-o-cube class="h-8 w-8" aria-hidden="true" />
                            <p>Belum ada cage</p>
                            <p class="quick-note">Scan barcode untuk melihat informasi dan saldo cage.</p>
                        </div>
                    @endif
                </div>
            </div>
            <div class="quick-card"
                wire:key="quick-pick-{{ $scannedCage['id'] ?? 'empty' }}-{{ $pickUnit }}-{{ $pickBalance }}-{{ $partialPick['token'] ?? '' }}{{ ! $wholeScan ? '-loaded' : '' }}"
                x-data="quickOutboundPick" data-pick-unit="{{ $pickUnit }}" data-pick-balance="{{ $pickBalance }}"
                data-cartons="{{ $cartons }}" data-gross="{{ $scannedCage['gross_kg'] ?? '' }}" data-tare="{{ $scannedCage['tare_kg'] ?? '' }}"
                data-net="{{ $scannedCage['net_kg'] ?? '' }}" data-tolerance="{{ $scannedCage['tolerance_percent'] ?? '' }}"
                x-init="$watch('previewReady', ready => { if (!ready) reset() })">
                <h2>Pengambilan</h2>
                <div class="quick-pick" role="group" aria-label="Jenis pengambilan">
                    <x-filament::button type="button" color="gray" data-quick-mode="whole" :disabled="! $canPick"
                        x-bind:disabled="{{ $canPick ? '!previewReady || !available' : 'true' }}" x-bind:aria-pressed="mode === 'whole'"
                        x-on:click="selectMode('whole')">Cage utuh</x-filament::button>
                    <x-filament::button type="button" color="gray" data-quick-mode="partial" :disabled="! $canPickPart"
                        x-bind:disabled="{{ $canPickPart ? '!previewReady || !available' : 'true' }}" x-bind:aria-pressed="mode === 'partial' || {{ $partialPick ? 'true' : 'false' }}"
                        x-on:click="selectMode('partial')">Sebagian</x-filament::button>
                </div>
                <div class="quick-pick-detail" x-show="previewReady">
                    @if ($partialPick)
                        <p class="quick-note" role="status">{{ $partialPick['loaded'] ? 'Pemuatan tercatat' : 'Timbang tersimpan · Menunggu muat' }} · {{ $partialPick['order'] }}</p>
                        <dl class="quick-pick-total"><dt>Jumlah keluar</dt><dd>{{ $taken }}</dd></dl>
                        @if (! $partialPick['loaded'])
                            <p class="quick-note">Konfirmasi setelah barang naik ke truk {{ $partialPick['shipment']['no_kendaraan'] }}.</p>
                            <x-filament::button type="button" icon="heroicon-o-check" data-quick-load-partial
                                wire:loading.attr="disabled" wire:click="loadPartial('{{ $partialPick['token'] }}')">
                                {{ $partialPick['unit'] === 'dus' ? 'Dus sudah naik truk' : 'Barang sudah naik truk' }}
                            </x-filament::button>
                        @endif
                    @elseif ($scannedCage && ! $wholeScan)
                        <p class="quick-note">Seluruh isi cage sudah dimuat.</p>
                    @elseif (! $scannedCage)
                        <p class="quick-note">Scan cage untuk memilih jenis pengambilan.</p>
                    @elseif (! $canPick)
                        <p class="quick-note">{{ $pickBalance === null ? 'Periksa satuan SKU dan saldo cage sebelum memilih pengambilan.' : 'Saldo cage sudah habis.' }}</p>
                    @else
                        <p class="quick-note" x-show="!mode">{{ $canPickPart ? 'Pilih jenis pengambilan untuk cage ini.' : 'Saldo hanya cukup untuk Cage utuh.' }}</p>
                        <dl class="quick-pick-total" data-quick-pick-whole x-cloak x-show="mode === 'whole'">
                            <dt>Ambil seluruh saldo</dt><dd x-text="formattedBalance"></dd>
                        </dl>
                        @if ($wholeScan)
                            <div x-cloak x-show="mode === 'whole'">
                                <p class="quick-note">Simpan setelah seluruh isi cage sudah naik truk.</p>
                                <x-filament::button type="button" icon="heroicon-o-check" data-quick-save
                                    wire:loading.attr="disabled" wire:target="saveWhole"
                                    x-on:click="$wire.saveWhole('{{ $wholeScan['token'] }}', shipment)">Simpan</x-filament::button>
                            </div>
                        @endif
                        <div x-cloak x-show="mode === 'partial'">
                            <label for="quick-pick-amount" x-text="amountLabel"></label>
                            <x-filament::input.wrapper :suffix="$pickUnit === 'dus' ? 'dus' : 'kg'" alpine-valid="!error">
                                <x-filament::input type="text" id="quick-pick-amount" x-ref="amount"
                                    data-quick-pick-amount data-scan-quantity x-model="rawAmount" autocomplete="off" maxlength="20"
                                    inputmode="{{ $pickUnit === 'dus' ? 'numeric' : 'decimal' }}"
                                    placeholder="{{ $pickUnit === 'dus' ? 'Mis. 8' : 'Mis. 12,5' }}"
                                    aria-describedby="quick-pick-feedback" x-bind:aria-invalid="Boolean(error)" />
                            </x-filament::input.wrapper>
                            <p class="quick-pick-feedback" id="quick-pick-feedback" aria-live="polite"
                                x-bind:class="{ 'quick-pick-error': error }" x-text="error || hint"></p>
                            @if ($pickUnit !== 'dus' && $cartons !== null)
                                <div class="mt-3">
                                    <label for="quick-taken-cartons">Dus yang ikut keluar</label>
                                    <x-filament::input.wrapper suffix="dus" alpine-valid="!cartonsError">
                                        <x-filament::input id="quick-taken-cartons" type="text" inputmode="numeric" data-scan-quantity
                                            x-model="rawCartons" autocomplete="off" maxlength="12" aria-describedby="quick-cartons-feedback" />
                                    </x-filament::input.wrapper>
                                    <p id="quick-cartons-feedback" class="quick-pick-feedback" x-bind:class="{ 'quick-pick-error': cartonsError }"
                                        x-text="cartonsError || 'Isi 0 jika hanya mengambil isi dus.'"></p>
                                </div>
                            @endif
                            @if ($wholeScan)
                                <div class="mt-3">
                                    <h3 class="quick-caption"><x-heroicon-o-scale class="h-5 w-5" aria-hidden="true" /> Timbang sisa cage</h3>
                                    <label for="quick-gross-remaining" class="mt-2">Berat kotor sisa</label>
                                    <x-filament::input.wrapper suffix="kg" alpine-valid="!grossError">
                                        <x-filament::input id="quick-gross-remaining" type="text" inputmode="decimal" data-scan-quantity
                                            x-model="rawGross" autocomplete="off" maxlength="20" aria-describedby="quick-gross-feedback"
                                            x-bind:aria-invalid="Boolean(grossError)" />
                                    </x-filament::input.wrapper>
                                    <p class="quick-pick-feedback" id="quick-gross-feedback" aria-live="polite"
                                        x-bind:class="{ 'quick-pick-error': grossError }"
                                        x-text="grossError || 'Berat timbangan termasuk tare cage {{ \Illuminate\Support\Number::format($scannedCage['tare_kg'], maxPrecision: 2, locale: 'id') }} kg.'"></p>
                                    <dl class="quick-meta" x-show="measured && !cartonsError" aria-live="polite">
                                        <div><dt>Keluar</dt><dd x-text="summary(cartons, takenKg)"></dd></div>
                                        <div><dt>Sisa cage</dt><dd x-text="summary(availableCartons === null ? null : availableCartons - cartons, netRemaining)"></dd></div>
                                    </dl>
                                    <div x-show="needsReason" class="mt-3">
                                        <label for="quick-variance-reason">Alasan selisih berat</label>
                                        <x-filament::input.wrapper><x-filament::input id="quick-variance-reason" type="text" maxlength="1000"
                                            x-model="reason" aria-describedby="quick-reason-hint" /></x-filament::input.wrapper>
                                        <p id="quick-reason-hint" class="quick-pick-feedback">Berat sisa di luar toleransi {{ $scannedCage['tolerance_percent'] }}% dari perkiraan dus. Periksa timbangan, lalu isi alasan minimal 5 karakter.</p>
                                    </div>
                                    <x-filament::button type="button" class="mt-3" icon="heroicon-o-check" data-quick-weigh
                                        x-bind:disabled="!previewReady || !canWeigh" wire:loading.attr="disabled" wire:target="weighPartial"
                                        x-on:click="$wire.weighPartial('{{ $wholeScan['token'] }}', shipment, amount, gross, needsReason ? reason : '', unit === 'dus' ? null : cartons)">Simpan hasil timbang</x-filament::button>
                                </div>
                            @endif
                        </div>
                        <p class="quick-pick-conversion" data-quick-pick-conversion x-cloak x-show="conversion" x-text="conversion"></p>
                    @endif
                </div>
            </div>
        </section>

        <outbound-label-print class="block" data-component-id="{{ $this->getId() }}">
            @if ($partialPick)
                <section class="quick-card quick-label-card" aria-label="Label sisa cage">
                    <div>
                        <h3 class="quick-caption"><x-heroicon-o-check-circle class="h-5 w-5" aria-hidden="true" /> Label sisa {{ $partialPick['cage'] }}</h3>
                        <p class="quick-note">Saldo terbaru: {{ $remaining }}.</p>
                    </div>
                    <x-filament::button type="button" color="gray" icon="heroicon-o-printer"
                        data-reprint-url="{{ $partialPick['label_url'] }}">
                        Cetak ulang label sisa
                    </x-filament::button>
                </section>
            @endif
            <p class="quick-print-status" data-print-status wire:ignore hidden role="status"></p>
            <div data-label-frame wire:ignore></div>
        </outbound-label-print>

        <section id="quick-truck" class="quick-bench" x-cloak x-show="view === 'truck'" aria-label="Per truk">
            <div class="quick-card quick-identity">
                <h2 class="quick-caption"><x-heroicon-o-truck class="h-5 w-5" aria-hidden="true" /> Truk aktif</h2>
                <p class="quick-title" x-text="$wire.loadedOrder?.plate || plate.trim() || 'Plat belum diisi'">Plat belum diisi</p>
                <dl class="quick-meta">
                    <div><dt>Tujuan</dt><dd><x-live-table-value expression="$wire.loadedOrder?.destination || destination.trim()" /></dd></div>
                    <div><dt>PO / SJ customer</dt><dd><x-live-table-value expression="$wire.loadedOrder ? $wire.loadedOrder.reference : customerReference.trim()" /></dd></div>
                </dl>
                <dl class="quick-balance"><dt>Sudah dimuat</dt><dd>{{ count($loadedOrder['cages'] ?? []) }} cage</dd></dl>
            </div>
            <div class="quick-card">
                <h2>Daftar cage</h2>
                <div x-show="previewReady" data-quick-truck-preview>
                    @if (($wholeScan || $waitingLoad) && $scannedCage)
                        <div class="quick-scanned-cage">
                            <h3 class="quick-caption">{{ $waitingLoad ? 'Menunggu muat' : 'Baru dipindai' }}</h3>
                            <div class="quick-scanned-line">
                                <strong>{{ $scannedCage['code'] }}</strong>
                                <span><span class="sr-only">{{ $waitingLoad ? 'Jumlah keluar' : 'Saldo sebelum ambil' }} </span><x-table-value :value="$waitingLoad ? $taken : $scannedCage['balance']" /></span>
                            </div>
                            @if (filled($scannedCage['product'] ?? null))
                                <p>{{ $scannedCage['product'] }}</p>
                            @endif
                            @include('filament.partials.quick-cage-metadata')
                        </div>
                    @elseif (! $loadedOrder)
                        <p class="quick-note">Belum ada cage untuk pengiriman ini.</p>
                    @endif
                </div>
                @if ($loadedOrder)
                    <ul data-quick-truck-list aria-label="Cage yang sudah dimuat">
                        @foreach ($loadedOrder['cages'] as $item)
                            <li class="quick-scanned-cage" data-loaded-cage wire:key="loaded-pick-{{ $item['id'] }}">
                                <div class="quick-scanned-line">
                                    <strong>{{ $item['code'] }}</strong>
                                    <span>{{ $item['quantity'] }}</span>
                                </div>
                                <p>SKU {{ $item['sku'] }} · Lot {{ $item['lot'] ?? '-' }}</p>
                                @if ($item['remainingLabel'] ?? null)
                                    <x-filament::button type="button" color="gray" size="sm" icon="heroicon-o-printer"
                                        data-label-url="{{ $item['remainingLabel'] }}"
                                        x-on:click="$el.closest('quick-outbound-scan').querySelector('outbound-label-print').printLabel($el.dataset.labelUrl)">
                                        Cetak ulang label sisa
                                    </x-filament::button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                <x-filament::button type="button" color="gray"
                    x-on:click="view = 'scale'; $refs.scaleButton.focus()">
                    {{ $scannedCage ? 'Buka di meja timbang' : 'Kembali ke meja timbang' }}
                </x-filament::button>
            </div>
        </section>

        @if ($saveError)
            <p class="wms-outbound-refresh-notice" role="alert">{{ $saveError }}</p>
        @endif

    </quick-outbound-scan>
</x-filament-panels::page>
