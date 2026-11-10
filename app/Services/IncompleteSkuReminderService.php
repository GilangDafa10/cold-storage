<?php

namespace App\Services;

use App\Filament\Pages\InboundWork;
use App\Models\Cage;
use App\Models\User;
use App\UserRole;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\DatabaseNotification;
use Filament\Notifications\Notification;
use Ramsey\Uuid\Uuid;

class IncompleteSkuReminderService
{
    public function send(): array
    {
        $query = Cage::query()->whereHas('product', fn ($query) => $query->where('is_temporary', true))
            ->whereIn('status', ['PENDING', 'STORED', 'PARTIAL']);
        $total = (clone $query)->count();
        $sent = 0;
        if ($total === 0) {
            return compact('total', 'sent');
        }
        $codes = (clone $query)->with('cageAsset')->orderBy('id')->limit(5)->get()->map->cage_id->implode(', ');
        $date = now('Asia/Jakarta')->toDateString();
        $message = Notification::make()->warning()->title($total.' cage belum lengkap SKU-nya')
            ->body('Pengingat '.now('Asia/Jakarta')->format('d/m/Y').': '.$codes.($total > 5 ? ', dan lainnya.' : '.')
                .' Lengkapi SKU sebelum barang dialokasikan ke outbound.')
            ->actions([Action::make('completeSku')->label('Lengkapi SKU')->url(InboundWork::getUrl(panel: 'admin'))->markAsRead()])
            ->getDatabaseMessage();
        foreach (User::query()->where('is_active', true)->whereIn('role', [UserRole::ADMIN->value, UserRole::SUPERVISOR->value])->lazyById() as $user) {
            // A stable database PK prevents duplicate reminders, including concurrent retries.
            $id = Uuid::uuid5(Uuid::NAMESPACE_URL, 'kent:incomplete-sku:'.$date.':'.$user->getKey())->toString();
            $notification = $user->notifications()->firstOrCreate(['id' => $id], [
                'type' => DatabaseNotification::class, 'data' => $message,
            ]);
            $sent += (int) $notification->wasRecentlyCreated;
        }

        return compact('total', 'sent');
    }
}
