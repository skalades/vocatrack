<?php

namespace App\Exports\Sheets;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class StudentAccountsDataSheet extends StringValueBinder implements FromCollection, WithColumnFormatting, WithCustomValueBinder, WithEvents, WithTitle
{
    public function __construct(
        protected Collection $students,
        protected array $meta = [],
        protected ?string $title = null
    ) {}

    public function title(): string
    {
        return $this->title ?? 'Data Akun Siswa';
    }

    public function collection(): Collection
    {
        $rows = collect();
        $loginUrl = route('login');

        // Row 1: Judul Banner
        $rows->push(['DAFTAR AKUN & AKSES LOGIN SISWA PKL — VOKATRACK']);

        // Row 2: Metadata Info
        $school = $this->meta['school_name'] ?? 'Sekolah';
        $major = $this->meta['major_name'] ?? 'Semua Jurusan';
        $class = $this->meta['class_name'] ?? 'Semua Kelas';
        $company = $this->meta['company_name'] ?? 'Semua Perusahaan';
        $date = $this->meta['downloaded_at'] ?? now()->format('d/m/Y H:i');
        $rows->push(["Sekolah: {$school}   |   Jurusan: {$major}   |   Kelas: {$class}   |   Perusahaan: {$company}   |   Waktu Unduh: {$date}"]);

        // Row 3: Baris Pemisah Kosong
        $rows->push(['']);

        // Row 4: Header Kolom
        $rows->push([
            'No',
            'Nama Lengkap Siswa',
            'NISN (Username Login)',
            'NIS',
            'Jurusan',
            'Kelas / Rombel',
            'Tempat PKL / Perusahaan',
            'Guru Pembimbing',
            'Email Akun',
            'Password Default',
            'Status Akun',
            'Tautan Login Siswa',
            'Tautan Monitoring Orang Tua',
        ]);

        // Row 5+: Data Siswa
        $no = 1;
        foreach ($this->students as $student) {
            $user = $student->user;
            $nisn = (string) ($student->nisn ?? '-');
            $nis = (string) ($student->nis ?? '-');
            $name = $user?->name ?? '-';
            $email = $user?->email ?? '-';
            $majorName = $student->class?->major?->name ?? '-';
            $className = $student->class?->name ?? '-';
            $companyName = $student->activePkl?->company?->name ?? 'Belum Diplot';
            $teacherName = $student->activePkl?->teacher?->user?->name ?? '-';
            $status = ($user && $user->is_active) ? 'Aktif' : 'Nonaktif';
            $defaultPassword = $user?->getVisibleStudentPassword(true) ?? 'Sudah diubah (non-default)';

            $parentUrl = route('parent.monitor', ['token' => $student->parent_token]);

            $rows->push([
                $no++,
                $name,
                $nisn,
                $nis,
                $majorName,
                $className,
                $companyName,
                $teacherName,
                $email,
                $defaultPassword,
                $status,
                $loginUrl,
                $parentUrl,
            ]);
        }

        return $rows;
    }

    public function columnFormats(): array
    {
        return [
            'C' => NumberFormat::FORMAT_TEXT, // NISN as text to avoid scientific notation
            'D' => NumberFormat::FORMAT_TEXT, // NIS as text
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $totalRows = $this->students->count() + 4;

                // 1. Set Column Widths secara proporsional & rapi
                $widths = [
                    'A' => 6,   // No
                    'B' => 28,  // Nama Lengkap
                    'C' => 20,  // NISN
                    'D' => 14,  // NIS
                    'E' => 28,  // Jurusan
                    'F' => 16,  // Kelas
                    'G' => 28,  // Tempat PKL / Perusahaan
                    'H' => 28,  // Guru Pembimbing
                    'I' => 30,  // Email
                    'J' => 18,  // Password Default
                    'K' => 14,  // Status
                    'L' => 36,  // Tautan Login
                    'M' => 48,  // Tautan Monitoring Ortu
                ];
                foreach ($widths as $col => $w) {
                    $sheet->getColumnDimension($col)->setWidth($w);
                }

                // 2. Styling Row 1 (Banner Title)
                $sheet->mergeCells('A1:M1');
                $sheet->getRowDimension(1)->setRowHeight(32);
                $sheet->getStyle('A1')->applyFromArray([
                    'font' => [
                        'name' => 'Segoe UI',
                        'bold' => true,
                        'size' => 14,
                        'color' => ['rgb' => '0B2B25'],
                    ],
                    'alignment' => [
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);

                // 3. Styling Row 2 (Metadata Info)
                $sheet->mergeCells('A2:M2');
                $sheet->getRowDimension(2)->setRowHeight(20);
                $sheet->getStyle('A2')->applyFromArray([
                    'font' => [
                        'name' => 'Segoe UI',
                        'italic' => true,
                        'size' => 9.5,
                        'color' => ['rgb' => '475569'],
                    ],
                    'alignment' => [
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);

                // 3.5. Styling Row 3 (Pemisah Kosong)
                $sheet->getRowDimension(3)->setRowHeight(12);

                // 4. Styling Row 4 (Table Header)
                $sheet->getRowDimension(4)->setRowHeight(30);
                $sheet->getStyle('A4:M4')->applyFromArray([
                    'font' => [
                        'name' => 'Segoe UI',
                        'bold' => true,
                        'size' => 10.5,
                        'color' => ['rgb' => 'FFFFFF'],
                    ],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => '0B2B25'], // VokaTrack Deep Green
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['rgb' => '071915'],
                        ],
                    ],
                ]);

                // 5. Styling Data Rows (Row 5 s/d $totalRows)
                if ($this->students->count() > 0) {
                    for ($row = 5; $row <= $totalRows; $row++) {
                        $sheet->getRowDimension($row)->setRowHeight(24);

                        $isOdd = ($row % 2 !== 0);
                        $bgColor = $isOdd ? 'F8FAFC' : 'FFFFFF';

                        $sheet->getStyle("A{$row}:M{$row}")->applyFromArray([
                            'font' => [
                                'name' => 'Segoe UI',
                                'size' => 10,
                                'color' => ['rgb' => '1E293B'],
                            ],
                            'fill' => [
                                'fillType' => Fill::FILL_SOLID,
                                'startColor' => ['rgb' => $bgColor],
                            ],
                            'borders' => [
                                'allBorders' => [
                                    'borderStyle' => Border::BORDER_THIN,
                                    'color' => ['rgb' => 'E2E8F0'],
                                ],
                            ],
                            'alignment' => [
                                'vertical' => Alignment::VERTICAL_CENTER,
                            ],
                        ]);

                        // Center alignments for specific columns
                        $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                        $sheet->getStyle("C{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                        $sheet->getStyle("D{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                        $sheet->getStyle("F{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                        $sheet->getStyle("J{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                        $sheet->getStyle("K{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

                        // Highlight Password Default Box
                        $sheet->getStyle("J{$row}")->applyFromArray([
                            'font' => [
                                'bold' => true,
                                'color' => ['rgb' => '0B2B25'],
                            ],
                            'fill' => [
                                'fillType' => Fill::FILL_SOLID,
                                'startColor' => ['rgb' => 'EBF6F0'],
                            ],
                        ]);

                        // Status Badge Color
                        $statusVal = $sheet->getCell("K{$row}")->getValue();
                        $statusColor = ($statusVal === 'Aktif') ? '047857' : 'DC2626';
                        $sheet->getStyle("K{$row}")->applyFromArray([
                            'font' => [
                                'bold' => true,
                                'color' => ['rgb' => $statusColor],
                            ],
                        ]);

                        // Hyperlink Styling for URLs
                        $sheet->getStyle("L{$row}")->applyFromArray([
                            'font' => ['color' => ['rgb' => '0F7A66'], 'underline' => true],
                        ]);
                        $sheet->getStyle("M{$row}")->applyFromArray([
                            'font' => ['color' => ['rgb' => '4F46E5'], 'underline' => true],
                        ]);
                    }
                }

                // 6. Freeze Panes di Row 4 agar Header tetap terlihat saat scroll ke bawah
                $sheet->freezePane('A5');
            },
        ];
    }
}
