<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VideoProcessor;

/**
 * - Semua peran boleh melihat videotron.
 * - Hanya admin yang boleh menambah/mengubah/menghapus videotron & cek koneksi.
 * - Admin & operator boleh mengelola konten dan mengirim ke videotron.
 */
class VideoProcessorPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPanelAccess();
    }

    public function view(User $user, VideoProcessor $videoProcessor): bool
    {
        return $user->hasPanelAccess();
    }

    public function create(User $user): bool
    {
        return $user->isActiveAdmin();
    }

    public function update(User $user, VideoProcessor $videoProcessor): bool
    {
        return $user->isActiveAdmin();
    }

    public function delete(User $user, VideoProcessor $videoProcessor): bool
    {
        return $user->isActiveAdmin();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isActiveAdmin();
    }

    /** Kelola konten (editor program) videotron ini. */
    public function manageContent(User $user, VideoProcessor $videoProcessor): bool
    {
        return $user->canManageContent();
    }

    /** Kirim konten ke videotron. */
    public function publish(User $user, VideoProcessor $videoProcessor): bool
    {
        return $user->canManageContent();
    }

    /** Cek koneksi (tidak mengubah data). */
    public function checkConnectivity(User $user, VideoProcessor $videoProcessor): bool
    {
        return $user->canManageContent();
    }
}