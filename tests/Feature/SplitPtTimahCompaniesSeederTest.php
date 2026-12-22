<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\Supervisor;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\GeologiPertambanganPklSeeder;
use Database\Seeders\SplitPtTimahCompaniesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SplitPtTimahCompaniesSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_split_seeder_reassigns_only_timah_students_and_preserves_live_teachers_and_settings(): void
    {
        $school = School::create([
            'npsn' => '20209203',
            'name' => 'SMK Negeri 2 Garut',
            'address' => 'Jl. Prof. Dr. Suherman No. 90, Garut',
            'phone' => '(0262) 233131',
            'email' => 'info@smkn2garut.sch.id',
            'is_active' => true,
        ]);

        // Seed baseline GP data, lalu simulasikan kondisi live lama:
        // seluruh 18 siswa berada di "PT. Timah Persero, Tbk." dengan guru pembimbing custom & pengaturan live
        $this->seed(GeologiPertambanganPklSeeder::class);

        $majorGp = Major::where('school_id', $school->id)->where('code', 'GP')->firstOrFail();
        $period = PklPeriod::where('school_id', $school->id)->where('is_active', true)->firstOrFail();

        $legacyCompany = Company::create([
            'school_id' => $school->id,
            'name' => 'PT. Timah Persero, Tbk.',
            'address' => 'Jl. Jendral Soedirman 51 Pangkalpinang',
            'contact_person' => 'Ir. Bambang Triyono, S.T., M.Sc.',
            'phone' => '0717-4258000',
            'gps_enabled' => true,
            'latitude' => -2.1245,
            'longitude' => 106.1128,
            'radius_meters' => 350,
            'override_hours' => false,
            'flexible_shift_enabled' => true,
            'flexible_skip_auto_alfa' => true,
            'work_days' => '6_days',
            'default_start_date' => '2026-11-01',
            'default_end_date' => '2027-03-31',
            'requires_industry_approval' => false,
            'is_pkl_started' => true,
        ]);
        $legacyCompany->majors()->syncWithoutDetaching([$majorGp->id]);

        $legacySpvUser = User::create([
            'school_id' => $school->id,
            'name' => 'Legacy Timah Supervisor',
            'email' => 'legacy.timah@timah.co.id',
            'password' => Hash::make('password'),
            'role' => 'pembimbing-dudi',
            'is_active' => true,
        ]);
        $legacySupervisor = Supervisor::create([
            'user_id' => $legacySpvUser->id,
            'company_id' => $legacyCompany->id,
            'position' => 'Pembimbing Lapangan',
        ]);

        // Kembalikan 18 siswa ke PT. Timah Persero, Tbk. dan hapus 2 perusahaan pecahan dulu
        $allTimahNis = array_merge(
            array_column(SplitPtTimahCompaniesSeeder::STUDENT_PLACEMENTS[SplitPtTimahCompaniesSeeder::COMPANY_BANGKA], 'nis'),
            array_column(SplitPtTimahCompaniesSeeder::STUDENT_PLACEMENTS[SplitPtTimahCompaniesSeeder::COMPANY_BELITUNG], 'nis')
        );

        $timahStudents = Student::whereIn('nis', $allTimahNis)->get();
        $this->assertCount(18, $timahStudents);

        StudentPkl::whereIn('student_id', $timahStudents->pluck('id'))
            ->where('pkl_period_id', $period->id)
            ->update([
                'company_id' => $legacyCompany->id,
                'supervisor_id' => $legacySupervisor->id,
            ]);

        Company::where('school_id', $school->id)
            ->whereIn('name', [
                SplitPtTimahCompaniesSeeder::COMPANY_BANGKA,
                SplitPtTimahCompaniesSeeder::COMPANY_BELITUNG,
            ])
            ->delete();

        // Buat guru pembimbing custom di live dan plot ke beberapa siswa PT. TIMAH + siswa non-TIMAH
        $customTeacherUser = User::create([
            'school_id' => $school->id,
            'name' => 'Guru Plotting Live Custom, S.T.',
            'email' => 'guru.custom.live@smkn2garut.sch.id',
            'password' => Hash::make('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $customTeacher = Teacher::create([
            'user_id' => $customTeacherUser->id,
            'nip' => '199001012020011099',
        ]);

        // Ubah guru pembimbing & tanggal custom pada 1 siswa Bangka, 1 siswa Belitung, dan 1 siswa non-TIMAH
        $anugrah = Student::where('nis', '242510467')->firstOrFail(); // Bangka
        $zahran = Student::where('nis', '242510501')->firstOrFail();  // Belitung
        $fani = Student::where('nis', '242510507')->firstOrFail();    // ATR BPN (non-TIMAH)

        $anugrahPkl = StudentPkl::where('student_id', $anugrah->id)->firstOrFail();
        $anugrahPkl->update([
            'teacher_id' => $customTeacher->id,
            'start_date' => '2026-11-10',
            'end_date' => '2027-02-28',
        ]);
        $anugrah->user->update(['wa_number' => '081111111111']);

        $zahranPkl = StudentPkl::where('student_id', $zahran->id)->firstOrFail();
        $zahranPkl->update([
            'teacher_id' => $customTeacher->id,
        ]);

        $faniPkl = StudentPkl::where('student_id', $fani->id)->firstOrFail();
        $faniPkl->update([
            'teacher_id' => $customTeacher->id,
        ]);

        // Ubah setting DU/DI lain di live (tidak boleh tersentuh)
        $datem = Company::where('school_id', $school->id)->where('name', 'PT. DATEM')->firstOrFail();
        $datem->update(['radius_meters' => 555, 'work_days' => '7_days']);

        // Snapshot teacher_id semua 68 siswa sebelum menjalankan SplitPtTimahCompaniesSeeder
        $teacherMapBefore = StudentPkl::where('pkl_period_id', $period->id)
            ->pluck('teacher_id', 'student_id')
            ->all();

        // Jalankan seeder 2x untuk menguji idempotensi
        $this->seed(SplitPtTimahCompaniesSeeder::class);

        // Simulasikan admin mengubah radius PT. TIMAH BANGKA setelah run pertama -> run kedua tidak boleh menimpa
        $bangka = Company::where('school_id', $school->id)
            ->where('name', SplitPtTimahCompaniesSeeder::COMPANY_BANGKA)
            ->firstOrFail();
        $bangka->update(['radius_meters' => 450]);

        $this->seed(SplitPtTimahCompaniesSeeder::class);

        // 1. Pastikan teacher_id seluruh 68 siswa 100% TIDAK berubah
        $teacherMapAfter = StudentPkl::where('pkl_period_id', $period->id)
            ->pluck('teacher_id', 'student_id')
            ->all();
        $this->assertSame($teacherMapBefore, $teacherMapAfter);

        // 2. Pastikan pembagian 11 Bangka & 7 Belitung tepat
        $bangkaNis = StudentPkl::whereHas('company', fn ($q) => $q->where('name', SplitPtTimahCompaniesSeeder::COMPANY_BANGKA))
            ->with('student')
            ->get()
            ->pluck('student.nis')
            ->sort()
            ->values()
            ->all();

        $this->assertSame([
            '242510467',
            '242510468',
            '242510473',
            '242510474',
            '242510475',
            '242510477',
            '242510478',
            '242510484',
            '242510489',
            '242510496',
            '242510500',
        ], $bangkaNis);

        $belitungNis = StudentPkl::whereHas('company', fn ($q) => $q->where('name', SplitPtTimahCompaniesSeeder::COMPANY_BELITUNG))
            ->with('student')
            ->get()
            ->pluck('student.nis')
            ->sort()
            ->values()
            ->all();

        $this->assertSame([
            '242510501',
            '242510504',
            '242510508',
            '242510511',
            '242510512',
            '242510522',
            '242510536',
        ], $belitungNis);

        // 3. Pastikan tanggal PKL custom, WA siswa, guru custom, dan setting DU/DI lain tetap utuh
        $anugrahPkl->refresh();
        $this->assertSame($customTeacher->id, $anugrahPkl->teacher_id);
        $this->assertSame('2026-11-10', $anugrahPkl->start_date->toDateString());
        $this->assertSame('2027-02-28', $anugrahPkl->end_date->toDateString());
        $this->assertSame('081111111111', $anugrah->user->fresh()->wa_number);

        $zahranPkl->refresh();
        $this->assertSame($customTeacher->id, $zahranPkl->teacher_id);

        $faniPkl->refresh();
        $this->assertSame($customTeacher->id, $faniPkl->teacher_id);
        $this->assertSame('ATR BPN', $faniPkl->company->name);

        $datem->refresh();
        $this->assertSame(555, $datem->radius_meters);
        $this->assertSame('7_days', $datem->work_days);

        // 4. Pastikan pengaturan live dari legacy PT. Timah diwarisi, dan perubahan lanjutan tidak tertimpa
        $bangka->refresh();
        $this->assertTrue($bangka->is_pkl_started);
        $this->assertSame('6_days', $bangka->work_days);
        $this->assertTrue($bangka->flexible_shift_enabled);
        $this->assertFalse($bangka->requires_industry_approval);
        $this->assertSame(450, $bangka->radius_meters);
        $this->assertTrue($bangka->majors()->where('majors.id', $majorGp->id)->exists());

        $belitung = Company::where('school_id', $school->id)
            ->where('name', SplitPtTimahCompaniesSeeder::COMPANY_BELITUNG)
            ->firstOrFail();
        $this->assertTrue($belitung->is_pkl_started);
        $this->assertSame(350, $belitung->radius_meters);
        $this->assertSame('6_days', $belitung->work_days);
        $this->assertTrue($belitung->majors()->where('majors.id', $majorGp->id)->exists());

        // 5. Perusahaan lama tidak dihapus secara destruktif (aman untuk histori supervisi/relasi)
        $this->assertTrue(Company::where('id', $legacyCompany->id)->exists());
        $this->assertSame(0, StudentPkl::where('company_id', $legacyCompany->id)->count());
    }
}
