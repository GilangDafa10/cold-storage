@php
    $notifications = $this->getNotifications();
    $unreadNotificationsCount = $this->getUnreadNotificationsCount();
    $hasNotifications = $notifications->count() > 0;
    $isPaginated = $notifications instanceof \Illuminate\Contracts\Pagination\Paginator && $notifications->hasPages();
@endphp

<div
    @if ($pollingInterval = $this->getPollingInterval())
        wire:poll.{{ $pollingInterval }}
    @endif
    class="wms-notifications flex"
>
    <x-filament::dropdown
        placement="bottom-end"
        :flip="false"
        shift
        teleport
        width="wms-notifications-panel"
        wire:key="kent-database-notifications-dropdown"
        x-on:livewire:navigating.window="close()"
        x-on:keydown.escape.window="if ($refs.panel?.contains(document.activeElement)) $refs.panel?.trigger?.focus()"
    >
        <x-slot name="trigger">
            {{ $this->getTrigger()->with(['unreadNotificationsCount' => $unreadNotificationsCount]) }}
        </x-slot>

        <section id="kent-database-notifications" role="dialog" aria-labelledby="kent-notifications-heading" class="wms-notifications-content">
            <header class="wms-notifications-header">
                <h2 id="kent-notifications-heading">{{ __('filament-notifications::database.modal.heading') }}</h2>
                @if ($unreadNotificationsCount)
                    <x-filament::badge size="xs">{{ $unreadNotificationsCount }}</x-filament::badge>
                @endif
                <x-filament::icon-button
                    icon="heroicon-o-x-mark"
                    color="gray"
                    label="Tutup notifikasi"
                    class="wms-notifications-close"
                    x-on:click="close(); $refs.panel?.trigger?.focus()"
                />
            </header>

            @if ($hasNotifications)
                <div class="wms-notifications-actions">
                    @if ($unreadNotificationsCount)
                        <x-filament::link tag="button" wire:click="markAllNotificationsAsRead">
                            {{ __('filament-notifications::database.modal.actions.mark_all_as_read.label') }}
                        </x-filament::link>
                    @endif
                    <x-filament::link tag="button" color="danger" wire:click="clearNotifications" x-on:click="close(); $refs.panel?.trigger?.focus()">
                        {{ __('filament-notifications::database.modal.actions.clear.label') }}
                    </x-filament::link>
                </div>
                <div class="wms-notifications-list">
                    @foreach ($notifications as $notification)
                        <div wire:key="kent-notification-{{ $notification->id }}" class="wms-notification-item" @if ($notification->unread()) data-unread @endif>
                            {{ $this->getNotification($notification)->inline() }}
                        </div>
                    @endforeach
                </div>
                @if ($isPaginated)
                    <footer class="wms-notifications-pagination">
                        <x-filament::pagination :paginator="$notifications" />
                    </footer>
                @endif
            @else
                <div class="wms-notifications-empty">
                    <x-filament::icon icon="heroicon-o-bell-slash" class="wms-notifications-empty-icon" />
                    <h3>{{ __('filament-notifications::database.modal.empty.heading') }}</h3>
                    <p>{{ __('filament-notifications::database.modal.empty.description') }}</p>
                </div>
            @endif
        </section>
    </x-filament::dropdown>

    @if ($broadcastChannel = $this->getBroadcastChannel())
        <x-filament-notifications::database.echo :channel="$broadcastChannel" />
    @endif
</div>
