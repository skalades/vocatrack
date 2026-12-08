<?php

namespace App\Policies;

use App\Models\Announcement;
use App\Models\User;

class AnnouncementPolicy
{
    /**
     * Periksa apakah pengguna berhak membaca detail pengumuman.
     */
    public function view(User $user, Announcement $announcement): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        if ((int) $announcement->school_id !== (int) $user->school_id) {
            return false;
        }

        if ($user->hasRole('admin-sekolah')) {
            return true;
        }

        return Announcement::query()
            ->active()
            ->forUser($user)
            ->whereKey($announcement->id)
            ->exists();
    }

    /**
     * Periksa apakah pengguna berhak memperbarui pengumuman.
     */
    public function update(User $user, Announcement $announcement): bool
    {
        if ((int) $announcement->school_id !== (int) $user->school_id) {
            return false;
        }

        if ($user->hasRole('admin-sekolah')) {
            return true;
        }

        return $user->hasRole('guru-pembimbing') && (int) $announcement->author_id === (int) $user->id;
    }

    /**
     * Periksa apakah pengguna berhak menghapus pengumuman.
     */
    public function delete(User $user, Announcement $announcement): bool
    {
        return $this->update($user, $announcement);
    }
}
