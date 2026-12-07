<?php

namespace App\Policies;

use App\Models\VideotronContent;
use App\Models\User;

/** Semua peran boleh melihat; admin & operator boleh mengelola. */
class VideotronContentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPanelAccess();
    }

    public function view(User $user, VideotronContent $videotronContent): bool
    {
        return $user->hasPanelAccess();
    }

    public function create(User $user): bool
    {
        return $user->canManageContent();
    }

    public function update(User $user, VideotronContent $videotronContent): bool
    {
        return $user->canManageContent();
    }

    public function delete(User $user, VideotronContent $videotronContent): bool
    {
        return $user->canManageContent();
    }

    public function deleteAny(User $user): bool
    {
        return $user->canManageContent();
    }

    public function reorder(User $user): bool
    {
        return $user->canManageContent();
    }
}