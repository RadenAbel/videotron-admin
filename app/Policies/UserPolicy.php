<?php

namespace App\Policies;

use App\Models\User;

/** Manajemen pengguna: khusus admin. Admin tidak bisa menghapus dirinya sendiri. */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActiveAdmin();
    }

    public function view(User $user, User $model): bool
    {
        return $user->isActiveAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isActiveAdmin();
    }

    public function update(User $user, User $model): bool
    {
        return $user->isActiveAdmin();
    }

    public function delete(User $user, User $model): bool
    {
        return $user->isActiveAdmin() && $user->isNot($model);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}