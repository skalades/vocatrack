# Technical Design Document (DESIGN.md)
## VokaTrack — Arsitektur & Spesifikasi Rekayasa Sistem

| Parameter | Spesifikasi |
|---|---|
| **Aplikasi** | VokaTrack |
| **Versi Dokumen** | 1.1.0 |
| **Dokumen Acuan** | [PRD-sistem-pkl-smk.md](file:///c:/Users/skala/OneDrive/Documents/project/pkl/PRD-sistem-pkl-smk.md) |
| **Arsitektur** | Single Database Scoped Multi-Tenancy |
| **Framework & Engine** | Laravel 12 (PHP 8.2+), MySQL 8.0, Blade Components & Vite, Tailwind CSS v4 |

---

## 1. Arsitektur Multi-Tenancy & Data Isolation

Sistem menggunakan pola **Single Database with Scoped Tenancy**. Setiap entitas yang berkaitan dengan operasional sekolah terikat pada kolom `school_id`.

```mermaid
graph TD
    Request["HTTP Request"] --> AuthMid["Authenticate Middleware"]
    AuthMid --> TenantMid["IdentifyTenant Middleware\n(Bind School Context)"]
    TenantMid --> Controller["Controller / Livewire Component"]
    Controller --> Service["Service Layer (Business Logic)"]
    Service --> Model["Eloquent Model (uses BelongsToSchool)"]
    Model --> GlobalScope["SchoolScope (Auto: WHERE school_id = ?)"]
    GlobalScope --> MySQL[("MySQL 8.0 Database")]
```

### 1.1 Implementasi Core Trait & Global Scope

#### `app/Scopes/SchoolScope.php`
```php
namespace App\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class SchoolScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (auth()->check() && !auth()->user()->hasRole('super-admin')) {
            $schoolId = auth()->user()->school_id;
            if ($schoolId) {
                $builder->where($model->getTable() . '.school_id', '=', $schoolId);
            }
        }
    }
}
```

#### `app/Traits/BelongsToSchool.php`
```php
namespace App\Traits;

use App\Scopes\SchoolScope;
use App\Models\School;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToSchool
{
    protected static function bootBelongsToSchool(): void
    {
        static::addGlobalScope(new SchoolScope);

        static::creating(function (Model $model) {
            if (empty($model->school_id) && auth()->check() && auth()->user()->school_id) {
                $model->school_id = auth()->user()->school_id;
            }
        });
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
```

---

## 2. Skema Basis Data & DDL

### 2.1 Entity Relationship Diagram

```mermaid
erDiagram
    schools ||--o{ school_settings : has
    schools ||--o{ users : owns
    schools ||--o{ majors : has
    schools ||--o{ classes : organizes
    schools ||--o{ companies : registers
    schools ||--o{ pkl_periods : creates
    schools ||--o{ student_pkl : coordinates

    users ||--o| profiles : has
    users ||--o| students : is_student
    users ||--o| teachers : is_teacher
    users ||--o| supervisors : is_supervisor

    classes ||--o{ students : contains
    companies ||--o{ supervisors : employs
    companies ||--o{ student_pkl : hosts

    students ||--o{ student_pkl : assigned_to
    teachers ||--o{ student_pkl : supervises_academic
    supervisors ||--o{ student_pkl : supervises_field

    student_pkl ||--o{ attendances : logs
    student_pkl ||--o{ attendance_requests : files
    student_pkl ||--o{ journals : writes
    student_pkl ||--o| assessments : graded_by

    journals ||--o{ journal_photos : contains
    journals ||--o{ journal_approvals : tracks
```

### 2.2 Definisi Struktur Tabel (MySQL DDL)

```sql
-- 1. Inti Multi-Sekolah
CREATE TABLE schools (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    npsn VARCHAR(10) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    address TEXT NOT NULL,
    phone VARCHAR(20) NOT NULL,
    email VARCHAR(100) NOT NULL,
    logo_path VARCHAR(255) NULL,
    stamp_path VARCHAR(255) NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_schools_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE school_settings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id BIGINT UNSIGNED NOT NULL,
    `key` VARCHAR(50) NOT NULL,
    value TEXT NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uk_school_setting (school_id, `key`),
    CONSTRAINT fk_settings_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Pengguna & Profil
CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id BIGINT UNSIGNED NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('super-admin', 'admin-sekolah', 'kepala-sekolah', 'guru-pembimbing', 'pembimbing-dudi', 'siswa') NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    remember_token VARCHAR(100) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_users_school_role (school_id, role),
    CONSTRAINT fk_users_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE profiles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL UNIQUE,
    gender ENUM('L', 'P') NOT NULL,
    phone VARCHAR(20) NULL,
    address TEXT NULL,
    avatar_path VARCHAR(255) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT fk_profiles_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Master Akademik & Industri
CREATE TABLE majors (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(20) NOT NULL,
    name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_majors_school (school_id),
    CONSTRAINT fk_majors_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE classes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id BIGINT UNSIGNED NOT NULL,
    major_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(50) NOT NULL,
    grade_level ENUM('X', 'XI', 'XII') NOT NULL DEFAULT 'XII',
    academic_year VARCHAR(15) NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_classes_school (school_id),
    CONSTRAINT fk_classes_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE,
    CONSTRAINT fk_classes_major FOREIGN KEY (major_id) REFERENCES majors (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE students (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL UNIQUE,
    class_id BIGINT UNSIGNED NOT NULL,
    nis VARCHAR(30) NOT NULL,
    nisn VARCHAR(30) NOT NULL UNIQUE,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT fk_students_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_students_class FOREIGN KEY (class_id) REFERENCES classes (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE teachers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL UNIQUE,
    nip VARCHAR(30) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT fk_teachers_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE companies (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    address TEXT NOT NULL,
    contact_person VARCHAR(100) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    gps_enabled BOOLEAN NOT NULL DEFAULT FALSE,
    latitude DECIMAL(10, 8) NULL,
    longitude DECIMAL(11, 8) NULL,
    radius_meters INT UNSIGNED NOT NULL DEFAULT 100,
    override_hours BOOLEAN NOT NULL DEFAULT FALSE,
    custom_work_hours JSON NULL,
    work_days ENUM('5_days', '6_days') NOT NULL DEFAULT '5_days',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_companies_school (school_id),
    CONSTRAINT fk_companies_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE supervisors (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL UNIQUE,
    company_id BIGINT UNSIGNED NOT NULL,
    position VARCHAR(100) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT fk_supervisors_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_supervisors_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pkl_periods (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_periods_school_active (school_id, is_active),
    CONSTRAINT fk_periods_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE student_pkl (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    company_id BIGINT UNSIGNED NOT NULL,
    pkl_period_id BIGINT UNSIGNED NOT NULL,
    teacher_id BIGINT UNSIGNED NOT NULL,
    supervisor_id BIGINT UNSIGNED NULL,
    status ENUM('assigned', 'active', 'completed', 'canceled') NOT NULL DEFAULT 'assigned',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uk_student_period (student_id, pkl_period_id),
    INDEX idx_student_pkl_lookup (school_id, company_id, teacher_id),
    CONSTRAINT fk_spkl_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE,
    CONSTRAINT fk_spkl_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
    CONSTRAINT fk_spkl_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT,
    CONSTRAINT fk_spkl_period FOREIGN KEY (pkl_period_id) REFERENCES pkl_periods (id) ON DELETE RESTRICT,
    CONSTRAINT fk_spkl_teacher FOREIGN KEY (teacher_id) REFERENCES teachers (id) ON DELETE RESTRICT,
    CONSTRAINT fk_spkl_supervisor FOREIGN KEY (supervisor_id) REFERENCES supervisors (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Transaksional Absensi & Jurnal
CREATE TABLE attendances (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id BIGINT UNSIGNED NOT NULL,
    student_pkl_id BIGINT UNSIGNED NOT NULL,
    date DATE NOT NULL,
    status ENUM('hadir', 'terlambat', 'izin', 'sakit', 'dinas_luar', 'luar_kantor', 'alfa') NOT NULL,
    checkin_time TIME NULL,
    checkin_photo_path VARCHAR(255) NULL,
    checkin_lat DECIMAL(10, 8) NULL,
    checkin_lng DECIMAL(11, 8) NULL,
    is_within_radius BOOLEAN NULL,
    checkout_time TIME NULL,
    checkout_notes VARCHAR(255) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uk_attendance_day (student_pkl_id, date),
    INDEX idx_attendances_report (school_id, date, status),
    CONSTRAINT fk_attendances_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE,
    CONSTRAINT fk_attendances_spkl FOREIGN KEY (student_pkl_id) REFERENCES student_pkl (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendance_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id BIGINT UNSIGNED NOT NULL,
    student_pkl_id BIGINT UNSIGNED NOT NULL,
    type ENUM('izin', 'sakit', 'dinas_luar', 'luar_kantor') NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    reason TEXT NOT NULL,
    destination_location VARCHAR(255) NULL,
    attachment_path VARCHAR(255) NULL,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    reviewer_id BIGINT UNSIGNED NULL,
    reviewer_role ENUM('guru-pembimbing', 'pembimbing-dudi') NULL,
    reviewer_notes TEXT NULL,
    reviewed_at DATETIME NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_att_requests_queue (school_id, status, type),
    CONSTRAINT fk_att_req_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE,
    CONSTRAINT fk_att_req_spkl FOREIGN KEY (student_pkl_id) REFERENCES student_pkl (id) ON DELETE CASCADE,
    CONSTRAINT fk_att_req_reviewer FOREIGN KEY (reviewer_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE journals (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id BIGINT UNSIGNED NOT NULL,
    student_pkl_id BIGINT UNSIGNED NOT NULL,
    date DATE NOT NULL,
    activity_description TEXT NOT NULL,
    status ENUM('draft', 'submitted', 'review_guru', 'approved', 'revision') NOT NULL DEFAULT 'draft',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uk_journal_day (student_pkl_id, date),
    INDEX idx_journals_status (school_id, status),
    CONSTRAINT fk_journals_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE,
    CONSTRAINT fk_journals_spkl FOREIGN KEY (student_pkl_id) REFERENCES student_pkl (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE journal_photos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    journal_id BIGINT UNSIGNED NOT NULL,
    photo_path VARCHAR(255) NOT NULL,
    caption VARCHAR(255) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT fk_jphotos_journal FOREIGN KEY (journal_id) REFERENCES journals (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE journal_approvals (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    journal_id BIGINT UNSIGNED NOT NULL,
    approver_id BIGINT UNSIGNED NOT NULL,
    role_level ENUM('pembimbing-dudi', 'guru-pembimbing') NOT NULL,
    status ENUM('approved', 'revision') NOT NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_japprovals_journal FOREIGN KEY (journal_id) REFERENCES journals (id) ON DELETE CASCADE,
    CONSTRAINT fk_japprovals_user FOREIGN KEY (approver_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE assessments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id BIGINT UNSIGNED NOT NULL,
    student_pkl_id BIGINT UNSIGNED NOT NULL UNIQUE,
    score_dudi_discipline DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    score_dudi_technical DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    score_dudi_initiative DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    score_teacher_report DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    final_score DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    notes_dudi TEXT NULL,
    notes_teacher TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT fk_assessments_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE,
    CONSTRAINT fk_assessments_spkl FOREIGN KEY (student_pkl_id) REFERENCES student_pkl (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 3. Desain Layanan Bisnis (Service Layer)

### 3.1 Layanan Presensi (`AttendanceService`)

```php
namespace App\Services;

use App\Models\Company;
use App\Models\StudentPkl;
use App\Models\Attendance;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    public function recordCheckIn(StudentPkl $spkl, array $data): Attendance
    {
        $today = Carbon::today()->toDateString();
        $now = Carbon::now();

        // 1. Cek duplikasi absensi hari ini
        if (Attendance::where('student_pkl_id', $spkl->id)->where('date', $today)->exists()) {
            throw ValidationException::withMessages(['attendance' => 'Presensi hari ini sudah tercatat.']);
        }

        $company = $spkl->company;
        $isWithinRadius = true;

        // 2. Evaluasi GPS jika diaktifkan oleh DU/DI
        if ($company->gps_enabled) {
            $distance = $this->calculateHaversineDistance(
                (float) $data['latitude'],
                (float) $data['longitude'],
                (float) $company->latitude,
                (float) $company->longitude
            );

            $isWithinRadius = ($distance <= (float) $company->radius_meters);
        }

        // 3. Evaluasi Jam Masuk & Keterlambatan
        $workHours = $this->resolveWorkHours($company, $spkl->school_id);
        $lateLimit = Carbon::createFromTimeString($workHours['checkin_late']);
        $status = $now->lessThanOrEqualTo($lateLimit) ? 'hadir' : 'terlambat';

        return Attendance::create([
            'school_id' => $spkl->school_id,
            'student_pkl_id' => $spkl->id,
            'date' => $today,
            'status' => $status,
            'checkin_time' => $now->toTimeString(),
            'checkin_photo_path' => $data['photo_path'],
            'checkin_lat' => $data['latitude'],
            'checkin_lng' => $data['longitude'],
            'is_within_radius' => $isWithinRadius,
        ]);
    }

    public function calculateHaversineDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000; // Radius bumi dalam satuan meter
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) ** 2 +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLon / 2) ** 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return $earthRadius * $c;
    }

    protected function resolveWorkHours(Company $company, int $schoolId): array
    {
        if ($company->override_hours && !empty($company->custom_work_hours)) {
            return is_string($company->custom_work_hours) 
                ? json_decode($company->custom_work_hours, true) 
                : $company->custom_work_hours;
        }

        return [
            'checkin_start' => '06:00:00',
            'checkin_late'  => '08:00:00',
            'checkout_start'=> '16:00:00',
        ];
    }
}
```

### 3.2 Transisi Status Jurnal (`JournalService`)

```php
namespace App\Services;

use App\Models\Journal;
use App\Models\JournalApproval;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class JournalService
{
    public function approve(Journal $journal, User $approver, ?string $notes = null): Journal
    {
        if ($approver->hasRole('pembimbing-dudi')) {
            if ($journal->status !== 'submitted') {
                throw ValidationException::withMessages(['status' => 'Status jurnal tidak valid untuk review DU/DI.']);
            }
            $nextStatus = 'review_guru';
            $roleLevel = 'pembimbing-dudi';
        } elseif ($approver->hasRole('guru-pembimbing')) {
            if ($journal->status !== 'review_guru') {
                throw ValidationException::withMessages(['status' => 'Jurnal harus disetujui DU/DI terlebih dahulu.']);
            }
            $nextStatus = 'approved';
            $roleLevel = 'guru-pembimbing';
        } else {
            throw ValidationException::withMessages(['role' => 'Pengguna tidak memiliki wewenang approval.']);
        }

        $journal->update(['status' => $nextStatus]);

        JournalApproval::create([
            'journal_id' => $journal->id,
            'approver_id' => $approver->id,
            'role_level' => $roleLevel,
            'status' => 'approved',
            'notes' => $notes,
        ]);

        return $journal;
    }

    public function requestRevision(Journal $journal, User $reviewer, string $notes): Journal
    {
        $roleLevel = $reviewer->hasRole('pembimbing-dudi') ? 'pembimbing-dudi' : 'guru-pembimbing';

        $journal->update(['status' => 'revision']);

        JournalApproval::create([
            'journal_id' => $journal->id,
            'approver_id' => $reviewer->id,
            'role_level' => $roleLevel,
            'status' => 'revision',
            'notes' => $notes,
        ]);

        return $journal;
    }
}
```

---

## 4. Spesifikasi Antarmuka & Token Desain (Tailwind CSS v4 & Blade/Vite)

Arsitektur frontend VokaTrack menggunakan **Blade Components + Vite + Tailwind CSS v4 (CSS-first `@theme`)** tanpa `tailwind.config.js` terpisah. Seluruh token desain didefinisikan langsung di [`resources/css/app.css`](file:///c:/Users/skala/OneDrive/Documents/project/pkl/resources/css/app.css) dan engine tema multi-tenant di [`resources/css/themes.css`](file:///c:/Users/skala/OneDrive/Documents/project/pkl/resources/css/themes.css).

### 4.1 Token `@theme` & Status Semantik (`resources/css/app.css`)

```css
@import 'tailwindcss';
@import './themes.css';

@theme {
    --font-sans: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
    --font-space: 'Space Grotesk', system-ui, -apple-system, sans-serif;

    --color-forest: #0B2B25;
    --color-forest-dark: #071E1A;
    --color-forest-surface: #12382F;
    --color-lime-accent: #C6F26B;
    --color-lime-hover: #b5e855;
    --color-cream-bg: #F1F4EC;
    --color-sos-red: #B42318;
    --color-fake-bg: #2A0A08;

    --color-status-hadir: #10b981;
    --color-status-terlambat: #f59e0b;
    --color-status-izin: #3b82f6;
    --color-status-sakit: #8b5cf6;
    --color-status-dinas: #06b6d4;
    --color-status-luar: #6366f1;
    --color-status-alfa: #ef4444;
}
```

### 4.2 Engine Tema Sekolah Dinamis (`SchoolThemeService` & `themes.css`)

[`SchoolThemeService`](file:///c:/Users/skala/OneDrive/Documents/project/pkl/app/Services/SchoolThemeService.php) membaca pengaturan `system_theme` dari [`SchoolSetting`](file:///c:/Users/skala/OneDrive/Documents/project/pkl/app/Models/SchoolSetting.php) dan menyuntikkan atribut `data-school-theme` pada elemen `<html>` sesuai definisi di [`config/themes.php`](file:///c:/Users/skala/OneDrive/Documents/project/pkl/config/themes.php):

1. **`forest` (Bawaan — Forest Lime)**:
   - `:root` token: `--vt-primary: #0B2B25`, `--vt-primary-dark: #071E1A`, `--vt-accent: #C6F26B`, `--vt-heritage: #0F7A66`, `--vt-canvas: #F1F4EC`.
2. **`royal-gold` (Royal Gold Patriot)**:
   - Override `html[data-school-theme="royal-gold"]`: `--vt-primary: #0D356E` (Biru Royal), `--vt-primary-surface: #124890`, `--vt-accent: #FCAE3C` (Emas Emblem), `--vt-heritage: #EA1824` (Merah Patriot), `--vt-canvas: #F4F7FC`.
   - Warna status semantik (`--color-status-hadir`, `--color-status-terlambat`, `--color-status-izin`, `--color-status-sakit`, `--color-status-dinas`, `--color-status-luar`, `--color-status-alfa`) tetap dipertahankan agar indikator kehadiran dan urgensi konsisten di semua tema.

### 4.3 Struktur Mobile Siswa & Kompilasi Aset Vite

```html
<!DOCTYPE html>
<html lang="id" data-school-theme="{{ $schoolTheme['key'] ?? 'forest' }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    <title>{{ $title ?? 'VokaTrack Siswa' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex flex-col min-h-full pb-20 antialiased">
    <!-- Sticky Header, Main Content Slot & Fixed Bottom Navigation Bar -->
</body>
</html>
```

---

## 5. Matriks Routing & Proteksi Middleware

| URI Prefix | Middleware Stack | Target Role | Handler Namespace |
|---|---|---|---|
| `/super-admin/*` | `auth`, `verified`, `role:super-admin` | Super Admin | `App\Http\Controllers\SuperAdmin\` |
| `/admin-sekolah/*` | `auth`, `verified`, `role:admin-sekolah`, `IdentifyTenant` | Admin Sekolah | `App\Http\Controllers\AdminSekolah\` |
| `/guru/*` | `auth`, `verified`, `role:guru-pembimbing`, `IdentifyTenant` | Guru Pembimbing | `App\Http\Controllers\Teacher\` |
| `/dudi/*` | `auth`, `verified`, `role:pembimbing-dudi`, `IdentifyTenant` | Pembimbing DU/DI | `App\Http\Controllers\Supervisor\` |
| `/siswa/*` | `auth`, `verified`, `role:siswa`, `IdentifyTenant` | Siswa (Mobile) | `App\Http\Controllers\Student\` |

---

## 6. Prosedur Penjadwalan Sistem (Scheduled Commands)

### 6.1 Evaluasi Alfa Otomatis (`app/Console/Commands/EvaluateDailyAbsence.php`)
- **Jadwal Eksekusi**: Setiap hari kerja pukul `23:55` server time.
- **Logika**:
  1. Ambil seluruh record `student_pkl` berstatus `active`.
  2. Cek apakah hari ini merupakan hari libur atau di luar hari kerja perusahaan yang ditugaskan.
  3. Jika hari kerja aktif dan tidak ditemukan record di tabel `attendances` (atau pengajuan presensi khusus disetujui), buat record `attendances` baru dengan status `alfa`.
