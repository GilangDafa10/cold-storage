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
                    <span class="wms-notifications-count">{{ $unreadNotificationsCount }} baru</span>
                @endif
            </header>

            @if ($hasNotifications)
                <div class="wms-notifications-list">
                    @foreach ($notifications as $notification)
                        @php
                            $message = \App\Filament\Support\NotificationSummary::message($notification->data);
                            $destination = \App\Filament\Support\NotificationSummary::destination($notification->data);
                            $downloads = \App\Filament\Support\NotificationSummary::downloads($notification->data);
                        @endphp
                        <article wire:key="kent-notification-{{ $notification->id }}" class="wms-notification-item" @if ($notification->unread()) data-unread @endif>
                            @if ($destination)
                                <a class="wms-notification-row" href="{{ $destination }}">
                            @else
                                <div class="wms-notification-row">
                            @endif
                                @if ($notification->unread())
                                    <span class="wms-notification-dot" aria-label="Belum dibaca"></span>
                                @endif
                                <p class="wms-notification-message">{{ $message }}</p>
                                <time datetime="{{ $notification->created_at->toIso8601String() }}" class="wms-notification-time">{{ $notification->created_at->diffForHumans() }}</time>
                            @if ($destination)
                                </a>
                            @else
                                </div>
                            @endif
                            @if ($downloads)
                                <div class="wms-notification-downloads">
                                    @foreach ($downloads as $download)
                                        <a href="{{ $download['url'] }}">{{ $download['label'] }}</a>
                                    @endforeach
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>
                @if ($isPaginated)
                    <footer class="wms-notifications-pagination">
                        <x-filament::pagination :paginator="$notifications" />
                    </footer>
                @endif
            @else
                <div class="wms-notifications-empty">
                    <p>Belum ada notifikasi</p>
                </div>
            @endif
        </section>
    </x-filament::dropdown>

    @if ($broadcastChannel = $this->getBroadcastChannel())
        <x-filament-notifications::database.echo :channel="$broadcastChannel" />
    @endif
</div>
