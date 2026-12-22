<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\StudentSimulatorService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ResolveStudentSimulatorSession
{
    /**
     * Izinkan Admin Sekolah merender dan menguji seluruh fitur portal /siswa/* secara live
     * menggunakan akun siswa sandbox di dalam memori request ini tanpa menimpa cookie login Admin Sekolah.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        /** @var User $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->hasRole('admin-sekolah')) {
            return $next($request);
        }

        // Untuk rute bersama di luar prefix /siswa/* (misal simpan profil/notifikasi),
        // hanya alihkan konteks ke akun sandbox apabila request berasal dari halaman /siswa/*.
        if (! $request->is('siswa', 'siswa/*') && ! $this->isOriginatedFromStudentPortal($request)) {
            return $next($request);
        }

        $simSession = (array) $request->session()->get(StudentSimulatorService::SESSION_KEY, []);
        if (empty($simSession['active']) || empty($simSession['sandbox_user_id'])) {
            return $next($request);
        }

        if ((int) ($simSession['school_id'] ?? 0) !== (int) $currentUser->school_id) {
            return $next($request);
        }

        $sandboxUser = User::where('id', (int) $simSession['sandbox_user_id'])
            ->where('school_id', $currentUser->school_id)
            ->where('role', 'siswa')
            ->where('is_active', true)
            ->first();

        if (! $sandboxUser) {
            return $next($request);
        }

        $request->attributes->set('is_admin_student_simulator', true);
        $request->attributes->set('simulator_admin_user', $currentUser);

        // Set user in-memory hanya untuk siklus request ini (sesi login utama Admin Sekolah tetap utuh).
        Auth::setUser($sandboxUser);
        $request->setUserResolver(static fn () => $sandboxUser);

        return $next($request);
    }

    private function isOriginatedFromStudentPortal(Request $request): bool
    {
        if ($request->boolean('_simulator_context')) {
            return true;
        }

        $referer = (string) $request->headers->get('referer', '');
        if ($referer === '') {
            return false;
        }

        $refHost = parse_url($referer, PHP_URL_HOST);
        $path = (string) (parse_url($referer, PHP_URL_PATH) ?? '');

        return ($refHost === null || strcasecmp((string) $refHost, $request->getHost()) === 0)
            && ($path === '/siswa' || str_starts_with($path, '/siswa/'));
    }
}
