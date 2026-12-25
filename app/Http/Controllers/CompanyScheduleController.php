<?php

namespace App\Http\Controllers;

use App\Exports\CompanyScheduleMatrixExport;
use App\Imports\CompanyScheduleMatrixImport;
use App\Models\Company;
use App\Models\CompanyScheduleOverride;
use App\Models\CompanyWorkGroup;
use App\Models\SchoolHoliday;
use App\Models\StudentPkl;
use App\Models\StudentWorkGroupAssignment;
use App\Services\DeviceService;
use App\Services\StudentScheduleService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

class CompanyScheduleController extends Controller
{
    public function __construct(
        protected StudentScheduleService $scheduleService
    ) {}

    public function index(Request $request)
    {
        $ctx = $this->resolveContext($request);
        $company = $ctx['company'];

        $monthParam = $request->query('month', Carbon::today()->format('Y-m'));
        try {
            $monthStart = Carbon::createFromFormat('Y-m', $monthParam)->startOfMonth();
        } catch (\Throwable) {
            $monthStart = Carbon::today()->startOfMonth();
        }
        $monthEnd = $monthStart->copy()->endOfMonth();

        $workGroups = $company->workGroups()
            ->withCount('assignments')
            ->get();

        $studentPkls = StudentPkl::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('school_id', $company->school_id)
            ->where('status', 'active')
            ->with([
                'student.user',
                'student.class.major',
                'workGroupAssignments.workGroup',
            ])
            ->get()
            ->sortBy(fn (StudentPkl $sp) => mb_strtolower($sp->student?->user?->name ?? ''))
            ->values();

        $overrideGroups = $this->scheduleService->getGroupedOverrides($company);

        $matrix = $this->buildMonthlyMatrix($company, $studentPkls, $monthStart, $monthEnd);
        $routes = $this->buildRouteMap($ctx['routePrefix'], $company);
        $layout = $ctx['layout'];
        $backUrl = $this->resolveBackUrl($request, $company, $ctx['backUrl']);
        $roleLabel = $ctx['roleLabel'];
        $accent = $ctx['accent'];
        $scheduleTypes = CompanyWorkGroup::SCHEDULE_TYPES;
        $groupColors = CompanyWorkGroup::COLORS;
        $dayNames = Company::DAY_NAMES_SHORT;

        return view('company-schedule.index', compact(
            'company',
            'workGroups',
            'studentPkls',
            'overrideGroups',
            'matrix',
            'monthStart',
            'routes',
            'layout',
            'backUrl',
            'roleLabel',
            'accent',
            'scheduleTypes',
            'groupColors',
            'dayNames'
        ));
    }

    public function updateFlexibleSettings(Request $request)
    {
        $ctx = $this->resolveContext($request);
        $company = $ctx['company'];

        $request->validate([
            'flexible_shift_enabled' => ['nullable', 'boolean'],
            'flexible_skip_auto_alfa' => ['nullable', 'boolean'],
        ]);

        $enabled = $request->boolean('flexible_shift_enabled');
        $skipAutoAlfa = $enabled && $request->boolean('flexible_skip_auto_alfa');

        $company->update([
            'flexible_shift_enabled' => $enabled,
            'flexible_skip_auto_alfa' => $skipAutoAlfa,
        ]);

        $statusLabel = $enabled
            ? ($skipAutoAlfa ? 'Mode Shift Fleksibel + Tunda Auto-Alfa diaktifkan.' : 'Mode Shift Fleksibel diaktifkan.')
            : 'Mode Shift Fleksibel dinonaktifkan (kembali ke jadwal terstruktur).';

        return back()->with('success', $statusLabel);
    }

    public function storeGroup(Request $request)
    {
        $ctx = $this->resolveContext($request);
        $company = $ctx['company'];

        $data = $this->validateAndExtractGroup($request);
        $data['school_id'] = $company->school_id;
        $data['company_id'] = $company->id;

        CompanyWorkGroup::create($data);

        return back()->with('success', "Grup kerja '{$data['name']}' berhasil ditambahkan.");
    }

    public function updateGroup(Request $request)
    {
        $ctx = $this->resolveContext($request);
        $company = $ctx['company'];
        $group = CompanyWorkGroup::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->findOrFail($request->route('group'));

        $data = $this->validateAndExtractGroup($request);
        $group->update($data);

        return back()->with('success', "Grup kerja '{$group->name}' berhasil diperbarui.");
    }

    public function destroyGroup(Request $request)
    {
        $ctx = $this->resolveContext($request);
        $company = $ctx['company'];
        $group = CompanyWorkGroup::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->findOrFail($request->route('group'));

        $name = $group->name;
        $group->delete();

        return back()->with('success', "Grup kerja '{$name}' berhasil dihapus.");
    }

    public function assignStudents(Request $request)
    {
        $ctx = $this->resolveContext($request);
        $company = $ctx['company'];

        $request->validate([
            'work_group_id' => [
                'required',
                Rule::exists('company_work_groups', 'id')->where('company_id', $company->id),
            ],
            'student_pkl_ids' => ['required', 'array', 'min:1'],
            'student_pkl_ids.*' => [
                Rule::exists('student_pkl', 'id')
                    ->where('company_id', $company->id)
                    ->where('school_id', $company->school_id),
            ],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $group = CompanyWorkGroup::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->findOrFail($request->work_group_id);

        $startDate = $request->filled('start_date') ? Carbon::parse($request->start_date) : null;
        $endDate = $request->filled('end_date') ? Carbon::parse($request->end_date) : null;
        $notes = $request->input('notes');

        $placements = StudentPkl::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('school_id', $company->school_id)
            ->whereIn('id', $request->student_pkl_ids)
            ->get();

        foreach ($placements as $spkl) {
            $this->scheduleService->assignWorkGroup(
                $spkl,
                $group,
                $startDate,
                $endDate,
                $notes,
                Auth::id()
            );
        }

        $count = $placements->count();
        $modeLabel = $startDate ? ('mulai '.$startDate->format('d M Y')) : 'sebagai jadwal dasar';

        return back()->with('success', "Berhasil menetapkan {$count} siswa ke {$group->name} ({$modeLabel}).");
    }

    public function destroyAssignment(Request $request)
    {
        $ctx = $this->resolveContext($request);
        $company = $ctx['company'];

        $assignment = StudentWorkGroupAssignment::withoutGlobalScopes()
            ->with('studentPkl')
            ->findOrFail($request->route('assignment'));

        abort_if(
            ! $assignment->studentPkl || $assignment->studentPkl->company_id !== $company->id,
            403,
            'Penugasan shift bukan milik perusahaan ini.'
        );

        $assignment->delete();

        return back()->with('success', 'Riwayat penugasan shift siswa berhasil dihapus.');
    }

    public function storeOverride(Request $request)
    {
        $ctx = $this->resolveContext($request);
        $company = $ctx['company'];

        $request->validate([
            'override_date' => ['required', 'date'],
            'duration_mode' => ['nullable', 'in:single,7_days,1_month,custom'],
            'override_end_date' => ['nullable', 'required_if:duration_mode,custom', 'date', 'after_or_equal:override_date'],
            'target_scope' => ['required', 'in:company,group,student'],
            'work_group_id' => [
                'nullable',
                'required_if:target_scope,group',
                Rule::exists('company_work_groups', 'id')->where('company_id', $company->id),
            ],
            'student_pkl_id' => [
                'nullable',
                Rule::exists('student_pkl', 'id')
                    ->where('company_id', $company->id)
                    ->where('school_id', $company->school_id),
            ],
            'student_pkl_ids' => ['nullable', 'array'],
            'student_pkl_ids.*' => [
                'integer',
                Rule::exists('student_pkl', 'id')
                    ->where('company_id', $company->id)
                    ->where('school_id', $company->school_id),
            ],
            'override_type' => ['required', 'in:off,work'],
            'target_work_group_id' => [
                'nullable',
                Rule::exists('company_work_groups', 'id')->where('company_id', $company->id),
            ],
            'override_hours' => ['nullable', 'boolean'],
            'checkin_start' => ['required_if:override_hours,1', 'nullable', 'date_format:H:i,H:i:s'],
            'checkin_late' => ['required_if:override_hours,1', 'nullable', 'date_format:H:i,H:i:s'],
            'checkin_alfa' => ['required_if:override_hours,1', 'nullable', 'date_format:H:i,H:i:s'],
            'checkout_start' => ['required_if:override_hours,1', 'nullable', 'date_format:H:i,H:i:s'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $scope = $request->input('target_scope');
        $durationMode = $request->input('duration_mode', 'single');
        $startDate = Carbon::parse($request->input('override_date'))->startOfDay();
        $endDate = match ($durationMode) {
            '7_days' => $request->filled('override_end_date')
                ? Carbon::parse($request->input('override_end_date'))->startOfDay()
                : $startDate->copy()->addDays(6),
            '1_month' => $request->filled('override_end_date')
                ? Carbon::parse($request->input('override_end_date'))->startOfDay()
                : $startDate->copy()->addMonthNoOverflow()->subDay(),
            'custom' => $request->filled('override_end_date')
                ? Carbon::parse($request->input('override_end_date'))->startOfDay()
                : $startDate->copy(),
            default => $startDate->copy(),
        };

        $basePayload = [
            'override_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'work_group_id' => $scope === 'group' ? $request->input('work_group_id') : null,
            'override_type' => $request->input('override_type'),
            'target_work_group_id' => $request->input('target_work_group_id'),
            'override_hours' => $request->boolean('override_hours'),
            'checkin_start' => $request->input('checkin_start'),
            'checkin_late' => $request->input('checkin_late'),
            'checkin_alfa' => $request->input('checkin_alfa'),
            'checkout_start' => $request->input('checkout_start'),
            'reason' => $request->input('reason'),
        ];

        if ($scope === 'student') {
            $studentIds = collect((array) $request->input('student_pkl_ids', []))
                ->when($request->filled('student_pkl_id'), fn ($c) => $c->push($request->input('student_pkl_id')))
                ->map(fn ($id) => (int) $id)
                ->filter(fn (int $id) => $id > 0)
                ->unique()
                ->values();

            if ($studentIds->isEmpty()) {
                return back()
                    ->withInput()
                    ->withErrors(['student_pkl_ids' => 'Pilih minimal satu siswa target terlebih dahulu.']);
            }

            $totalDays = 0;
            foreach ($studentIds as $studentPklId) {
                $result = $this->scheduleService->upsertOverrideRange($company, array_merge($basePayload, [
                    'student_pkl_id' => $studentPklId,
                ]), Auth::id());
                $totalDays = max($totalDays, (int) ($result['count'] ?? 0));
            }

            $studentCount = $studentIds->count();
            if ($studentCount > 1 && $totalDays > 1) {
                $startLabel = $startDate->isoFormat('D MMM Y');
                $endLabel = $endDate->isoFormat('D MMM Y');

                return back()->with('success', "Override jadwal untuk {$studentCount} siswa rentang {$startLabel} s.d. {$endLabel} ({$totalDays} hari/siswa) berhasil disimpan.");
            }
            if ($studentCount > 1) {
                return back()->with('success', "Override jadwal tanggal khusus untuk {$studentCount} siswa berhasil disimpan.");
            }
            if ($totalDays > 1) {
                $startLabel = $startDate->isoFormat('D MMM Y');
                $endLabel = $endDate->isoFormat('D MMM Y');

                return back()->with('success', "Override jadwal rentang {$startLabel} s.d. {$endLabel} ({$totalDays} hari) berhasil disimpan.");
            }

            return back()->with('success', 'Override jadwal tanggal khusus berhasil disimpan.');
        }

        $result = $this->scheduleService->upsertOverrideRange($company, array_merge($basePayload, [
            'student_pkl_id' => null,
        ]), Auth::id());

        if ($result['count'] > 1) {
            $startLabel = $startDate->isoFormat('D MMM Y');
            $endLabel = $endDate->isoFormat('D MMM Y');

            return back()->with('success', "Override jadwal rentang {$startLabel} s.d. {$endLabel} ({$result['count']} hari) berhasil disimpan.");
        }

        return back()->with('success', 'Override jadwal tanggal khusus berhasil disimpan.');
    }

    public function destroyOverride(Request $request)
    {
        $ctx = $this->resolveContext($request);
        $company = $ctx['company'];

        $override = CompanyScheduleOverride::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->findOrFail($request->route('override'));

        $override->delete();

        return back()->with('success', 'Override jadwal tanggal khusus berhasil dihapus.');
    }

    public function destroyOverrideBatch(Request $request)
    {
        $ctx = $this->resolveContext($request);
        $company = $ctx['company'];
        $batchId = (string) $request->route('batchId');

        abort_if(! Str::isUuid($batchId), 404);

        $deleted = $this->scheduleService->deleteOverrideBatch($company, $batchId);
        abort_if($deleted === 0, 404);

        return back()->with('success', "Override jadwal rentang ({$deleted} hari) berhasil dihapus.");
    }

    public function exportMatrix(Request $request)
    {
        $ctx = $this->resolveContext($request);
        $company = $ctx['company']->loadMissing('school');

        $monthParam = $request->query('month', Carbon::today()->format('Y-m'));
        try {
            $monthStart = Carbon::createFromFormat('Y-m', $monthParam)->startOfMonth();
        } catch (\Throwable) {
            $monthStart = Carbon::today()->startOfMonth();
        }
        $monthEnd = $monthStart->copy()->endOfMonth();

        $studentPkls = StudentPkl::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('school_id', $company->school_id)
            ->where('status', 'active')
            ->with(['student.user', 'student.class.major', 'workGroupAssignments.workGroup'])
            ->get()
            ->sortBy(fn (StudentPkl $sp) => mb_strtolower($sp->student?->user?->name ?? ''))
            ->values();

        $matrix = $this->buildMonthlyMatrix($company, $studentPkls, $monthStart, $monthEnd);
        $slug = Str::slug($company->name, '_');
        $filename = "Jadwal_Shift_{$slug}_{$monthStart->format('Y-m')}.xlsx";

        return Excel::download(new CompanyScheduleMatrixExport($company, $monthStart, $matrix), $filename);
    }

    public function importMatrix(Request $request, CompanyScheduleMatrixImport $importer)
    {
        $ctx = $this->resolveContext($request);
        $company = $ctx['company'];

        $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
            'auto_create_groups' => ['nullable', 'boolean'],
        ]);

        $monthStart = Carbon::createFromFormat('Y-m', $request->input('month'))->startOfMonth();

        try {
            $result = $importer->import(
                $company,
                $request->file('file')->getRealPath(),
                $monthStart,
                $request->boolean('auto_create_groups', true),
                Auth::id()
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        $msg = "Import matriks berhasil ({$monthStart->isoFormat('MMMM Y')}): {$result['matched_students']} siswa cocok, {$result['overrides_applied']} penyesuaian tanggal diterapkan";
        if ($result['groups_created'] > 0) {
            $msg .= ", {$result['groups_created']} grup baru dibuat";
        }
        if (! empty($result['unmatched_names'])) {
            $preview = implode(', ', array_slice($result['unmatched_names'], 0, 5));
            $extra = count($result['unmatched_names']) > 5 ? ' (+'.(count($result['unmatched_names']) - 5).' lainnya)' : '';
            $msg .= ". Tidak ditemukan di DU/DI ini: {$preview}{$extra}";
        }

        return redirect()
            ->to($this->buildRouteMap($ctx['routePrefix'], $company)['index'].'?month='.$monthStart->format('Y-m'))
            ->with('success', $msg);
    }

    /**
     * Validasi dan normalisasi payload pembuatan/pembaruan grup kerja.
     *
     * @return array<string, mixed>
     */
    protected function validateAndExtractGroup(Request $request): array
    {
        $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'color' => ['required', Rule::in(array_keys(CompanyWorkGroup::COLORS))],
            'schedule_type' => ['required', Rule::in(array_keys(CompanyWorkGroup::SCHEDULE_TYPES))],
            'custom_work_days' => ['required_if:schedule_type,weekly', 'nullable', 'array', 'min:1'],
            'custom_work_days.*' => ['integer', 'between:1,7'],
            'excluded_weekdays' => ['nullable', 'array'],
            'excluded_weekdays.*' => ['integer', 'between:1,7'],
            'rolling_work_days' => ['required_if:schedule_type,rolling', 'nullable', 'integer', 'min:1', 'max:31'],
            'rolling_off_days' => ['required_if:schedule_type,rolling', 'nullable', 'integer', 'min:0', 'max:31'],
            'anchor_date' => ['required_if:schedule_type,rolling', 'nullable', 'date'],
            'works_on_holidays_mode' => ['nullable', 'in:inherit,yes,no'],
            'override_hours' => ['nullable', 'boolean'],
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
            'is_active' => ['nullable', 'boolean'],
        ]);

        $scheduleType = $request->input('schedule_type');
        $customWorkDays = $scheduleType === 'weekly'
            ? Company::normalizeIsoWeekdays((array) $request->input('custom_work_days', []))
            : null;

        $excludedWeekdays = in_array($scheduleType, ['odd_dates', 'even_dates', 'rolling'], true)
            ? Company::normalizeIsoWeekdays((array) $request->input('excluded_weekdays', []))
            : null;

        $worksOnHolidaysMode = $request->input('works_on_holidays_mode', 'inherit');
        $worksOnHolidays = match ($worksOnHolidaysMode) {
            'yes' => true,
            'no' => false,
            default => null,
        };

        $overrideHours = $request->boolean('override_hours');
        $customWorkHours = null;

        if ($overrideHours) {
            $baseHours = Company::normalizeWorkHoursInput(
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

                $byDay[(string) $day] = Company::normalizeWorkHoursInput([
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

        return [
            'name' => trim((string) $request->input('name')),
            'color' => $request->input('color', 'indigo'),
            'schedule_type' => $scheduleType,
            'custom_work_days' => $customWorkDays,
            'excluded_weekdays' => $excludedWeekdays,
            'rolling_work_days' => $scheduleType === 'rolling' ? (int) $request->input('rolling_work_days') : null,
            'rolling_off_days' => $scheduleType === 'rolling' ? (int) $request->input('rolling_off_days') : null,
            'anchor_date' => $scheduleType === 'rolling' ? $request->input('anchor_date') : null,
            'works_on_holidays' => $worksOnHolidays,
            'override_hours' => $overrideHours,
            'custom_work_hours' => $customWorkHours,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ];
    }

    /**
     * Bangun matriks jadwal bulanan (mirip lembar jadwal Excel) untuk verifikasi visual Admin/Kajur/DU/DI.
     *
     * @return array<string, mixed>
     */
    protected function buildMonthlyMatrix(Company $company, $studentPkls, Carbon $monthStart, Carbon $monthEnd): array
    {
        $holidays = SchoolHoliday::withoutGlobalScopes()
            ->where('school_id', $company->school_id)
            ->whereDate('holiday_date', '>=', $monthStart->toDateString())
            ->whereDate('holiday_date', '<=', $monthEnd->toDateString())
            ->get()
            ->keyBy(fn (SchoolHoliday $h) => $h->holiday_date->toDateString());

        $monthOverrides = CompanyScheduleOverride::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->with('targetWorkGroup')
            ->whereDate('override_date', '>=', $monthStart->toDateString())
            ->whereDate('override_date', '<=', $monthEnd->toDateString())
            ->get()
            ->groupBy(fn (CompanyScheduleOverride $o) => $o->override_date->toDateString());

        $days = [];
        $cursor = $monthStart->copy();
        while ($cursor->lte($monthEnd)) {
            $dateStr = $cursor->toDateString();
            $holiday = $holidays->get($dateStr);
            $days[] = [
                'day' => $cursor->day,
                'date' => $dateStr,
                'short_day' => Company::DAY_NAMES_SHORT[$cursor->dayOfWeekIso] ?? '',
                'is_sunday' => $cursor->dayOfWeekIso === 7,
                'is_holiday' => $holiday !== null,
                'holiday_title' => $holiday?->title,
            ];
            $cursor->addDay();
        }

        $today = Carbon::today();
        $rows = [];
        foreach ($studentPkls as $spkl) {
            $spkl->setRelation('company', $company);
            $cells = [];
            $workCount = 0;

            $cursor = $monthStart->copy();
            while ($cursor->lte($monthEnd)) {
                $dateStr = $cursor->toDateString();
                $holiday = $holidays->get($dateStr);
                $daySchedule = $this->scheduleService->resolveDaySchedule($spkl, $cursor, [
                    'is_school_holiday' => $holiday !== null,
                    'holiday_title' => $holiday?->title,
                    'assignments' => $spkl->workGroupAssignments,
                    'overrides' => $monthOverrides->get($dateStr, collect()),
                ]);

                $coversPlacement = $spkl->coversDate($cursor);
                $isWork = $coversPlacement && $daySchedule['is_work_day'];
                if ($isWork) {
                    $workCount++;
                }

                $group = $daySchedule['work_group'];
                $hours = $daySchedule['work_hours'];
                $hoursText = substr($hours['checkin_start'] ?? '06:00', 0, 5).'–'.substr($hours['checkout_start'] ?? '16:00', 0, 5);

                $cells[] = [
                    'day' => $cursor->day,
                    'covers_placement' => $coversPlacement,
                    'is_work' => $isWork,
                    'is_holiday' => $daySchedule['is_effective_holiday'],
                    'is_override' => $daySchedule['is_override'],
                    'color' => $group?->color ?? 'slate',
                    'group_name' => $group?->name ?? 'Default DU/DI',
                    'tooltip' => ! $coversPlacement
                        ? 'Di luar periode penempatan'
                        : ($daySchedule['schedule_reason']
                            ? $daySchedule['schedule_reason'].($isWork ? " ({$hoursText})" : '')
                            : ($isWork ? "Masuk ({$hoursText})" : 'Libur')),
                ];
                $cursor->addDay();
            }

            $todayAssignment = $this->scheduleService->resolveActiveAssignment($spkl, $today, $spkl->workGroupAssignments);

            $rows[] = [
                'spkl' => $spkl,
                'current_group' => $todayAssignment?->workGroup,
                'work_days_count' => $workCount,
                'cells' => $cells,
            ];
        }

        return [
            'days' => $days,
            'rows' => $rows,
        ];
    }

    /**
     * Resolusi otorisasi akses DU/DI lintas peran (Admin Sekolah, Kajur, Pembimbing DU/DI).
     *
     * @return array<string, mixed>
     */
    protected function resolveContext(Request $request): array
    {
        $user = Auth::user();
        abort_if(! $user, 403);

        if ($user->role === 'pembimbing-dudi') {
            $supervisor = $user->supervisor;
            abort_if(! $supervisor || ! $supervisor->company, 403, 'Profil pembimbing DU/DI tidak ditemukan.');

            return [
                'company' => $supervisor->company,
                'routePrefix' => 'dudi.schedule',
                'backUrl' => route('dudi.dashboard'),
                'layout' => 'layouts.app',
                'roleLabel' => 'PEMBIMBING DU/DI',
                'accent' => 'emerald',
            ];
        }

        $companyParam = $request->route('company');
        $company = $companyParam instanceof Company
            ? $companyParam
            : Company::withoutGlobalScopes()->findOrFail($companyParam);

        abort_if((int) $company->school_id !== (int) $user->school_id, 403);

        if ($request->routeIs('kajur.*')) {
            $headedMajorIds = array_map('intval', $user->headed_major_ids);
            abort_if(empty($headedMajorIds), 403, 'Anda bukan Kepala Jurusan.');
            abort_if(! $company->majors()->whereIn('majors.id', $headedMajorIds)->exists(), 403, 'Perusahaan ini tidak terhubung dengan jurusan Anda.');

            return [
                'company' => $company,
                'routePrefix' => 'kajur.companies.schedule',
                'backUrl' => route('kajur.companies'),
                'layout' => DeviceService::teacherLayout(),
                'roleLabel' => 'KEPALA JURUSAN',
                'accent' => 'emerald',
            ];
        }

        abort_if($user->role !== 'admin-sekolah', 403);

        return [
            'company' => $company,
            'routePrefix' => 'adminsekolah.companies.schedule',
            'backUrl' => route('adminsekolah.companies'),
            'layout' => 'layouts.app',
            'roleLabel' => 'ADMIN SEKOLAH',
            'accent' => 'indigo',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildRouteMap(string $routePrefix, Company $company): array
    {
        $isDudi = $routePrefix === 'dudi.schedule';
        $companyParam = $isDudi ? [] : ['company' => $company->id];

        return [
            'prefix' => $routePrefix,
            'company_param' => $companyParam,
            'index' => route($routePrefix, $companyParam),
            'export_excel' => route($routePrefix.'.export', $companyParam),
            'import_excel' => route($routePrefix.'.import', $companyParam),
            'groups_store' => route($routePrefix.'.groups.store', $companyParam),
            'groups_update_template' => route($routePrefix.'.groups.update', array_merge($companyParam, ['group' => '__ID__'])),
            'assign' => route($routePrefix.'.assign', $companyParam),
            'overrides_store' => route($routePrefix.'.overrides.store', $companyParam),
            'flexible_settings' => route($routePrefix.'.flexible-settings', $companyParam),
        ];
    }

    /**
     * Tentukan URL tombol Kembali secara aman (mendukung ?return_to=/... dari menu Pesan Siswa).
     */
    protected function resolveBackUrl(Request $request, Company $company, string $defaultBackUrl): string
    {
        $sessionKey = "company_schedule_back_url.{$company->id}";
        $returnTo = $request->query('return_to');

        if (is_string($returnTo) && $this->isSafeRelativeUrl($returnTo)) {
            $request->session()->put($sessionKey, $returnTo);

            return $returnTo;
        }

        $previousUrl = (string) url()->previous('');
        $isSamePage = $previousUrl !== '' && str_starts_with($previousUrl, $request->url());
        if ($isSamePage && $request->session()->has($sessionKey)) {
            $stored = (string) $request->session()->get($sessionKey);
            if ($this->isSafeRelativeUrl($stored)) {
                return $stored;
            }
        }

        $request->session()->forget($sessionKey);

        return $defaultBackUrl;
    }

    protected function isSafeRelativeUrl(string $url): bool
    {
        $trimmed = trim($url);

        return $trimmed !== ''
            && str_starts_with($trimmed, '/')
            && ! str_starts_with($trimmed, '//')
            && ! str_contains($trimmed, '\\');
    }
}
