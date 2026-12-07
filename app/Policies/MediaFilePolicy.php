<?php

namespace App\Policies;

use App\Models\MediaFile;
use App\Models\User;

/** Semua peran boleh melihat; admin & operator boleh mengelola. */
class MediaFilePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPanelAccess();
    }

    public function view(User $user, MediaFile $mediaFile): bool
    {
        return $user->hasPanelAccess();
    }

    public function create(User $user): bool
    {
        return $user->canManageContent();
    }

    public function update(User $user, MediaFile $mediaFile): bool
    {
        return $user->canManageContent();
    }

    public function delete(User $user, MediaFile $mediaFile): bool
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