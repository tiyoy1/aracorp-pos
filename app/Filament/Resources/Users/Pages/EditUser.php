<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (DeleteAction $action, Model $record) {
                    if ($record->isLastActiveOwner()) {
                        $this->notifyBlocked("The last active owner can't be deleted.");
                        $action->cancel();
                    }
                }),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['role'] = $this->record->getRoleNames()->first();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $role = $data['role'];
        unset($data['role']);

        // Blank password = keep the current hash.
        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        try {
            $record->assertCanChangeRoleTo($role);
            $record->update($data);
        } catch (RuntimeException $e) {
            $this->notifyBlocked($e->getMessage());
            $this->halt();
        }

        $record->syncRoles([$role]);

        return $record;
    }

    private function notifyBlocked(string $message): void
    {
        Notification::make()->title($message)->danger()->send();
    }
}
