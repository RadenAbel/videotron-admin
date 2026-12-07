<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Concerns\HasAdminBreadcrumbs;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditUser extends EditRecord
{
    use HasAdminBreadcrumbs;

    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (DeleteAction $action): void {
                    if (UserResource::isLastActiveAdmin($this->getRecord())) {
                        Notification::make()->danger()->title('Admin terakhir tidak bisa dihapus')->send();
                        $action->cancel();
                    }
                }),
        ];
    }

    /** @param User $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $demoting = $record->role === User::ROLE_ADMIN && ($data['role'] !== User::ROLE_ADMIN || ! ($data['is_active'] ?? true));

        if ($demoting && UserResource::isLastActiveAdmin($record)) {
            throw ValidationException::withMessages(['data.role' => 'Harus ada minimal satu admin aktif.']);
        }

        $record->fill(array_intersect_key($data, array_flip(['name', 'email', 'password'])));
        $record->forceFill([
            'role' => $data['role'],
            'is_active' => (bool) ($data['is_active'] ?? true),
        ])->save();

        return $record;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    public function getBreadcrumbs(): array
    {
        return $this->withDashboardBreadcrumb([
            static::getResource()::getUrl('index') => 'Pengguna',
            $this->getRecordTitle(),
            'Ubah',
        ]);
    }
}