<?php

namespace App\Policies;

use App\Models\PublishLog;
use App\Models\User;

/** Riwayat hanya bisa dilihat; isinya dibuat oleh sistem dan tidak bisa diubah/dihapus dari panel. */
class PublishLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPanelAccess();
    }

    public function view(User $user, PublishLog $log): bool
    {
        return $user->hasPanelAccess();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, PublishLog $log): bool
    {
        return false;
    }

    public function delete(User $user, PublishLog $log): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}