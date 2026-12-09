@props([
    'prefix' => 'add',
    'accent' => 'indigo',
])

@php
    $focusClasses = $accent === 'emerald'
        ? 'focus:ring-emerald-500/20 focus:border-emerald-600'
        : 'focus:ring-indigo-500/20 focus:border-indigo-600';
    $checkClasses = $accent === 'emerald'
        ? 'text-emerald-600 focus:ring-emerald-500/20'
        : 'text-indigo-600 focus:ring-indigo-500/20';
    $badgeBg = $accent === 'emerald'
        ? 'peer-checked:bg-emerald-600 peer-checked:border-emerald-600'
        : 'peer-checked:bg-[#0B2B25] peer-checked:border-[#0B2B25]';
    $dailyBadgeBg = $accent === 'emerald'
        ? 'peer-checked:bg-emerald-600 peer-checked:border-emerald-600 peer-checked:text-white'
        : 'peer-checked:bg-indigo-600 peer-checked:border-indigo-600 peer-checked:text-white';
    $days = \App\Models\Company::DAY_NAMES_SHORT;
    $fullDays = \App\Models\Company::DAY_NAMES_FULL;
@endphp

<div class="space-y-3" data-schedule-group="{{ $prefix }}">
    <div>
        <label class="block text-xs font-bold text-slate-700 mb-1.5">Hari Kerja Mingguan</label>
        <select name="work_days" id="{{ $prefix }}-work-days"
                onchange="toggleCompanyScheduleSection('{{ $prefix }}')"
                class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 {{ $focusClasses }} font-semibold text-slate-900">
            <option value="5_days">5 Hari Kerja (Senin s.d. Jumat)</option>
            <option value="6_days">6 Hari Kerja (Senin s.d. Sabtu)</option>
            <option value="7_days">7 Hari Penuh (Senin s.d. Minggu / On Project)</option>
            <option value="custom">Hari Kerja Khusus (Pilih Hari Sen–Min)</option>
        </select>
    </div>

    <div id="{{ $prefix }}-custom-days-box" class="hidden p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2">
        <div class="flex items-center justify-between">
            <span class="text-[11px] font-bold text-slate-700">Pilih Hari Masuk Kerja</span>
            <span class="text-[10px] text-slate-400">Hari yang tidak dicentang dianggap libur</span>
        </div>
        <div class="grid grid-cols-7 gap-1.5">
            @foreach($days as $isoNum => $shortName)
                <label class="cursor-pointer select-none">
                    <input type="checkbox"
                           name="custom_work_days[]"
                           value="{{ $isoNum }}"
                           id="{{ $prefix }}-custom-day-{{ $isoNum }}"
                           onchange="syncCompanyDailyHoursWorkdayHints('{{ $prefix }}')"
                           class="sr-only peer {{ $prefix }}-custom-day-check"
                           {{ in_array($isoNum, [1, 2, 3, 4, 5], true) ? 'checked' : '' }}>
                    <span class="block text-center py-1.5 rounded-xl text-[11px] font-bold border border-slate-200 bg-white text-slate-600 transition-all {{ $badgeBg }} peer-checked:text-white">
                        {{ $shortName }}
                    </span>
                </label>
            @endforeach
        </div>
    </div>

    <div class="p-3.5 rounded-2xl bg-slate-50/80 border border-slate-200/80 space-y-3">
        <div class="flex items-center justify-between gap-3">
            <div>
                <span class="text-xs font-bold text-slate-900 block">Jam Masuk &amp; Pulang Khusus DU/DI</span>
                <span class="text-[11px] text-slate-500 font-medium">Aktifkan jika berbeda dari jam default sekolah</span>
            </div>
            <label class="flex items-center space-x-2 cursor-pointer select-none shrink-0">
                <input type="hidden" name="override_hours" value="0">
                <input type="checkbox"
                       name="override_hours"
                       value="1"
                       id="{{ $prefix }}-override-hours"
                       onchange="toggleCompanyScheduleSection('{{ $prefix }}')"
                       class="w-4 h-4 rounded border-slate-300 cursor-pointer {{ $checkClasses }}">
                <span class="text-xs font-bold text-slate-700">Khusus</span>
            </label>
        </div>

        <div id="{{ $prefix }}-custom-hours-box" class="hidden space-y-3.5 pt-2.5 border-t border-slate-200/60">
            {{-- Jam Default DU/DI untuk hari kerja biasa --}}
            <div class="space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold text-slate-700">Jam Default DU/DI</span>
                    <span class="text-[10px] text-slate-400">Berlaku di semua hari kerja yang tidak dikustomisasi</span>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Mulai Masuk</label>
                        <x-time-24-input name="checkin_start" id="{{ $prefix }}-checkin-start" value="06:00" :required="true" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Batas Telat</label>
                        <x-time-24-input name="checkin_late" id="{{ $prefix }}-checkin-late" value="08:00" :required="true" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Batas Alfa</label>
                        <x-time-24-input name="checkin_alfa" id="{{ $prefix }}-checkin-alfa" value="11:00" :required="true" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Jam Pulang</label>
                        <x-time-24-input name="checkout_start" id="{{ $prefix }}-checkout-start" value="16:00" :required="true" />
                    </div>
                </div>
            </div>

            {{-- Jam Berbeda di Hari Tertentu (Sen-Min) --}}
            <div class="pt-3 border-t border-slate-200/70 space-y-2.5">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <span class="text-[11px] font-bold text-slate-800 block">Jam Khusus Hari Tertentu (Opsional)</span>
                        <span class="text-[10px] text-slate-500">Pilih hari jika jam masuk/pulang berbeda (misal Jumat atau Sabtu pulang lebih cepat)</span>
                    </div>
                </div>

                <div class="grid grid-cols-7 gap-1.5">
                    @foreach($days as $isoNum => $shortName)
                        <label class="cursor-pointer select-none" id="{{ $prefix }}-daily-pill-wrap-{{ $isoNum }}">
                            <input type="hidden" name="daily_work_hours[{{ $isoNum }}][enabled]" value="0">
                            <input type="checkbox"
                                   name="daily_work_hours[{{ $isoNum }}][enabled]"
                                   value="1"
                                   id="{{ $prefix }}-daily-enabled-{{ $isoNum }}"
                                   onchange="toggleCompanyDailyHourDay('{{ $prefix }}', {{ $isoNum }}, true)"
                                   class="sr-only peer {{ $prefix }}-daily-enabled-check"
                                   data-iso-day="{{ $isoNum }}">
                            <span class="block text-center py-1.5 rounded-xl text-[11px] font-bold border border-slate-200 bg-white text-slate-600 hover:border-slate-300 transition-all {{ $dailyBadgeBg }}">
                                {{ $shortName }}
                            </span>
                        </label>
                    @endforeach
                </div>

                {{-- Kartu editor per hari yang diaktifkan --}}
                <div class="space-y-2" id="{{ $prefix }}-daily-cards-wrap">
                    @foreach($fullDays as $isoNum => $fullName)
                        <div id="{{ $prefix }}-daily-card-{{ $isoNum }}"
                             class="hidden p-3 rounded-2xl bg-white border border-slate-200/90 shadow-2xs space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded-lg bg-slate-100 text-slate-800 text-[11px] font-extrabold">
                                        {{ $fullName }}
                                    </span>
                                    <span id="{{ $prefix }}-daily-off-badge-{{ $isoNum }}"
                                          class="hidden px-1.5 py-0.5 rounded-md bg-amber-50 border border-amber-200 text-amber-700 text-[10px] font-bold">
                                        Hari Libur
                                    </span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <button type="button"
                                            onclick="copyDefaultHoursToCompanyDay('{{ $prefix }}', {{ $isoNum }})"
                                            class="text-[10.5px] font-bold text-slate-500 hover:text-slate-800 transition-colors cursor-pointer">
                                        Samakan Default
                                    </button>
                                    <span class="text-slate-300">|</span>
                                    <button type="button"
                                            onclick="disableCompanyDailyHourDay('{{ $prefix }}', {{ $isoNum }})"
                                            class="text-[10.5px] font-bold text-rose-600 hover:text-rose-700 transition-colors cursor-pointer">
                                        Hapus
                                    </button>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 mb-1">Mulai Masuk</label>
                                    <x-time-24-input
                                        name="daily_work_hours[{{ $isoNum }}][checkin_start]"
                                        id="{{ $prefix }}-daily-{{ $isoNum }}-checkin-start"
                                        value="06:00"
                                        :required="false"
                                    />
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 mb-1">Batas Telat</label>
                                    <x-time-24-input
                                        name="daily_work_hours[{{ $isoNum }}][checkin_late]"
                                        id="{{ $prefix }}-daily-{{ $isoNum }}-checkin-late"
                                        value="08:00"
                                        :required="false"
                                    />
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 mb-1">Batas Alfa</label>
                                    <x-time-24-input
                                        name="daily_work_hours[{{ $isoNum }}][checkin_alfa]"
                                        id="{{ $prefix }}-daily-{{ $isoNum }}-checkin-alfa"
                                        value="11:00"
                                        :required="false"
                                    />
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 mb-1">Jam Pulang</label>
                                    <x-time-24-input
                                        name="daily_work_hours[{{ $isoNum }}][checkout_start]"
                                        id="{{ $prefix }}-daily-{{ $isoNum }}-checkout-start"
                                        value="16:00"
                                        :required="false"
                                    />
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <div class="p-3.5 rounded-2xl bg-indigo-50/50 border border-indigo-200/70 space-y-2.5">
        <div class="flex items-center justify-between gap-3">
            <div>
                <span class="text-xs font-bold text-slate-900 block">Mode Shift Fleksibel (Jadwal Tidak Menentu / Dadakan)</span>
                <span class="text-[11px] text-slate-500 font-medium">Siswa memilih shift yang dijalani saat check-in dari daftar grup/shift aktif DU/DI.</span>
            </div>
            <label class="flex items-center space-x-2 cursor-pointer select-none shrink-0">
                <input type="hidden" name="flexible_shift_enabled" value="0">
                <input type="checkbox"
                       name="flexible_shift_enabled"
                       value="1"
                       id="{{ $prefix }}-flexible-shift-enabled"
                       onchange="toggleCompanyScheduleSection('{{ $prefix }}')"
                       class="w-4 h-4 rounded border-slate-300 cursor-pointer {{ $checkClasses }}">
                <span class="text-xs font-bold text-slate-700">Aktif</span>
            </label>
        </div>

        <div id="{{ $prefix }}-flexible-options-box" class="hidden pt-2.5 border-t border-indigo-200/60 space-y-2">
            <label class="flex items-start gap-2.5 cursor-pointer select-none">
                <input type="hidden" name="flexible_skip_auto_alfa" value="0">
                <input type="checkbox"
                       name="flexible_skip_auto_alfa"
                       value="1"
                       id="{{ $prefix }}-flexible-skip-auto-alfa"
                       class="mt-0.5 w-4 h-4 rounded border-slate-300 cursor-pointer {{ $checkClasses }}">
                <span class="text-[11px] text-slate-700 leading-relaxed">
                    <strong class="text-slate-900 block">Tunda Auto-Alfa Otomatis (Libur Acak)</strong>
                    Jika aktif, siswa yang tidak check-in tidak langsung dicap <strong>Alfa</strong> oleh sistem otomatis (cocok bila hari libur siswa acak tiap minggu). Pembimbing/Admin tetap bisa mencatat alfa manual bila benar bolos.
                </span>
            </label>
            <p class="text-[10.5px] text-indigo-700/90 font-medium">
                Tip: Pastikan minimal 1 template shift aktif sudah dibuat pada menu <strong>Jadwal &amp; Shift</strong> perusahaan ini.
            </p>
        </div>
    </div>
</div>

@once
<script>
    (function () {
        const setTimeVal = function (id, val) {
            if (typeof window.setTime24Value === 'function') {
                window.setTime24Value(id, val);
            } else {
                const el = document.getElementById(id);
                if (el) el.value = val;
            }
        };

        const getTimeVal = function (id, fallback) {
            const el = document.getElementById(id);
            const raw = el && el.value ? String(el.value).trim() : '';
            return raw ? raw.slice(0, 5) : fallback;
        };

        const getActiveWorkDays = function (prefix) {
            const workDaysEl = document.getElementById(prefix + '-work-days');
            const mode = workDaysEl ? workDaysEl.value : '5_days';
            if (mode === '7_days') return [1, 2, 3, 4, 5, 6, 7];
            if (mode === '6_days') return [1, 2, 3, 4, 5, 6];
            if (mode === 'custom') {
                const checked = [];
                document.querySelectorAll('.' + prefix + '-custom-day-check:checked').forEach(el => {
                    checked.push(Number(el.value));
                });
                return checked;
            }
            return [1, 2, 3, 4, 5];
        };

        window.syncCompanyDailyHoursWorkdayHints = function (prefix) {
            const activeDays = getActiveWorkDays(prefix);
            for (let day = 1; day <= 7; day++) {
                const isWorkDay = activeDays.includes(day);
                const pillWrap = document.getElementById(prefix + '-daily-pill-wrap-' + day);
                const offBadge = document.getElementById(prefix + '-daily-off-badge-' + day);
                const check = document.getElementById(prefix + '-daily-enabled-' + day);

                if (pillWrap) {
                    const isChecked = check && check.checked;
                    pillWrap.classList.toggle('opacity-50', !isWorkDay && !isChecked);
                }
                if (offBadge) {
                    offBadge.classList.toggle('hidden', isWorkDay);
                }
            }
        };

        window.copyDefaultHoursToCompanyDay = function (prefix, day) {
            setTimeVal(prefix + '-daily-' + day + '-checkin-start', getTimeVal(prefix + '-checkin-start', '06:00'));
            setTimeVal(prefix + '-daily-' + day + '-checkin-late', getTimeVal(prefix + '-checkin-late', '08:00'));
            setTimeVal(prefix + '-daily-' + day + '-checkin-alfa', getTimeVal(prefix + '-checkin-alfa', '11:00'));
            setTimeVal(prefix + '-daily-' + day + '-checkout-start', getTimeVal(prefix + '-checkout-start', '16:00'));
        };

        window.toggleCompanyDailyHourDay = function (prefix, day, fromUserInteraction = false) {
            const check = document.getElementById(prefix + '-daily-enabled-' + day);
            const card = document.getElementById(prefix + '-daily-card-' + day);
            if (!check || !card) return;

            const enabled = Boolean(check.checked);
            card.classList.toggle('hidden', !enabled);

            if (enabled && fromUserInteraction && !card.dataset.initialized) {
                window.copyDefaultHoursToCompanyDay(prefix, day);
                card.dataset.initialized = '1';
            }

            window.syncCompanyDailyHoursWorkdayHints(prefix);
        };

        window.disableCompanyDailyHourDay = function (prefix, day) {
            const check = document.getElementById(prefix + '-daily-enabled-' + day);
            if (check) {
                check.checked = false;
                window.toggleCompanyDailyHourDay(prefix, day, false);
            }
        };

        window.toggleCompanyScheduleSection = function (prefix) {
            const workDaysEl = document.getElementById(prefix + '-work-days');
            const customDaysBox = document.getElementById(prefix + '-custom-days-box');
            if (workDaysEl && customDaysBox) {
                customDaysBox.classList.toggle('hidden', workDaysEl.value !== 'custom');
            }

            const overrideCheck = document.getElementById(prefix + '-override-hours');
            const customHoursBox = document.getElementById(prefix + '-custom-hours-box');
            if (overrideCheck && customHoursBox) {
                customHoursBox.classList.toggle('hidden', !overrideCheck.checked);
            }

            const flexCheck = document.getElementById(prefix + '-flexible-shift-enabled');
            const flexBox = document.getElementById(prefix + '-flexible-options-box');
            const flexSkipCheck = document.getElementById(prefix + '-flexible-skip-auto-alfa');
            if (flexCheck && flexBox) {
                flexBox.classList.toggle('hidden', !flexCheck.checked);
                if (!flexCheck.checked && flexSkipCheck) {
                    flexSkipCheck.checked = false;
                }
            }

            window.syncCompanyDailyHoursWorkdayHints(prefix);
        };

        window.populateCompanyScheduleFields = function (prefix, data) {
            const workDaysEl = document.getElementById(prefix + '-work-days');
            if (workDaysEl) {
                workDaysEl.value = data.work_days || '5_days';
            }

            const selectedDays = Array.isArray(data.custom_work_days) && data.custom_work_days.length > 0
                ? data.custom_work_days.map(Number)
                : [1, 2, 3, 4, 5];

            document.querySelectorAll('.' + prefix + '-custom-day-check').forEach(el => {
                el.checked = selectedDays.includes(Number(el.value));
            });

            const overrideCheck = document.getElementById(prefix + '-override-hours');
            if (overrideCheck) {
                overrideCheck.checked = Boolean(data.override_hours);
            }

            const flexCheck = document.getElementById(prefix + '-flexible-shift-enabled');
            if (flexCheck) {
                flexCheck.checked = Boolean(data.flexible_shift_enabled);
            }

            const flexSkipCheck = document.getElementById(prefix + '-flexible-skip-auto-alfa');
            if (flexSkipCheck) {
                flexSkipCheck.checked = Boolean(data.flexible_shift_enabled) && Boolean(data.flexible_skip_auto_alfa);
            }

            const hours = data.custom_work_hours || {};
            const formatTime = (val, fallback) => val ? String(val).slice(0, 5) : fallback;

            const baseStart = formatTime(hours.checkin_start, '06:00');
            const baseLate = formatTime(hours.checkin_late, '08:00');
            const baseAlfa = formatTime(hours.checkin_alfa, '11:00');
            const baseOut = formatTime(hours.checkout_start, '16:00');

            setTimeVal(prefix + '-checkin-start', baseStart);
            setTimeVal(prefix + '-checkin-late', baseLate);
            setTimeVal(prefix + '-checkin-alfa', baseAlfa);
            setTimeVal(prefix + '-checkout-start', baseOut);

            const byDay = (hours && typeof hours.by_day === 'object' && hours.by_day !== null)
                ? hours.by_day
                : {};

            for (let day = 1; day <= 7; day++) {
                const entry = byDay[String(day)] || byDay[day] || null;
                const check = document.getElementById(prefix + '-daily-enabled-' + day);
                const card = document.getElementById(prefix + '-daily-card-' + day);

                if (check) {
                    check.checked = Boolean(entry);
                }
                if (card) {
                    if (entry) {
                        card.dataset.initialized = '1';
                    } else {
                        delete card.dataset.initialized;
                    }
                }

                setTimeVal(prefix + '-daily-' + day + '-checkin-start', entry ? formatTime(entry.checkin_start, baseStart) : baseStart);
                setTimeVal(prefix + '-daily-' + day + '-checkin-late', entry ? formatTime(entry.checkin_late, baseLate) : baseLate);
                setTimeVal(prefix + '-daily-' + day + '-checkin-alfa', entry ? formatTime(entry.checkin_alfa, baseAlfa) : baseAlfa);
                setTimeVal(prefix + '-daily-' + day + '-checkout-start', entry ? formatTime(entry.checkout_start, baseOut) : baseOut);

                window.toggleCompanyDailyHourDay(prefix, day, false);
            }

            window.toggleCompanyScheduleSection(prefix);
        };
    })();
</script>
@endonce
