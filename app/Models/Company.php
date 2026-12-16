<?php

namespace App\Models;

use App\Services\CompanyLogoService;
use App\Traits\BelongsToSchool;
use App\Traits\HasMajorFilterScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

class Company extends Model
{
    use BelongsToSchool, HasFactory, HasMajorFilterScope;

    protected $fillable = [
        'school_id',
        'created_by_user_id',
        'name',
        'address',
        'contact_person',
        'phone',
        'logo_path',
        'gps_enabled',
        'latitude',
        'longitude',
        'radius_meters',
        'override_hours',
        'flexible_shift_enabled',
        'flexible_skip_auto_alfa',
        'custom_work_hours',
        'work_days',
        'custom_work_days',
        'default_start_date',
        'default_end_date',
        'requires_industry_approval',
        'is_pkl_started',
    ];

    protected $attributes = [
        'is_pkl_started' => false,
        'requires_industry_approval' => true,
        'flexible_shift_enabled' => false,
        'flexible_skip_auto_alfa' => false,
    ];

    protected $casts = [
        'default_start_date' => 'date',
        'default_end_date' => 'date',
        'requires_industry_approval' => 'boolean',
        'is_pkl_started' => 'boolean',
        'gps_enabled' => 'boolean',
        'override_hours' => 'boolean',
        'flexible_shift_enabled' => 'boolean',
        'flexible_skip_auto_alfa' => 'boolean',
        'custom_work_hours' => 'array',
        'custom_work_days' => 'array',
        'latitude' => 'float',
        'longitude' => 'float',
        'radius_meters' => 'integer',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function supervisors(): HasMany
    {
        return $this->hasMany(Supervisor::class);
    }

    public function studentPkls(): HasMany
    {
        return $this->hasMany(StudentPkl::class);
    }

    public function majors(): BelongsToMany
    {
        return $this->belongsToMany(Major::class, 'company_major')->withTimestamps();
    }

    public function workGroups(): HasMany
    {
        return $this->hasMany(CompanyWorkGroup::class)->orderBy('name');
    }

    public function scheduleOverrides(): HasMany
    {
        return $this->hasMany(CompanyScheduleOverride::class)->orderBy('override_date', 'desc');
    }

    public const DAY_NAMES_SHORT = [
        1 => 'Sen',
        2 => 'Sel',
        3 => 'Rab',
        4 => 'Kam',
        5 => 'Jum',
        6 => 'Sab',
        7 => 'Min',
    ];

    public const DAY_NAMES_FULL = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];

    /**
     * Normalisasi daftar hari ISO-8601 (1=Senin .. 7=Minggu) menjadi array unik terurut.
     *
     * @param  array<int, mixed>  $rawDays
     * @return array<int, int>
     */
    public static function normalizeIsoWeekdays(array $rawDays): array
    {
        $days = array_map('intval', $rawDays);
        $days = array_values(array_unique(array_filter($days, fn (int $d) => $d >= 1 && $d <= 7)));
        sort($days);

        return $days;
    }

    /**
     * Daftar hari kerja ISO-8601 (1=Senin .. 7=Minggu) yang sudah dinormalisasi untuk mode custom.
     *
     * @return array<int, int>
     */
    public function getNormalizedCustomWorkDays(): array
    {
        return self::normalizeIsoWeekdays($this->custom_work_days ?? []);
    }

    /**
     * Check if a given date is an active work day for this company.
     * Supports:
     * - '7_days': 7 days full (Monday - Sunday / On-Project)
     * - '6_days': 6 days (Monday - Saturday)
     * - '5_days': 5 days (Monday - Friday)
     * - 'custom': specific ISO weekdays stored in custom_work_days
     */
    public function isWorkDay(mixed $date = null): bool
    {
        $dateObj = $date ? ($date instanceof Carbon ? $date : Carbon::parse($date)) : Carbon::today();
        $dayOfWeek = $dateObj->dayOfWeekIso; // 1 (Mon) - 7 (Sun)

        return match ($this->work_days) {
            '7_days', '7_hari' => true,
            '6_days', '6_hari' => $dayOfWeek <= 6,
            'custom' => in_array($dayOfWeek, $this->getNormalizedCustomWorkDays(), true),
            default => $dayOfWeek <= 5,
        };
    }

    /**
     * Check if this company operates through holidays (e.g. 7 days full on-project).
     */
    public function worksOnHolidays(): bool
    {
        return in_array($this->work_days, ['7_days', '7_hari'], true);
    }

    /**
     * Apakah perusahaan mengaktifkan Mode Shift Fleksibel (siswa memilih shift saat check-in).
     */
    public function isFlexibleShiftEnabled(): bool
    {
        return (bool) $this->flexible_shift_enabled;
    }

    /**
     * Apakah evaluasi auto-alfa cron ditunda/dilewati karena pola libur siswa acak pada mode shift fleksibel.
     */
    public function shouldSkipAutoAlfa(): bool
    {
        return (bool) $this->flexible_shift_enabled && (bool) $this->flexible_skip_auto_alfa;
    }

    /**
     * Human-readable label for company work days schedule.
     */
    public function getWorkDaysLabelAttribute(): string
    {
        if ($this->work_days === 'custom') {
            $labels = array_map(
                fn (int $day) => self::DAY_NAMES_SHORT[$day] ?? (string) $day,
                $this->getNormalizedCustomWorkDays()
            );

            return empty($labels) ? 'Hari Kerja Custom' : 'Custom ('.implode(', ', $labels).')';
        }

        return match ($this->work_days) {
            '7_days', '7_hari' => '7 Hari (On-Project)',
            '6_days', '6_hari' => '6 Hari (Sen-Sab)',
            default => '5 Hari (Sen-Jum)',
        };
    }

    /**
     * Ekstrak dan normalisasi jam kerja khusus per hari ISO-8601 (1..7) dari struktur custom_work_hours.
     *
     * @return array<string, array<string, string>>
     */
    public static function extractDailyWorkHours(mixed $hours): array
    {
        if (is_string($hours)) {
            $hours = json_decode($hours, true);
        }

        if (! is_array($hours) || ! isset($hours['by_day']) || ! is_array($hours['by_day'])) {
            return [];
        }

        $base = self::normalizeWorkHoursInput($hours);
        $normalized = [];

        for ($day = 1; $day <= 7; $day++) {
            $entry = $hours['by_day'][(string) $day] ?? $hours['by_day'][$day] ?? null;
            if (! is_array($entry)) {
                continue;
            }

            $normalized[(string) $day] = self::normalizeWorkHoursInput([
                'checkin_start' => $entry['checkin_start'] ?? $base['checkin_start'],
                'checkin_late' => $entry['checkin_late'] ?? $base['checkin_late'],
                'checkin_alfa' => $entry['checkin_alfa'] ?? $base['checkin_alfa'],
                'checkout_start' => $entry['checkout_start'] ?? $base['checkout_start'],
            ]);
        }

        return $normalized;
    }

    /**
     * Resolusi 4 field jam kerja khusus perusahaan untuk tanggal tertentu (memperhitungkan override per hari Sen-Min).
     *
     * @return array<string, string>|null
     */
    public function resolveCustomWorkHoursForDate(mixed $date = null): ?array
    {
        if (! $this->override_hours) {
            return null;
        }

        $hours = is_string($this->custom_work_hours)
            ? json_decode($this->custom_work_hours, true)
            : $this->custom_work_hours;

        if (! is_array($hours) || ! isset($hours['checkin_start'], $hours['checkin_late'], $hours['checkout_start'])) {
            return null;
        }

        $base = self::normalizeWorkHoursInput($hours);
        $dateObj = $date
            ? ($date instanceof Carbon ? $date : Carbon::parse($date))
            : Carbon::today();
        $isoDay = (string) $dateObj->dayOfWeekIso;

        $byDay = self::extractDailyWorkHours($hours);
        if (isset($byDay[$isoDay])) {
            return $byDay[$isoDay];
        }

        return $base;
    }

    /**
     * Format ringkasan jam kerja khusus menjadi string singkat untuk UI.
     */
    public static function formatWorkHoursSummary(bool $overrideHours, ?array $hours): ?string
    {
        if (! $overrideHours || ! is_array($hours)) {
            return null;
        }

        $start = $hours['checkin_start'] ?? null;
        $late = $hours['checkin_late'] ?? null;
        $out = $hours['checkout_start'] ?? null;

        if (! $start || ! $out) {
            return null;
        }

        $entryLabel = $late ? substr($late, 0, 5) : substr($start, 0, 5);
        $summary = 'Masuk '.substr($start, 0, 5).' (Batas '.$entryLabel.') - Pulang '.substr($out, 0, 5);

        $daily = self::extractDailyWorkHours($hours);
        if (! empty($daily)) {
            $parts = [];
            foreach ($daily as $isoDay => $dayHours) {
                $dayLabel = self::DAY_NAMES_SHORT[(int) $isoDay] ?? $isoDay;
                $parts[] = $dayLabel.' ('.substr($dayHours['checkin_start'], 0, 5).'-'.substr($dayHours['checkout_start'], 0, 5).')';
            }
            $summary .= ' • Khusus: '.implode(', ', $parts);
        }

        return $summary;
    }

    /**
     * Normalisasi payload jam kerja menjadi format H:i:s yang seragam.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public static function normalizeWorkHoursInput(array $input): array
    {
        $normalizeTime = function (?string $value, string $fallback): string {
            $raw = trim((string) $value);
            if ($raw === '') {
                return $fallback;
            }

            return strlen($raw) === 5 ? $raw.':00' : $raw;
        };

        return [
            'checkin_start' => $normalizeTime($input['checkin_start'] ?? null, '06:00:00'),
            'checkin_late' => $normalizeTime($input['checkin_late'] ?? null, '08:00:00'),
            'checkin_alfa' => $normalizeTime($input['checkin_alfa'] ?? null, '11:00:00'),
            'checkout_start' => $normalizeTime($input['checkout_start'] ?? null, '16:00:00'),
        ];
    }

    /**
     * Ringkasan jam kerja khusus jika override_hours aktif.
     */
    public function getCustomWorkHoursSummaryAttribute(): ?string
    {
        return self::formatWorkHoursSummary((bool) $this->override_hours, $this->custom_work_hours);
    }

    /**
     * Periksa apakah perusahaan memiliki titik koordinat GPS valid (bukan null, bukan 0,0, dan dalam rentang WGS84).
     */
    public function hasValidCoordinates(): bool
    {
        if ($this->latitude === null || $this->longitude === null) {
            return false;
        }

        $lat = (float) $this->latitude;
        $lng = (float) $this->longitude;

        if ($lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0) {
            return false;
        }

        return ! ($lat === 0.0 && $lng === 0.0);
    }

    /**
     * Normalisasi input koordinat (mendukung koma desimal Indonesia dan paste gabungan "lat, lng").
     *
     * @return array{latitude: mixed, longitude: mixed}
     */
    public static function normalizeCoordinateInputs(mixed $rawLat, mixed $rawLng): array
    {
        $latStr = is_scalar($rawLat) ? trim((string) $rawLat) : '';
        $lngStr = is_scalar($rawLng) ? trim((string) $rawLng) : '';

        // Jika admin menempel "lat, lng" sekaligus di kolom Latitude saat Longitude masih kosong
        if ($latStr !== '' && $lngStr === '' && preg_match('/^(-?\d+(?:\.\d+)?)\s*[,;\s]\s*(-?\d+(?:\.\d+)?)$/', $latStr, $m) === 1) {
            $latStr = $m[1];
            $lngStr = $m[2];
        }

        $normalizeSingle = static function (string $val): ?string {
            $cleaned = trim(str_replace(["\xc2\xa0", "\xa0", ' '], '', $val), " '\"");
            if ($cleaned === '') {
                return null;
            }
            // Konversi koma desimal tunggal (mis. "-7,2188" -> "-7.2188")
            if (substr_count($cleaned, ',') === 1 && ! str_contains($cleaned, '.')) {
                $cleaned = str_replace(',', '.', $cleaned);
            }

            return $cleaned;
        };

        return [
            'latitude' => $normalizeSingle($latStr),
            'longitude' => $normalizeSingle($lngStr),
        ];
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path ? asset('storage/'.$this->logo_path) : null;
    }

    /**
     * Aturan validasi bersama untuk unggah/hapus logo mitra perusahaan.
     *
     * @return array<string, array<int, string>>
     */
    public static function logoValidationRules(): array
    {
        return CompanyLogoService::validationRules();
    }

    /**
     * Aturan validasi bersama untuk koordinat & geofencing DU/DI.
     */
    public static function geolocationValidationRules(bool $gpsEnabled = false, mixed $latitude = null, mixed $longitude = null): array
    {
        return [
            'gps_enabled' => ['nullable', 'boolean'],
            'latitude' => [
                $gpsEnabled ? 'required' : 'nullable',
                'numeric',
                'between:-90,90',
                function (string $attribute, mixed $value, \Closure $fail) use ($gpsEnabled, $longitude): void {
                    if (! $gpsEnabled || $value === null || $longitude === null || ! is_numeric($value) || ! is_numeric($longitude)) {
                        return;
                    }
                    if ((float) $value === 0.0 && (float) $longitude === 0.0) {
                        $fail('Koordinat (0, 0) tidak valid. Pilih titik lokasi DU/DI yang benar pada peta.');
                    }
                },
            ],
            'longitude' => [
                $gpsEnabled ? 'required' : 'nullable',
                'numeric',
                'between:-180,180',
            ],
            'radius_meters' => ['nullable', 'integer', 'min:10', 'max:5000'],
        ];
    }

    /**
     * Aturan validasi bersama untuk jadwal hari kerja & jam kerja khusus perusahaan (termasuk custom per hari).
     */
    public static function scheduleValidationRules(): array
    {
        return [
            'work_days' => ['required', 'in:5_days,6_days,7_days,custom'],
            'custom_work_days' => ['required_if:work_days,custom', 'nullable', 'array', 'min:1'],
            'custom_work_days.*' => ['integer', 'between:1,7'],
            'override_hours' => ['nullable', 'boolean'],
            'flexible_shift_enabled' => ['nullable', 'boolean'],
            'flexible_skip_auto_alfa' => ['nullable', 'boolean'],
            'checkin_start' => ['required_if:override_hours,1', 'nullable', 'date_format:H:i,H:i:s'],
            'checkin_late' => ['required_if:override_hours,1', 'nullable', 'date_format:H:i,H:i:s'],
            'checkin_alfa' => ['required_if:override_hours,1', 'nullable', 'date_format:H:i,H:i:s'],
            'checkout_start' => ['required_if:override_hours,1', 'nullable', 'date_format:H:i,H:i:s'],
            'daily_work_hours' => ['nullable', 'array'],
            'daily_work_hours.*.enabled' => ['nullable', 'boolean'],
            'daily_work_hours.*.checkin_start' => ['nullable', 'date_format:H:i,H:i:s'],
            'daily_work_hours.*.checkin_late' => ['nullable', 'date_format:H:i,H:i:s'],
            'daily_work_hours.*.checkin_alfa' => ['nullable', 'date_format:H:i,H:i:s'],
            'daily_work_hours.*.checkout_start' => ['nullable', 'date_format:H:i,H:i:s'],
        ];
    }

    /**
     * Normalisasi payload jadwal kerja dari request Admin Sekolah maupun Kajur.
     */
    public static function extractSchedulePayload(Request $request): array
    {
        $workDays = $request->input('work_days', '5_days');
        $customWorkDays = null;

        if ($workDays === 'custom') {
            $customWorkDays = self::normalizeIsoWeekdays((array) $request->input('custom_work_days', []));
        }

        $overrideHours = $request->boolean('override_hours');
        $customWorkHours = null;

        if ($overrideHours) {
            $baseHours = self::normalizeWorkHoursInput(
                $request->only(['checkin_start', 'checkin_late', 'checkin_alfa', 'checkout_start'])
            );

            $rawDaily = (array) $request->input('daily_work_hours', []);
            $byDay = [];

            for ($day = 1; $day <= 7; $day++) {
                $entry = $rawDaily[$day] ?? $rawDaily[(string) $day] ?? null;
                if (! is_array($entry)) {
                    continue;
                }

                $enabled = filter_var($entry['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
                if (! $enabled) {
                    continue;
                }

                $byDay[(string) $day] = self::normalizeWorkHoursInput([
                    'checkin_start' => ! empty($entry['checkin_start']) ? $entry['checkin_start'] : $baseHours['checkin_start'],
                    'checkin_late' => ! empty($entry['checkin_late']) ? $entry['checkin_late'] : $baseHours['checkin_late'],
                    'checkin_alfa' => ! empty($entry['checkin_alfa']) ? $entry['checkin_alfa'] : $baseHours['checkin_alfa'],
                    'checkout_start' => ! empty($entry['checkout_start']) ? $entry['checkout_start'] : $baseHours['checkout_start'],
                ]);
            }

            $customWorkHours = $baseHours;
            if (! empty($byDay)) {
                $customWorkHours['by_day'] = $byDay;
            }
        }

        $flexibleShiftEnabled = $request->boolean('flexible_shift_enabled');
        $flexibleSkipAutoAlfa = $flexibleShiftEnabled && $request->boolean('flexible_skip_auto_alfa');

        return [
            'work_days' => $workDays,
            'custom_work_days' => $customWorkDays,
            'override_hours' => $overrideHours,
            'flexible_shift_enabled' => $flexibleShiftEnabled,
            'flexible_skip_auto_alfa' => $flexibleSkipAutoAlfa,
            'custom_work_hours' => $customWorkHours,
        ];
    }

    /**
     * Sinkronkan penempatan PKL aktif yang masih mengikuti tanggal default perusahaan sebelumnya.
     */
    public function syncDefaultPlacementDates(?string $oldDefaultStart, ?string $oldDefaultEnd): void
    {
        $newDefaultStart = $this->default_start_date?->toDateString();
        $newDefaultEnd = $this->default_end_date?->toDateString();

        if ($oldDefaultStart === $newDefaultStart && $oldDefaultEnd === $newDefaultEnd) {
            return;
        }

        $this->studentPkls()
            ->where('status', 'active')
            ->get()
            ->each(function (StudentPkl $spkl) use ($oldDefaultStart, $oldDefaultEnd, $newDefaultStart, $newDefaultEnd) {
                $updates = [];
                $curStart = $spkl->start_date?->toDateString();
                $curEnd = $spkl->end_date?->toDateString();

                if ($oldDefaultStart !== $newDefaultStart && ($curStart === null || $curStart === $oldDefaultStart)) {
                    $updates['start_date'] = $newDefaultStart;
                }
                if ($oldDefaultEnd !== $newDefaultEnd && ($curEnd === null || $curEnd === $oldDefaultEnd)) {
                    $updates['end_date'] = $newDefaultEnd;
                }

                if (! empty($updates)) {
                    $spkl->update($updates);
                }
            });
    }
}
