<?php

namespace App\Imports;

use App\Models\Company;
use App\Models\CompanyScheduleOverride;
use App\Models\CompanyWorkGroup;
use App\Models\StudentPkl;
use App\Services\StudentScheduleService;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Mengimpor matriks jadwal bulanan dari berkas Excel (.xlsx / .xls / .csv),
 * mendukung sel bertanda teks (✓/H/MASUK/L) maupun sel berwarna (biru/oranye/merah seperti format jadwal industri).
 */
class CompanyScheduleMatrixImport
{
    public function __construct(
        protected StudentScheduleService $scheduleService
    ) {}

    /**
     * @return array{
     *     matched_students: int,
     *     overrides_applied: int,
     *     groups_created: int,
     *     unmatched_names: array<int, string>
     * }
     */
    public function import(
        Company $company,
        string $filePath,
        Carbon $monthStart,
        bool $autoCreateGroups = true,
        ?int $userId = null
    ): array {
        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getActiveSheet();

        $layout = $this->detectMatrixLayout($sheet, $monthStart->daysInMonth);
        if (! $layout) {
            throw new \InvalidArgumentException('Format matriks Excel tidak dikenali. Pastikan terdapat kolom NAMA dan kolom tanggal 1 s.d. '.$monthStart->daysInMonth.'.');
        }

        $placements = StudentPkl::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('school_id', $company->school_id)
            ->where('status', 'active')
            ->with(['student.user', 'workGroupAssignments.workGroup'])
            ->get();

        $byNisn = [];
        $byName = [];
        foreach ($placements as $spkl) {
            $nisn = trim((string) ($spkl->student?->nisn ?? ''));
            if ($nisn !== '') {
                $byNisn[$nisn] = $spkl;
            }
            $normName = $this->normalizeName((string) ($spkl->student?->user?->name ?? ''));
            if ($normName !== '') {
                $byName[$normName] = $spkl;
            }
        }

        $existingGroups = $company->workGroups()->get()
            ->keyBy(fn (CompanyWorkGroup $g) => mb_strtolower(trim($g->name)));

        $highestRow = $sheet->getHighestRow();
        $currentSectionGroup = null;
        $matchedStudents = 0;
        $overridesApplied = 0;
        $groupsCreated = 0;
        $unmatchedNames = [];
        $colorPalette = ['indigo', 'amber', 'emerald', 'sky', 'purple', 'rose'];

        for ($row = $layout['header_row'] + 1; $row <= $highestRow; $row++) {
            $rawName = trim((string) $sheet->getCell([$layout['name_col'], $row])->getFormattedValue());
            $rawNisn = $layout['nisn_col']
                ? trim((string) $sheet->getCell([$layout['nisn_col'], $row])->getFormattedValue())
                : '';
            $rawGroup = $layout['group_col']
                ? trim((string) $sheet->getCell([$layout['group_col'], $row])->getFormattedValue())
                : '';

            if ($rawName === '' && $rawNisn === '') {
                continue;
            }

            // Deteksi baris judul grup seperti "GROUP A", "GROUP B", "SHIFT PAGI"
            if ($this->looksLikeGroupHeading($sheet, $row, $rawName, $layout['day_cols'])) {
                $currentSectionGroup = $rawName;

                continue;
            }

            $spkl = null;
            if ($rawNisn !== '' && isset($byNisn[$rawNisn])) {
                $spkl = $byNisn[$rawNisn];
            } else {
                $norm = $this->normalizeName($rawName);
                $spkl = $byName[$norm] ?? $this->fuzzyMatchPlacement($norm, $byName);
            }

            if (! $spkl) {
                $unmatchedNames[] = $rawName;

                continue;
            }

            $matchedStudents++;
            $spkl->setRelation('company', $company);

            // Baca status setiap tanggal dari sel Excel
            $dayStatuses = [];
            foreach ($layout['day_cols'] as $dayNum => $colIdx) {
                if ($dayNum > $monthStart->daysInMonth) {
                    continue;
                }
                $dayStatuses[$dayNum] = $this->interpretDayCell($sheet, $colIdx, $row);
            }

            // Resolusi atau pembuatan otomatis grup shift jika terdeteksi
            $groupName = $rawGroup !== '' && mb_strtolower($rawGroup) !== 'default du/di'
                ? $rawGroup
                : $currentSectionGroup;

            if ($groupName !== null && $groupName !== '') {
                $groupKey = mb_strtolower(trim($groupName));
                $group = $existingGroups->get($groupKey);

                if (! $group && $autoCreateGroups) {
                    $inferredType = $this->inferScheduleType($dayStatuses, $monthStart);
                    $color = $colorPalette[$existingGroups->count() % count($colorPalette)];
                    $group = CompanyWorkGroup::create([
                        'school_id' => $company->school_id,
                        'company_id' => $company->id,
                        'name' => trim($groupName),
                        'color' => $color,
                        'schedule_type' => $inferredType,
                        'excluded_weekdays' => in_array($inferredType, ['odd_dates', 'even_dates'], true) ? [7] : null,
                        'is_active' => true,
                    ]);
                    $existingGroups->put($groupKey, $group);
                    $groupsCreated++;
                }

                if ($group) {
                    $activeAtStart = $this->scheduleService->resolveActiveAssignment($spkl, $monthStart);
                    if (! $activeAtStart || (int) $activeAtStart->work_group_id !== (int) $group->id) {
                        $this->scheduleService->assignWorkGroup(
                            $spkl,
                            $group,
                            $monthStart->copy()->startOfDay(),
                            null,
                            'Import Matriks Excel',
                            $userId
                        );
                        $spkl->unsetRelation('workGroupAssignments');
                    }
                }
            }

            // Terapkan selisih sel sebagai override per tanggal agar matriks 100% sesuai Excel
            foreach ($dayStatuses as $dayNum => $excelStatus) {
                $dateObj = $monthStart->copy()->day($dayNum);
                $dateStr = $dateObj->toDateString();

                // Hapus override import lama terlebih dulu agar evaluasi baseline murni
                CompanyScheduleOverride::withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->where('student_pkl_id', $spkl->id)
                    ->whereDate('override_date', $dateStr)
                    ->where('reason', 'Import Matriks Excel')
                    ->delete();

                $baseline = $this->scheduleService->resolveDaySchedule($spkl, $dateObj);
                $baselineIsWork = (bool) $baseline['is_work_day'];
                $excelIsWork = ($excelStatus === 'work');

                if ($excelIsWork !== $baselineIsWork) {
                    $this->scheduleService->upsertOverride($company, [
                        'override_date' => $dateStr,
                        'student_pkl_id' => $spkl->id,
                        'override_type' => $excelIsWork ? 'work' : 'off',
                        'reason' => 'Import Matriks Excel',
                    ], $userId);
                    $overridesApplied++;
                }
            }
        }

        return [
            'matched_students' => $matchedStudents,
            'overrides_applied' => $overridesApplied,
            'groups_created' => $groupsCreated,
            'unmatched_names' => $unmatchedNames,
        ];
    }

    /**
     * Temukan baris header yang memuat kolom NAMA dan kolom tanggal 1..N.
     *
     * @return array{header_row: int, name_col: int, nisn_col: ?int, group_col: ?int, day_cols: array<int, int>}|null
     */
    protected function detectMatrixLayout(Worksheet $sheet, int $daysInMonth): ?array
    {
        $maxScanRows = min(20, $sheet->getHighestRow());
        $highestColIdx = Coordinate::columnIndexFromString($sheet->getHighestColumn());

        for ($row = 1; $row <= $maxScanRows; $row++) {
            $nameCol = null;
            $nisnCol = null;
            $groupCol = null;
            $dayCols = [];

            for ($col = 1; $col <= $highestColIdx; $col++) {
                $val = trim((string) $sheet->getCell([$col, $row])->getFormattedValue());
                $upper = mb_strtoupper($val);

                if ($nameCol === null && in_array($upper, ['NAMA', 'NAMA SISWA', 'NAMA LENGKAP'], true)) {
                    $nameCol = $col;
                } elseif ($nisnCol === null && str_contains($upper, 'NISN')) {
                    $nisnCol = $col;
                } elseif ($groupCol === null && in_array($upper, ['GRUP', 'GRUP SHIFT', 'SHIFT', 'GROUP'], true)) {
                    $groupCol = $col;
                } elseif (ctype_digit($val)) {
                    $num = (int) $val;
                    if ($num >= 1 && $num <= 31 && ! isset($dayCols[$num])) {
                        $dayCols[$num] = $col;
                    }
                }
            }

            if ($nameCol !== null && count($dayCols) >= min(28, $daysInMonth)) {
                ksort($dayCols);

                return [
                    'header_row' => $row,
                    'name_col' => $nameCol,
                    'nisn_col' => $nisnCol,
                    'group_col' => $groupCol,
                    'day_cols' => $dayCols,
                ];
            }
        }

        return null;
    }

    /**
     * Tafsirkan sel tanggal menjadi 'work' atau 'off' dari isi teks maupun warna latar belakang sel.
     *
     * @param  array<int, int>  $dayCols
     */
    protected function looksLikeGroupHeading(Worksheet $sheet, int $row, string $rawName, array $dayCols): bool
    {
        $upper = mb_strtoupper($rawName);
        if (! preg_match('/^(GROUP|GRUP|SHIFT)\b/', $upper)) {
            return false;
        }

        foreach ($dayCols as $colIdx) {
            if (trim((string) $sheet->getCell([$colIdx, $row])->getFormattedValue()) !== '') {
                return false;
            }
        }

        return true;
    }

    protected function interpretDayCell(Worksheet $sheet, int $colIdx, int $row): string
    {
        $cell = $sheet->getCell([$colIdx, $row]);
        $val = mb_strtoupper(trim((string) $cell->getFormattedValue()));

        if ($val !== '') {
            if (in_array($val, ['L', 'LIBUR', 'OFF', '-', '·'], true)) {
                return 'off';
            }

            return 'work';
        }

        // Jika teks kosong, periksa warna fill (mengakomodasi jadwal berbasis warna biru/oranye/merah)
        $fill = $cell->getStyle()->getFill();
        if ($fill->getFillType() === Fill::FILL_NONE) {
            return 'off';
        }

        $rgb = strtoupper($fill->getStartColor()->getRGB());
        if (strlen($rgb) === 8) {
            $rgb = substr($rgb, 2);
        }
        if ($rgb === '' || $rgb === 'FFFFFF' || $rgb === '000000') {
            return 'off';
        }

        $r = hexdec(substr($rgb, 0, 2));
        $g = hexdec(substr($rgb, 2, 2));
        $b = hexdec(substr($rgb, 4, 2));

        // Putih / abu sangat muda dianggap kosong
        if ($r >= 242 && $g >= 242 && $b >= 242) {
            return 'off';
        }

        // Merah dominan dianggap hari Minggu / Tanggal Merah (libur)
        if ($r >= 180 && $g <= 145 && $b <= 145) {
            return 'off';
        }

        return 'work';
    }

    /**
     * Deteksi otomatis pola ganjil atau genap dari daftar hari kerja baris pertama suatu grup.
     *
     * @param  array<int, string>  $dayStatuses
     */
    protected function inferScheduleType(array $dayStatuses, Carbon $monthStart): string
    {
        $oddWork = 0;
        $evenWork = 0;

        foreach ($dayStatuses as $dayNum => $status) {
            if ($status !== 'work') {
                continue;
            }
            if ($monthStart->copy()->day($dayNum)->dayOfWeekIso === 7) {
                continue;
            }
            if (($dayNum % 2) === 1) {
                $oddWork++;
            } else {
                $evenWork++;
            }
        }

        if ($oddWork >= 5 && $evenWork === 0) {
            return 'odd_dates';
        }
        if ($evenWork >= 5 && $oddWork === 0) {
            return 'even_dates';
        }

        return 'inherit';
    }

    protected function normalizeName(string $name): string
    {
        // Hapus nomor urut di awal seperti "1. ATISYAH RAHMA, T" -> "atisyah rahma t"
        $cleaned = preg_replace('/^\s*\d+[\.\)\-\s]+/', '', $name) ?? $name;
        $cleaned = mb_strtolower(trim($cleaned));
        $cleaned = preg_replace('/[^a-z0-9\s]+/u', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\s+/', ' ', $cleaned) ?? $cleaned;

        return trim($cleaned);
    }

    /**
     * @param  array<string, StudentPkl>  $byName
     */
    protected function fuzzyMatchPlacement(string $norm, array $byName): ?StudentPkl
    {
        if ($norm === '') {
            return null;
        }

        $matches = [];
        foreach ($byName as $candidate => $spkl) {
            if (str_contains($candidate, $norm) || str_contains($norm, $candidate)) {
                $matches[] = $spkl;
            }
        }

        return count($matches) === 1 ? $matches[0] : null;
    }
}
