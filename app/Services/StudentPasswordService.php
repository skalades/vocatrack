<?php

namespace App\Services;

use App\Models\Student;
use App\Models\StudentPasswordResetRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class StudentPasswordService
{
    /**
     * Reset kata sandi akun siswa secara atomik lintas peran (Admin Sekolah, Guru Pembimbing, Kajur, Wali Kelas).
     * Menjamin konsistensi flag must_change_password & skip_default_password_prompt, pemutusan sesi aktif,
     * penyelesaian tiket permintaan reset, serta pencatatan jejak audit keamanan.
     *
     * @param  array<string, mixed>  $extraAuditMeta
     * @return array{password: string, success_message: string, credential_payload: array<string, mixed>}
     */
    public function resetPassword(
        Student $student,
        User $actor,
        ?string $customPassword = null,
        bool $requirePasswordChange = true,
        string $actorRoleLabel = 'Admin Sekolah',
        ?string $credentialContext = null,
        array $extraAuditMeta = []
    ): array {
        $targetUser = $student->user;
        $newPassword = filled($customPassword)
            ? (string) $customPassword
            : TenantProvisioningService::generateTemporaryPassword();

        DB::transaction(function () use (
            $targetUser,
            $newPassword,
            $requirePasswordChange,
            $student,
            $actor,
            $actorRoleLabel,
            $extraAuditMeta
        ) {
            $targetUser->update([
                'password' => $newPassword,
                'encrypted_password' => $newPassword,
                'is_active' => true,
                'must_change_password' => $requirePasswordChange,
                'skip_default_password_prompt' => ! $requirePasswordChange,
            ]);

            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $targetUser->id)
                    ->delete();
            }

            StudentPasswordResetRequest::where('student_id', $student->id)
                ->where('status', 'pending')
                ->update([
                    'status' => 'completed',
                    'notes' => "Direset oleh {$actorRoleLabel} {$actor->name} pada ".now()->format('d/m/Y H:i'),
                ]);

            AuditLogService::log(
                'password_reset',
                'security',
                "Kata sandi siswa ({$targetUser->email}) direset oleh {$actorRoleLabel} {$actor->email}.",
                null,
                $actor,
                null,
                array_merge([
                    'target_user_id' => $targetUser->id,
                    'student_id' => $student->id,
                    'school_id' => $targetUser->school_id,
                ], $extraAuditMeta)
            );
        });

        $successMessage = $requirePasswordChange
            ? "Kata sandi {$targetUser->name} berhasil direset. Siswa wajib menggantinya saat login berikutnya."
            : "Kata sandi siswa {$targetUser->name} berhasil direset. Siswa dapat langsung masuk tanpa wajib mengganti kata sandi.";

        $contextLabel = $credentialContext ?? "Siswa {$targetUser->name}";

        return [
            'password' => $newPassword,
            'success_message' => $successMessage,
            'credential_payload' => [
                'email' => $targetUser->email,
                'password' => $newPassword,
                'context' => $contextLabel,
                'require_password_change' => $requirePasswordChange,
            ],
        ];
    }
}
