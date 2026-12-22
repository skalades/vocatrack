<?php

namespace App\Http\Controllers;

use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\WhatsAppGatewayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Tampilkan formulir masuk ke sistem VokaTrack.
     */
    public function showLoginForm()
    {
        if (Auth::check()) {
            $user = Auth::user();

            // Verifikasi integritas status aktif akun sebelum redirect
            if (! $user->is_active || (! $user->hasRole('super-admin') && (! $user->school || ! $user->school->is_active))) {
                Auth::logout();
                session()->invalidate();
                session()->regenerateToken();

                return view('auth.login')->withErrors([
                    'email' => 'Sesi Anda telah dihentikan karena akun atau sekolah Anda sedang nonaktif.',
                ]);
            }

            if (session('force_default_password_change') && $user->isUsingDefaultPassword() && ! $user->skip_default_password_prompt) {
                return redirect()->route('password.first-login');
            }

            return $this->redirectBasedOnRole($user);
        }

        return view('auth.login');
    }

    /**
     * Proses autentikasi masuk dengan proteksi brute-force per-akun dan normalisasi input.
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $rawIdentifier = trim($request->input('email'));
        $email = $this->resolveLoginEmail($rawIdentifier);

        $throttleKey = $this->throttleKey($email, $request->ip());

        // 1. Periksa batas percobaan gagal (Rate Limiting)
        $this->ensureIsNotRateLimited($throttleKey);

        $credentials = [
            'email' => $email,
            'password' => (string) $request->input('password'),
        ];

        // 2. Coba autentikasi kredensial
        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $user = Auth::user();

            // Validasi akun aktif
            if (! $user->is_active) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'email' => 'Akun Anda telah dinonaktifkan oleh administrator.',
                ])->onlyInput('email');
            }

            // Validasi sekolah aktif (khusus non super-admin)
            if (! $user->hasRole('super-admin')) {
                if (! $user->school || ! $user->school->is_active) {
                    Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();

                    return back()->withErrors([
                        'email' => 'Sekolah Anda saat ini nonaktif. Hubungi Admin.',
                    ])->onlyInput('email');
                }
            }

            // Berhasil login: reset hit rate limiting dan regenerasi session ID
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();

            // Simpan salinan sandi terenkripsi siswa secara otomatis jika belum tersedia (untuk akun lama)
            if ($user->role === 'siswa' && blank($user->encrypted_password)) {
                $user->forceFill(['encrypted_password' => $credentials['password']])->saveQuietly();
            }

            // Jika pengguna masih memakai kata sandi default sistem ('password'), wajibkan ubah sandi saat login pertama
            // kecuali jika admin secara eksplisit menonaktifkan kewajiban ganti sandi saat reset.
            if ($credentials['password'] === User::DEFAULT_PASSWORD && ! $user->skip_default_password_prompt) {
                $request->session()->put('force_default_password_change', true);

                return redirect()->route('password.first-login');
            }

            $request->session()->forget('force_default_password_change');

            return $this->redirectBasedOnRole($user, true);
        }

        // 3. Autentikasi gagal: tambah hit pada rate limiter (maksimal 5x gagal)
        RateLimiter::hit($throttleKey, 60);

        return back()->withErrors([
            'email' => 'Kombinasi email dan kata sandi tidak cocok dengan data kami.',
        ])->onlyInput('email');
    }

    /**
     * Proses keluar dari sistem (Mendukung POST & GET yang aman dan tangguh).
     */
    public function logout(Request $request)
    {
        // Cegah Logout CSRF via subresource lintas situs (<img src="/logout"> / <iframe>)
        if ($request->isMethod('GET')) {
            $secFetchSite = strtolower((string) $request->header('Sec-Fetch-Site', ''));
            $secFetchMode = strtolower((string) $request->header('Sec-Fetch-Mode', ''));
            if ($secFetchSite === 'cross-site' || $secFetchSite === 'same-site' || ($secFetchMode !== '' && $secFetchMode !== 'navigate')) {
                return redirect()->route('login');
            }
        }

        if (
            Auth::check()
            && Auth::user()->hasRole('admin-sekolah')
            && $request->session()->get('admin_student_simulator.active')
            && (
                strtolower((string) $request->header('Sec-Fetch-Dest', '')) === 'iframe'
                || str_contains((string) $request->headers->get('referer'), '/siswa')
            )
        ) {
            return redirect()->route('student.home')
                ->with('success', 'Mode Simulator: Tombol keluar siswa berhasil diuji (sesi Admin Sekolah Anda tetap aktif).');
        }

        if (Auth::check()) {
            $user = Auth::user();
            $pushEndpoint = trim((string) $request->input('push_endpoint', ''));
            if ($pushEndpoint !== '' && method_exists($user, 'deletePushSubscription')) {
                $user->deletePushSubscription($pushEndpoint);
            }

            Auth::logout();
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Anda telah berhasil keluar dari sistem.');
    }

    /**
     * Arahkan pengguna ke dasbor sesuai peran, dengan perlindungan anti-loop dan intended URL.
     */
    protected function redirectBasedOnRole(User $user, bool $checkIntended = false)
    {
        $roleRoutes = [
            'super-admin' => 'superadmin.dashboard',
            'admin-sekolah' => 'adminsekolah.dashboard',
            'kepala-sekolah' => 'kepsek.dashboard',
            'guru-pembimbing' => 'guru.dashboard',
            'pembimbing-dudi' => 'dudi.dashboard',
            'siswa' => 'student.home',
        ];

        $targetRoute = $roleRoutes[$user->role] ?? null;

        // Guru yang hanya ditugaskan sebagai Wali Kelas (belum membimbing PKL dan bukan Kajur) langsung masuk ke panel Wali Kelas
        if ($user->role === 'guru-pembimbing'
            && ! $user->isKajur()
            && $user->isWaliKelas()
            && ! ($user->teacher?->studentPkls()->exists())) {
            $targetRoute = 'walikelas.dashboard';
        }

        // Cegah redirect loop jika peran tidak dikenali
        if (! $targetRoute) {
            Auth::logout();
            session()->invalidate();
            session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Peran akun pengguna Anda tidak terdaftar dalam konfigurasi sistem. Hubungi administrator.',
            ]);
        }

        $defaultRedirect = redirect()->route($targetRoute);

        // Jika terdapat intended URL yang sesuai dengan hak akses role pengguna, arahkan kembali ke sana
        if ($checkIntended && session()->has('url.intended')) {
            $intendedUrl = (string) session()->get('url.intended');

            $allowedPrefixes = [
                'super-admin' => ['/super-admin', '/notifications'],
                'admin-sekolah' => ['/admin-sekolah', '/notifications'],
                'kepala-sekolah' => ['/kepala-sekolah', '/notifications'],
                'guru-pembimbing' => ['/guru', '/kajur', '/wali-kelas', '/notifications'],
                'pembimbing-dudi' => ['/dudi', '/notifications'],
                'siswa' => ['/siswa', '/notifications'],
            ];

            $prefixes = $allowedPrefixes[$user->role] ?? [];
            $intendedPath = (string) (parse_url($intendedUrl, PHP_URL_PATH) ?: $intendedUrl);
            $isValidIntended = false;
            foreach ($prefixes as $prefix) {
                if (str_starts_with($intendedPath, $prefix)) {
                    $isValidIntended = true;
                    break;
                }
            }

            if ($isValidIntended) {
                return redirect()->intended(route($targetRoute));
            }
        }

        return $defaultRedirect;
    }

    /**
     * Dapatkan throttle key berbasis kombinasi identifier pengguna dan IP klien.
     */
    protected function throttleKey(string $identifier, string $ip): string
    {
        return Str::transliterate(Str::lower($identifier).'|'.$ip);
    }

    /**
     * Pastikan request login belum melebihi batas percobaan gagal rate limiting.
     */
    protected function ensureIsNotRateLimited(string $throttleKey): void
    {
        $maxAttempts = 5;
        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => "Terlalu banyak percobaan masuk yang gagal. Silakan coba lagi dalam {$seconds} detik.",
            ]);
        }
    }

    /**
     * Tampilkan form wajib ganti kata sandi saat pengguna masih memakai sandi default sistem.
     */
    public function showFirstLoginPasswordForm(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        if (! $user->isUsingDefaultPassword()) {
            $request->session()->forget('force_default_password_change');

            return $this->redirectBasedOnRole($user, true);
        }

        return view('auth.first-login-password', [
            'user' => $user,
        ]);
    }

    /**
     * Simpan kata sandi baru saat login pertama dari sandi default sistem.
     */
    public function updateFirstLoginPassword(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        $validated = $request->validate([
            'password' => $this->newPasswordRules($user),
        ], $this->passwordValidationMessages());

        $updateData = [
            'password' => Hash::make($validated['password']),
            'must_change_password' => false,
            'skip_default_password_prompt' => false,
        ];
        if ($user->role === 'siswa') {
            $updateData['encrypted_password'] = $validated['password'];
        }
        $user->update($updateData);

        $request->session()->forget('force_default_password_change');

        AuditLogService::log(
            action: 'password_changed_first_login',
            module: 'auth',
            description: "Pengguna {$user->name} ({$user->email} - role: {$user->role}) mengganti kata sandi default sistem saat login pertama."
        );

        return $this->redirectBasedOnRole($user, true)
            ->with('success', 'Kata sandi baru berhasil disimpan. Akun Anda kini lebih aman.');
    }

    /**
     * Memperbarui kata sandi secara mandiri untuk seluruh level user (Superadmin, Admin Sekolah, Kepsek, Guru, DUDI, Siswa).
     */
    public function changePassword(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        $validated = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => $this->newPasswordRules($user),
        ], $this->passwordValidationMessages());

        $updateData = [
            'password' => Hash::make($validated['password']),
            'must_change_password' => false,
            'skip_default_password_prompt' => false,
        ];
        if ($user->role === 'siswa') {
            $updateData['encrypted_password'] = $validated['password'];
        }
        $user->update($updateData);

        $request->session()->forget('force_default_password_change');

        AuditLogService::log(
            action: 'password_changed_self',
            module: 'auth',
            description: "Pengguna {$user->name} ({$user->email} - role: {$user->role}) memperbarui kata sandi akun secara mandiri."
        );

        return back()->with('success', 'Kata sandi Anda berhasil diperbarui.');
    }

    /**
     * Aturan validasi kata sandi baru yang konsisten untuk ganti sandi mandiri & login pertama.
     */
    protected function newPasswordRules(User $user): array
    {
        return [
            'required',
            'string',
            'min:8',
            'confirmed',
            Rule::notIn([User::DEFAULT_PASSWORD]),
            function (string $attribute, mixed $value, \Closure $fail) use ($user): void {
                if (Hash::check((string) $value, $user->password)) {
                    $fail('Kata sandi baru tidak boleh sama dengan kata sandi saat ini.');
                }
            },
        ];
    }

    /**
     * Pesan validasi kata sandi berbahasa Indonesia.
     */
    protected function passwordValidationMessages(): array
    {
        return [
            'current_password.required' => 'Kata sandi saat ini wajib diisi.',
            'current_password.current_password' => 'Kata sandi saat ini yang Anda masukkan salah.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.min' => 'Kata sandi baru minimal harus 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
            'password.not_in' => 'Kata sandi baru tidak boleh menggunakan kata sandi default sistem.',
        ];
    }

    /**
     * Perbarui nomor WhatsApp dan preferensi notifikasi pengguna.
     */
    public function updateContactAndPreferences(Request $request)
    {
        $validated = $request->validate([
            'wa_number' => ['nullable', 'string', 'max:25'],
            'notification_preferences' => ['nullable', 'array'],
        ]);

        /** @var User $user */
        $user = Auth::user();

        $wa = $validated['wa_number'] ?? null;
        if ($wa) {
            $normalized = WhatsAppGatewayService::normalizePhoneNumber($wa);
            if (! WhatsAppGatewayService::isValidIndonesianNumber($normalized)) {
                return back()->withErrors(['wa_number' => 'Format nomor WhatsApp tidak valid. Gunakan format 08xx atau 628xx (minimal 10 digit).'])->withInput();
            }
            $wa = $normalized;
        }

        $user->update([
            'wa_number' => $wa,
            'notification_preferences' => $validated['notification_preferences'] ?? $user->notification_preferences,
        ]);

        if ($user->profile) {
            $user->profile->update(['phone' => $wa]);
        } else {
            $user->profile()->create(['phone' => $wa]);
        }

        AuditLogService::log(
            action: 'profile_contact_updated',
            module: 'profile',
            description: "Pengguna {$user->name} memperbarui data kontak / preferensi notifikasi."
        );

        return back()->with('success', 'Data kontak WhatsApp dan preferensi notifikasi berhasil diperbarui.');
    }

    /**
     * Resolusi identifier login (email, NISN siswa, NIP guru pembimbing, atau NIP kepala sekolah) ke email akun.
     */
    protected function resolveLoginEmail(string $rawIdentifier): string
    {
        $trimmed = trim($rawIdentifier);
        if ($trimmed === '' || $trimmed === '-' || filter_var($trimmed, FILTER_VALIDATE_EMAIL)) {
            return Str::lower($trimmed);
        }

        // 1. Cek NISN Siswa
        $student = Student::where('nisn', $trimmed)->with('user')->first();
        if ($student && $student->user) {
            return Str::lower($student->user->email);
        }

        // 2. Cek NIP Guru Pembimbing & Kepala Sekolah (mendukung input dengan/tanpa spasi)
        $compactNip = preg_replace('/\s+/', '', $trimmed) ?? $trimmed;
        if ($compactNip !== '' && $compactNip !== '-') {
            $candidates = array_values(array_unique([$trimmed, $compactNip]));

            $teacher = Teacher::whereIn('nip', $candidates)
                ->with('user')
                ->get()
                ->sortByDesc(fn (Teacher $t) => (bool) $t->user?->is_active)
                ->first();

            if ($teacher && $teacher->user) {
                return Str::lower($teacher->user->email);
            }

            $kepsekSetting = SchoolSetting::where('key', 'kepsek_nip')
                ->whereIn('value', $candidates)
                ->first();

            if ($kepsekSetting) {
                $kepsekUser = User::where('school_id', $kepsekSetting->school_id)
                    ->where('role', 'kepala-sekolah')
                    ->orderByDesc('is_active')
                    ->first();

                if ($kepsekUser) {
                    return Str::lower($kepsekUser->email);
                }
            }
        }

        return Str::lower($trimmed);
    }
}
