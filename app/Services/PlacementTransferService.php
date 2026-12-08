<?php

namespace App\Services;

use App\Models\Company;
use App\Models\StudentPkl;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlacementTransferService
{
    /**
     * Memindahkan siswa ke perusahaan mitra (DU/DI) baru dalam periode PKL yang sama
     * secara atomik tanpa tumpang tindih tanggal dan tanpa menghapus riwayat DU/DI lama.
     *
     * @param  array{
     *     target_company_id: int|string,
     *     start_date: string,
     *     end_date?: ?string,
     *     teacher_id?: int|string|null,
     *     supervisor_id?: int|string|null
     * }  $data
     * @return array{previous: StudentPkl, current: StudentPkl}
     */
    public function transfer(StudentPkl $sourcePlacement, array $data): array
    {
        return DB::transaction(function () use ($sourcePlacement, $data) {
            // Lock semua penempatan siswa pada periode ini agar bebas race condition
            StudentPkl::where('school_id', $sourcePlacement->school_id)
                ->where('pkl_period_id', $sourcePlacement->pkl_period_id)
                ->where('student_id', $sourcePlacement->student_id)
                ->lockForUpdate()
                ->get();

            $source = StudentPkl::with(['student.user', 'student.class.major', 'company', 'pklPeriod', 'assessment'])
                ->findOrFail($sourcePlacement->id);

            if (in_array($source->status, ['withdrawn', 'canceled'], true)) {
                throw ValidationException::withMessages([
                    'student_pkl_id' => 'Penugasan PKL yang sudah dibatalkan tidak dapat dipindahkan.',
                ]);
            }

            if ($source->assessment !== null) {
                throw ValidationException::withMessages([
                    'student_pkl_id' => 'Penempatan saat ini sudah memiliki data penilaian sehingga tidak dapat dipindahkan ke DU/DI baru.',
                ]);
            }

            $targetCompany = Company::where('school_id', $source->school_id)
                ->find($data['target_company_id']);

            if (! $targetCompany) {
                throw ValidationException::withMessages([
                    'target_company_id' => 'Perusahaan tujuan tidak ditemukan.',
                ]);
            }

            if ((int) $targetCompany->id === (int) $source->company_id) {
                throw ValidationException::withMessages([
                    'target_company_id' => 'Pilih perusahaan tujuan yang berbeda dari perusahaan saat ini.',
                ]);
            }

            $transferStart = Carbon::parse($data['start_date'])->startOfDay();
            $sourceStart = $source->effective_start_date?->copy()->startOfDay();

            if ($sourceStart && $transferStart->lte($sourceStart)) {
                throw ValidationException::withMessages([
                    'start_date' => "Tanggal mulai di DU/DI baru harus setelah tanggal mulai penempatan saat ini ({$sourceStart->format('d M Y')}). Untuk mengganti langsung dari awal tanpa riwayat, gunakan Unplot atau Edit Jadwal.",
                ]);
            }

            $this->ensureNoActivityOnOrAfter($source, $transferStart);

            $cutoffEndDate = $transferStart->copy()->subDay()->toDateString();
            $newEndDate = $this->resolveTransferEndDate($source, $targetCompany, $transferStart, $data['end_date'] ?? null);

            $sourceUpdates = ['end_date' => $cutoffEndDate];
            if ($source->start_date === null && $sourceStart) {
                $sourceUpdates['start_date'] = $sourceStart->toDateString();
            }
            $source->update($sourceUpdates);

            $overlap = StudentPkl::findOverlappingPlacement(
                (int) $source->student_id,
                (int) $source->pkl_period_id,
                $transferStart->toDateString(),
                $newEndDate
            );

            if ($overlap) {
                $overlapCompany = $overlap->company?->name ?? 'DU/DI lain';
                $overlapRange = ($overlap->effective_start_date?->format('d M Y') ?? '?')
                    .' - '
                    .($overlap->effective_end_date?->format('d M Y') ?? '?');

                throw ValidationException::withMessages([
                    'start_date' => "Jadwal penempatan baru bertabrakan dengan penempatan lain di {$overlapCompany} ({$overlapRange}).",
                ]);
            }

            $newPlacement = StudentPkl::create([
                'school_id' => $source->school_id,
                'student_id' => $source->student_id,
                'company_id' => $targetCompany->id,
                'pkl_period_id' => $source->pkl_period_id,
                'teacher_id' => ! empty($data['teacher_id']) ? (int) $data['teacher_id'] : $source->teacher_id,
                'supervisor_id' => ! empty($data['supervisor_id']) ? (int) $data['supervisor_id'] : null,
                'start_date' => $transferStart->toDateString(),
                'end_date' => $newEndDate,
                'status' => 'active',
            ]);

            return [
                'previous' => $source->fresh(),
                'current' => $newPlacement,
            ];
        });
    }

    /**
     * Pastikan tidak ada catatan presensi atau jurnal pada penempatan lama
     * mulai tanggal efektif kepindahan ke atas.
     */
    protected function ensureNoActivityOnOrAfter(StudentPkl $source, Carbon $transferStart): void
    {
        $startStr = $transferStart->toDateString();

        $latestAttendance = $source->attendances()->whereDate('date', '>=', $startStr)->max('date');
        $latestJournal = $source->journals()->whereDate('date', '>=', $startStr)->max('date');

        $latestConflict = collect([$latestAttendance, $latestJournal])->filter()->max();
        if ($latestConflict) {
            $conflictFormatted = Carbon::parse($latestConflict)->format('d M Y');
            throw ValidationException::withMessages([
                'start_date' => "Tidak dapat memindahkan per tanggal {$transferStart->format('d M Y')} karena sudah ada riwayat presensi/jurnal di {$source->company->name} hingga {$conflictFormatted}. Pilih tanggal pindah setelah aktivitas terakhir.",
            ]);
        }
    }

    /**
     * Tentukan tanggal selesai penempatan baru tanpa fallback ke tanggal kadaluarsa.
     */
    protected function resolveTransferEndDate(
        StudentPkl $source,
        Company $targetCompany,
        Carbon $transferStart,
        ?string $requestedEndDate
    ): ?string {
        if (! empty($requestedEndDate)) {
            $parsedEnd = Carbon::parse($requestedEndDate)->startOfDay();
            if ($parsedEnd->lt($transferStart)) {
                throw ValidationException::withMessages([
                    'end_date' => 'Tanggal selesai di DU/DI baru tidak boleh lebih awal dari tanggal mulai.',
                ]);
            }

            return $parsedEnd->toDateString();
        }

        $dates = StudentPkl::resolveDefaultPlacementDates(
            $source->student,
            $targetCompany,
            $source->pklPeriod,
            $transferStart->toDateString(),
            null
        );

        $candidateEnd = $dates['end_date'];
        if ($candidateEnd && Carbon::parse($candidateEnd)->startOfDay()->gte($transferStart)) {
            return $candidateEnd;
        }

        $periodEnd = $source->pklPeriod?->end_date?->toDateString();
        if ($periodEnd && Carbon::parse($periodEnd)->startOfDay()->gte($transferStart)) {
            return $periodEnd;
        }

        return null;
    }
}
