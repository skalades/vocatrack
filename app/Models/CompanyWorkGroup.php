<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Grup kerja / shift dalam satu mitra DU/DI (misal Group A Ganjil, Group B Genap, Shift Pagi/Siang).
 */
class CompanyWorkGroup extends Model
{
    use BelongsToSchool, HasFactory;

    public const SCHEDULE_TYPES = [
        'inherit' => 'Ikut Jadwal Perusahaan',
        'odd_dates' => 'Tanggal Ganjil (1, 3, 5, ...)',
        'even_dates' => 'Tanggal Genap (2, 4, 6, ...)',
        'weekly' => 'Hari Mingguan Khusus',
        'rolling' => 'Siklus Kerja–Libur Bergilir',
    ];

    public const COLORS = [
        'indigo' => 'Biru / Indigo',
        'amber' => 'Oranye / Amber',
        'emerald' => 'Hijau / Emerald',
        'sky' => 'Biru Muda / Sky',
        'purple' => 'Ungu / Purple',
        'rose' => 'Merah Muda / Rose',
    ];

    protected $fillable = [
        'school_id',
        'company_id',
        'name',
        'color',
        'schedule_type',
        'custom_work_days',
        'excluded_weekdays',
        'rolling_work_days',
        'rolling_off_days',
        'anchor_date',
        'works_on_holidays',
        'override_hours',
        'custom_work_hours',
        'is_active',
    ];

    protected $casts = [
        'custom_work_days' => 'array',
        'excluded_weekdays' => 'array',
        'rolling_work_days' => 'integer',
        'rolling_off_days' => 'integer',
        'anchor_date' => 'date',
        'works_on_holidays' => 'boolean',
        'override_hours' => 'boolean',
        'custom_work_hours' => 'array',
        'is_active' => 'boolean',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(StudentWorkGroupAssignment::class, 'work_group_id');
    }

    public function overrides(): HasMany
    {
        return $this->hasMany(CompanyScheduleOverride::class, 'work_group_id');
    }

    /**
     * Evaluasi apakah tanggal tertentu adalah hari kerja berdasarkan pola rutin grup ini
     * (sebelum pengecekan hari libur nasional dan override tanggal).
     */
    public function matchesRoutinePattern(Carbon $date, ?Company $company = null): bool
    {
        $company ??= $this->company;
        $dayOfWeek = $date->dayOfWeekIso; // 1 (Senin) - 7 (Minggu)
        $excludedWeekdays = Company::normalizeIsoWeekdays($this->excluded_weekdays ?? []);

        if ($this->schedule_type !== 'inherit' && $this->schedule_type !== 'weekly' && in_array($dayOfWeek, $excludedWeekdays, true)) {
            return false;
        }

        return match ($this->schedule_type) {
            'odd_dates' => ($date->day % 2) === 1,
            'even_dates' => ($date->day % 2) === 0,
            'weekly' => in_array($dayOfWeek, Company::normalizeIsoWeekdays($this->custom_work_days ?? []), true),
            'rolling' => $this->matchesRollingCycle($date),
            default => $company ? $company->isWorkDay($date) : ($dayOfWeek <= 5),
        };
    }

    /**
     * Hitung apakah tanggal masuk dalam fase kerja pada siklus N hari kerja + M hari libur.
     */
    protected function matchesRollingCycle(Carbon $date): bool
    {
        $workDays = max(1, (int) ($this->rolling_work_days ?? 1));
        $offDays = max(0, (int) ($this->rolling_off_days ?? 1));
        $cycleLength = $workDays + $offDays;

        if ($cycleLength <= 0) {
            return true;
        }

        $anchor = ($this->anchor_date ?? Carbon::today())->copy()->startOfDay();
        $target = $date->copy()->startOfDay();
        $diffDays = (int) $anchor->diffInDays($target, false);
        $position = (($diffDays % $cycleLength) + $cycleLength) % $cycleLength;

        return $position < $workDays;
    }

    /**
     * Tentukan apakah grup ini tetap masuk pada hari libur nasional/sekolah.
     */
    public function effectiveWorksOnHolidays(?Company $company = null): bool
    {
        if ($this->works_on_holidays !== null) {
            return (bool) $this->works_on_holidays;
        }

        $company ??= $this->company;

        return $company ? $company->worksOnHolidays() : false;
    }

    /**
     * Label ringkas pola jadwal untuk tampilan tabel & badge.
     */
    public function getScheduleLabelAttribute(): string
    {
        $excluded = Company::normalizeIsoWeekdays($this->excluded_weekdays ?? []);
        $excludedNote = '';
        if (! empty($excluded) && in_array($this->schedule_type, ['odd_dates', 'even_dates', 'rolling'], true)) {
            $names = array_map(fn (int $d) => Company::DAY_NAMES_SHORT[$d] ?? (string) $d, $excluded);
            $excludedNote = ' (Libur '.implode(', ', $names).')';
        }

        return match ($this->schedule_type) {
            'odd_dates' => 'Tanggal Ganjil'.$excludedNote,
            'even_dates' => 'Tanggal Genap'.$excludedNote,
            'weekly' => 'Mingguan ('.implode(', ', array_map(
                fn (int $d) => Company::DAY_NAMES_SHORT[$d] ?? (string) $d,
                Company::normalizeIsoWeekdays($this->custom_work_days ?? [])
            )).')',
            'rolling' => 'Siklus '.($this->rolling_work_days ?? 1).' Kerja / '.($this->rolling_off_days ?? 1).' Libur'.$excludedNote,
            default => 'Ikut Perusahaan',
        };
    }

    /**
     * Resolusi 4 field jam kerja khusus grup untuk tanggal tertentu (memperhitungkan override per hari Sen–Min).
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

        $base = Company::normalizeWorkHoursInput($hours);
        $dateObj = $date
            ? ($date instanceof Carbon ? $date : Carbon::parse($date))
            : Carbon::today();
        $isoDay = (string) $dateObj->dayOfWeekIso;

        $byDay = Company::extractDailyWorkHours($hours);
        if (isset($byDay[$isoDay])) {
            return $byDay[$isoDay];
        }

        return $base;
    }

    /**
     * Ringkasan jam kerja grup jika override_hours aktif.
     */
    public function getCustomWorkHoursSummaryAttribute(): ?string
    {
        return Company::formatWorkHoursSummary($this->override_hours, $this->custom_work_hours);
    }
}
