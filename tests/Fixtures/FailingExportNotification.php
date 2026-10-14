<?php

namespace Tests\Fixtures;

use Filament\Notifications\DatabaseNotification;
use RuntimeException;

class FailingExportNotification extends DatabaseNotification
{
    public function toDatabase($notifiable): array
    {
        throw new RuntimeException('Simulated export notification failure');
    }
}
