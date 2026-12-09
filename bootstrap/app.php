<?php

use App\Http\Middleware\AttachMonitoringContext;
use App\Http\Middleware\CheckFeatureEntitlement;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\EnsureDefaultPasswordChanged;
use App\Http\Middleware\EnsureIsHomeroomTeacher;
use App\Http\Middleware\EnsureIsMajorHead;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\ResolveStudentSimulatorSession;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'IdentifyTenant' => IdentifyTenant::class,
            'role' => CheckRole::class,
            'is-kajur' => EnsureIsMajorHead::class,
            'is-walikelas' => EnsureIsHomeroomTeacher::class,
            'feature' => CheckFeatureEntitlement::class,
            'student-simulator' => ResolveStudentSimulatorSession::class,
        ]);
        $middleware->appendToGroup('web', [
            AttachMonitoringContext::class,
            EnsureDefaultPasswordChanged::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Laporkan exception ke Sentry (no-op bila SENTRY_LARAVEL_DSN kosong).
        Integration::handles($exceptions);

        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419) {
                return null;
            }

            if ($request->is('logout') || $request->routeIs('logout')) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->with('success', 'Sesi Anda telah berakhir. Anda telah keluar dari sistem.');
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Token keamanan formulir kedaluwarsa. Silakan coba kirim ulang.',
                    'csrf_expired' => true,
                ], 419);
            }

            $request->session()->regenerateToken();

            if ($request->is('login') || $request->routeIs('login.post')) {
                return redirect()->route('login')
                    ->withInput($request->only('email', 'remember'))
                    ->with('error', 'Halaman masuk terbuka terlalu lama. Token keamanan diperbarui, silakan klik Masuk kembali.');
            }

            return redirect()->back()
                ->withInput($request->except(['password', 'password_confirmation', '_token']))
                ->with('error', 'Token keamanan formulir diperbarui karena halaman lama terbuka. Silakan kirim ulang.');
        });
    })->create();
