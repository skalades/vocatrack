<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\Profile;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\Supervisor;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class SplitPtTimahCompaniesSeeder extends Seeder
{
    public const COMPANY_BANGKA = 'PT. TIMAH BANGKA';

    public const COMPANY_BELITUNG = 'PT. TIMAH BELITUNG';

    /**
     * Definisi 2 entitas DU/DI pecahan PT. TIMAH beserta pembimbing DU/DI masing-masing.
     *
     * @var array<string, array<string, mixed>>
     */
    public const COMPANIES = [
        self::COMPANY_BANGKA => [
            'name' => self::COMPANY_BANGKA,
            'address' => 'Jl. Jendral Soedirman No. 51, Pangkalpinang 33121, Kepulauan Bangka Belitung',
            'contact_person' => 'Ir. Bambang Triyono, S.T., M.Sc.',
            'phone' => '0717-4258000',
            'latitude' => -2.12450000,
            'longitude' => 106.11280000,
            'supervisor_name' => 'Ir. Bambang Triyono, S.T., M.Sc.',
            'supervisor_email' => 'supervisor.timah.bangka@timah.co.id',
            'supervisor_gender' => 'L',
        ],
        self::COMPANY_BELITUNG => [
            'name' => self::COMPANY_BELITUNG,
            'address' => 'Jl. Jenderal Sudirman No. 1, Tanjungpandan, Kabupaten Belitung, Kepulauan Bangka Belitung',
            'contact_person' => 'Ir. Hendri Saputra, S.T.',
            'phone' => '0719-21107',
            'latitude' => -2.74100000,
            'longitude' => 107.63800000,
            'supervisor_name' => 'Ir. Hendri Saputra, S.T.',
            'supervisor_email' => 'supervisor.timah.belitung@timah.co.id',
            'supervisor_gender' => 'L',
        ],
    ];

    /**
     * Pemetaan 18 siswa PT. TIMAH berdasarkan NIS & NISN ke area Bangka / Belitung.
     *
     * @var array<string, array<int, array{nis: string, nisn: string, name: string}>>
     */
    public const STUDENT_PLACEMENTS = [
        self::COMPANY_BANGKA => [
            ['nis' => '242510467', 'nisn' => '0092253991', 'name' => 'Anugrah Ilman Nurhadi'],
            ['nis' => '242510468', 'nisn' => '0098499926', 'name' => 'Azril Muhamad Assyuro'],
            ['nis' => '242510474', 'nisn' => '0105262820', 'name' => 'Faruk Firmansyah Aziz'],
            ['nis' => '242510475', 'nisn' => '0094512375', 'name' => 'Ghassan Fatih Rayyan'],
            ['nis' => '242510477', 'nisn' => '0082580068', 'name' => 'Ihsan Tamyiz'],
            ['nis' => '242510478', 'nisn' => '0085330049', 'name' => 'Ikmal Lathif Darajat'],
            ['nis' => '242510484', 'nisn' => '0093723103', 'name' => 'Muhammad Akbar Zaelani'],
            ['nis' => '242510473', 'nisn' => '0097324725', 'name' => 'Farel Elsandi'],
            ['nis' => '242510489', 'nisn' => '0093490485', 'name' => 'Nazmy Hudzaifah Fazra Nurhikmat'],
            ['nis' => '242510496', 'nisn' => '0092167743', 'name' => 'Revan Januar'],
            ['nis' => '242510500', 'nisn' => '0081888616', 'name' => 'Vincent Achmad Fauzi'],
        ],
        self::COMPANY_BELITUNG => [
            ['nis' => '242510501', 'nisn' => '0094267185', 'name' => 'Zahran Haikal Gursida'],
            ['nis' => '242510504', 'nisn' => '0094394213', 'name' => 'Azfar Shazwan Malazi'],
            ['nis' => '242510508', 'nisn' => '0097323758', 'name' => 'Farhan Naif Rayhana'],
            ['nis' => '242510536', 'nisn' => '0097348577', 'name' => 'Triyoseph Marcheliano'],
            ['nis' => '242510511', 'nisn' => '0089755605', 'name' => 'Hadi Wijaya'],
            ['nis' => '242510512', 'nisn' => '0099880763', 'name' => 'Harlan Julian Abdulah'],
            ['nis' => '242510522', 'nisn' => '0096900374', 'name' => 'Muhammad Azka Alawi'],
        ],
    ];

    /**
     * Seeder aman untuk data live (idempoten & non-destruktif):
     * - Hanya membuat/memastikan DU/DI `PT. TIMAH BANGKA` & `PT. TIMAH BELITUNG` beserta pembimbing DU/DI-nya.
     * - Mewarisi pengaturan operasional live dari perusahaan PT. Timah lama saat pertama kali dibuat.
     * - Hanya memperbarui `company_id` & `supervisor_id` pada `student_pkl` milik 18 siswa PT. TIMAH.
     * - TIDAK mengubah `teacher_id` (guru pembimbing), tanggal/status PKL, profil siswa, DU/DI lain, maupun menghapus data lama.
     */
    public function run(): void
    {
        $school = School::where('npsn', '20209203')->first() ?? School::firstOrFail();
        $majorGp = Major::where('school_id', $school->id)->where('code', 'GP')->first();
        $activePeriod = PklPeriod::where('school_id', $school->id)->where('is_active', true)->first();

        $legacyCompany = Company::where('school_id', $school->id)
            ->where('name', 'like', '%timah%')
            ->whereNotIn('name', [self::COMPANY_BANGKA, self::COMPANY_BELITUNG])
            ->first();

        $passwordHash = Hash::make('password');
        $counts = [
            self::COMPANY_BANGKA => 0,
            self::COMPANY_BELITUNG => 0,
        ];
        $missingStudents = [];

        DB::transaction(function () use (
            $school,
            $majorGp,
            $activePeriod,
            $legacyCompany,
            $passwordHash,
            &$counts,
            &$missingStudents
        ): void {
            $seededCompanies = [];
            $seededSupervisors = [];

            foreach (self::COMPANIES as $key => $cd) {
                $company = Company::firstOrCreate(
                    [
                        'school_id' => $school->id,
                        'name' => $cd['name'],
                    ],
                    [
                        'address' => $cd['address'],
                        'contact_person' => $cd['contact_person'],
                        'phone' => $cd['phone'],
                        'gps_enabled' => $legacyCompany?->gps_enabled ?? true,
                        'latitude' => $cd['latitude'],
                        'longitude' => $cd['longitude'],
                        'radius_meters' => $legacyCompany?->radius_meters ?? 200,
                        'override_hours' => $legacyCompany?->override_hours ?? false,
                        'flexible_shift_enabled' => $legacyCompany?->flexible_shift_enabled ?? false,
                        'flexible_skip_auto_alfa' => $legacyCompany?->flexible_skip_auto_alfa ?? false,
                        'custom_work_hours' => $legacyCompany?->custom_work_hours,
                        'work_days' => $legacyCompany?->work_days ?? '5_days',
                        'custom_work_days' => $legacyCompany?->custom_work_days,
                        'default_start_date' => $legacyCompany?->default_start_date,
                        'default_end_date' => $legacyCompany?->default_end_date,
                        'requires_industry_approval' => $legacyCompany?->requires_industry_approval ?? true,
                        'is_pkl_started' => $legacyCompany?->is_pkl_started ?? false,
                    ]
                );

                if ($majorGp) {
                    $company->majors()->syncWithoutDetaching([$majorGp->id]);
                }

                $supervisorUser = User::firstOrCreate(
                    ['email' => $cd['supervisor_email']],
                    [
                        'school_id' => $school->id,
                        'name' => $cd['supervisor_name'],
                        'password' => $passwordHash,
                        'role' => 'pembimbing-dudi',
                        'is_active' => true,
                    ]
                );

                Profile::firstOrCreate(
                    ['user_id' => $supervisorUser->id],
                    [
                        'gender' => $cd['supervisor_gender'],
                        'phone' => $cd['phone'],
                        'address' => $cd['address'],
                    ]
                );

                $supervisor = Supervisor::firstOrCreate(
                    ['user_id' => $supervisorUser->id],
                    [
                        'company_id' => $company->id,
                        'position' => 'Pembimbing Lapangan Industri DU/DI',
                    ]
                );

                $seededCompanies[$key] = $company;
                $seededSupervisors[$key] = $supervisor;
            }

            foreach (self::STUDENT_PLACEMENTS as $companyKey => $students) {
                $company = $seededCompanies[$companyKey];
                $supervisor = $seededSupervisors[$companyKey];

                foreach ($students as $st) {
                    $student = Student::whereHas('user', fn ($q) => $q->where('school_id', $school->id))
                        ->where(function ($q) use ($st) {
                            $q->where('nis', $st['nis'])->orWhere('nisn', $st['nisn']);
                        })
                        ->first();

                    if (! $student) {
                        $missingStudents[] = "{$st['name']} ({$st['nis']})";

                        continue;
                    }

                    $placementQuery = StudentPkl::where('school_id', $school->id)
                        ->where('student_id', $student->id);

                    if ($activePeriod) {
                        $placementQuery->where('pkl_period_id', $activePeriod->id);
                    }

                    $placement = (clone $placementQuery)
                        ->where('status', 'active')
                        ->latest('id')
                        ->first()
                        ?? $placementQuery->latest('id')->first();

                    if (! $placement) {
                        $missingStudents[] = "{$st['name']} ({$st['nis']}) [belum ada plotting PKL]";

                        continue;
                    }

                    // Hanya memindahkan company_id & supervisor_id; teacher_id dan atribut live lain tetap utuh
                    $placement->update([
                        'company_id' => $company->id,
                        'supervisor_id' => $supervisor->id,
                    ]);

                    $counts[$companyKey]++;
                }
            }
        });

        if (isset($this->command)) {
            $this->command->info('✅ [SplitPtTimahCompaniesSeeder] Pemecahan PT. TIMAH selesai (guru pembimbing tidak diubah):');
            $this->command->info('   - '.self::COMPANY_BANGKA.': '.$counts[self::COMPANY_BANGKA].' siswa');
            $this->command->info('   - '.self::COMPANY_BELITUNG.': '.$counts[self::COMPANY_BELITUNG].' siswa');

            if ($missingStudents !== []) {
                $this->command->warn('   - Tidak ditemukan / dilewati: '.implode(', ', $missingStudents));
            }
        }
    }
}
