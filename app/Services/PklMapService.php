<?php

namespace App\Services;

use App\Models\Company;
use App\Models\IncidentReport;
use App\Models\Major;
use App\Models\SchoolClass;
use App\Models\StudentPkl;
use Carbon\Carbon;

class PklMapService
{
    /**
     * Dapatkan data spasial peta sebaran DU/DI dan status kehadiran siswa harian.
     * Menggunakan eager loading dan agregasi dalam memori untuk skalabilitas tinggi.
     */
    public function getMapData(int $schoolId, array $filters = [], ?int $teacherId = null): array
    {
        $date = $filters['date'] ?? Carbon::today()->toDateString();
        $dateObj = Carbon::parse($date);
        $isToday = ($date === Carbon::today()->toDateString());
        $isPast = ($date < Carbon::today()->toDateString());

        $scheduleService = app(StudentScheduleService::class);
        $holidayService = app(HolidayService::class);
        $isSchoolHoliday = $holidayService->isHoliday($schoolId, $dateObj);
        $currentTime = Carbon::now()->format('H:i:s');

        // Query Perusahaan milik sekolah
        $companyQuery = Company::where('school_id', $schoolId);

        // Pencarian nama perusahaan atau alamat
        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $companyQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%")
                    ->orWhere('contact_person', 'like', "%{$search}%");
            });
        }

        // Eager load penempatan PKL aktif dan relasinya
        $companies = $companyQuery->with([
            'studentPkls' => function ($q) use ($teacherId, $filters) {
                $q->where('status', 'active');
                if ($teacherId && ($filters['scope'] ?? 'bimbingan') === 'bimbingan') {
                    $q->where('teacher_id', $teacherId);
                }
            },
            'studentPkls.student.user.profile',
            'studentPkls.student.class.major',
            'studentPkls.teacher.user',
            'studentPkls.pklPeriod',
            'studentPkls.company',
            'studentPkls.attendances' => function ($q) use ($date) {
                $q->forDate($date);
            },
        ])->get();

        // Ambil ID semua studentPkl untuk query insiden/SOS terbuka sekaligus (Mencegah N+1)
        $allSpklIds = $companies->flatMap(fn ($c) => $c->studentPkls->pluck('id'))->unique()->values()->all();
        $allActiveSpkls = $companies->flatMap(fn ($c) => $c->studentPkls);
        $schedulePreload = $scheduleService->preloadForPlacements($allActiveSpkls, $dateObj);

        $openIncidentsMap = IncidentReport::where('school_id', $schoolId)
            ->whereIn('student_pkl_id', $allSpklIds)
            ->whereIn('status', ['submitted', 'in_progress'])
            ->get()
            ->groupBy('student_pkl_id');

        $markers = [];
        $unmappedCompanies = [];

        $totalPlottedStudents = 0;
        $greenCount = 0;
        $yellowCount = 0;
        $redCount = 0;
        $grayCount = 0;

        foreach ($companies as $company) {
            $hasCoords = ! is_null($company->latitude) && ! is_null($company->longitude)
                && ($company->latitude != 0 || $company->longitude != 0);

            // Filter siswa berdasarkan rentang tanggal aktif penempatan, Jurusan, dan Rombel
            $spkls = $company->studentPkls->filter(fn (StudentPkl $s) => $s->coversDate($dateObj));

            if (! empty($filters['major_id']) && $filters['major_id'] !== 'all') {
                $spkls = $spkls->filter(fn ($s) => $s->student?->class?->major_id == $filters['major_id']);
            }

            if (! empty($filters['class_id']) && $filters['class_id'] !== 'all') {
                $spkls = $spkls->filter(fn ($s) => $s->student?->class_id == $filters['class_id']);
            }

            // Jika ada filter aktif dan perusahaan tidak memiliki siswa yang cocok, lewati
            $hasActiveFilter = (! empty($filters['major_id']) && $filters['major_id'] !== 'all')
                || (! empty($filters['class_id']) && $filters['class_id'] !== 'all')
                || ($teacherId && ($filters['scope'] ?? 'bimbingan') === 'bimbingan');

            if ($hasActiveFilter && $spkls->isEmpty()) {
                continue;
            }

            if (! $hasCoords) {
                $unmappedCompanies[] = [
                    'id' => $company->id,
                    'name' => $company->name,
                    'address' => $company->address,
                    'student_count' => $spkls->count(),
                ];

                continue;
            }

            // Hitung status kehadiran siswa di DU/DI ini
            $totalStudents = $spkls->count();
            $totalPlottedStudents += $totalStudents;

            $hadirCount = 0;
            $terlambatCount = 0;
            $izinSakitCount = 0;
            $alfaCount = 0;
            $belumAbsenCount = 0;
            $liburCount = 0;
            $companyHasOpenIncident = false;
            $incidentSubjects = [];

            $studentsList = [];

            foreach ($spkls as $spkl) {
                $att = $spkl->attendances->first();
                $incidents = $openIncidentsMap->get($spkl->id) ?? collect();

                $studentHasIncident = $incidents->isNotEmpty();
                if ($studentHasIncident) {
                    $companyHasOpenIncident = true;
                    foreach ($incidents as $inc) {
                        $incidentSubjects[] = $inc->subject;
                    }
                }

                $schedule = $scheduleService->resolveDaySchedule($spkl, $dateObj, [
                    'is_school_holiday' => $isSchoolHoliday,
                    'assignments' => $schedulePreload['assignments_by_spkl']->get($spkl->id, collect()),
                    'overrides' => $schedulePreload['overrides_by_company']->get($company->id, collect()),
                ]);
                $studentWorkHours = ($att && $att->hasShiftSnapshot())
                    ? $att->shift_work_hours_snapshot
                    : $schedule['work_hours'];
                $studentAlfaCutoff = $studentWorkHours['checkin_alfa'] ?? '11:00:00';
                $isPastStudentAlfaCutoff = $isToday ? ($currentTime >= $studentAlfaCutoff) : $isPast;
                $isStudentWorkDay = $schedule['is_work_day'];
                $isStudentHoliday = $schedule['is_effective_holiday'];
                $skipAutoAlfa = (bool) ($company->shouldSkipAutoAlfa() ?? false);

                // Tentukan status kehadiran siswa
                if ($att) {
                    $status = $att->status;
                    $checkinTime = $att->checkin_time ? Carbon::parse($att->checkin_time)->format('H:i') : '-';
                    $isWithinRadius = $att->is_within_radius;
                } else {
                    $checkinTime = '-';
                    $isWithinRadius = null;
                    if (! $company->is_pkl_started) {
                        $status = 'belum_mulai';
                    } elseif ($isStudentHoliday || ! $isStudentWorkDay) {
                        $status = 'libur';
                    } elseif ($skipAutoAlfa) {
                        $status = $isToday ? 'belum_absen' : 'libur';
                    } elseif ($isPast) {
                        $status = 'alfa';
                    } elseif ($isToday) {
                        $status = (! empty($schedule['is_cross_day']) || ! $isPastStudentAlfaCutoff) ? 'belum_absen' : 'alfa';
                    } else {
                        $status = 'belum_mulai';
                    }
                }

                // Klasifikasikan statistik
                match ($status) {
                    'hadir', 'dinas_luar', 'luar_kantor' => $hadirCount++,
                    'terlambat' => $terlambatCount++,
                    'izin', 'sakit' => $izinSakitCount++,
                    'alfa' => $alfaCount++,
                    'libur' => $liburCount++,
                    default => $belumAbsenCount++,
                };

                $studentsList[] = [
                    'id' => $spkl->student_id,
                    'name' => $spkl->student->user->name ?? 'Siswa',
                    'nisn' => $spkl->student->nisn ?? '-',
                    'class_name' => $spkl->student->class->name ?? '-',
                    'major_name' => $spkl->student->class->major->name ?? '-',
                    'teacher_name' => $spkl->teacher->user->name ?? 'Belum Ditugaskan',
                    'status' => $status,
                    'checkin_time' => $checkinTime,
                    'is_within_radius' => $isWithinRadius,
                    'has_incident' => $studentHasIncident,
                ];
            }

            // Tentukan status pin indikator warna (Hijau, Kuning, Merah, Abu-Abu)
            if ($totalStudents === 0) {
                $pinStatus = 'gray';
                $pinLabel = 'Belum Ada Siswa Aktif';
                $pinDetail = 'Tidak ada penugasan siswa aktif di industri ini.';
                $pinColor = '#94a3b8'; // Slate-400
                $grayCount++;
            } elseif (! $company->is_pkl_started) {
                $pinStatus = 'gray';
                $pinLabel = 'PKL Belum Dimulai';
                $pinDetail = "{$totalStudents} Siswa (Jadwal PKL Belum Dimulai).";
                $pinColor = '#94a3b8'; // Slate-400
                $grayCount++;
            } elseif ($liburCount === $totalStudents && ! $companyHasOpenIncident) {
                $pinStatus = 'gray';
                $pinLabel = 'Hari Libur / Off';
                $pinDetail = "{$totalStudents} Siswa (Libur Sekolah / Jadwal Off DU/DI).";
                $pinColor = '#94a3b8'; // Slate-400
                $grayCount++;
            } elseif ($alfaCount > 0 || $companyHasOpenIncident) {
                $pinStatus = 'red';
                $pinLabel = 'Kritis / Ada Kendala';
                $reasons = [];
                if ($alfaCount > 0) {
                    $reasons[] = "{$alfaCount} Siswa Alfa";
                }
                if ($companyHasOpenIncident) {
                    $reasons[] = count($incidentSubjects).' Kendala/SOS Terbuka';
                }
                $pinDetail = implode(' & ', $reasons);
                $pinColor = '#ef4444'; // Rose-500
                $redCount++;
            } elseif ($terlambatCount > 0 || $izinSakitCount > 0 || $belumAbsenCount > 0) {
                $pinStatus = 'yellow';
                $pinLabel = 'Perlu Perhatian';
                $reasons = [];
                if ($terlambatCount > 0) {
                    $reasons[] = "{$terlambatCount} Terlambat";
                }
                if ($izinSakitCount > 0) {
                    $reasons[] = "{$izinSakitCount} Izin/Sakit";
                }
                if ($belumAbsenCount > 0) {
                    $reasons[] = "{$belumAbsenCount} Belum Presensi";
                }
                $pinDetail = implode(', ', $reasons);
                $pinColor = '#f59e0b'; // Amber-500
                $yellowCount++;
            } else {
                $pinStatus = 'green';
                $pinLabel = 'Aman & Tertib';
                $pinDetail = "Seluruh siswa ({$hadirCount} siswa) hadir tepat waktu.";
                $pinColor = '#10b981'; // Emerald-500
                $greenCount++;
            }

            // Filter status pin jika diminta
            if (! empty($filters['status_filter']) && $filters['status_filter'] !== 'all') {
                if ($filters['status_filter'] !== $pinStatus) {
                    continue;
                }
            }

            $markers[] = [
                'id' => $company->id,
                'name' => $company->name,
                'address' => $company->address ?? 'Alamat belum diatur',
                'contact_person' => $company->contact_person ?? '-',
                'phone' => $company->phone ?? '-',
                'lat' => (float) $company->latitude,
                'lng' => (float) $company->longitude,
                'radius' => (int) ($company->radius_meters ?: 100),
                'status' => $pinStatus,
                'status_label' => $pinLabel,
                'status_detail' => $pinDetail,
                'status_color' => $pinColor,
                'total_students' => $totalStudents,
                'hadir_count' => $hadirCount,
                'terlambat_count' => $terlambatCount,
                'izin_sakit_count' => $izinSakitCount,
                'alfa_count' => $alfaCount,
                'belum_absen_count' => $belumAbsenCount,
                'has_incident' => $companyHasOpenIncident,
                'students' => $studentsList,
                'gmaps_url' => "https://www.google.com/maps/dir/?api=1&destination={$company->latitude},{$company->longitude}",
            ];
        }

        return [
            'markers' => $markers,
            'unmapped_companies' => $unmappedCompanies,
            'stats' => [
                'total_mapped' => count($markers),
                'total_unmapped' => count($unmappedCompanies),
                'total_students' => $totalPlottedStudents,
                'green_count' => $greenCount,
                'yellow_count' => $yellowCount,
                'red_count' => $redCount,
                'gray_count' => $grayCount,
            ],
            'selected_date' => $date,
        ];
    }

    /**
     * Dapatkan opsi dropdown Jurusan dan Rombel untuk filter peta.
     */
    public function getFilterOptions(int $schoolId, ?int $teacherId = null): array
    {
        $majors = Major::where('school_id', $schoolId)->orderBy('name')->get();
        $classes = SchoolClass::where('school_id', $schoolId)->with('major')->orderBy('name')->get();

        return [
            'majors' => $majors,
            'classes' => $classes,
        ];
    }
}
