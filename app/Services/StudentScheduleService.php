<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\CompanyScheduleOverride;
use App\Models\CompanyWorkGroup;
use App\Models\SchoolHoliday;
use App\Models\SchoolSetting;
use App\Models\StudentPkl;
use App\Models\StudentWorkGroupAssignment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Resolver terpusat untuk jadwal hari kerja, shift grup, rotasi periode,
 * override tanggal, dan jam kerja efektif setiap penempatan siswa PKL.
 */
class StudentScheduleService
{
    public const MAX_OVERRIDE_RANGE_DAYS = 366;
    /** @var array<int, array<string, string>> */
    protected array $schoolSettingsCache = [];

    /** @var array<string, ?SchoolHoliday> */
    protected array $holidayCache = [];

    public function __construct(
        protected HolidayService $holidayService
    ) {}

    /**
     * Batch-preload penugasan shift dan override untuk sekumpulan penempatan pada tanggal tertentu
     * agar pemanggil massal (cron, monitoring, map, dashboard guru) bebas N+1 query.
     *
     * @param  Collection<int, StudentPkl>  $placements
     * @return array{
     *     assignments_by_spkl: Collection<int, Collection<int, StudentWorkGroupAssignment>>,
     *     overrides_by_company: Collection<int, Collection<int, CompanyScheduleOverride>>
     * }
     */
    public function preloadForPlacements(Collection $placements, Carbon $date): array
    {
        $dateString = $date->toDateString();
        $spklIds = $placements->pluck('id')->filter()->unique()->values()->all();
        $companyIds = $placements->pluck('company_id')->filter()->unique()->values()->all();

        $assignmentsBySpkl = empty($spklIds)
            ? collect()
            : StudentWorkGroupAssignment::withoutGlobalScopes()
                ->with('workGroup')
                ->whereIn('student_pkl_id', $spklIds)
                ->where(function ($q) use ($dateString) {
                    $q->whereNull('start_date')->orWhereDate('start_date', '<=', $dateString);
                })
                ->where(function ($q) use ($dateString) {
                    $q->whereNull('end_date')->orWhereDate('end_date', '>=', $dateString);
                })
                ->orderByDesc('start_date')
                ->orderByDesc('id')
                ->get()
                ->groupBy('student_pkl_id');

        $overridesByCompany = empty($companyIds)
            ? collect()
            : CompanyScheduleOverride::withoutGlobalScopes()
                ->with('targetWorkGroup')
                ->whereIn('company_id', $companyIds)
                ->whereDate('override_date', $dateString)
                ->get()
                ->groupBy('company_id');

        return [
            'assignments_by_spkl' => $assignmentsBySpkl,
            'overrides_by_company' => $overridesByCompany,
        ];
    }

    /**
     * Resolusi lengkap status jadwal siswa pada tanggal tertentu.
     *
     * Urutan prioritas:
     * 1. Override spesifik siswa (student_pkl_id)
     * 2. Override grup kerja aktif siswa (work_group_id)
     * 3. Override seluruh perusahaan (company_id)
     * 4. Hari libur nasional / sekolah (kecuali worksOnHolidays aktif)
     * 5. Pola rutin grup kerja (odd_dates, even_dates, weekly, rolling, inherit)
     * 6. Jadwal default perusahaan (Company::isWorkDay)
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function resolveDaySchedule(StudentPkl $spkl, ?Carbon $date = null, array $context = []): array
    {
        $date = ($date ?? Carbon::today())->copy();
        $dateString = $date->toDateString();
        $company = $spkl->company;

        $holidayInfo = $this->resolveHolidayInfo($spkl->school_id, $date, $dateString, $context);
        $isCalendarHoliday = $holidayInfo['is_calendar_holiday'];
        $holidayTitle = $holidayInfo['holiday_title'];

        $preloadedAssignments = $context['assignments'] ?? null;
        $preloadedOverrides = $context['overrides'] ?? null;

        $activeAssignment = $this->resolveActiveAssignment($spkl, $date, $preloadedAssignments);
        $activeGroup = $activeAssignment?->workGroup;
        if ($activeGroup && ! $activeGroup->is_active) {
            $activeGroup = null;
        }

        $worksOnHolidays = $activeGroup
            ? $activeGroup->effectiveWorksOnHolidays($company)
            : ($company ? $company->worksOnHolidays() : false);

        $isEffectiveHoliday = $isCalendarHoliday && ! $worksOnHolidays;

        $override = $this->resolveOverride($spkl, $dateString, $activeGroup, $preloadedOverrides);
        $workHours = $this->resolveWorkHours($spkl, $company, $activeGroup, $override, $date);
        $isCrossDay = $this->isCrossDayWorkHours($workHours);

        if ($override) {
            $isWorkDay = $override->override_type === 'work';
            $scopePrefix = $override->student_pkl_id
                ? 'student_override'
                : ($override->work_group_id ? 'group_override' : 'company_override');

            return [
                'is_work_day' => $isWorkDay,
                'is_effective_holiday' => $isWorkDay ? false : $isEffectiveHoliday,
                'is_calendar_holiday' => $isCalendarHoliday,
                'holiday_title' => $holidayTitle,
                'works_on_holidays' => $worksOnHolidays,
                'schedule_source' => $scopePrefix.'_'.$override->override_type,
                'schedule_reason' => $override->reason ?: ($isWorkDay ? 'Masuk Khusus / Tukar Shift' : 'Libur Khusus / Override'),
                'is_override' => true,
                'override' => $override,
                'work_group' => $activeGroup,
                'assignment' => $activeAssignment,
                'work_hours' => $workHours,
                'is_cross_day' => $isCrossDay,
            ];
        }

        if ($isEffectiveHoliday) {
            return [
                'is_work_day' => false,
                'is_effective_holiday' => true,
                'is_calendar_holiday' => $isCalendarHoliday,
                'holiday_title' => $holidayTitle,
                'works_on_holidays' => $worksOnHolidays,
                'schedule_source' => 'holiday',
                'schedule_reason' => $holidayTitle ?: 'Hari Libur Nasional / Sekolah',
                'is_override' => false,
                'override' => null,
                'work_group' => $activeGroup,
                'assignment' => $activeAssignment,
                'work_hours' => $workHours,
                'is_cross_day' => $isCrossDay,
            ];
        }

        if ($activeGroup) {
            $isWorkDay = $activeGroup->matchesRoutinePattern($date, $company);

            return [
                'is_work_day' => $isWorkDay,
                'is_effective_holiday' => false,
                'is_calendar_holiday' => $isCalendarHoliday,
                'holiday_title' => $holidayTitle,
                'works_on_holidays' => $worksOnHolidays,
                'schedule_source' => 'group_pattern',
                'schedule_reason' => $isWorkDay ? $activeGroup->name : 'Jadwal Off ('.$activeGroup->name.')',
                'is_override' => false,
                'override' => null,
                'work_group' => $activeGroup,
                'assignment' => $activeAssignment,
                'work_hours' => $workHours,
                'is_cross_day' => $isCrossDay,
            ];
        }

        $isWorkDay = $company ? $company->isWorkDay($date) : true;

        return [
            'is_work_day' => $isWorkDay,
            'is_effective_holiday' => false,
            'is_calendar_holiday' => $isCalendarHoliday,
            'holiday_title' => $holidayTitle,
            'works_on_holidays' => $worksOnHolidays,
            'schedule_source' => 'company_default',
            'schedule_reason' => $isWorkDay ? null : 'Hari Libur DU/DI',
            'is_override' => false,
            'override' => null,
            'work_group' => null,
            'assignment' => null,
            'work_hours' => $workHours,
            'is_cross_day' => $isCrossDay,
        ];
    }

    /**
     * Cek apakah konfigurasi jam kerja bersifat lintas hari / shift malam (jam pulang < jam mulai masuk).
     *
     * @param  array<string, string>|null  $workHours
     */
    public function isCrossDayWorkHours(?array $workHours): bool
    {
        if (! $this->hasCompleteWorkHours($workHours)) {
            return false;
        }

        return substr($workHours['checkout_start'], 0, 8) < substr($workHours['checkin_start'], 0, 8);
    }

    /**
     * Hitung jendela waktu Carbon (mulai, batas telat, batas alfa, dan jam pulang) untuk tanggal shift tertentu.
     * Otomatis memajukan jam yang melewati tengah malam (+1 hari) pada shift lintas hari.
     *
     * @param  array<string, string>  $workHours
     * @return array{start: Carbon, late: Carbon, alfa: Carbon, checkout_start: Carbon, is_cross_day: bool}
     */
    public function computeShiftWindow(Carbon $shiftDate, array $workHours): array
    {
        $dateStr = $shiftDate->toDateString();
        $startTime = $workHours['checkin_start'] ?? '06:00:00';
        $lateTime = $workHours['checkin_late'] ?? '08:00:00';
        $alfaTime = $workHours['checkin_alfa'] ?? '11:00:00';
        $checkoutTime = $workHours['checkout_start'] ?? '16:00:00';

        $isCrossDay = $this->isCrossDayWorkHours($workHours);

        $start = Carbon::parse("{$dateStr} {$startTime}");
        $late = Carbon::parse("{$dateStr} {$lateTime}");
        $alfa = Carbon::parse("{$dateStr} {$alfaTime}");
        $checkout = Carbon::parse("{$dateStr} {$checkoutTime}");

        if ($isCrossDay) {
            if ($lateTime < $startTime) {
                $late->addDay();
            }
            if ($alfaTime < $startTime) {
                $alfa->addDay();
            }
            $checkout->addDay();
        }

        return [
            'start' => $start,
            'late' => $late,
            'alfa' => $alfa,
            'checkout_start' => $checkout,
            'is_cross_day' => $isCrossDay,
        ];
    }

    /**
     * Batch-preload penugasan, override, dan hari libur sekolah untuk rentang tanggal (mis. rekap bulanan).
     *
     * @param  Collection<int, StudentPkl>  $placements
     * @return array{
     *     assignments_by_spkl: Collection,
     *     overrides_by_company_date: Collection,
     *     holidays_by_school_date: Collection
     * }
     */
    public function preloadForRange(Collection $placements, Carbon $startDate, Carbon $endDate): array
    {
        $startStr = $startDate->toDateString();
        $endStr = $endDate->toDateString();
        $spklIds = $placements->pluck('id')->filter()->unique()->values()->all();
        $companyIds = $placements->pluck('company_id')->filter()->unique()->values()->all();
        $schoolIds = $placements->pluck('school_id')->filter()->unique()->values()->all();

        $assignmentsBySpkl = empty($spklIds)
            ? collect()
            : StudentWorkGroupAssignment::withoutGlobalScopes()
                ->with('workGroup')
                ->whereIn('student_pkl_id', $spklIds)
                ->where(function ($q) use ($endStr) {
                    $q->whereNull('start_date')->orWhereDate('start_date', '<=', $endStr);
                })
                ->where(function ($q) use ($startStr) {
                    $q->whereNull('end_date')->orWhereDate('end_date', '>=', $startStr);
                })
                ->orderByDesc('start_date')
                ->orderByDesc('id')
                ->get()
                ->groupBy('student_pkl_id');

        $overridesByCompanyDate = empty($companyIds)
            ? collect()
            : CompanyScheduleOverride::withoutGlobalScopes()
                ->with('targetWorkGroup')
                ->whereIn('company_id', $companyIds)
                ->whereDate('override_date', '>=', $startStr)
                ->whereDate('override_date', '<=', $endStr)
                ->get()
                ->groupBy(fn (CompanyScheduleOverride $o) => $o->company_id.':'.$o->override_date->toDateString());

        $holidaysBySchoolDate = empty($schoolIds)
            ? collect()
            : SchoolHoliday::withoutGlobalScopes()
                ->whereIn('school_id', $schoolIds)
                ->whereDate('holiday_date', '>=', $startStr)
                ->whereDate('holiday_date', '<=', $endStr)
                ->get()
                ->keyBy(fn (SchoolHoliday $h) => $h->school_id.':'.$h->holiday_date->toDateString());

        return [
            'assignments_by_spkl' => $assignmentsBySpkl,
            'overrides_by_company_date' => $overridesByCompanyDate,
            'holidays_by_school_date' => $holidaysBySchoolDate,
        ];
    }

    /**
     * Hitung ringkasan kehadiran & hari kerja efektif seorang siswa dalam rentang tanggal,
     * menghormati pola shift ganjil-genap, hari libur, rotasi, dan override.
     *
     * @param  Collection<int, Attendance>  $attendances
     * @param  array<string, mixed>  $rangePreload
     * @return array<string, mixed>
     */
    public function computeAttendanceSummary(
        StudentPkl $spkl,
        Collection $attendances,
        Carbon $startDate,
        Carbon $endDate,
        array $rangePreload = [],
        ?Carbon $referenceNow = null
    ): array {
        $now = $referenceNow ?? Carbon::now();
        $today = $now->copy()->startOfDay();

        $assignments = isset($rangePreload['assignments_by_spkl'])
            ? $rangePreload['assignments_by_spkl']->get($spkl->id, collect())
            : ($spkl->relationLoaded('workGroupAssignments') ? $spkl->workGroupAssignments : null);
        $overridesByCompanyDate = $rangePreload['overrides_by_company_date'] ?? null;
        $holidaysBySchoolDate = $rangePreload['holidays_by_school_date'] ?? null;

        $attByDate = $attendances->keyBy(fn ($a) => Carbon::parse($a->date)->toDateString());

        $scheduledTotalInRange = 0;
        $scheduledElapsedDays = 0;
        $presentCount = 0;
        $presentStatuses = ['hadir', 'terlambat', 'dinas_luar', 'luar_kantor'];

        $cursor = $startDate->copy()->startOfDay();
        $end = $endDate->copy()->startOfDay();
        $isPklStarted = (bool) ($spkl->company?->is_pkl_started ?? true);

        while ($cursor->lte($end)) {
            $dateStr = $cursor->toDateString();
            $att = $attByDate->get($dateStr);

            if ($att && in_array($att->status, $presentStatuses, true)) {
                $presentCount++;
            }

            if ($isPklStarted && $spkl->coversDate($cursor)) {
                $ctx = [];
                if ($assignments !== null) {
                    $ctx['assignments'] = $assignments;
                }
                if ($overridesByCompanyDate !== null && $spkl->company_id) {
                    $ctx['overrides'] = $overridesByCompanyDate->get($spkl->company_id.':'.$dateStr, collect());
                }
                if ($holidaysBySchoolDate !== null) {
                    $h = $holidaysBySchoolDate->get($spkl->school_id.':'.$dateStr);
                    $ctx['is_school_holiday'] = $h !== null;
                    $ctx['holiday_title'] = $h?->title;
                }

                $daySchedule = $this->resolveDaySchedule($spkl, $cursor, $ctx);
                if ($daySchedule['is_work_day']) {
                    $scheduledTotalInRange++;

                    $isPastDay = $cursor->lt($today);
                    $isCountedToday = $cursor->equalTo($today) && (
                        $att !== null || (! $daySchedule['is_cross_day'] && $now->greaterThanOrEqualTo(
                            $this->computeShiftWindow($cursor, $daySchedule['work_hours'])['alfa']
                        ))
                    );

                    if ($isPastDay || $isCountedToday) {
                        $scheduledElapsedDays++;
                    }
                }
            }

            $cursor->addDay();
        }

        // Pastikan hari libur yang kebetulan sudah punya catatan absensi (mis. masuk lembur/khusus) tidak terbuang
        $recordedCount = $attByDate->count();
        $skipAutoAlfa = (bool) ($spkl->company?->shouldSkipAutoAlfa() ?? false);
        $denominator = $skipAutoAlfa ? $recordedCount : max($scheduledElapsedDays, $recordedCount);
        $rate = $denominator > 0 ? (int) min(100, round(($presentCount / $denominator) * 100)) : null;

        return [
            'scheduled_total_days' => $scheduledTotalInRange,
            'scheduled_elapsed_days' => $skipAutoAlfa ? $recordedCount : $scheduledElapsedDays,
            'denominator_days' => $denominator,
            'present_count' => $presentCount,
            'attendance_rate' => $rate,
        ];
    }

    /**
     * Daftar template shift aktif perusahaan untuk Mode Shift Fleksibel beserta rekomendasi shift terdekat jam sekarang.
     *
     * @return array{
     *     shifts: array<int, array<string, mixed>>,
     *     recommended_work_group_id: ?int
     * }
     */
    public function getAvailableFlexibleShifts(Company $company, int $schoolId, ?Carbon $referenceNow = null): array
    {
        $now = ($referenceNow ?? Carbon::now())->copy();
        $shiftDate = $now->copy()->startOfDay();

        $groups = $company->relationLoaded('workGroups')
            ? $company->workGroups->where('is_active', true)->values()
            : CompanyWorkGroup::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get();

        if ($groups->isEmpty()) {
            return [
                'shifts' => [],
                'recommended_work_group_id' => null,
            ];
        }

        $shifts = [];
        $bestScore = null;
        $recommendedId = null;

        foreach ($groups as $group) {
            $hours = $this->resolveGroupWorkHours($company, $schoolId, $group, $shiftDate);
            $window = $this->computeShiftWindow($shiftDate, $hours);
            $evalWindow = $window;

            // Jika lewat tengah malam (00:00 - jam pulang subuh), cek apakah shift lintas hari dari kemarin masih sedang berlangsung
            if ($window['is_cross_day'] && $now->lessThan($window['start'])) {
                $prevWindow = $this->computeShiftWindow($shiftDate->copy()->subDay(), $hours);
                if ($now->greaterThanOrEqualTo($prevWindow['start']) && $now->lessThan($prevWindow['checkout_start'])) {
                    $evalWindow = $prevWindow;
                }
            }

            // Hitung kedekatan shift terhadap waktu sekarang untuk auto-rekomendasi UI
            if ($now->greaterThanOrEqualTo($evalWindow['start']) && $now->lessThanOrEqualTo($evalWindow['late'])) {
                $tier = 0;
                $distance = abs($now->diffInMinutes($evalWindow['late'], false));
            } elseif ($now->greaterThan($evalWindow['late']) && $now->lessThanOrEqualTo($evalWindow['checkout_start'])) {
                $tier = 1;
                $distance = abs($evalWindow['late']->diffInMinutes($now, false));
            } elseif ($now->lessThan($evalWindow['start'])) {
                $tier = 2;
                $distance = abs($now->diffInMinutes($evalWindow['start'], false));
            } else {
                $tier = 3;
                $nextStart = $window['start']->copy()->addDay();
                $distance = abs($now->diffInMinutes($nextStart, false));
            }

            $score = ($tier * 100000) + $distance;
            if ($bestScore === null || $score < $bestScore) {
                $bestScore = $score;
                $recommendedId = (int) $group->id;
            }

            $shifts[] = [
                'id' => (int) $group->id,
                'name' => $group->name,
                'color' => $group->color ?: 'indigo',
                'work_hours' => $hours,
                'checkin_start' => substr((string) $hours['checkin_start'], 0, 5),
                'checkin_late' => substr((string) $hours['checkin_late'], 0, 5),
                'checkin_alfa' => substr((string) ($hours['checkin_alfa'] ?? '11:00:00'), 0, 5),
                'checkout_start' => substr((string) $hours['checkout_start'], 0, 5),
                'is_cross_day' => $window['is_cross_day'],
                'is_open_now' => $now->greaterThanOrEqualTo($evalWindow['start']) && (
                    ! $window['is_cross_day']
                    || $evalWindow === $window
                    || $now->lessThan($evalWindow['checkout_start'])
                ),
            ];
        }

        return [
            'shifts' => $shifts,
            'recommended_work_group_id' => $recommendedId,
        ];
    }

    /**
     * Validasi dan resolusi pilihan shift fleksibel yang dipilih siswa atau dikoreksi pembimbing.
     *
     * @return array{work_group: CompanyWorkGroup, work_hours: array<string, string>, is_cross_day: bool}
     */
    public function resolveFlexibleShiftOption(StudentPkl $spkl, int $workGroupId, Carbon $date): array
    {
        $group = CompanyWorkGroup::withoutGlobalScopes()
            ->where('id', $workGroupId)
            ->where('company_id', $spkl->company_id)
            ->where('school_id', $spkl->school_id)
            ->where('is_active', true)
            ->first();

        if (! $group) {
            throw ValidationException::withMessages([
                'work_group_id' => 'Shift yang dipilih tidak valid atau sudah tidak aktif untuk DU/DI ini.',
            ]);
        }

        $company = $spkl->company;
        $workHours = $this->resolveGroupWorkHours($company, (int) $spkl->school_id, $group, $date);

        return [
            'work_group' => $group,
            'work_hours' => $workHours,
            'is_cross_day' => $this->isCrossDayWorkHours($workHours),
        ];
    }

    /**
     * Resolusi jam kerja untuk sebuah grup shift tanpa ketergantungan override tanggal.
     *
     * @return array<string, string>
     */
    protected function resolveGroupWorkHours(?Company $company, int $schoolId, CompanyWorkGroup $group, ?Carbon $date = null): array
    {
        if ($group->override_hours) {
            $groupHours = $group->resolveCustomWorkHoursForDate($date);
            if ($this->hasCompleteWorkHours($groupHours)) {
                return $groupHours;
            }
        }

        if ($company && $company->override_hours) {
            $companyHours = $company->resolveCustomWorkHoursForDate($date);
            if ($this->hasCompleteWorkHours($companyHours)) {
                return $companyHours;
            }
        }

        return $this->getSchoolDefaultHours($schoolId);
    }

    /**
     * Resolusi jam kerja efektif: Override -> Target Shift Override -> Grup Aktif -> Perusahaan (termasuk custom per hari) -> Sekolah.
     *
     * @return array<string, string>
     */
    public function resolveWorkHours(
        StudentPkl $spkl,
        ?Company $company = null,
        ?CompanyWorkGroup $activeGroup = null,
        ?CompanyScheduleOverride $override = null,
        ?Carbon $date = null
    ): array {
        $company ??= $spkl->company;

        if ($override) {
            if ($this->hasCompleteWorkHours($override->custom_work_hours)) {
                return $override->custom_work_hours;
            }

            if ($override->target_work_group_id) {
                $targetGroup = $override->relationLoaded('targetWorkGroup')
                    ? $override->targetWorkGroup
                    : CompanyWorkGroup::withoutGlobalScopes()->find($override->target_work_group_id);

                if ($targetGroup && $targetGroup->override_hours) {
                    $targetHours = $targetGroup->resolveCustomWorkHoursForDate($date);
                    if ($this->hasCompleteWorkHours($targetHours)) {
                        return $targetHours;
                    }
                }
            }
        }

        if ($activeGroup && $activeGroup->override_hours) {
            $activeHours = $activeGroup->resolveCustomWorkHoursForDate($date);
            if ($this->hasCompleteWorkHours($activeHours)) {
                return $activeHours;
            }
        }

        if ($company && $company->override_hours) {
            $companyHours = $company->resolveCustomWorkHoursForDate($date);

            if ($this->hasCompleteWorkHours($companyHours)) {
                return $companyHours;
            }
        }

        return $this->getSchoolDefaultHours((int) $spkl->school_id);
    }

    /**
     * Resolusi penugasan grup kerja yang aktif untuk tanggal tertentu.
     */
    public function resolveActiveAssignment(
        StudentPkl $spkl,
        Carbon $date,
        ?Collection $preloadedAssignments = null
    ): ?StudentWorkGroupAssignment {
        $assignments = $preloadedAssignments;

        if ($assignments === null) {
            if ($spkl->relationLoaded('workGroupAssignments')) {
                $assignments = $spkl->workGroupAssignments;
            } else {
                $assignments = StudentWorkGroupAssignment::withoutGlobalScopes()
                    ->with('workGroup')
                    ->where('student_pkl_id', $spkl->id)
                    ->orderByDesc('start_date')
                    ->orderByDesc('id')
                    ->get();
            }
        }

        return $assignments->first(fn (StudentWorkGroupAssignment $assignment) => $assignment->coversDate($date));
    }

    /**
     * Tetapkan atau rotasikan siswa ke grup kerja tertentu mulai tanggal efektif.
     */
    public function assignWorkGroup(
        StudentPkl $spkl,
        CompanyWorkGroup $group,
        ?Carbon $startDate = null,
        ?Carbon $endDate = null,
        ?string $notes = null,
        ?int $userId = null
    ): StudentWorkGroupAssignment {
        if ($group->company_id !== $spkl->company_id || $group->school_id !== $spkl->school_id) {
            throw ValidationException::withMessages([
                'work_group_id' => 'Grup kerja harus berada pada mitra DU/DI dan sekolah yang sama dengan siswa.',
            ]);
        }

        if ($startDate && $endDate && $endDate->lt($startDate)) {
            throw ValidationException::withMessages([
                'end_date' => 'Tanggal selesai rotasi tidak boleh lebih awal dari tanggal mulai.',
            ]);
        }

        return DB::transaction(function () use ($spkl, $group, $startDate, $endDate, $notes, $userId) {
            $existing = StudentWorkGroupAssignment::withoutGlobalScopes()
                ->where('student_pkl_id', $spkl->id)
                ->orderBy('start_date')
                ->orderBy('id')
                ->get();

            if ($startDate === null && $endDate === null) {
                // Penugasan dasar (tanpa periode): tutup/ganti penugasan terbuka yang masih berlaku
                foreach ($existing as $item) {
                    if ($item->start_date === null || $item->end_date === null) {
                        $item->delete();
                    }
                }
            } elseif ($startDate !== null) {
                $effectiveStart = $startDate->copy()->startOfDay();
                $dayBefore = $effectiveStart->copy()->subDay()->toDateString();

                foreach ($existing as $item) {
                    $itemStart = $item->start_date?->copy()->startOfDay();
                    $itemEnd = $item->end_date?->copy()->startOfDay();

                    // Jika penugasan lama mulai pada/setelah start baru dan kita assign terbuka ke depan, hapus yang bertabrakan
                    if ($itemStart && $itemStart->gte($effectiveStart)) {
                        if ($endDate === null || $itemStart->lte($endDate->copy()->startOfDay())) {
                            $item->delete();
                        }

                        continue;
                    }

                    // Tutup penugasan sebelumnya sehari sebelum rotasi baru dimulai
                    if ($itemEnd === null || $itemEnd->gte($effectiveStart)) {
                        $item->update(['end_date' => $dayBefore]);
                    }
                }
            }

            return StudentWorkGroupAssignment::create([
                'school_id' => $spkl->school_id,
                'student_pkl_id' => $spkl->id,
                'work_group_id' => $group->id,
                'start_date' => $startDate?->toDateString(),
                'end_date' => $endDate?->toDateString(),
                'notes' => $notes,
                'created_by_user_id' => $userId,
            ]);
        });
    }

    /**
     * Simpan atau perbarui override jadwal pada tanggal tertentu.
     *
     * @param  array<string, mixed>  $data
     */
    public function upsertOverride(Company $company, array $data, ?int $userId = null): CompanyScheduleOverride
    {
        $overrideDate = Carbon::parse($data['override_date'])->toDateString();
        $workGroupId = ! empty($data['work_group_id']) ? (int) $data['work_group_id'] : null;
        $studentPklId = ! empty($data['student_pkl_id']) ? (int) $data['student_pkl_id'] : null;
        $targetWorkGroupId = ! empty($data['target_work_group_id']) ? (int) $data['target_work_group_id'] : null;

        if ($studentPklId !== null) {
            // Override level siswa tidak digabung dengan filter group agar targetnya spesifik ke siswa
            $workGroupId = null;
        }

        $customHours = null;
        if (($data['override_type'] ?? 'off') === 'work' && ! empty($data['override_hours'])) {
            $customHours = Company::normalizeWorkHoursInput([
                'checkin_start' => $data['checkin_start'] ?? null,
                'checkin_late' => $data['checkin_late'] ?? null,
                'checkin_alfa' => $data['checkin_alfa'] ?? null,
                'checkout_start' => $data['checkout_start'] ?? null,
            ]);
        }

        return DB::transaction(function () use ($company, $overrideDate, $workGroupId, $studentPklId, $targetWorkGroupId, $customHours, $data, $userId) {
            $existing = CompanyScheduleOverride::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->whereDate('override_date', $overrideDate)
                ->where('work_group_id', $workGroupId)
                ->where('student_pkl_id', $studentPklId)
                ->first();

            $payload = [
                'school_id' => $company->school_id,
                'company_id' => $company->id,
                'batch_id' => $data['batch_id'] ?? null,
                'work_group_id' => $workGroupId,
                'student_pkl_id' => $studentPklId,
                'override_date' => $overrideDate,
                'override_type' => $data['override_type'],
                'target_work_group_id' => ($data['override_type'] === 'work') ? $targetWorkGroupId : null,
                'custom_work_hours' => $customHours,
                'reason' => $data['reason'] ?? null,
                'created_by_user_id' => $userId,
            ];

            if ($existing) {
                $existing->update($payload);

                return $existing->fresh();
            }

            return CompanyScheduleOverride::create($payload);
        });
    }

    /**
     * Simpan atau perbarui override jadwal untuk satu rentang tanggal (1 hari, 7 hari, 1 bulan, atau custom).
     * Seluruh baris dalam rentang > 1 hari ditautkan dengan batch_id UUID agar ringkas di UI dan dapat dihapus sekaligus.
     *
     * @param  array<string, mixed>  $data
     * @return array{count: int, batch_id: ?string, start_date: string, end_date: string}
     */
    public function upsertOverrideRange(Company $company, array $data, ?int $userId = null): array
    {
        $startDate = Carbon::parse($data['override_date'])->startOfDay();
        $endDate = ! empty($data['end_date'])
            ? Carbon::parse($data['end_date'])->startOfDay()
            : $startDate->copy();

        if ($endDate->lt($startDate)) {
            throw ValidationException::withMessages([
                'override_end_date' => 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.',
            ]);
        }

        $totalDays = (int) $startDate->diffInDays($endDate) + 1;
        if ($totalDays > self::MAX_OVERRIDE_RANGE_DAYS) {
            throw ValidationException::withMessages([
                'override_end_date' => 'Rentang override maksimal '.self::MAX_OVERRIDE_RANGE_DAYS.' hari.',
            ]);
        }

        $workGroupId = ! empty($data['work_group_id']) ? (int) $data['work_group_id'] : null;
        $studentPklId = ! empty($data['student_pkl_id']) ? (int) $data['student_pkl_id'] : null;
        $targetWorkGroupId = ! empty($data['target_work_group_id']) ? (int) $data['target_work_group_id'] : null;

        if ($studentPklId !== null) {
            $workGroupId = null;
        }

        $customHours = null;
        if (($data['override_type'] ?? 'off') === 'work' && ! empty($data['override_hours'])) {
            $customHours = Company::normalizeWorkHoursInput([
                'checkin_start' => $data['checkin_start'] ?? null,
                'checkin_late' => $data['checkin_late'] ?? null,
                'checkin_alfa' => $data['checkin_alfa'] ?? null,
                'checkout_start' => $data['checkout_start'] ?? null,
            ]);
        }

        $batchId = $totalDays > 1 ? (string) Str::uuid() : null;
        $startStr = $startDate->toDateString();
        $endStr = $endDate->toDateString();

        DB::transaction(function () use (
            $company,
            $startDate,
            $endDate,
            $startStr,
            $endStr,
            $batchId,
            $workGroupId,
            $studentPklId,
            $targetWorkGroupId,
            $customHours,
            $data,
            $userId
        ) {
            $existingByDate = CompanyScheduleOverride::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->whereDate('override_date', '>=', $startStr)
                ->whereDate('override_date', '<=', $endStr)
                ->where('work_group_id', $workGroupId)
                ->where('student_pkl_id', $studentPklId)
                ->get()
                ->keyBy(fn (CompanyScheduleOverride $o) => $o->override_date->toDateString());

            $cursor = $startDate->copy();
            while ($cursor->lte($endDate)) {
                $dateStr = $cursor->toDateString();
                $payload = [
                    'school_id' => $company->school_id,
                    'company_id' => $company->id,
                    'batch_id' => $batchId,
                    'work_group_id' => $workGroupId,
                    'student_pkl_id' => $studentPklId,
                    'override_date' => $dateStr,
                    'override_type' => $data['override_type'],
                    'target_work_group_id' => ($data['override_type'] === 'work') ? $targetWorkGroupId : null,
                    'custom_work_hours' => $customHours,
                    'reason' => $data['reason'] ?? null,
                    'created_by_user_id' => $userId,
                ];

                $existing = $existingByDate->get($dateStr);
                if ($existing) {
                    $existing->update($payload);
                } else {
                    CompanyScheduleOverride::create($payload);
                }

                $cursor->addDay();
            }
        });

        return [
            'count' => $totalDays,
            'batch_id' => $batchId,
            'start_date' => $startStr,
            'end_date' => $endStr,
        ];
    }

    /**
     * Hapus seluruh baris override yang berada dalam satu batch rentang tanggal milik perusahaan tertentu.
     */
    public function deleteOverrideBatch(Company $company, string $batchId): int
    {
        return CompanyScheduleOverride::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('batch_id', $batchId)
            ->delete();
    }

    /**
     * Ambil daftar override milik perusahaan yang sudah dikelompokkan per batch_id agar rentang panjang
     * tampil sebagai satu baris ringkas dan tidak terpotong oleh batas jumlah baris mentah.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getGroupedOverrides(Company $company, int $maxGroups = 100): Collection
    {
        $raw = CompanyScheduleOverride::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->with(['workGroup', 'targetWorkGroup', 'studentPkl.student.user'])
            ->orderByDesc('override_date')
            ->orderByDesc('id')
            ->limit(1500)
            ->get();

        return $raw
            ->groupBy(fn (CompanyScheduleOverride $o) => $o->batch_id ? 'batch:'.$o->batch_id : 'single:'.$o->id)
            ->map(function (Collection $items) {
                $sorted = $items->sortBy(fn (CompanyScheduleOverride $o) => $o->override_date->toDateString())->values();
                /** @var CompanyScheduleOverride $first */
                $first = $sorted->first();
                /** @var CompanyScheduleOverride $last */
                $last = $sorted->last();
                $dayCount = $sorted->count();
                $spanDays = (int) $first->override_date->copy()->startOfDay()->diffInDays($last->override_date->copy()->startOfDay()) + 1;
                $isBatch = $first->batch_id !== null && $dayCount > 1;

                return [
                    'is_batch' => $isBatch,
                    'batch_id' => $first->batch_id,
                    'override_id' => $first->id,
                    'start_date' => $first->override_date,
                    'end_date' => $last->override_date,
                    'day_count' => $dayCount,
                    'span_days' => $spanDays,
                    'is_partial' => $isBatch && $dayCount < $spanDays,
                    'override_type' => $first->override_type,
                    'target_label' => $first->target_label,
                    'reason' => $first->reason,
                    'target_work_group' => $first->targetWorkGroup,
                    'sort_key' => $last->override_date->toDateString().'-'.str_pad((string) $last->id, 10, '0', STR_PAD_LEFT),
                ];
            })
            ->sortByDesc('sort_key')
            ->values()
            ->take($maxGroups);
    }

    /**
     * @return array{is_calendar_holiday: bool, holiday_title: ?string}
     */
    protected function resolveHolidayInfo(int $schoolId, Carbon $date, string $dateString, array $context): array
    {
        if (array_key_exists('is_school_holiday', $context)) {
            return [
                'is_calendar_holiday' => (bool) $context['is_school_holiday'],
                'holiday_title' => $context['holiday_title'] ?? null,
            ];
        }

        $cacheKey = $schoolId.':'.$dateString;
        if (! array_key_exists($cacheKey, $this->holidayCache)) {
            $isHoliday = $this->holidayService->isHoliday($schoolId, $date);
            $this->holidayCache[$cacheKey] = $isHoliday
                ? SchoolHoliday::withoutGlobalScopes()
                    ->where('school_id', $schoolId)
                    ->whereDate('holiday_date', $dateString)
                    ->first()
                : null;
        }

        $holiday = $this->holidayCache[$cacheKey];

        return [
            'is_calendar_holiday' => $holiday !== null || $this->holidayService->isHoliday($schoolId, $date),
            'holiday_title' => $holiday?->title,
        ];
    }

    protected function resolveOverride(
        StudentPkl $spkl,
        string $dateString,
        ?CompanyWorkGroup $activeGroup,
        ?Collection $preloadedOverrides
    ): ?CompanyScheduleOverride {
        if ($preloadedOverrides !== null) {
            $studentOverride = $preloadedOverrides->first(
                fn (CompanyScheduleOverride $o) => (int) $o->student_pkl_id === (int) $spkl->id
            );
            if ($studentOverride) {
                return $studentOverride;
            }

            if ($activeGroup) {
                $groupOverride = $preloadedOverrides->first(
                    fn (CompanyScheduleOverride $o) => $o->student_pkl_id === null && (int) $o->work_group_id === (int) $activeGroup->id
                );
                if ($groupOverride) {
                    return $groupOverride;
                }
            }

            return $preloadedOverrides->first(
                fn (CompanyScheduleOverride $o) => $o->student_pkl_id === null && $o->work_group_id === null
            );
        }

        $overrides = CompanyScheduleOverride::withoutGlobalScopes()
            ->with('targetWorkGroup')
            ->where('company_id', $spkl->company_id)
            ->whereDate('override_date', $dateString)
            ->where(function ($q) use ($spkl, $activeGroup) {
                $q->where('student_pkl_id', $spkl->id)
                    ->orWhere(function ($sub) {
                        $sub->whereNull('student_pkl_id')->whereNull('work_group_id');
                    });

                if ($activeGroup) {
                    $q->orWhere(function ($sub) use ($activeGroup) {
                        $sub->whereNull('student_pkl_id')->where('work_group_id', $activeGroup->id);
                    });
                }
            })
            ->get();

        return $this->resolveOverride($spkl, $dateString, $activeGroup, $overrides);
    }

    protected function hasCompleteWorkHours(mixed $hours): bool
    {
        return is_array($hours) && isset($hours['checkin_start'], $hours['checkin_late'], $hours['checkout_start']);
    }

    /**
     * @return array<string, string>
     */
    protected function getSchoolDefaultHours(int $schoolId): array
    {
        if (! isset($this->schoolSettingsCache[$schoolId])) {
            $settings = SchoolSetting::allForSchool($schoolId);
            $this->schoolSettingsCache[$schoolId] = [
                'checkin_start' => $settings['checkin_start'] ?? '06:00:00',
                'checkin_late' => $settings['checkin_late'] ?? '08:00:00',
                'checkin_alfa' => $settings['checkin_alfa'] ?? '11:00:00',
                'checkout_start' => $settings['checkout_start'] ?? '16:00:00',
            ];
        }

        return $this->schoolSettingsCache[$schoolId];
    }
}
