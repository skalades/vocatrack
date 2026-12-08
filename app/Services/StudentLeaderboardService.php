<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Journal;
use App\Models\StudentPkl;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class StudentLeaderboardService
{
    public const POINTS_ON_TIME = 10;

    public const POINTS_LATE = 5;

    public const POINTS_CHECKOUT = 5;

    public const POINTS_JOURNAL = 10;

    public const POINTS_JOURNAL_APPROVED = 3;

    /** Status jurnal yang sah dihitung sebagai jurnal terisi pada leaderboard & tracker harian. */
    public const COUNTED_JOURNAL_STATUSES = ['submitted', 'review_guru', 'approved'];

    /**
     * Ambil status presensi masuk, presensi pulang, dan jurnal hari ini
     * untuk seluruh siswa aktif pada perusahaan (DU/DI) yang sama.
     * Memperhitungkan hari libur sekolah, jadwal kerja/shift perusahaan, dan rentang aktif PKL.
     *
     * @return array{peers: Collection, summary: array<string, mixed>, date: string}
     */
    public function getCompanyPeersTodayStatus(StudentPkl $currentSpkl, ?Carbon $date = null): array
    {
        $targetCarbon = ($date ?? Carbon::today())->copy()->startOfDay();
        $targetDate = $targetCarbon->toDateString();

        if (! $currentSpkl->company_id) {
            return [
                'peers' => collect(),
                'summary' => [
                    'total' => 0,
                    'active_work' => 0,
                    'checked_in' => 0,
                    'checked_out' => 0,
                    'journal_filled' => 0,
                    'missing_checkin' => 0,
                    'missing_checkout' => 0,
                    'missing_journal' => 0,
                    'is_company_day_off' => false,
                    'company_day_off_reason' => null,
                ],
                'date' => $targetDate,
            ];
        }

        $peerSpkls = StudentPkl::where('school_id', $currentSpkl->school_id)
            ->where('company_id', $currentSpkl->company_id)
            ->where(function ($q) use ($currentSpkl) {
                $q->where('status', 'active')
                    ->orWhere('id', $currentSpkl->id);
            })
            ->with(['school', 'student.user:id,name', 'student.class:id,name', 'company', 'pklPeriod'])
            ->get();

        $spklIds = $peerSpkls->pluck('id');

        $todayAttendances = $spklIds->isNotEmpty()
            ? Attendance::whereIn('student_pkl_id', $spklIds)
                ->forDate($targetDate)
                ->get()
                ->keyBy('student_pkl_id')
            : collect();

        $todayJournals = $spklIds->isNotEmpty()
            ? Journal::whereIn('student_pkl_id', $spklIds)
                ->forDate($targetDate)
                ->get()
                ->keyBy('student_pkl_id')
            : collect();

        // Preload jadwal kerja/shift/override/hari libur secara batch (bebas N+1)
        $scheduleService = app(StudentScheduleService::class);
        $schedulePreload = $scheduleService->preloadForPlacements($peerSpkls, $targetCarbon);

        $checkedInCount = 0;
        $checkedOutCount = 0;
        $journalFilledCount = 0;
        $nonWorkingCount = 0;
        $dayOffCount = 0;
        $firstDayOffReason = null;

        $peers = $peerSpkls->map(function (StudentPkl $spkl) use (
            $currentSpkl,
            $targetCarbon,
            $todayAttendances,
            $todayJournals,
            $scheduleService,
            $schedulePreload,
            &$checkedInCount,
            &$checkedOutCount,
            &$journalFilledCount,
            &$nonWorkingCount,
            &$dayOffCount,
            &$firstDayOffReason
        ) {
            /** @var Attendance|null $att */
            $att = $todayAttendances->get($spkl->id);
            /** @var Journal|null $journal */
            $journal = $todayJournals->get($spkl->id);

            $isPklOpen = $spkl->isAttendanceOpenForDate($targetCarbon);
            $daySchedule = $scheduleService->resolveDaySchedule($spkl, $targetCarbon, [
                'assignments' => $schedulePreload['assignments_by_spkl']->get($spkl->id, collect()),
                'overrides' => $schedulePreload['overrides_by_company']->get($spkl->company_id, collect()),
            ]);

            $isScheduledWorkDay = $isPklOpen && (bool) ($daySchedule['is_work_day'] ?? true);
            $dayOffReason = ! $isPklOpen
                ? 'PKL belum/tidak aktif hari ini'
                : ($daySchedule['holiday_title'] ?? $daySchedule['schedule_reason'] ?? 'Hari Libur');

            $isNonWorking = $att && $att->isNonWorkingStatus();
            // Override admin dapat menandai hadir tanpa jam masuk -> tetap dianggap sudah presensi masuk
            $hasCheckin = $att && $att->isPresentForJournal();
            $hasCheckout = $hasCheckin && ! empty($att->checkout_time);

            $hasJournal = $journal !== null && in_array($journal->status, self::COUNTED_JOURNAL_STATUSES, true);
            $hasIncompleteJournal = $journal !== null && ! $hasJournal && $journal->status !== 'rejected';
            $isDayOff = ! $isScheduledWorkDay && ! $hasCheckin && ! $isNonWorking;

            if ($isDayOff) {
                $dayOffCount++;
                if ($firstDayOffReason === null) {
                    $firstDayOffReason = $dayOffReason;
                }
            }
            if ($isNonWorking) {
                $nonWorkingCount++;
            }
            if ($hasCheckin) {
                $checkedInCount++;
            }
            if ($hasCheckout) {
                $checkedOutCount++;
            }
            if ($hasJournal) {
                $journalFilledCount++;
            }

            $name = $spkl->student?->user?->name ?? 'Siswa PKL';
            $initials = $this->extractInitials($name);

            $journalStatusLabel = match ($journal?->status) {
                'approved' => 'Disetujui',
                'review_guru', 'submitted', 'pending' => 'Menunggu',
                'revision' => 'Revisi',
                'rejected' => 'Ditolak',
                'draft' => 'Draft',
                default => $journal ? ucfirst((string) $journal->status) : null,
            };

            $needsCheckinReminder = ! $isDayOff && ! $isNonWorking && ! $hasCheckin;
            $needsCheckoutReminder = $hasCheckin && ! $hasCheckout;
            $needsJournalReminder = ! $isDayOff && ! $isNonWorking && ! $hasJournal;

            return (object) [
                'student_pkl_id' => (int) $spkl->id,
                'is_me' => (int) $spkl->id === (int) $currentSpkl->id,
                'name' => $name,
                'initials' => $initials,
                'class_name' => $spkl->student?->class?->name ?? '-',
                'attendance_status' => $att?->status,
                'is_non_working' => $isNonWorking,
                'is_day_off' => $isDayOff,
                'day_off_reason' => $isDayOff ? $dayOffReason : null,
                'has_checkin' => $hasCheckin,
                'checkin_time' => $hasCheckin
                    ? (! empty($att->checkin_time) ? Carbon::parse($att->checkin_time)->format('H.i') : 'Hadir')
                    : null,
                'is_late' => $att?->status === 'terlambat',
                'has_checkout' => $hasCheckout,
                'checkout_time' => $hasCheckout ? Carbon::parse($att->checkout_time)->format('H.i') : null,
                'has_journal' => $hasJournal,
                'has_incomplete_journal' => $hasIncompleteJournal,
                'journal_status' => $journal?->status,
                'journal_status_label' => $journalStatusLabel,
                'needs_checkin_reminder' => $needsCheckinReminder,
                'needs_checkout_reminder' => $needsCheckoutReminder,
                'needs_journal_reminder' => $needsJournalReminder,
                'completed_steps' => ($hasCheckin ? 1 : 0) + ($hasCheckout ? 1 : 0) + ($hasJournal ? 1 : 0),
            ];
        })->sortBy(function ($peer) {
            return [
                $peer->is_me ? 0 : 1,
                -$peer->completed_steps,
                strtolower($peer->name),
            ];
        })->values();

        $totalPeers = $peers->count();
        $activeWorkCount = max(0, $totalPeers - $nonWorkingCount - $dayOffCount);
        $isCompanyDayOff = $totalPeers > 0 && $dayOffCount === $totalPeers;

        return [
            'peers' => $peers,
            'summary' => [
                'total' => $totalPeers,
                'active_work' => $activeWorkCount,
                'checked_in' => $checkedInCount,
                'checked_out' => $checkedOutCount,
                'journal_filled' => $journalFilledCount,
                'missing_checkin' => $peers->where('needs_checkin_reminder', true)->count(),
                'missing_checkout' => $peers->where('needs_checkout_reminder', true)->count(),
                'missing_journal' => $peers->where('needs_journal_reminder', true)->count(),
                'is_company_day_off' => $isCompanyDayOff,
                'company_day_off_reason' => $isCompanyDayOff ? $firstDayOffReason : null,
            ],
            'date' => $targetDate,
        ];
    }

    /**
     * Hitung papan peringkat (leaderboard) kedisiplinan siswa PKL menggunakan query agregasi batch sargable.
     *
     * @param  string  $scope  'company' (satu perusahaan) | 'school' (satu sekolah)
     * @param  string  $period  'month' (bulan ini) | 'all' (seluruh periode PKL)
     * @return array{entries: Collection, top_three: Collection, my_entry: object|null, next_entry: object|null, total_participants: int, period_label: string, has_any_points: bool}
     */
    public function getLeaderboard(StudentPkl $currentSpkl, string $scope = 'company', string $period = 'month', int $limit = 30): array
    {
        $scope = $scope === 'school' ? 'school' : 'company';
        $period = $period === 'all' ? 'all' : 'month';
        $today = Carbon::today();
        $periodLabel = $period === 'month' ? $today->isoFormat('MMMM Y') : 'Seluruh Periode';

        if ($scope === 'company' && ! $currentSpkl->company_id) {
            return [
                'entries' => collect(),
                'top_three' => collect(),
                'my_entry' => null,
                'next_entry' => null,
                'total_participants' => 0,
                'period_label' => $periodLabel,
                'has_any_points' => false,
            ];
        }

        $computeRanked = function () use ($currentSpkl, $scope, $period, $today): Collection {
            $untilDate = $today->toDateString();
            $sinceDate = $period === 'month' ? $today->copy()->startOfMonth()->toDateString() : null;

            $spklQuery = StudentPkl::where('school_id', $currentSpkl->school_id)
                ->where(function ($q) use ($currentSpkl) {
                    $q->where('status', 'active')
                        ->orWhere('id', $currentSpkl->id);
                })
                ->with(['student.user:id,name', 'student.class:id,name', 'company:id,name']);

            if ($scope === 'company') {
                $spklQuery->where('company_id', $currentSpkl->company_id);
            }

            $candidates = $spklQuery->get();
            $spklIds = $candidates->pluck('id');

            if ($spklIds->isEmpty()) {
                return collect();
            }

            [$attendanceAgg, $journalAgg] = $this->aggregateMetrics($spklIds, $sinceDate, $untilDate);

            $scored = $candidates->map(function (StudentPkl $spkl) use ($attendanceAgg, $journalAgg) {
                $att = $attendanceAgg->get($spkl->id);
                $jrn = $journalAgg->get($spkl->id);

                $onTimeDays = (int) ($att->on_time_days ?? 0);
                $lateDays = (int) ($att->late_days ?? 0);
                $checkoutDays = (int) ($att->checkout_days ?? 0);
                $journalDays = (int) ($jrn->journal_days ?? 0);
                $approvedJournals = (int) ($jrn->approved_journals ?? 0);

                $points = ($onTimeDays * self::POINTS_ON_TIME)
                    + ($lateDays * self::POINTS_LATE)
                    + ($checkoutDays * self::POINTS_CHECKOUT)
                    + ($journalDays * self::POINTS_JOURNAL)
                    + ($approvedJournals * self::POINTS_JOURNAL_APPROVED);

                $name = $spkl->student?->user?->name ?? 'Siswa PKL';

                return (object) [
                    'student_pkl_id' => (int) $spkl->id,
                    'is_me' => false,
                    'name' => $name,
                    'initials' => $this->extractInitials($name),
                    'class_name' => $spkl->student?->class?->name ?? '-',
                    'company_name' => $spkl->company?->name ?? '-',
                    'on_time_days' => $onTimeDays,
                    'late_days' => $lateDays,
                    'present_days' => $onTimeDays + $lateDays,
                    'checkout_days' => $checkoutDays,
                    'journal_days' => $journalDays,
                    'approved_journals' => $approvedJournals,
                    'points' => $points,
                    'rank' => 0,
                ];
            })->sort(function ($a, $b) {
                return [$b->points, $b->on_time_days, $b->journal_days, $b->checkout_days, strtolower($a->name)]
                    <=> [$a->points, $a->on_time_days, $a->journal_days, $a->checkout_days, strtolower($b->name)];
            })->values();

            // Standard Competition Ranking (1, 2, 2, 4) untuk poin yang sama persis
            $prevPoints = null;
            $prevRank = 0;

            return $scored->map(function ($entry, $index) use (&$prevPoints, &$prevRank) {
                if ($prevPoints !== null && $entry->points === $prevPoints) {
                    $entry->rank = $prevRank;
                } else {
                    $entry->rank = $index + 1;
                    $prevRank = $entry->rank;
                    $prevPoints = $entry->points;
                }

                return $entry;
            });
        };

        // Cache singkat (2 menit) di produksi/staging untuk menahan lonjakan jam absen pagi; bypass di unit test
        if (! app()->runningUnitTests()) {
            $cacheKey = sprintf(
                'vokatrack:leaderboard:s%d:%s:%s:%s:%s',
                $currentSpkl->school_id,
                $scope,
                $scope === 'company' ? (int) $currentSpkl->company_id : 'all',
                $period,
                $today->toDateString()
            );
            $rankedBase = Cache::remember($cacheKey, 120, $computeRanked);
        } else {
            $rankedBase = $computeRanked();
        }

        // Clone ringan agar flag is_me spesifik terhadap pengguna saat ini tanpa mencemari cache bersama
        $ranked = $rankedBase->map(function ($entry) use ($currentSpkl) {
            $copy = clone $entry;
            $copy->is_me = (int) $copy->student_pkl_id === (int) $currentSpkl->id;

            return $copy;
        });

        $myIndex = $ranked->search(fn ($e) => $e->is_me);
        $myEntry = $myIndex !== false ? $ranked->get($myIndex) : null;

        // Cari peserta terdekat yang poinnya benar-benar lebih tinggi agar teks selisih poin akurat
        $nextEntry = null;
        if ($myEntry !== null && $myIndex !== false && $myIndex > 0) {
            for ($i = $myIndex - 1; $i >= 0; $i--) {
                $candidate = $ranked->get($i);
                if ($candidate && $candidate->points > $myEntry->points) {
                    $nextEntry = $candidate;
                    break;
                }
            }
        }

        $hasAnyPoints = $ranked->isNotEmpty() && ($ranked->first()->points ?? 0) > 0;

        return [
            'entries' => $ranked->take($limit)->values(),
            'top_three' => $ranked->take(3)->values(),
            'my_entry' => $myEntry,
            'next_entry' => $nextEntry,
            'total_participants' => $ranked->count(),
            'period_label' => $periodLabel,
            'has_any_points' => $hasAnyPoints,
        ];
    }

    /**
     * Ringkasan ringan untuk teaser card di Beranda Siswa (tanpa double query StudentPkl & tanpa eager-load berlebih).
     *
     * @return array{total: int, checked_in: int, checked_out: int, journal_filled: int, my_rank: int|null, my_points: int, is_company_day_off: bool}|null
     */
    public function getHomeTeaser(?StudentPkl $currentSpkl): ?array
    {
        if (! $currentSpkl || ! $currentSpkl->company_id) {
            return null;
        }

        $todayStatus = $this->getCompanyPeersTodayStatus($currentSpkl);
        $spklIds = $todayStatus['peers']->pluck('student_pkl_id')->values();

        $myRank = null;
        $myPoints = 0;

        if ($spklIds->isNotEmpty()) {
            $today = Carbon::today();
            $sinceDate = $today->copy()->startOfMonth()->toDateString();
            $untilDate = $today->toDateString();

            $computeMyRank = function () use ($spklIds, $sinceDate, $untilDate, $currentSpkl): array {
                [$attendanceAgg, $journalAgg] = $this->aggregateMetrics($spklIds, $sinceDate, $untilDate);

                $pointsBySpkl = [];
                foreach ($spklIds as $id) {
                    $att = $attendanceAgg->get($id);
                    $jrn = $journalAgg->get($id);
                    $pointsBySpkl[(int) $id] = ((int) ($att->on_time_days ?? 0) * self::POINTS_ON_TIME)
                        + ((int) ($att->late_days ?? 0) * self::POINTS_LATE)
                        + ((int) ($att->checkout_days ?? 0) * self::POINTS_CHECKOUT)
                        + ((int) ($jrn->journal_days ?? 0) * self::POINTS_JOURNAL)
                        + ((int) ($jrn->approved_journals ?? 0) * self::POINTS_JOURNAL_APPROVED);
                }

                $targetPoints = $pointsBySpkl[(int) $currentSpkl->id] ?? 0;
                $strictlyHigher = 0;
                foreach ($pointsBySpkl as $pts) {
                    if ($pts > $targetPoints) {
                        $strictlyHigher++;
                    }
                }

                return [$strictlyHigher + 1, $targetPoints];
            };

            if (! app()->runningUnitTests()) {
                $cacheKey = sprintf(
                    'vokatrack:lb_teaser:s%d:c%d:p%d:%s',
                    $currentSpkl->school_id,
                    (int) $currentSpkl->company_id,
                    (int) $currentSpkl->id,
                    $today->toDateString()
                );
                [$myRank, $myPoints] = Cache::remember($cacheKey, 90, $computeMyRank);
            } else {
                [$myRank, $myPoints] = $computeMyRank();
            }
        }

        return [
            'total' => $todayStatus['summary']['total'],
            'checked_in' => $todayStatus['summary']['checked_in'],
            'checked_out' => $todayStatus['summary']['checked_out'],
            'journal_filled' => $todayStatus['summary']['journal_filled'],
            'my_rank' => $myRank,
            'my_points' => $myPoints,
            'is_company_day_off' => (bool) ($todayStatus['summary']['is_company_day_off'] ?? false),
        ];
    }

    /**
     * Agregasi batch presensi & jurnal sargable untuk daftar student_pkl_id.
     *
     * @return array{0: Collection, 1: Collection}
     */
    protected function aggregateMetrics(Collection $spklIds, ?string $sinceDate, string $untilDate): array
    {
        $attendanceQuery = Attendance::whereIn('student_pkl_id', $spklIds);
        $this->applyDateRange($attendanceQuery, $sinceDate, $untilDate);

        $attendanceAgg = $attendanceQuery
            ->selectRaw("
                student_pkl_id,
                SUM(CASE WHEN status IN ('hadir', 'dinas_luar', 'luar_kantor') THEN 1 ELSE 0 END) as on_time_days,
                SUM(CASE WHEN status = 'terlambat' THEN 1 ELSE 0 END) as late_days,
                SUM(CASE WHEN status IN ('hadir', 'terlambat', 'dinas_luar', 'luar_kantor') AND checkout_time IS NOT NULL THEN 1 ELSE 0 END) as checkout_days
            ")
            ->groupBy('student_pkl_id')
            ->get()
            ->keyBy('student_pkl_id');

        $journalQuery = Journal::whereIn('student_pkl_id', $spklIds);
        $this->applyDateRange($journalQuery, $sinceDate, $untilDate);

        $journalAgg = $journalQuery
            ->selectRaw("
                student_pkl_id,
                SUM(CASE WHEN status IN ('submitted', 'review_guru', 'approved') THEN 1 ELSE 0 END) as journal_days,
                SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_journals
            ")
            ->groupBy('student_pkl_id')
            ->get()
            ->keyBy('student_pkl_id');

        return [$attendanceAgg, $journalAgg];
    }

    /**
     * Terapkan rentang tanggal sargable di MySQL/PostgreSQL sekaligus kompatibel dengan SQLite testing.
     */
    protected function applyDateRange(Builder $query, ?string $sinceDate, string $untilDate): void
    {
        $isSqlite = DB::getDriverName() === 'sqlite';

        if ($sinceDate) {
            if ($isSqlite) {
                $query->whereDate('date', '>=', $sinceDate);
            } else {
                $query->where('date', '>=', $sinceDate);
            }
        }

        if ($isSqlite) {
            $query->whereDate('date', '<=', $untilDate);
        } else {
            $query->where('date', '<=', $untilDate);
        }
    }

    protected function extractInitials(string $name): string
    {
        return collect(explode(' ', trim($name)))
            ->filter()
            ->take(2)
            ->map(fn ($w) => strtoupper(mb_substr($w, 0, 1)))
            ->implode('') ?: 'SW';
    }
}
