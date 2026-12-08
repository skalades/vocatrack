<?php

use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels (Laravel Reverb)
|--------------------------------------------------------------------------
| Seluruh channel menggunakan PrivateChannel dengan isolasi multi-tenant
| (school_id), validasi status aktif user & sekolah, serta memblokir
| pihak DU/DI dari percakapan pesan siswa.
*/

$isActiveTenantUser = static function (User $user): bool {
    if (! $user->is_active || ! $user->school_id) {
        return false;
    }

    $user->loadMissing('school');
    if (! $user->school || ! $user->school->is_active) {
        return false;
    }

    $subscription = $user->school->activeSubscription();
    if ($subscription && $subscription->isExpired() && ! $subscription->isGracePeriod()) {
        return session('impersonator_original_role') === 'super-admin';
    }

    return true;
};

Broadcast::channel('student-messages.spkl.{studentPklId}', function (User $user, int $studentPklId) use ($isActiveTenantUser): bool {
    if (! $isActiveTenantUser($user)) {
        return false;
    }

    $spkl = StudentPkl::withoutGlobalScopes()->find($studentPklId);
    if (! $spkl || ! $spkl->school_id || (int) $user->school_id !== (int) $spkl->school_id) {
        return false;
    }

    return match ($user->role) {
        'admin-sekolah' => true,
        'siswa' => (function () use ($user, $spkl): bool {
            $user->loadMissing('student');

            return $user->student && (int) $user->student->id === (int) $spkl->student_id;
        })(),
        'guru-pembimbing' => (function () use ($user, $spkl): bool {
            $user->loadMissing('teacher');

            return $user->teacher && (int) $user->teacher->id === (int) $spkl->teacher_id;
        })(),
        // Pembimbing DU/DI, Kepala Sekolah, dan peran lain dilarang mengakses percakapan privat siswa
        default => false,
    };
});

Broadcast::channel('school-inbox.{schoolId}', function (User $user, int $schoolId) use ($isActiveTenantUser): bool {
    return $isActiveTenantUser($user)
        && $user->role === 'admin-sekolah'
        && (int) $user->school_id === $schoolId;
});

Broadcast::channel('teacher-inbox.{teacherId}', function (User $user, int $teacherId) use ($isActiveTenantUser): bool {
    if (! $isActiveTenantUser($user) || $user->role !== 'guru-pembimbing') {
        return false;
    }

    $user->loadMissing('teacher');

    return $user->teacher && (int) $user->teacher->id === $teacherId;
});

Broadcast::channel('student-inbox.{userId}', function (User $user, int $userId) use ($isActiveTenantUser): bool {
    return $isActiveTenantUser($user)
        && $user->role === 'siswa'
        && (int) $user->id === $userId;
});

Broadcast::channel('staff-messages.teacher.{teacherId}', function (User $user, int $teacherId) use ($isActiveTenantUser): bool {
    if (! $isActiveTenantUser($user)) {
        return false;
    }

    $teacher = Teacher::withoutGlobalScopes()->with('user:id,school_id')->find($teacherId);
    $teacherSchoolId = (int) ($teacher?->user?->school_id ?? 0);
    if (! $teacher || $teacherSchoolId <= 0 || (int) $user->school_id !== $teacherSchoolId) {
        return false;
    }

    return match ($user->role) {
        'admin-sekolah' => true,
        'guru-pembimbing' => (function () use ($user, $teacherId): bool {
            $user->loadMissing('teacher');

            return $user->teacher && (int) $user->teacher->id === $teacherId;
        })(),
        // Siswa, Pembimbing DU/DI, Kepala Sekolah, dan peran lain dilarang mengakses chat privat Admin <-> Guru
        default => false,
    };
});
