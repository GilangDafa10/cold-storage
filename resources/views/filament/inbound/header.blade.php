<x-filament-panels::header
    :heading="$this->getHeading()"
    :subheading="$this->getSubheading()"
    :actions="$this->getCachedHeaderActions()"
    :breadcrumbs="filament()->hasBreadcrumbs() ? $this->getBreadcrumbs() : []"
>
    <x-slot name="extraActions">
        <div class="wms-sku-reminder" wire:poll.60s="refreshIncompleteSkus"
            x-data="{
                skuLoading: false, skuError: false, skuVisible: false, cleanup: null,
                init() {
                    this.cleanup = Livewire.hook('commit', ({ component, commit, succeed, fail }) => {
                        if (component.id !== this.$wire.$id) return;
                        if (!commit.calls.some(call => ['openSkuReminder', 'changeSkuReminderPage', 'refreshIncompleteSkus'].includes(call.method))) return;
                        succeed(() => { this.skuError = false; });
                        fail(() => { this.skuLoading = false; this.skuError = true; });
                    });
                },
                destroy() { this.cleanup?.(); },
                async loadSkus() {
                    this.skuLoading = true;
                    this.skuError = false;
                    try { await $wire.openSkuReminder(); }
                    catch { this.skuError = true; }
                    finally {
                        this.skuLoading = false;
                        if (!this.skuVisible) $wire.set('skuReminderOpen', false, false);
                    }
                },
            }">
            @php
                $pendingSkuCount = $this->incompleteSkuCount;
                $pendingSkus = $this->incompleteSkuCages;
            @endphp
            @if($pendingSkuCount > 0)
                <x-filament::dropdown
                    placement="bottom-end"
                    :flip="false"
                    shift
                    teleport
                    width="wms-sku-reminder-panel"
                    wire:key="inbound-sku-reminder-dropdown"
                    x-on:livewire:navigating.window="close()"
                    x-on:keydown.escape.window="if ($refs.panel?.contains(document.activeElement)) $refs.skuTrigger?.focus()"
                >
                    <x-slot name="trigger">
                        <button type="button" class="wms-sku-reminder-trigger" x-ref="skuTrigger" x-on:click.stop="toggle($event)"
                            wire:ignore.self
                            x-data="{
                                observer: null,
                                init() {
                                    this.observer = new MutationObserver(() => {
                                        this.skuVisible = this.$el.getAttribute('aria-expanded') === 'true';
                                        if (this.skuVisible) this.loadSkus();
                                        else this.$wire.set('skuReminderOpen', false, false);
                                    });
                                    this.observer.observe(this.$el, { attributes: true, attributeFilter: ['aria-expanded'] });
                                },
                                destroy() { this.observer?.disconnect(); },
                            }"
                            aria-controls="inbound-sku-reminder-list" aria-expanded="false"
                            aria-labelledby="inbound-sku-reminder-label inbound-sku-reminder-total">
                            <span class="wms-sku-reminder-alert-icon" aria-hidden="true">
                                <x-filament::icon icon="heroicon-m-exclamation-triangle" />
                            </span>
                            <span id="inbound-sku-reminder-label">SKU belum lengkap</span>
                            <span id="inbound-sku-reminder-total" class="wms-sku-reminder-count" aria-label="{{ $pendingSkuCount }} cage dengan SKU belum lengkap">{{ $pendingSkuCount }}</span>
                            <x-filament::icon icon="heroicon-m-chevron-down" class="wms-sku-reminder-chevron" />
                        </button>
                    </x-slot>
                    <section id="inbound-sku-reminder-list" aria-label="Cage dengan SKU belum lengkap">
                        <p class="wms-sku-reminder-note" x-show="skuLoading" role="status">Memuat pengingat SKU…</p>
                        <div class="wms-sku-reminder-note" x-show="skuError" x-cloak role="alert">
                            Gagal memuat pengingat SKU.
                            <x-filament::button size="sm" color="gray" x-on:click="loadSkus()">Coba lagi</x-filament::button>
                        </div>
                        <div x-show="!skuLoading && !skuError" wire:loading.attr="inert" wire:target="changeSkuReminderPage">
                        <div class="wms-sku-reminder-list">
                            @foreach($pendingSkus as $unknownCage)
                                @php
                                    $ageMinutes = $unknownCage->skuCompletionAgeMinutes();
                                    $overdue = $unknownCage->skuCompletionOverdue();
                                    $remaining = $ageMinutes === null ? null : max(0, \App\Models\Setting::skuCompletionHours() * 60 - $ageMinutes);
                                    $duration = static fn (int $minutes): string => $minutes >= 60
                                        ? intdiv($minutes, 60).' jam'.($minutes % 60 ? ' '.($minutes % 60).' menit' : '')
                                        : $minutes.' menit';
                                @endphp
                                <article class="wms-sku-reminder-row" wire:key="inbound-sku-cage-{{ $unknownCage->id }}">
                                    <div class="wms-sku-reminder-row-heading">
                                        <strong>{{ $unknownCage->cage_id }}</strong>
                                        @if($ageMinutes !== null)
                                            <span @class(['wms-sku-reminder-status', 'is-overdue' => $overdue])>
                                                {{ $overdue ? 'Lewat '.\App\Models\Setting::skuCompletionHours().' jam' : 'Sisa '.$duration($remaining) }}
                                            </span>
                                        @endif
                                    </div>
                                    <div class="wms-sku-reminder-description">
                                        <p>{{ $unknownCage->customer?->nama }}</p>
                                        <p class="wms-sku-reminder-meta">
                                            @if($ageMinutes === null)
                                                Waktu penerimaan belum tercatat
                                            @else
                                                <time datetime="{{ $unknownCage->created_at->toIso8601String() }}">{{ $unknownCage->created_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d M, H:i') }}</time>
                                                · {{ $duration($ageMinutes) }} sejak diterima
                                            @endif
                                        </p>
                                    </div>
                                    <x-filament::button type="button" size="sm" color="primary"
                                        class="wms-sku-reminder-complete" x-on:click="close()"
                                        aria-label="Lengkapi SKU cage {{ $unknownCage->cage_id }}"
                                        wire:click="mountAction('completeSku', {cage: {{ $unknownCage->id }}})">
                                        Lengkapi SKU
                                    </x-filament::button>
                                </article>
                            @endforeach
                        </div>
                        @if($pendingSkus->isNotEmpty())
                            <div class="wms-sku-reminder-note flex items-center justify-between gap-2" aria-label="Halaman pengingat SKU">
                                <span>{{ ($this->skuReminderPage - 1) * 5 + 1 }}–{{ ($this->skuReminderPage - 1) * 5 + $pendingSkus->count() }} dari {{ $pendingSkuCount }}</span>
                                <div class="flex items-center gap-2">
                                    <x-filament::icon-button icon="heroicon-m-chevron-left" color="gray" label="Pengingat SKU sebelumnya"
                                        wire:click="changeSkuReminderPage(-1)" wire:loading.attr="disabled" :disabled="$this->skuReminderPage <= 1" />
                                    <x-filament::icon-button icon="heroicon-m-chevron-right" color="gray" label="Pengingat SKU berikutnya"
                                        wire:click="changeSkuReminderPage(1)" wire:loading.attr="disabled" :disabled="$this->skuReminderPage * 5 >= $pendingSkuCount" />
                                </div>
                            </div>
                        @endif
                        </div>
                        <p class="wms-sku-reminder-note">Lengkapi dalam {{ \App\Models\Setting::skuCompletionHours() }} jam sejak penerimaan, sebelum alokasi outbound.</p>
                    </section>
                </x-filament::dropdown>
            @endif
        </div>
        @if($this->orderId)
            <x-filament::button color="primary" icon="heroicon-m-plus" wire:click="newReceipt" wire:loading.attr="disabled" wire:target="newReceipt">
                Penerimaan baru
            </x-filament::button>
        @endif
    </x-slot>
</x-filament-panels::header>
