<?php

namespace App\Filament\Concerns;

use App\Filament\Resources\CageResource;
use App\Filament\Resources\InboundOrderResource;
use App\Filament\Resources\OutboundOrderResource;
use App\Filament\Support\DrawerEdit;
use App\Models\Cage;
use App\Models\InboundOrder;
use App\Models\OutboundOrder;
use App\Services\OperationalDataQuery;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

trait HasOperationalDataActions
{
    protected array $operationalActionRecords = [];

    protected function dataActionRecord(array $arguments, bool $cage = false): Model
    {
        abort_unless(static::canAccess() && in_array(static::$dataKind, ['inbound', 'outbound'], true), 403);
        $kind = static::$dataKind;
        $key = $kind.':'.($arguments['row'] ?? '').':'.(int) $cage;
        if (isset($this->operationalActionRecords[$key])) {
            return $this->operationalActionRecords[$key];
        }
        $row = OperationalDataQuery::{$kind}()->where('id', $arguments['row'] ?? '')->firstOrFail();
        if ($cage) {
            abort_unless($kind === 'inbound' && $row->cage_id, 404);

            return $this->operationalActionRecords[$key] = Cage::findOrFail($row->cage_id);
        }
        abort_if($kind === 'inbound' && $row->cage_id, 404);

        return $this->operationalActionRecords[$key] = ($kind === 'inbound' ? InboundOrder::class : OutboundOrder::class)::findOrFail($row->order_id);
    }

    public function editDataCageAction(): Action
    {
        return CageResource::editCageAction(Action::make('editDataCage')
            ->record(fn (array $arguments) => $this->dataActionRecord($arguments, cage: true)), withReason: true)
            ->after(fn () => $this->flushCachedTableRecords());
    }

    public function deleteDataCageAction(): Action
    {
        return CageResource::deleteCageAction(Action::make('deleteDataCage')
            ->record(fn (array $arguments) => $this->dataActionRecord($arguments, cage: true)), withReason: true)
            ->after(fn () => $this->flushCachedTableRecords());
    }

    public function editDataOrderAction(): EditAction
    {
        $resource = static::$dataKind === 'inbound' ? InboundOrderResource::class : OutboundOrderResource::class;

        return DrawerEdit::configure(EditAction::make('editDataOrder')
            ->record(fn (array $arguments) => $this->dataActionRecord($arguments)), $resource)
            ->after(fn () => $this->flushCachedTableRecords());
    }

    public function deleteDataOrderAction(): DeleteAction
    {
        return DeleteAction::make('deleteDataOrder')->label('Hapus')->modalHeading('Hapus order?')
            ->modalDescription('Order yang dipilih akan dihapus.')->modalSubmitActionLabel('Hapus')->modalCancelActionLabel('Batal')
            ->record(fn (array $arguments) => $this->dataActionRecord($arguments))
            ->authorize(fn (Model $record) => Gate::allows('delete', $record))
            ->databaseTransaction()
            ->using(function (Model $record, DeleteAction $action): bool {
                $record = $record->newQuery()->lockForUpdate()->findOrFail($record->getKey());
                Gate::authorize('delete', $record);
                try {
                    return $record->delete();
                } catch (ValidationException $error) {
                    Notification::make()->danger()->title('Order tidak dapat dihapus')->body($error->validator->errors()->first())->send();
                    $action->halt();
                } catch (QueryException $error) {
                    if ($error->getCode() !== '23503' && ! str_contains(strtolower($error->getMessage()), 'foreign key constraint')) {
                        throw $error;
                    }
                    Notification::make()->danger()->title('Order tidak dapat dihapus')->body('Order masih terkait data lain.')->send();
                    $action->halt();
                }

                return false;
            })
            ->after(fn () => $this->flushCachedTableRecords());
    }
}
