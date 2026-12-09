<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Journal;
use App\Models\Major;
use App\Models\StudentPkl;
use Carbon\Carbon;

class AttendanceQuoteService
{
    public const EVENT_CHECKIN = 'checkin';

    public const EVENT_CHECKOUT = 'checkout';

    public const CONDITION_CHECKIN = 'checkin';

    public const CONDITION_CHECKIN_LATE = 'checkin_late';

    public const CONDITION_CHECKOUT = 'checkout';

    public const CONDITION_JOURNAL_MISSING = 'journal_missing';

    public const CONDITION_ALL_COMPLETE = 'all_complete';

    public const CONDITIONS = [
        self::CONDITION_CHECKIN,
        self::CONDITION_CHECKIN_LATE,
        self::CONDITION_CHECKOUT,
        self::CONDITION_JOURNAL_MISSING,
        self::CONDITION_ALL_COMPLETE,
    ];

    private const MAX_HISTORY = 15;

    /**
     * Cache in-memory per request agar berkas data jurusan hanya dibaca sekali.
     *
     * @var array<string, array<string, mixed>>
     */
    private array $loadedPacks = [];

    /**
     * Tentukan kunci berkas jurusan dari model Major siswa.
     * Jurusan di luar daftar aktif (termasuk DPIB atau siswa tanpa jurusan) diarahkan ke pack 'umum'.
     */
    public function resolveMajorKey(?Major $major): string
    {
        $fallback = (string) config('attendance_quotes.fallback_key', 'umum');

        if (! $major) {
            return $fallback;
        }

        $rawCode = strtoupper(trim((string) $major->code));
        $excludedCodes = array_map('strtoupper', (array) config('attendance_quotes.excluded_codes', []));

        if ($rawCode !== '' && in_array($rawCode, $excludedCodes, true)) {
            return $fallback;
        }

        $aliases = (array) config('attendance_quotes.aliases', []);
        if ($rawCode !== '' && isset($aliases[$rawCode])) {
            return (string) $aliases[$rawCode];
        }

        $rawName = mb_strtolower(trim((string) $major->name));
        if ($rawName !== '' && str_contains($rawName, 'pemodelan dan informasi bangunan')) {
            return $fallback;
        }

        $majors = (array) config('attendance_quotes.majors', []);
        foreach ($majors as $key => $meta) {
            foreach ((array) ($meta['keywords'] ?? []) as $keyword) {
                $kw = mb_strtolower(trim((string) $keyword));
                if ($kw !== '' && str_contains($rawName, $kw)) {
                    return (string) $key;
                }
            }
        }

        return $fallback;
    }

    /**
     * Muat paket data quotes untuk satu kunci jurusan secara lazy-load.
     *
     * @return array<string, mixed>
     */
    public function loadPack(string $majorKey): array
    {
        $normalizedKey = strtolower(trim($majorKey));
        if (isset($this->loadedPacks[$normalizedKey])) {
            return $this->loadedPacks[$normalizedKey];
        }

        $path = resource_path("data/attendance_quotes/{$normalizedKey}.php");
        if (! is_file($path)) {
            $fallback = (string) config('attendance_quotes.fallback_key', 'umum');
            $path = resource_path("data/attendance_quotes/{$fallback}.php");
        }

        $data = is_file($path) ? require $path : [];
        $pack = is_array($data) ? $data : [];

        $this->loadedPacks[$normalizedKey] = $pack;

        return $pack;
    }

    /**
     * Ambil daftar quotes untuk jurusan dan kondisi tertentu.
     *
     * @return array<int, string>
     */
    public function getPool(string $majorKey, string $condition): array
    {
        $pack = $this->loadPack($majorKey);
        $normalizedCondition = $this->normalizeCondition($condition);
        $pool = $pack[$normalizedCondition] ?? [];

        return is_array($pool) ? array_values($pool) : [];
    }

    /**
     * Pilih satu quote secara acak dengan menghindari indeks yang baru saja ditampilkan.
     *
     * @param  array<int, int>  $excludeIndices  Indeks 0-based yang dikecualikan.
     * @return array{index: int, total: int, quote: string}
     */
    public function pickRandom(string $majorKey, string $condition, array $excludeIndices = []): array
    {
        $pool = $this->getPool($majorKey, $condition);
        $total = count($pool);

        if ($total === 0) {
            return [
                'index' => 1,
                'total' => 0,
                'quote' => 'Presensi tercatat aman! Tetap semangat menjalani PKL hari ini.',
            ];
        }

        $allIndices = range(0, $total - 1);
        $excludeMap = array_flip(array_map('intval', $excludeIndices));
        $candidates = array_values(array_filter(
            $allIndices,
            static fn (int $idx): bool => ! isset($excludeMap[$idx])
        ));

        if ($candidates === []) {
            $candidates = $allIndices;
        }

        $pickedZeroBased = $candidates[random_int(0, count($candidates) - 1)];

        return [
            'index' => $pickedZeroBased + 1,
            'total' => $total,
            'quote' => (string) $pool[$pickedZeroBased],
        ];
    }

    /**
     * Bangun payload popup interaktif SEBELUM siswa membuka kamera presensi pulang.
     * Mengembalikan null apabila jurnal hari ini sudah terisi atau siswa tidak wajib mengisi jurnal.
     *
     * @return array<string, mixed>|null
     */
    public function buildPreCheckoutChoicePayload(
        ?Attendance $attendance,
        ?StudentPkl $spkl,
        ?string $studentName = null,
        ?bool $hasJournalOverride = null,
        ?string $targetJournalDate = null
    ): ?array {
        if (! $spkl || ! $attendance || $attendance->checkout_time || ! $attendance->isPresentForJournal()) {
            return null;
        }

        if ($hasJournalOverride !== null) {
            $hasJournal = $hasJournalOverride;
        } else {
            $dateToCheck = $targetJournalDate
                ?: ($attendance->date ? Carbon::parse($attendance->date)->toDateString() : Carbon::today()->toDateString());

            $hasJournal = Journal::where('student_pkl_id', $spkl->id)
                ->forDate($dateToCheck)
                ->exists();
        }

        if ($hasJournal) {
            return null;
        }

        $spkl->loadMissing('student.class.major');
        $majorKey = $this->resolveMajorKey($spkl->student?->class?->major);
        $pack = $this->loadPack($majorKey);

        [$picked, $alternates] = $this->pickWithoutMutatingSession($majorKey, self::CONDITION_JOURNAL_MISSING, 5);

        $firstName = trim(explode(' ', trim((string) ($studentName ?? '')))[0] ?? '');
        $greetingName = $firstName !== '' ? $firstName : 'Sobat PKL';
        $badgeName = (string) ($pack['badge_name'] ?? 'Pejuang PKL');

        return [
            'id' => sprintf('pre-checkout-%s-%d-%d', $majorKey, $attendance->id ?? 0, $picked['index']),
            'mode' => 'pre_checkout_choice',
            'event' => 'pre_checkout',
            'condition' => self::CONDITION_JOURNAL_MISSING,
            'major_key' => $majorKey,
            'major_code' => (string) ($pack['code'] ?? 'UMUM'),
            'major_label' => (string) ($pack['label'] ?? 'Program Keahlian PKL'),
            'badge' => "Sebelum Pulang · {$badgeName}",
            'index' => $picked['index'],
            'total' => $picked['total'],
            'quote' => $picked['quote'],
            'alternates' => $alternates,
            'title' => "Mau Pulang Sekarang, {$greetingName}?",
            'subtitle' => 'Sistem mengecek jurnal hari ini belum diisi nih. Mau isi jurnal dulu mumpung masih segar, atau tetap lanjut presensi pulang?',
            'status' => (string) $attendance->status,
            'is_late' => false,
            'is_all_complete' => false,
            'needs_journal_reminder' => false,
            'journal_cta_label' => 'Isi Jurnal Dulu Yuk',
            'journal_url' => route('student.journals', ['from' => 'checkout']),
            'proceed_checkout_label' => 'Tetap Lanjut Presensi Pulang',
            'proceed_checkout_url' => route('student.attendance', ['mode' => 'checkout']),
        ];
    }

    /**
     * Bangun payload popup quotes setelah presensi masuk atau pulang berhasil.
     *
     * Kondisi:
     * 1. checkin        -> Sukses presensi masuk tepat waktu.
     * 2. checkin_late   -> Sukses presensi masuk berstatus terlambat (quotes sarkas sopan).
     * 3. checkout       -> Sukses presensi pulang namun jurnal belum diisi
     *                      (disertai quote `journal_missing` di kartu pengingat jurnal).
     * 4. all_complete   -> Sukses presensi pulang dan jurnal hari itu SUDAH terisi.
     *
     * @return array<string, mixed>
     */
    public function buildPopupPayload(
        string $eventType,
        Attendance $attendance,
        StudentPkl $spkl,
        ?string $studentName = null,
        ?bool $hasJournalOverride = null
    ): array {
        $spkl->loadMissing('student.class.major');
        $major = $spkl->student?->class?->major;
        $majorKey = $this->resolveMajorKey($major);
        $pack = $this->loadPack($majorKey);

        $isCheckoutEvent = $eventType === self::EVENT_CHECKOUT;
        $isLate = ! $isCheckoutEvent && $attendance->status === 'terlambat';

        $needsJournalReminder = false;
        $isAllComplete = false;
        $primaryCondition = $isLate ? self::CONDITION_CHECKIN_LATE : self::CONDITION_CHECKIN;

        if ($isCheckoutEvent) {
            if ($attendance->isPresentForJournal()) {
                if ($hasJournalOverride !== null) {
                    $hasJournal = $hasJournalOverride;
                } else {
                    $attendanceDate = $attendance->date
                        ? Carbon::parse($attendance->date)->toDateString()
                        : Carbon::today()->toDateString();

                    $hasJournal = Journal::where('student_pkl_id', $spkl->id)
                        ->forDate($attendanceDate)
                        ->exists();
                }

                if ($hasJournal) {
                    $primaryCondition = self::CONDITION_ALL_COMPLETE;
                    $isAllComplete = true;
                } else {
                    $primaryCondition = self::CONDITION_CHECKOUT;
                    $needsJournalReminder = true;
                }
            } else {
                $primaryCondition = self::CONDITION_CHECKOUT;
            }
        }

        [$pickedPrimary, $primaryAlternates] = $this->pickWithSessionHistory($majorKey, $primaryCondition, 5);

        $journalMissingQuote = null;
        $journalMissingAlternates = [];
        if ($needsJournalReminder) {
            [$pickedMissing, $missingAlts] = $this->pickWithSessionHistory($majorKey, self::CONDITION_JOURNAL_MISSING, 5);
            $journalMissingQuote = $pickedMissing['quote'];
            $journalMissingAlternates = array_map(
                static fn (array $item): string => $item['quote'],
                $missingAlts
            );
        }

        $firstName = trim(explode(' ', trim((string) ($studentName ?? '')))[0] ?? '');
        $greetingName = $firstName !== '' ? $firstName : 'Sobat PKL';

        $badgeName = (string) ($pack['badge_name'] ?? 'Pejuang PKL');
        $majorCode = (string) ($pack['code'] ?? 'UMUM');
        $majorLabel = (string) ($pack['label'] ?? 'Program Keahlian PKL');

        $conditionBadgePrefix = match ($primaryCondition) {
            self::CONDITION_ALL_COMPLETE => 'Komplit 100%',
            self::CONDITION_CHECKOUT => 'Quotes Pulang',
            self::CONDITION_CHECKIN_LATE => 'Telat Tipis',
            default => 'Quotes Masuk',
        };

        $title = match ($primaryCondition) {
            self::CONDITION_ALL_COMPLETE => "Tuntas Paripurna, {$greetingName}!",
            self::CONDITION_CHECKOUT => "Presensi Pulang Masuk, {$greetingName}!",
            self::CONDITION_CHECKIN_LATE => "Wah, Akhirnya Sampai Juga, {$greetingName}!",
            default => "Absen Masuk Aman, {$greetingName}!",
        };

        $subtitle = match ($primaryCondition) {
            self::CONDITION_ALL_COMPLETE => 'Absen masuk, jurnal harian, dan absen pulang hari ini sudah komplit semua:',
            self::CONDITION_CHECKOUT => 'Jam kerja hari ini beres! Nih petuah receh sebelum kamu meluncur pulang:',
            self::CONDITION_CHECKIN_LATE => 'Presensi masuk tercatat terlambat. Nih sambutan hangat penuh sindiran sopan buat kamu:',
            default => 'Presensi tepat waktu tercatat! Nih quote receh edisi jurusanmu biar makin melek:',
        };

        $ctaGroup = $isAllComplete
            ? 'all_complete'
            : ($isCheckoutEvent ? 'checkout' : ($isLate ? 'checkin_late' : 'checkin'));
        $ctaPool = (array) config("attendance_quotes.cta_labels.{$ctaGroup}", []);
        $defaultCta = $ctaPool !== []
            ? (string) $ctaPool[random_int(0, count($ctaPool) - 1)]
            : 'Siap, Lanjut!';

        return [
            'id' => sprintf('%s-%s-%d-%d', $majorKey, $primaryCondition, $attendance->id ?? 0, $pickedPrimary['index']),
            'mode' => 'post_attendance',
            'event' => $isCheckoutEvent ? self::EVENT_CHECKOUT : self::EVENT_CHECKIN,
            'condition' => $primaryCondition,
            'major_key' => $majorKey,
            'major_code' => $majorCode,
            'major_label' => $majorLabel,
            'badge' => "{$conditionBadgePrefix} · {$badgeName}",
            'index' => $pickedPrimary['index'],
            'total' => $pickedPrimary['total'],
            'quote' => $pickedPrimary['quote'],
            'alternates' => $primaryAlternates,
            'title' => $title,
            'subtitle' => $subtitle,
            'cta_label' => $needsJournalReminder ? 'Nanti Dulu, Tutup' : $defaultCta,
            'status' => (string) $attendance->status,
            'is_late' => $isLate,
            'is_all_complete' => $isAllComplete,
            'needs_journal_reminder' => $needsJournalReminder,
            'journal_reminder_title' => 'Jangan Lupa Jurnal Hari Ini Belum Diisi!',
            'journal_reminder_quote' => $journalMissingQuote,
            'journal_reminder_alternates' => $journalMissingAlternates,
            'journal_cta_label' => 'Isi Jurnal Sekarang',
            'journal_url' => route('student.journals'),
        ];
    }

    /**
     * Ambil satu quote utama + daftar quote alternatif tanpa mengubah session pada request GET.
     *
     * @return array{0: array{index: int, total: int, quote: string}, 1: array<int, array{index: int, quote: string}>}
     */
    private function pickWithoutMutatingSession(string $majorKey, string $condition, int $alternateCount = 5): array
    {
        $historyKey = "attendance_quote_history.{$majorKey}.{$condition}";
        $recentZeroBased = [];

        if (app()->bound('session') && session()->isStarted()) {
            $stored = session()->get($historyKey, []);
            if (is_array($stored)) {
                $recentZeroBased = array_values(array_map('intval', $stored));
            }
        }

        $picked = $this->pickRandom($majorKey, $condition, $recentZeroBased);
        $alternates = [];
        $usedIndices = [$picked['index'] - 1];
        $safeAltCount = min($alternateCount, max(0, $picked['total'] - 1));

        for ($i = 0; $i < $safeAltCount; $i++) {
            $alt = $this->pickRandom($majorKey, $condition, array_merge($recentZeroBased, $usedIndices));
            $usedIndices[] = $alt['index'] - 1;
            $alternates[] = [
                'index' => $alt['index'],
                'quote' => $alt['quote'],
            ];
        }

        return [$picked, $alternates];
    }

    /**
     * Ambil satu quote utama + daftar quote alternatif sambil mencatat riwayat sesi.
     *
     * @return array{0: array{index: int, total: int, quote: string}, 1: array<int, array{index: int, quote: string}>}
     */
    private function pickWithSessionHistory(string $majorKey, string $condition, int $alternateCount = 5): array
    {
        [$picked, $alternates] = $this->pickWithoutMutatingSession($majorKey, $condition, $alternateCount);

        if (app()->bound('session') && session()->isStarted() && $picked['total'] > 0) {
            $historyKey = "attendance_quote_history.{$majorKey}.{$condition}";
            $stored = session()->get($historyKey, []);
            $recentZeroBased = is_array($stored) ? array_values(array_map('intval', $stored)) : [];
            $updatedHistory = array_slice(
                array_merge($recentZeroBased, [$picked['index'] - 1]),
                -min(self::MAX_HISTORY, max(1, $picked['total'] - 1))
            );
            session()->put($historyKey, $updatedHistory);
        }

        return [$picked, $alternates];
    }

    private function normalizeCondition(string $condition): string
    {
        return in_array($condition, self::CONDITIONS, true)
            ? $condition
            : self::CONDITION_CHECKIN;
    }
}
