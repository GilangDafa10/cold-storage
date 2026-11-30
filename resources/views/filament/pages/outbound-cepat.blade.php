<x-filament-panels::page>
    @vite('resources/js/quick-outbound-scan.js')
    <x-outbound-tabs active="quick" />

    <quick-outbound-scan class="wms-outbound-quick grid min-w-0 gap-4" data-component-id="{{ $this->getId() }}"
        x-data="{ view: 'scale', plate: '', destination: '', customerReference: '', previewReady: true }"
        x-on:quick-preview-state="previewReady = $event.detail.ready">
        <div class="quick-switch" role="group" aria-label="Tampilan Outbound Cepat">
            <button type="button" x-ref="scaleButton" aria-controls="quick-scale" aria-pressed="true"
                x-bind:aria-pressed="view === 'scale'" x-on:click="view = 'scale'">
                <x-heroicon-o-scale class="h-5 w-5" aria-hidden="true" /> Meja timbang
            </button>
            <button type="button" aria-controls="quick-truck" aria-pressed="false"
                x-bind:aria-pressed="view === 'truck'" x-on:click="view = 'truck'">
                <x-heroicon-o-truck class="h-5 w-5" aria-hidden="true" /> Per truk
            </button>
        </div>

        <div class="quick-card">
            <label for="quick-cage-barcode">Barcode cage</label>
            <x-filament::input.wrapper prefix-icon="heroicon-o-qr-code">
                <x-filament::input id="quick-cage-barcode" type="text" autocomplete="off" maxlength="255"
                    data-quick-cage-input aria-describedby="quick-scan-status" placeholder="Scan atau ketik barcode lalu Enter" />
            </x-filament::input.wrapper>
            <p id="quick-scan-status" data-quick-scan-status role="status" aria-atomic="true">{{ $scanStatus }}</p>
        </div>

        <section id="quick-scale" class="quick-bench" x-show="view === 'scale'" aria-label="Meja timbang">
            <div class="quick-card quick-identity">
                <h2 class="quick-caption"><x-heroicon-o-cube class="h-5 w-5" aria-hidden="true" /> Cage di timbangan</h2>
                <div x-show="previewReady" data-quick-scale-preview>
                    <p class="quick-title">{{ $scannedCage['code'] ?? 'Belum ada cage' }}</p>
                    @if (filled($scannedCage['product'] ?? null))
                        <p>{{ $scannedCage['product'] }}</p>
                    @endif
                    @include('filament.partials.quick-cage-metadata')
                    <dl class="quick-balance"><dt>Saldo sebelum ambil</dt><dd>{{ $scannedCage['balance'] ?? '—' }}</dd></dl>
                </div>
            </div>
            <div class="quick-card">
                <h2>Pengambilan</h2>
                <div class="quick-pick" role="group" aria-label="Jenis pengambilan">
                    <x-filament::button type="button" color="gray" disabled>Cage utuh</x-filament::button>
                    <x-filament::button type="button" color="gray" disabled>Sebagian</x-filament::button>
                </div>
            </div>
        </section>

        <section id="quick-truck" class="quick-bench" x-cloak x-show="view === 'truck'" aria-label="Per truk">
            <div class="quick-card quick-identity">
                <h2 class="quick-caption"><x-heroicon-o-truck class="h-5 w-5" aria-hidden="true" /> Truk aktif</h2>
                <p class="quick-title" x-text="plate.trim() || 'Plat belum diisi'">Plat belum diisi</p>
                <dl class="quick-meta">
                    <div><dt>Tujuan</dt><dd x-text="destination.trim() || '—'">—</dd></div>
                    <div><dt>PO / SJ customer</dt><dd x-text="customerReference.trim() || '—'">—</dd></div>
                </dl>
                <dl class="quick-balance"><dt>Sudah dimuat</dt><dd>0 cage</dd></dl>
            </div>
            <div class="quick-card">
                <h2>Daftar cage</h2>
                <div x-show="previewReady" data-quick-truck-preview>
                    @if ($scannedCage)
                        <div class="quick-scanned-cage">
                            <h3 class="quick-caption">Baru dipindai</h3>
                            <div class="quick-scanned-line">
                                <strong>{{ $scannedCage['code'] }}</strong>
                                <span><span class="sr-only">Saldo sebelum ambil </span>{{ $scannedCage['balance'] }}</span>
                            </div>
                            @if (filled($scannedCage['product'] ?? null))
                                <p>{{ $scannedCage['product'] }}</p>
                            @endif
                            @include('filament.partials.quick-cage-metadata')
                        </div>
                    @else
                        <p class="quick-note">Belum ada cage untuk pengiriman ini.</p>
                    @endif
                </div>
                <x-filament::button type="button" color="gray"
                    x-on:click="view = 'scale'; $refs.scaleButton.focus()">
                    {{ $scannedCage ? 'Buka di meja timbang' : 'Kembali ke meja timbang' }}
                </x-filament::button>
            </div>
        </section>

        <section class="quick-card" aria-labelledby="quick-shipping" wire:ignore>
            <h2 id="quick-shipping" class="flex items-center gap-2">
                <x-heroicon-o-truck class="h-5 w-5" aria-hidden="true" /> Data pengiriman
            </h2>
            <div class="quick-shipping">
                @foreach (['plate' => 'Plat truk', 'destination' => 'Tujuan', 'customerReference' => 'PO / surat jalan customer'] as $field => $label)
                    <div>
                        <label for="quick-{{ $field }}">{{ $label }} @if ($field === 'customerReference')<span>(opsional)</span>@endif</label>
                        <x-filament::input.wrapper>
                            <x-filament::input id="quick-{{ $field }}" x-model="{{ $field }}" type="text" maxlength="255" autocomplete="off" />
                        </x-filament::input.wrapper>
                    </div>
                @endforeach
            </div>
            <div class="quick-hours">
                @foreach (['plugin_jam' => 'Plug-in', 'overtime_jam' => 'Lembur'] as $field => $label)
                    <div>
                        <label for="quick-{{ $field }}">{{ $label }}<span class="sr-only"> (jam)</span></label>
                        <x-filament::input.wrapper suffix="jam">
                            <x-filament::input id="quick-{{ $field }}" type="number" min="0" step="0.25" inputmode="decimal" value="0" />
                        </x-filament::input.wrapper>
                    </div>
                @endforeach
            </div>
        </section>
    </quick-outbound-scan>
</x-filament-panels::page>
