<?php

namespace App\Filament\Support;

use Closure;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\DeleteBulkAction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

/**
 * Filament's default DeleteAction/DeleteBulkAction let a QueryException from
 * a FK restrictOnDelete() violation bubble up as a raw 500 error page. The
 * constraint itself is correct and intentional (no data loss — see
 * test-dev-a.md #14), tapi tampilannya jelek dan membingungkan admin. Helper
 * ini menggantikan action default supaya kegagalan itu berakhir sebagai
 * notifikasi Filament yang jelas, bukan crash mentah.
 *
 * Dipakai di semua Resource Master Data (Customer, Product, PalletType,
 * Location, InboundOrder) supaya perilakunya konsisten.
 */
class GuardedDelete
{
    public static function action(?Closure $delete = null): DeleteAction
    {
        return DeleteAction::make()
            ->action(function (DeleteAction $action, Model $record) use ($delete): void {
                try {
                    $delete ? $delete($record) : $record->delete();
                } catch (QueryException $e) {
                    if (! static::isForeignKeyRestrictViolation($e)) {
                        throw $e;
                    }

                    static::notifyStillInUse();
                    $action->halt();

                    return;
                }

                $action->success();
            });
    }

    public static function bulkAction(): DeleteBulkAction
    {
        return DeleteBulkAction::make()
            ->action(function (DeleteBulkAction $action, Collection $records): void {
                $blocked = 0;

                foreach ($records as $record) {
                    try {
                        $record->delete();
                    } catch (QueryException $e) {
                        if (! static::isForeignKeyRestrictViolation($e)) {
                            throw $e;
                        }

                        $blocked++;

                        continue;
                    }
                }

                if ($blocked > 0) {
                    static::notifyStillInUse($blocked);
                }

                $action->success();
            });
    }

    /**
     * SQLSTATE 23503 = foreign_key_violation di PostgreSQL (driver utama
     * proyek ini). Fallback ke pencocokan pesan (case-insensitive) supaya
     * tetap aman di MySQL (SQLSTATE 23000 / errno 1451) maupun SQLite
     * ("FOREIGN KEY constraint failed", dipakai test suite), tanpa salah
     * menangkap QueryException jenis lain (mis. unique violation).
     */
    protected static function isForeignKeyRestrictViolation(QueryException $e): bool
    {
        return $e->getCode() === '23503'
            || str_contains(strtolower($e->getMessage()), 'foreign key constraint');
    }

    protected static function notifyStillInUse(int $count = 1): void
    {
        Notification::make()
            ->danger()
            ->title($count > 1 ? "{$count} data tidak bisa dihapus" : 'Data tidak bisa dihapus')
            ->body('Masih dipakai oleh data lain (mis. Produk, Inbound Order, atau Cage). Hapus atau ubah dulu data yang mereferensikannya sebelum menghapus ini.')
            ->persistent()
            ->send();
    }
}
