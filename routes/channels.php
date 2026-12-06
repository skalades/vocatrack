<?php

use App\Models\StudentPkl;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels (Laravel Reverb)
|--------------------------------------------------------------------------
| Seluruh channel menggunakan PrivateChannel dengan isolasi multi-tenant
| (school_id) serta memblokir pihak DU/DI dari percakapan pesan siswa.
*/

Broadcast::channel('student-messages.spkl.{studentPklId}', function (User $user, int $studentPklId): bool {
    $spkl = StudentPkl::withoutGlobalScopes()->find($studentPklId);
    if (!$spkl || (int) $user->school_id !== (int) $spkl->school_id) {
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
        // Pembimbing DU/DI dan peran lain dilarang mengakses percakapan privat siswa
        default => false,
    };
});

Broadcast::channel('school-inbox.{schoolId}', function (User $user, int $schoolId): bool {
    return $user->role === 'admin-sekolah'
        && (int) $user->school_id === $schoolId;
});

Broadcast::channel('teacher-inbox.{teacherId}', function (User $user, int $teacherId): bool {
    if ($user->role !== 'guru-pembimbing') {
        return false;
    }

    $user->loadMissing('teacher');

    return $user->teacher && (int) $user->teacher->id === $teacherId;
});

Broadcast::channel('student-inbox.{userId}', function (User $user, int $userId): bool {
    return $user->role === 'siswa'
        && (int) $user->id === $userId;
});
