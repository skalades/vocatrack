<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Models\User;
use App\Services\PdfReportAssetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PdfReportLogoAndWatermarkTest extends TestCase
{
    use RefreshDatabase;

    public function test_pdf_report_asset_service_trims_transparent_logo_padding_and_fits_box(): void
    {
        Storage::fake('public');

        // Create a 200x200 transparent PNG with a centered 80x80 colored emblem.
        $im = imagecreatetruecolor(200, 200);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        $transparent = imagecolorallocatealpha($im, 0, 0, 0, 127);
        imagefilledrectangle($im, 0, 0, 199, 199, $transparent);
        $green = imagecolorallocatealpha($im, 11, 43, 37, 0);
        imagefilledrectangle($im, 60, 60, 139, 139, $green);

        ob_start();
        imagepng($im);
        $pngBytes = (string) ob_get_clean();
        imagedestroy($im);

        Storage::disk('public')->put('schools/padded-logo.png', $pngBytes);

        $school = School::create([
            'npsn' => '20201122',
            'name' => 'SMK Negeri 1 Garut',
            'address' => 'Jl. Cimanuk No. 309',
            'phone' => '0262-233315',
            'email' => 'info@smkn1garut.sch.id',
            'logo_path' => 'schools/padded-logo.png',
            'is_active' => true,
        ]);

        $service = app(PdfReportAssetService::class);
        $assets = $service->buildReportViewAssets($school, 60, 200);

        $this->assertTrue($assets['hasCustomSchoolLogo']);
        $this->assertNotNull($assets['logoUri']);
        $this->assertSame(60, $assets['logoWidth']);
        $this->assertSame(60, $assets['logoHeight']);
        $this->assertSame(200, $assets['watermarkLogoWidth']);
        $this->assertSame('SMK Negeri 1 Garut', $assets['watermarkSchoolName']);

        // Confirm the decoded data URI is actually cropped down from 200x200.
        $raw = base64_decode(substr($assets['logoUri'], strpos($assets['logoUri'], ',') + 1));
        $info = getimagesizefromstring($raw);
        $this->assertNotFalse($info);
        $this->assertLessThan(100, $info[0]);
        $this->assertLessThan(100, $info[1]);
    }

    public function test_admin_monitoring_and_analytics_pdfs_embed_watermark_on_every_page(): void
    {
        Storage::fake('public');

        $school = School::create([
            'npsn' => '20209988',
            'name' => 'SMK Watermark Test',
            'address' => 'Garut',
            'phone' => '0262-111222',
            'email' => 'wm@test.sch.id',
            'is_active' => true,
        ]);

        $admin = User::create([
            'school_id' => $school->id,
            'name' => 'Admin Watermark',
            'email' => 'admin@wm.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $teacherUser = User::create([
            'school_id' => $school->id,
            'name' => 'Guru Pembimbing',
            'email' => 'guru@wm.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $teacher = Teacher::create(['user_id' => $teacherUser->id, 'nip' => '19800101']);

        $major1 = Major::create(['school_id' => $school->id, 'code' => 'RPL', 'name' => 'RPL']);
        $major2 = Major::create(['school_id' => $school->id, 'code' => 'TKJ', 'name' => 'TKJ']);
        $class1 = SchoolClass::create([
            'school_id' => $school->id,
            'major_id' => $major1->id,
            'name' => 'XII RPL 1',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);
        $class2 = SchoolClass::create([
            'school_id' => $school->id,
            'major_id' => $major2->id,
            'name' => 'XII TKJ 1',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $company = Company::create([
            'school_id' => $school->id,
            'created_by_user_id' => $admin->id,
            'name' => 'PT Mitra Nusantara',
            'address' => 'Garut',
            'contact_person' => 'HRD',
            'phone' => '0811111',
            'work_days' => '5_days',
            'is_pkl_started' => true,
        ]);

        $period = PklPeriod::create([
            'school_id' => $school->id,
            'name' => 'Periode 2026',
            'start_date' => '2026-11-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        foreach ([['S1', $class1, '101', '0011223344'], ['S2', $class2, '102', '0011223345']] as [$name, $cls, $nis, $nisn]) {
            $su = User::create([
                'school_id' => $school->id,
                'name' => "Siswa {$name}",
                'email' => strtolower($name) . '@wm.sch.id',
                'password' => bcrypt('password'),
                'role' => 'siswa',
                'is_active' => true,
            ]);
            $st = Student::create(['user_id' => $su->id, 'class_id' => $cls->id, 'nis' => $nis, 'nisn' => $nisn]);
            StudentPkl::create([
                'school_id' => $school->id,
                'student_id' => $st->id,
                'company_id' => $company->id,
                'pkl_period_id' => $period->id,
                'teacher_id' => $teacher->id,
                'status' => 'active',
            ]);
        }

        $this->actingAs($admin);

        // Attendance Monitoring PDF (multi-page: summary + 2 major pages = 3 pages)
        $monRes = $this->get(route('adminsekolah.attendance-monitoring.pdf', ['date' => '2026-11-26']));
        $monRes->assertOk();
        $monPdf = $monRes->getContent();
        $this->assertGreaterThanOrEqual(2, $this->countWatermarkOccurrencesInPdf($monPdf, 'SMK WATERMARK TEST'));

        // Compliance Analytics PDF (cover + 4 sections = 5 pages)
        $compRes = $this->get(route('adminsekolah.compliance-analytics.pdf', [
            'pkl_period_id' => $period->id,
            'range_preset' => 'custom',
            'start_date' => '2026-11-23',
            'end_date' => '2026-11-27',
        ]));
        $compRes->assertOk();
        $compPdf = $compRes->getContent();
        $this->assertGreaterThanOrEqual(4, $this->countWatermarkOccurrencesInPdf($compPdf, 'SMK WATERMARK TEST'));
    }

    protected function countWatermarkOccurrencesInPdf(string $pdfBytes, string $needle): int
    {
        $count = 0;
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdfBytes, $matches)) {
            foreach ($matches[1] as $rawStream) {
                $decoded = @gzuncompress($rawStream);
                $text = $decoded !== false ? $decoded : $rawStream;
                if (str_contains($text, $needle)) {
                    $count++;
                }
            }
        }

        return $count;
    }
}
