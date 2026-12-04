<?php

namespace App\Http\Middleware;

use App\Services\InstanceLicenseService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class EnsureValidInstanceLicense
{
    public function __construct(
        protected InstanceLicenseService $licenseService
    ) {}

    /**
     * Memastikan instalasi aplikasi memiliki lisensi valid untuk server ini.
     * Evaluasi dilakukan terhadap token lokal yang di-cache (< 1ms) agar tidak
     * memperlambat request pengguna.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!$this->licenseService->isEnabled()) {
            return $next($request);
        }

        if ($this->shouldBypass($request)) {
            return $next($request);
        }

        $evaluation = $this->licenseService->evaluate();

        if (!$evaluation['valid']) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => $evaluation['message'],
                    'license_locked' => true,
                    'license_code' => $evaluation['code'],
                ], 403);
            }

            return redirect()->route('license.locked');
        }

        View::share('instanceLicenseStatus', $evaluation);

        return $next($request);
    }

    private function shouldBypass(Request $request): bool
    {
        if ($request->is('up', 'license/locked', 'license/sync', 'csrf-token', 'logout')) {
            return true;
        }

        return $request->routeIs('license.locked', 'license.sync', 'csrf.token', 'logout');
    }
}
