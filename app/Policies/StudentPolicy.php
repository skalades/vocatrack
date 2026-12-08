<?php

namespace App\Policies;

use App\Models\Student;
use App\Models\User;

class StudentPolicy
{
    /**
     * Periksa apakah pengguna berwenang melihat profil detail siswa.
     */
    public function view(User $user, Student $student): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        $student->loadMissing(['user', 'class']);
        if (! $student->user || (int) $student->user->school_id !== (int) $user->school_id) {
            return false;
        }

        if ($user->hasRole(['admin-sekolah', 'kepala-sekolah'])) {
            return true;
        }

        if ($user->hasRole('siswa')) {
            return (int) $user->id === (int) $student->user_id;
        }

        if ($user->hasRole('guru-pembimbing')) {
            return $this->canTeacherAccessStudent($user, $student);
        }

        return false;
    }

    /**
     * Periksa apakah pengguna berwenang mengelola tautan portal monitoring orang tua milik siswa ini.
     */
    public function manageParentLink(User $user, Student $student): bool
    {
        $student->loadMissing(['user', 'class']);
        if (! $student->user || (int) $student->user->school_id !== (int) $user->school_id) {
            return false;
        }

        if ($user->hasRole('admin-sekolah')) {
            return true;
        }

        if ($user->hasRole('guru-pembimbing')) {
            return $this->canTeacherAccessStudent($user, $student);
        }

        return false;
    }

    /**
     * Periksa apakah pengguna berwenang mereset kata sandi siswa ini.
     */
    public function resetPassword(User $user, Student $student): bool
    {
        $student->loadMissing(['user', 'class']);
        if (! $student->user || $student->user->role !== 'siswa') {
            return false;
        }

        if ((int) $student->user->school_id !== (int) $user->school_id) {
            return false;
        }

        if ($user->hasRole('admin-sekolah')) {
            return true;
        }

        if ($user->hasRole('guru-pembimbing')) {
            return $this->canTeacherAccessStudent($user, $student, true);
        }

        return false;
    }

    protected function canTeacherAccessStudent(User $user, Student $student, bool $requireActivePklForSupervisor = false): bool
    {
        $teacher = $user->teacher;
        if (! $teacher) {
            return false;
        }

        if ($teacher->is_wakasek) {
            return true;
        }

        $pklQuery = $student->studentPkls()->where('teacher_id', $teacher->id);
        if ($requireActivePklForSupervisor) {
            $pklQuery->whereIn('status', ['assigned', 'active']);
        }
        if ($pklQuery->exists()) {
            return true;
        }

        if ($user->isWaliKelas() && in_array((int) $student->class_id, $user->homeroom_class_ids, true)) {
            return true;
        }

        if ($user->isKajur() && in_array((int) $student->class?->major_id, array_map('intval', $user->headed_major_ids), true)) {
            return true;
        }

        return false;
    }
}
