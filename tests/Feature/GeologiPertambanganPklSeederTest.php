<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentPkl;
use Database\Seeders\GeologiPertambanganPklSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GeologiPertambanganPklSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_gp_seeder_matches_live_data_and_is_idempotent(): void
    {
        $school = School::create([
            'npsn' => '20209203',
            'name' => 'SMK Negeri 2 Garut',
            'address' => 'Jl. Prof. Dr. Suherman No. 90, Garut',
            'phone' => '(0262) 233131',
            'email' => 'info@smkn2garut.sch.id',
            'is_active' => true,
        ]);

        $this->seed(GeologiPertambanganPklSeeder::class);
        $this->seed(GeologiPertambanganPklSeeder::class);

        $this->assertEquals(68, Student::count());
        $this->assertEquals(68, StudentPkl::count());

        $class1 = SchoolClass::where('school_id', $school->id)->where('name', 'XII GP 1')->firstOrFail();
        $class2 = SchoolClass::where('school_id', $school->id)->where('name', 'XII GP 2')->firstOrFail();
        $this->assertEquals('Erika Silviani, S.T.', $class1->homeroomTeacher->user->name);
        $this->assertEquals('Nisa Dwi Nuranti, S.Pd.', $class2->homeroomTeacher->user->name);

        $fani = Student::where('nis', '242510507')->firstOrFail();
        $this->assertEquals('08886008478', $fani->user->wa_number);
        $this->assertEquals('ATR BPN', $fani->activePkl->company->name);
        $this->assertEquals('Danang Kusumah, S.T.', $fani->activePkl->teacher->user->name);

        $nazil = Student::where('nis', '242510526')->firstOrFail();
        $this->assertEquals('PT. ARYA SWASCIPTA REKAYASA/PT. MAHATMA', $nazil->activePkl->company->name);
        $this->assertEquals('Yayu Sri Oktaviani, S.Pd.', $nazil->activePkl->teacher->user->name);

        $nazmy = Student::where('nis', '242510489')->firstOrFail();
        $this->assertNull($nazmy->user->wa_number);
        $this->assertEquals('PT. TIMAH BANGKA', $nazmy->activePkl->company->name);
        $this->assertEquals('Hj. Aida Maryani S, S.Pd., M.Pd.', $nazmy->activePkl->teacher->user->name);

        // PT. TIMAH dipecah menjadi PT. TIMAH BANGKA (11 siswa) & PT. TIMAH BELITUNG (7 siswa)
        $this->assertFalse(Company::where('school_id', $school->id)->where('name', 'PT. Timah Persero, Tbk.')->exists());

        $bangkaNis = StudentPkl::query()
            ->whereHas('company', fn ($q) => $q->where('name', 'PT. TIMAH BANGKA'))
            ->with('student')
            ->get()
            ->pluck('student.nis')
            ->sort()
            ->values()
            ->all();

        $this->assertSame([
            '242510467', // Anugrah Ilman Nurhadi
            '242510468', // Azril Muhamad Assyuro
            '242510473', // Farel Elsandi
            '242510474', // Faruk Firmansyah Aziz
            '242510475', // Ghassan Fatih Rayyan
            '242510477', // Ihsan Tamyiz
            '242510478', // Ikmal Lathif Darajat
            '242510484', // Muhammad Akbar Zaelani
            '242510489', // Nazmy Hudzaifah Fazra Nurhikmat
            '242510496', // Revan Januar
            '242510500', // Vincent Achmad Fauzi
        ], $bangkaNis);

        $belitungNis = StudentPkl::query()
            ->whereHas('company', fn ($q) => $q->where('name', 'PT. TIMAH BELITUNG'))
            ->with('student')
            ->get()
            ->pluck('student.nis')
            ->sort()
            ->values()
            ->all();

        $this->assertSame([
            '242510501', // Zahran Haikal Gursida
            '242510504', // Azfar Shazwan Malazi
            '242510508', // Farhan Naif Rayhana
            '242510511', // Hadi Wijaya
            '242510512', // Harlan Julian Abdulah
            '242510522', // Muhammad Azka Alawi
            '242510536', // Triyoseph Marcheliano
        ], $belitungNis);

        // Hanya PT. DATEM dan PT. SANGGA BUANA NUSANTARA yang berstatus sudah mulai PKL
        $startedNames = Company::where('school_id', $school->id)
            ->where('is_pkl_started', true)
            ->orderBy('name')
            ->pluck('name')
            ->all();
        $this->assertSame(['PT. DATEM', 'PT. SANGGA BUANA NUSANTARA'], $startedNames);
    }
}
