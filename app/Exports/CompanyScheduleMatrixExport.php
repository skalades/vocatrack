<?php

namespace App\Exports;

use App\Models\Company;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class CompanyScheduleMatrixExport implements FromArray, WithTitle, WithEvents, WithColumnFormatting
{
    /** @var array<string, string> */
    protected array $groupRgbMap = [
        'indigo' => '8EA9DB',
        'amber' => 'F4B084',
        'emerald' => '86EFAC',
        'sky' => '7DD3FC',
        'purple' => 'C4B5FD',
        'rose' => 'FDA4AF',
        'slate' => 'CBD5E1',
    ];

    public function __construct(
        protected Company $company,
        protected Carbon $monthStart,
        protected array $matrix
    ) {}

    public function title(): string
    {
        return 'Jadwal ' . $this->monthStart->format('M Y');
    }

    public function array(): array
    {
        $rows = [];
        $days = $this->matrix['days'];

        $rows[] = ['JADWAL PRAKTEK KERJA LAPANGAN DI ' . mb_strtoupper($this->company->name)];
        $rows[] = ['BULAN : ' . mb_strtoupper($this->monthStart->locale('id')->isoFormat('MMMM Y'))];

        $header = ['NO', 'NAMA SISWA', 'NISN', 'ASAL SEKOLAH / KELAS', 'GRUP SHIFT', 'HARI KERJA'];
        foreach ($days as $day) {
            $header[] = $day['day'];
        }
        $rows[] = $header;

        $no = 1;
        $schoolName = $this->company->school?->name ?? 'Sekolah';

        foreach ($this->matrix['rows'] as $item) {
            $spkl = $item['spkl'];
            $student = $spkl->student;
            $className = $student?->class?->name;

            $line = [
                $no++,
                $student?->user?->name ?? '-',
                (string) ($student?->nisn ?? ''),
                $className ? "{$schoolName} ({$className})" : $schoolName,
                $item['current_group']?->name ?? 'Default DU/DI',
                $item['work_days_count'],
            ];

            foreach ($item['cells'] as $cell) {
                if (!$cell['covers_placement']) {
                    $line[] = '-';
                } elseif ($cell['is_work']) {
                    $line[] = '✓';
                } elseif ($cell['is_holiday']) {
                    $line[] = 'L';
                } else {
                    $line[] = '';
                }
            }

            $rows[] = $line;
        }

        return $rows;
    }

    public function columnFormats(): array
    {
        return [
            'C' => NumberFormat::FORMAT_TEXT,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $days = $this->matrix['days'];
                $totalCols = 6 + count($days);
                $lastCol = Coordinate::stringFromColumnIndex($totalCols);
                $totalRows = 3 + count($this->matrix['rows']);

                $sheet->mergeCells("A1:{$lastCol}1");
                $sheet->mergeCells("A2:{$lastCol}2");
                $sheet->getRowDimension(1)->setRowHeight(26);
                $sheet->getRowDimension(2)->setRowHeight(22);
                $sheet->getRowDimension(3)->setRowHeight(22);

                $sheet->getStyle("A1:{$lastCol}2")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => '0B2B25']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                ]);

                $sheet->getStyle("A3:{$lastCol}3")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '1E293B']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
                ]);

                $widths = [
                    'A' => 5,
                    'B' => 28,
                    'C' => 15,
                    'D' => 26,
                    'E' => 22,
                    'F' => 12,
                ];
                foreach ($widths as $col => $w) {
                    $sheet->getColumnDimension($col)->setWidth($w);
                }

                // Warnai header kolom Minggu / Libur
                foreach ($days as $idx => $day) {
                    $colLetter = Coordinate::stringFromColumnIndex(7 + $idx);
                    $sheet->getColumnDimension($colLetter)->setWidth(4.2);
                    if ($day['is_sunday'] || $day['is_holiday']) {
                        $sheet->getStyle("{$colLetter}3")->applyFromArray([
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F87171']],
                            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                        ]);
                    }
                }

                // Warnai isi sel per siswa
                foreach ($this->matrix['rows'] as $rowIdx => $item) {
                    $excelRow = 4 + $rowIdx;
                    $sheet->getRowDimension($excelRow)->setRowHeight(20);
                    $sheet->getStyle("A{$excelRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("F{$excelRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

                    foreach ($item['cells'] as $dayIdx => $cell) {
                        $colLetter = Coordinate::stringFromColumnIndex(7 + $dayIdx);
                        $dayInfo = $days[$dayIdx] ?? null;
                        $coord = "{$colLetter}{$excelRow}";

                        $sheet->getStyle($coord)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                        $sheet->getStyle($coord)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

                        if ($cell['is_work']) {
                            $rgb = $this->groupRgbMap[$cell['color']] ?? '8EA9DB';
                            $sheet->getStyle($coord)->applyFromArray([
                                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rgb]],
                                'font' => ['bold' => true, 'color' => ['rgb' => '0F172A']],
                            ]);
                        } elseif ($cell['is_holiday'] || ($dayInfo && $dayInfo['is_sunday'])) {
                            $sheet->getStyle($coord)->applyFromArray([
                                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FCA5A5']],
                                'font' => ['bold' => true, 'color' => ['rgb' => '7F1D1D']],
                            ]);
                        }
                    }
                }

                $sheet->getStyle("A1:{$lastCol}{$totalRows}")->applyFromArray([
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['rgb' => '94A3B8'],
                        ],
                    ],
                ]);
            },
        ];
    }
}
