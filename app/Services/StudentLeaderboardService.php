<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Journal;
use App\Models\StudentPkl;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class StudentLeaderboardService
{
    public const POINTS_ON_TIME = 10;
    public const POINTS_LATE = 5;
    public const POINTS_CHECKOUT = 5;
    public const POINTS_JOURNAL = 10;
    public const POINTS_JOURNAL_APPROVED = 3;

    /**
     * Ambil status presensi masuk, presensi pulang, dan jurnal hari ini
     * untuk seluruh siswa aktif pada perusahaan (DU/DI) yang sama.
     *
     * @return array{peers: Collection, summary: array<string, int>, date: string}
     */
    public function getCompanyPeersTodayStatus(StudentPkl $currentSpkl, ?Carbon $date = null): array
    {
        $targetDate = ($date ?? Carbon::today())->toDateString();

        $peerSpkls = StudentPkl::where('school_id', $currentSpkl->school_id)
            ->where('company_id', $currentSpkl->company_id)
            ->where(function ($q) use ($currentSpkl) {
                $q->where('status', 'active')
                    ->orWhere('id', $currentSpkl->id);
            })
            ->with(['student.user:id,name', 'student.class:id,name'])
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

        $checkedInCount = 0;
        $checkedOutCount = 0;
        $journalFilledCount = 0;
        $nonWorkingCount = 0;

        $peers = $peerSpkls->map(function (StudentPkl $spkl) use (
            $currentSpkl,
            $todayAttendances,
            $todayJournals,
            &$checkedInCount,
            &$checkedOutCount,
            &$journalFilledCount,
            &$nonWorkingCount
        ) {
            /** @var Attendance|null $att */
            $att = $todayAttendances->get($spkl->id);
            /** @var Journal|null $journal */
            $journal = $todayJournals->get($spkl->id);

            $isNonWorking = $att && $att->isNonWorkingStatus();
            $hasCheckin = $att && $att->isPresentForJournal() && !empty($att->checkin_time);
            $hasCheckout = $hasCheckin && !empty($att->checkout_time);
            $hasJournal = $journal !== null;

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
            $initials = collect(explode(' ', trim($name)))
                ->filter()
                ->take(2)
                ->map(fn ($w) => strtoupper(mb_substr($w, 0, 1)))
                ->implode('') ?: 'SW';

            $journalStatusLabel = match ($journal?->status) {
                'approved' => 'Disetujui',
                'review_guru', 'submitted', 'pending' => 'Menunggu',
                'revision', 'rejected' => 'Revisi',
                'draft' => 'Draft',
                default => $hasJournal ? ucfirst((string) $journal->status) : null,
            };

            $needsCheckinReminder = !$isNonWorking && !$hasCheckin;
            $needsCheckoutReminder = $hasCheckin && !$hasCheckout;
            $needsJournalReminder = !$isNonWorking && !$hasJournal;

            return (object) [
                'student_pkl_id' => (int) $spkl->id,
                'is_me' => (int) $spkl->id === (int) $currentSpkl->id,
                'name' => $name,
                'initials' => $initials,
                'class_name' => $spkl->student?->class?->name ?? '-',
                'attendance_status' => $att?->status,
                'is_non_working' => $isNonWorking,
                'has_checkin' => $hasCheckin,
                'checkin_time' => $hasCheckin ? Carbon::parse($att->checkin_time)->format('H.i') : null,
                'is_late' => $att?->status === 'terlambat',
                'has_checkout' => $hasCheckout,
                'checkout_time' => $hasCheckout ? Carbon::parse($att->checkout_time)->format('H.i') : null,
                'has_journal' => $hasJournal,
                'journal_status' => $journal?->status,
                'journal_status_label' => $journalStatusLabel,
                'needs_checkin_reminder' => $needsCheckinReminder,
                'needs_checkout_reminder' => $needsCheckoutReminder,
                'needs_journal_reminder' => $needsJournalReminder,
                'completed_steps' => ($hasCheckin ? 1 : 0) + ($hasCheckout ? 1 : 0) + ($hasJournal ? 1 : 0),
            ];
        })->sortBy(function ($peer) {
            // Prioritaskan urutan: siswa sendiri paling atas, lalu yang paling lengkap, lalu alfabetis
            return [
                $peer->is_me ? 0 : 1,
                -$peer->completed_steps,
                strtolower($peer->name),
            ];
        })->values();

        $totalPeers = $peers->count();
        $activeWorkCount = max(0, $totalPeers - $nonWorkingCount);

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
            ],
            'date' => $targetDate,
        ];
    }

    /**
     * Hitung papan peringkat (leaderboard) kedisiplinan siswa PKL menggunakan query agregasi batch.
     *
     * @param string $scope  'company' (satu perusahaan) | 'school' (satu sekolah)
     * @param string $period 'month' (bulan ini) | 'all' (seluruh periode PKL)
     * @return array{entries: Collection, top_three: Collection, my_entry: object|null, next_entry: object|null, total_participants: int, period_label: string}
     */
    public function getLeaderboard(StudentPkl $currentSpkl, string $scope = 'company', string $period = 'month', int $limit = 30): array
    {
        $scope = $scope === 'school' ? 'school' : 'company';
        $period = $period === 'all' ? 'all' : 'month';

        $sinceDate = $period === 'month'
            ? Carbon::today()->startOfMonth()->toDateString()
            : null;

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
            return [
                'entries' => collect(),
                'top_three' => collect(),
                'my_entry' => null,
                'next_entry' => null,
                'total_participants' => 0,
                'period_label' => $period === 'month' ? Carbon::today()->isoFormat('MMMM Y') : 'Seluruh Periode',
            ];
        }

        $attendanceAgg = Attendance::whereIn('student_pkl_id', $spklIds)
            ->when($sinceDate, fn ($q) => $q->whereDate('date', '>=', $sinceDate))
            ->selectRaw("
                student_pkl_id,
                SUM(CASE WHEN status IN ('hadir', 'dinas_luar', 'luar_kantor') THEN 1 ELSE 0 END) as on_time_days,
                SUM(CASE WHEN status = 'terlambat' THEN 1 ELSE 0 END) as late_days,
                SUM(CASE WHEN status IN ('hadir', 'terlambat', 'dinas_luar', 'luar_kantor') AND checkout_time IS NOT NULL THEN 1 ELSE 0 END) as checkout_days
            ")
            ->groupBy('student_pkl_id')
            ->get()
            ->keyBy('student_pkl_id');

        $journalAgg = Journal::whereIn('student_pkl_id', $spklIds)
            ->when($sinceDate, fn ($q) => $q->whereDate('date', '>=', $sinceDate))
            ->selectRaw("
                student_pkl_id,
                SUM(CASE WHEN status != 'rejected' THEN 1 ELSE 0 END) as journal_days,
                SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_journals
            ")
            ->groupBy('student_pkl_id')
            ->get()
            ->keyBy('student_pkl_id');

        $scored = $candidates->map(function (StudentPkl $spkl) use ($currentSpkl, $attendanceAgg, $journalAgg) {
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
            $initials = collect(explode(' ', trim($name)))
                ->filter()
                ->take(2)
                ->map(fn ($w) => strtoupper(mb_substr($w, 0, 1)))
                ->implode('') ?: 'SW';

            return (object) [
                'student_pkl_id' => (int) $spkl->id,
                'is_me' => (int) $spkl->id === (int) $currentSpkl->id,
                'name' => $name,
                'initials' => $initials,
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

        // Assign 1-based ranking
        $ranked = $scored->map(function ($entry, $index) {
            $entry->rank = $index + 1;

            return $entry;
        });

        $myIndex = $ranked->search(fn ($e) => $e->is_me);
        $myEntry = $myIndex !== false ? $ranked->get($myIndex) : null;
        $nextEntry = ($myIndex !== false && $myIndex > 0) ? $ranked->get($myIndex - 1) : null;

        return [
            'entries' => $ranked->take($limit)->values(),
            'top_three' => $ranked->take(3)->values(),
            'my_entry' => $myEntry,
            'next_entry' => $nextEntry,
            'total_participants' => $ranked->count(),
            'period_label' => $period === 'month' ? Carbon::today()->isoFormat('MMMM Y') : 'Seluruh Periode',
        ];
    }

    /**
     * Ringkasan ringan untuk teaser card di Beranda Siswa (1 perusahaan hari ini).
     *
     * @return array{total: int, checked_in: int, checked_out: int, journal_filled: int, my_rank: int|null}|null
     */
    public function getHomeTeaser(?StudentPkl $currentSpkl): ?array
    {
        if (!$currentSpkl || !$currentSpkl->company_id) {
            return null;
        }

        $todayStatus = $this->getCompanyPeersTodayStatus($currentSpkl);
        $board = $this->getLeaderboard($currentSpkl, 'company', 'month', 100);

        return [
            'total' => $todayStatus['summary']['total'],
            'checked_in' => $todayStatus['summary']['checked_in'],
            'checked_out' => $todayStatus['summary']['checked_out'],
            'journal_filled' => $todayStatus['summary']['journal_filled'],
            'my_rank' => $board['my_entry']?->rank,
            'my_points' => $board['my_entry']?->points ?? 0,
        ];
    }
}
