@extends(\App\Services\DeviceService::teacherLayout())

@section('page_title', 'Monitoring Absensi Siswa Binaan')
@section('page_subtitle', 'Pantau catatan jam masuk, jam pulang, dan status presensi harian siswa')

@section('content')
@if(\App\Services\DeviceService::isTeacherMobile())
    @include('teacher.partials.monitoring-mobile')
@else
<div class="w-full space-y-6">

    <!-- Enterprise Hero Banner -->
    <x-page-header 
        title="Monitoring Presensi Siswa Binaan" 
        subtitle="Log kehadiran real-time, waktu check-in/out harian, rekam jejak kedisiplinan, dan verifikasi kehadiran siswa binaan."
        badge="GURU PEMBIMBING"
    >
        <x-button type="button" variant="secondary" size="sm" onclick="window.location.href='{{ route('guru.requests') }}'">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            <span>Verifikasi Izin & Sakit</span>
        </x-button>
        <x-button type="button" variant="secondary" size="sm" onclick="window.location.href='{{ route('guru.journals') }}'">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            <span>Review Jurnal</span>
        </x-button>
        <x-button type="button" variant="primary" size="sm" onclick="openOverrideAttendanceModal()">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
            <span>Override Presensi (Kendala HP)</span>
        </x-button>
    </x-page-header>

    @if(isset($pendingResetRequests) && $pendingResetRequests->isNotEmpty())
        <div class="mb-5 p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 shadow-sm animate-fade-in-up">
            <div class="flex items-center gap-2 mb-2 font-bold text-sm">
                <svg class="w-5 h-5 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span>Permohonan Reset Kata Sandi Siswa Masuk ({{ $pendingResetRequests->count() }})</span>
            </div>
            <p class="text-xs text-amber-800 mb-3">Siswa bimbingan berikut mengajukan reset sandi melalui halaman lupa password:</p>
            <div class="space-y-2">
                @foreach($pendingResetRequests as $req)
                    <div class="flex flex-wrap items-center justify-between gap-2 p-2.5 bg-white rounded-xl border border-amber-100 text-xs">
                        <div>
                            <span class="font-bold text-slate-800">{{ $req->student->user?->name ?? 'Siswa' }}</span>
                            <span class="text-slate-500 font-mono ml-1">({{ $req->student->nisn }})</span>
                            <span class="text-slate-400 mx-1">·</span>
                            <span class="text-slate-600">{{ $req->email }}</span>
                            <span class="text-slate-400 text-[10px] ml-2">Diajukan: {{ $req->created_at->diffForHumans() }}</span>
                        </div>
                        <form method="POST" action="{{ route('guru.students.reset-password', $req->student) }}" class="inline" onsubmit="var p = prompt('Kata sandi baru sementara siswa (min. 8 karakter). Kosongkan untuk dibuatkan otomatis:'); if (p === null) return false; this.new_password.value = p; return confirm('Reset kata sandi siswa ini sekarang?');">
                            @csrf
                            <input type="hidden" name="new_password" value="">
                            <button type="submit" class="px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs transition-colors shadow-sm cursor-pointer">
                                Reset Kata Sandi Sekarang
                            </button>
                        </form>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Top KPI Metrics -->
    @php
        $unrecordedStudents = $unrecordedStudents ?? collect();
        $unrecordedTargetDate = $unrecordedTargetDate ?? \Carbon\Carbon::today()->toDateString();
        $unrecordedDateIsToday = $unrecordedDateIsToday ?? true;
        $unrecordedDateIsFuture = $unrecordedDateIsFuture ?? false;
        $unrecordedCount = $stats['unrecorded'] ?? $unrecordedStudents->count();
    @endphp
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
        <x-stat-card 
            title="Total Log Kehadiran" 
            :value="$stats['total'] ?? $attendances->total()" 
            subtitle="Rekaman presensi terdata"
            color="indigo"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Hadir Tepat Waktu" 
            :value="$stats['hadir'] ?? 0" 
            subtitle="Hadir tepat waktu terverifikasi"
            color="emerald"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Terlambat Masuk" 
            :value="$stats['late'] ?? 0" 
            subtitle="Perlu pembinaan disiplin"
            :color="($stats['late'] ?? 0) > 0 ? 'amber' : 'indigo'"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Izin, Sakit & Dinas" 
            :value="$stats['leave'] ?? 0" 
            subtitle="Permohonan & penugasan luar"
            color="blue"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <a href="{{ route('guru.monitoring', array_filter(['date' => request('date'), 'status' => 'belum_absen'])) }}" class="block focus:outline-none">
            <x-stat-card 
                title="Belum Absen" 
                :value="$unrecordedCount" 
                :subtitle="$unrecordedDateIsToday ? 'Belum check-in hari ini' : 'Belum check-in tgl dipilih'"
                :color="$unrecordedCount > 0 ? 'rose' : 'emerald'"
                class="{{ request('status') === 'belum_absen' ? 'ring-2 ring-rose-500 border-rose-300' : '' }}"
            >
                <x-slot:icon>
                    <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                </x-slot:icon>
            </x-stat-card>
        </a>
    </div>

    <!-- Filter Card -->
    <x-card noPadding class="p-4 sm:p-5 bg-white border border-slate-200/80">
        <form method="GET" class="grid grid-cols-1 sm:grid-cols-12 gap-3.5 items-end">
            <div class="sm:col-span-5">
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Pilih Tanggal Presensi</label>
                <input type="date" name="date" value="{{ request('date') }}" 
                       class="w-full text-xs font-semibold px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 text-slate-800">
            </div>
            <div class="sm:col-span-4">
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Filter Status Kehadiran</label>
                <select name="status" 
                        class="w-full text-xs font-semibold px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 text-slate-800">
                    <option value="">-- Semua Status Kehadiran --</option>
                    <option value="belum_absen" {{ request('status') === 'belum_absen' ? 'selected' : '' }}>Belum Absen ({{ $unrecordedCount }})</option>
                    <option value="hadir" {{ request('status') === 'hadir' ? 'selected' : '' }}>Hadir Tepat Waktu</option>
                    <option value="terlambat" {{ request('status') === 'terlambat' ? 'selected' : '' }}>Terlambat</option>
                    <option value="izin" {{ request('status') === 'izin' ? 'selected' : '' }}>Izin Resmi</option>
                    <option value="sakit" {{ request('status') === 'sakit' ? 'selected' : '' }}>Sakit</option>
                    <option value="dinas_luar" {{ request('status') === 'dinas_luar' ? 'selected' : '' }}>Dinas Luar</option>
                    <option value="luar_kantor" {{ request('status') === 'luar_kantor' ? 'selected' : '' }}>WFH / Luar Kantor</option>
                    <option value="alfa" {{ request('status') === 'alfa' ? 'selected' : '' }}>Alfa (Tanpa Keterangan)</option>
                </select>
            </div>
            <div class="sm:col-span-3 flex items-center gap-2">
                <button type="submit" class="flex-1 py-2.5 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs shadow-xs shadow-indigo-600/20 transition-all cursor-pointer">
                    Terapkan Filter
                </button>
                @if(request()->filled('date') || request()->filled('status'))
                    <a href="{{ route('guru.monitoring') }}" class="px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 font-bold text-xs transition-colors" title="Reset filter">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </x-card>

    @if(request('status') === 'belum_absen')
        @include('teacher.partials.unrecorded-desktop-section', [
            'unrecordedStudents' => $unrecordedStudents,
            'unrecordedTargetDate' => $unrecordedTargetDate,
            'unrecordedDateIsToday' => $unrecordedDateIsToday,
            'unrecordedDateIsFuture' => $unrecordedDateIsFuture,
            'isDedicatedFilter' => true,
        ])
    @else
        @if(!request()->filled('status') && $unrecordedStudents->isNotEmpty())
            @include('teacher.partials.unrecorded-desktop-section', [
                'unrecordedStudents' => $unrecordedStudents,
                'unrecordedTargetDate' => $unrecordedTargetDate,
                'unrecordedDateIsToday' => $unrecordedDateIsToday,
                'unrecordedDateIsFuture' => $unrecordedDateIsFuture,
                'isDedicatedFilter' => false,
            ])
        @endif

        <!-- Table Card -->
    <x-card noPadding>
        {{-- Mobile Responsive Card List (Visible on Mobile screens, hidden on Desktop) --}}
        <div class="block lg:hidden p-3.5 space-y-3 bg-slate-50/50">
            @forelse($attendances as $a)
                @php
                    $detailPayload = [
                        'studentName' => $a->studentPkl->student->user->name ?? 'Siswa',
                        'studentNisn' => $a->studentPkl->student->nisn ?? '-',
                        'companyName' => $a->studentPkl->company->name ?? '-',
                        'date' => \Carbon\Carbon::parse($a->date)->format('d/m/Y'),
                        'checkinTime' => $a->checkin_time ? substr($a->checkin_time, 0, 5) : null,
                        'checkoutTime' => $a->checkout_time ? substr($a->checkout_time, 0, 5) : null,
                        'status' => $a->status,
                        'photoUrl' => $a->checkin_photo_path ? $a->checkin_photo_url : null,
                        'checkoutPhotoUrl' => $a->checkout_photo_path ? $a->checkout_photo_url : null,
                        'isWithinRadius' => $a->is_within_radius,
                        'isCheckoutWithinRadius' => $a->is_checkout_within_radius,
                        'studentLat' => $a->checkin_lat ? (float) $a->checkin_lat : null,
                        'studentLng' => $a->checkin_lng ? (float) $a->checkin_lng : null,
                        'checkoutLat' => $a->checkout_lat ? (float) $a->checkout_lat : null,
                        'checkoutLng' => $a->checkout_lng ? (float) $a->checkout_lng : null,
                        'companyLat' => $a->studentPkl->company->latitude ? (float) $a->studentPkl->company->latitude : null,
                        'companyLng' => $a->studentPkl->company->longitude ? (float) $a->studentPkl->company->longitude : null,
                        'radiusMeters' => $a->studentPkl->company->radius_meters ?? null,
                        'notes' => $a->checkout_notes ?? '',
                        'faceStatus' => $a->checkin_face_status ?? $a->checkout_face_status,
                        'faceScore' => $a->checkin_face_score ?? $a->checkout_face_score,
                        'faceFlagLabel' => $a->checkin_face_flag_label ?? $a->checkout_face_flag_label,
                        'faceReferenceUrl' => $a->checkin_face_reference_url
                            ?? $a->checkout_face_reference_url
                            ?? ($a->studentPkl?->faceProfile?->anchor_sample_id
                                ? route('secure.file', ['type' => 'wajah-sampel', 'id' => $a->studentPkl->faceProfile->anchor_sample_id])
                                : null),
                    ];
                @endphp
                <div class="bg-white rounded-2xl border {{ $a->is_within_radius === false ? 'border-rose-200 bg-rose-50/20' : 'border-slate-200/80' }} p-3.5 shadow-2xs space-y-3 transition-all">
                    <div class="flex items-start justify-between gap-2.5">
                        <div class="flex items-center space-x-2.5 min-w-0">
                            <div class="w-9 h-9 rounded-xl bg-indigo-50 border border-indigo-100 text-indigo-700 font-black text-xs flex items-center justify-center shrink-0">
                                {{ substr($a->studentPkl->student->user->name ?? 'S', 0, 1) }}
                            </div>
                            <div class="min-w-0">
                                <h4 class="font-extrabold text-slate-900 text-xs truncate">{{ $a->studentPkl->student->user->name }}</h4>
                                <p class="text-[10px] text-slate-500 font-mono truncate">{{ $a->studentPkl->company->name ?? 'Mitra DU/DI' }}</p>
                            </div>
                        </div>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold shrink-0 {{ $a->status === 'hadir' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : ($a->status === 'terlambat' ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-slate-100 text-slate-700') }}">
                            <span class="w-1.5 h-1.5 rounded-full {{ $a->status === 'hadir' ? 'bg-emerald-500' : ($a->status === 'terlambat' ? 'bg-amber-500' : 'bg-slate-400') }}"></span>
                            {{ ucfirst(str_replace('_', ' ', $a->status)) }}
                        </span>
                    </div>

                    <x-shift-status-badge :attendance="$a" />

                    <div class="grid grid-cols-2 gap-2 text-[11px] bg-slate-50 rounded-xl p-2.5 border border-slate-100">
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 block uppercase tracking-wider">Jam Masuk</span>
                            <span class="font-mono font-bold text-slate-800">{{ $a->checkin_time ? substr($a->checkin_time, 0, 5) . ' WIB' : '—' }}</span>
                        </div>
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 block uppercase tracking-wider">Jam Pulang</span>
                            <span class="font-mono font-bold text-slate-800">{{ $a->checkout_time ? substr($a->checkout_time, 0, 5) . ' WIB' : '—' }}</span>
                        </div>
                    </div>

                    @if($a->is_within_radius === false)
                        <div class="flex items-center gap-1.5 text-[10px] font-bold text-rose-700 bg-rose-50 px-2.5 py-1.5 rounded-xl border border-rose-200">
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            <span>Terdeteksi di luar radius kantor mitra</span>
                        </div>
                    @endif

                    @if($a->isAnyFaceFlagged())
                        <button type="button" onclick='showAttendanceDetail(@json($detailPayload))' class="w-full flex items-center justify-between gap-1.5 text-[10px] font-extrabold text-rose-700 bg-rose-50 hover:bg-rose-100 px-2.5 py-1.5 rounded-xl border border-rose-200 cursor-pointer text-left">
                            <span class="flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5 shrink-0 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                <span>{{ $a->checkin_face_flag_label ?? $a->checkout_face_flag_label }}</span>
                            </span>
                            <span class="underline">Bandingkan Foto</span>
                        </button>
                    @endif

                    <div class="flex items-center justify-between pt-1 border-t border-slate-100">
                        <span class="text-[10px] text-slate-400 font-mono">{{ \Carbon\Carbon::parse($a->date)->isoFormat('dddd, D MMM') }}</span>
                        <div class="flex items-center gap-1.5">
                            @if($a->checkin_photo_path)
                                <button type="button" onclick="openImageLightbox('{{ $a->checkin_photo_url }}')" class="p-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 transition-colors" title="Lihat Swafoto">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><circle cx="12" cy="13" r="4"/></svg>
                                </button>
                            @endif
                            @if($a->canOverrideCheckin())
                                <button type="button"
                                        onclick='openOverrideAttendanceModal({{ $a->student_pkl_id }}, "{{ \Carbon\Carbon::parse($a->date)->toDateString() }}", "{{ $a->status }}", "{{ $a->checkin_time ? substr($a->checkin_time, 0, 5) : '07:30' }}", "", "checkin")'
                                        class="px-2 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-800 font-extrabold text-[11px] inline-flex items-center gap-1 transition-all cursor-pointer">
                                    <span>Override Masuk</span>
                                </button>
                            @endif
                            @if($a->canOverrideCheckout())
                                <button type="button"
                                        onclick='openOverrideAttendanceModal({{ $a->student_pkl_id }}, "{{ \Carbon\Carbon::parse($a->date)->toDateString() }}", "{{ $a->status }}", "{{ $a->checkin_time ? substr($a->checkin_time, 0, 5) : '07:30' }}", "", "checkout")'
                                        class="px-2 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-extrabold text-[11px] inline-flex items-center gap-1 transition-all cursor-pointer">
                                    <span>Override Pulang</span>
                                </button>
                            @endif
                            @if($a->isCheckinOverridden() || $a->isCheckoutOverridden())
                                <span class="px-2 py-0.5 rounded-lg bg-slate-100 text-slate-600 font-bold text-[10px] border border-slate-200">
                                    {{ $a->isCheckinOverridden() && $a->isCheckoutOverridden() ? 'Masuk & Pulang Di-override' : ($a->isCheckoutOverridden() ? 'Pulang Di-override' : 'Masuk Di-override') }}
                                </span>
                            @endif
                            @php
                                $respGuruShifts = $a->studentPkl?->company?->workGroups?->where('is_active', true)->values() ?? collect();
                                $canVerifyRespGuru = $a->isPresentForJournal() && ($a->is_flexible_shift || ($a->studentPkl?->company?->isFlexibleShiftEnabled() && $respGuruShifts->isNotEmpty()));
                                $respShiftPayload = $canVerifyRespGuru ? [
                                    'actionUrl' => route('guru.attendances.verify-shift', $a),
                                    'studentName' => $a->studentPkl->student->user->name ?? 'Siswa',
                                    'companyName' => $a->studentPkl->company->name ?? '',
                                    'dateLabel' => \Carbon\Carbon::parse($a->date)->format('d/m/Y'),
                                    'checkinTime' => $a->checkin_time ? substr($a->checkin_time, 0, 5) : null,
                                    'currentShiftName' => $a->effective_shift_label ?? 'Default DU/DI',
                                    'currentStatus' => $a->status,
                                    'currentWorkGroupId' => $a->work_group_id,
                                    'verificationStatus' => $a->shift_verification_status,
                                    'verificationNotes' => $a->shift_verification_notes ?? '',
                                    'shifts' => $respGuruShifts->map(fn ($g) => [
                                        'id' => (int) $g->id,
                                        'name' => $g->name,
                                        'hours_label' => $g->override_hours && is_array($g->custom_work_hours)
                                            ? substr((string) ($g->custom_work_hours['checkin_late'] ?? ''), 0, 5).'–'.substr((string) ($g->custom_work_hours['checkout_start'] ?? ''), 0, 5)
                                            : 'Default DU/DI',
                                    ])->all(),
                                ] : null;
                            @endphp
                            @if($canVerifyRespGuru)
                                <button type="button"
                                        onclick='openShiftVerifyModal(@json($respShiftPayload))'
                                        class="px-2 py-1 rounded-lg {{ $a->isShiftPendingVerification() ? 'bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-300' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200' }} font-extrabold text-[11px] inline-flex items-center gap-1 transition-all cursor-pointer">
                                    <span>{{ $a->isShiftPendingVerification() ? 'ACC Shift' : 'Shift' }}</span>
                                </button>
                            @endif
                            <button type="button" onclick='showAttendanceDetail(@json($detailPayload))' class="px-2.5 py-1 rounded-lg bg-[#0B2B25] hover:bg-[#12382F] text-[#C6F26B] font-extrabold text-[11px] inline-flex items-center gap-1 transition-all cursor-pointer">
                                <span>Detail</span>
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                            </button>
                        </div>
                    </div>
                </div>
            @empty
                <div class="py-8">
                    <x-empty-state title="Tidak Ada Data Kehadiran" description="Tidak ditemukan rekaman presensi pada filter ini." />
                </div>
            @endforelse
        </div>

        {{-- Desktop Table View (Visible on Desktop/Laptop screens, hidden on Mobile) --}}
        <div class="hidden lg:block overflow-x-auto custom-scrollbar">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50/80 text-slate-500 border-b border-slate-200/80 font-extrabold uppercase text-[10px] tracking-wider">
                    <tr>
                        <th class="py-3 px-4">Siswa &amp; Mitra DU/DI</th>
                        <th class="py-3 px-3">Waktu Presensi</th>
                        <th class="py-3 px-2.5 text-center">Foto</th>
                        <th class="py-3 px-3">Lokasi &amp; GPS</th>
                        <th class="py-3 px-3">Status &amp; Catatan</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium">
                    @forelse($attendances as $a)
                        @php
                            $detailPayload = [
                                'studentName' => $a->studentPkl->student->user->name ?? 'Siswa',
                                'studentNisn' => $a->studentPkl->student->nisn ?? '-',
                                'companyName' => $a->studentPkl->company->name ?? '-',
                                'date' => \Carbon\Carbon::parse($a->date)->format('d/m/Y'),
                                'checkinTime' => $a->checkin_time ? substr($a->checkin_time, 0, 5) : null,
                                'checkoutTime' => $a->checkout_time ? substr($a->checkout_time, 0, 5) : null,
                                'status' => $a->status,
                                'photoUrl' => $a->checkin_photo_path ? $a->checkin_photo_url : null,
                                'checkoutPhotoUrl' => $a->checkout_photo_path ? $a->checkout_photo_url : null,
                                'isWithinRadius' => $a->is_within_radius,
                                'isCheckoutWithinRadius' => $a->is_checkout_within_radius,
                                'studentLat' => $a->checkin_lat ? (float) $a->checkin_lat : null,
                                'studentLng' => $a->checkin_lng ? (float) $a->checkin_lng : null,
                                'checkoutLat' => $a->checkout_lat ? (float) $a->checkout_lat : null,
                                'checkoutLng' => $a->checkout_lng ? (float) $a->checkout_lng : null,
                                'companyLat' => $a->studentPkl->company->latitude ? (float) $a->studentPkl->company->latitude : null,
                                'companyLng' => $a->studentPkl->company->longitude ? (float) $a->studentPkl->company->longitude : null,
                                'radiusMeters' => $a->studentPkl->company->radius_meters ?? null,
                                'notes' => $a->checkout_notes ?? '',
                                'faceStatus' => $a->checkin_face_status ?? $a->checkout_face_status,
                                'faceScore' => $a->checkin_face_score ?? $a->checkout_face_score,
                                'faceFlagLabel' => $a->checkin_face_flag_label ?? $a->checkout_face_flag_label,
                                'faceReferenceUrl' => $a->checkin_face_reference_url
                                    ?? $a->checkout_face_reference_url
                                    ?? ($a->studentPkl?->faceProfile?->anchor_sample_id
                                        ? route('secure.file', ['type' => 'wajah-sampel', 'id' => $a->studentPkl->faceProfile->anchor_sample_id])
                                        : null),
                            ];
                        @endphp
                        <tr class="hover:bg-slate-50/70 transition-colors group">
                            <td class="py-3 px-4 max-w-[220px]">
                                <div class="flex items-center space-x-2.5">
                                    <div class="w-8 h-8 rounded-xl bg-indigo-50 border border-indigo-100 text-indigo-700 font-black text-xs flex items-center justify-center shrink-0 shadow-xs shadow-indigo-600/10">
                                        {{ substr($a->studentPkl->student->user->name, 0, 1) }}
                                    </div>
                                    <div class="min-w-0">
                                        <a href="{{ route('guru.students.show', $a->studentPkl->student) }}" class="font-bold text-slate-900 hover:text-indigo-700 hover:underline block truncate text-xs transition-colors" title="Lihat profil lengkap {{ $a->studentPkl->student->user->name }}">{{ $a->studentPkl->student->user->name }}</a>
                                        <span class="text-[10.5px] font-semibold text-indigo-900 block truncate" title="{{ $a->studentPkl->company->name }}">{{ $a->studentPkl->company->name }}</span>
                                        <span class="text-[10px] text-slate-400 font-mono block">NISN: {{ $a->studentPkl->student->nisn }}</span>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3 px-3 font-mono text-[11px] text-slate-700 whitespace-nowrap">
                                <div class="font-bold text-slate-800 mb-1">{{ \Carbon\Carbon::parse($a->date)->format('d/m/Y') }}</div>
                                <div class="flex items-center gap-1.5 text-[10.5px]">
                                    <span class="text-[9px] font-bold uppercase text-slate-400">In:</span>
                                    @if($a->checkin_time)
                                        <span class="font-bold text-slate-900 bg-slate-100 px-1 py-0.5 rounded">{{ substr($a->checkin_time, 0, 5) }}</span>
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                    <span class="text-[9px] font-bold uppercase text-slate-400">Out:</span>
                                    @if($a->checkout_time)
                                        <span class="font-bold text-slate-700 bg-slate-100 px-1 py-0.5 rounded">{{ substr($a->checkout_time, 0, 5) }}</span>
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </div>
                            </td>
                            <td class="py-3 px-2.5 text-center whitespace-nowrap">
                                @if($a->checkin_photo_path)
                                    <button type="button" 
                                            onclick="openImageLightbox('{{ $a->checkin_photo_url }}')" 
                                            class="inline-block group cursor-pointer relative" 
                                            title="Klik untuk melihat swafoto ukuran besar">
                                        <img src="{{ $a->checkin_photo_url }}" 
                                             class="w-9 h-9 rounded-xl object-cover border border-slate-200 shadow-2xs group-hover:scale-110 group-hover:border-indigo-400 transition-all" 
                                             alt="Swafoto {{ $a->studentPkl->student->user->name }}">
                                        <span class="absolute -bottom-1 -right-1 w-4 h-4 rounded-full bg-indigo-600 text-white flex items-center justify-center shadow-xs">
                                            <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                        </span>
                                    </button>
                                @else
                                    <span class="inline-flex items-center gap-1 text-[10px] text-slate-400 font-medium italic bg-slate-100/80 px-1.5 py-1 rounded-lg">
                                        Tanpa Foto
                                    </span>
                                @endif
                            </td>
                            <td class="py-3 px-3 whitespace-nowrap">
                                <div class="space-y-1">
                                    <div>
                                        @if($a->is_within_radius === true)
                                            <x-badge variant="success" size="xs">Dalam Radius</x-badge>
                                        @elseif($a->is_within_radius === false)
                                            <x-badge variant="danger" size="xs">Luar Radius</x-badge>
                                        @else
                                            <span class="text-[10px] text-slate-400 font-mono">-</span>
                                        @endif
                                    </div>
                                    @if($a->checkin_lat && $a->checkin_lng)
                                        <div>
                                            <a href="https://www.google.com/maps?q={{ $a->checkin_lat }},{{ $a->checkin_lng }}" 
                                               target="_blank" 
                                               rel="noopener noreferrer" 
                                               class="inline-flex items-center gap-1 text-[10px] font-bold text-indigo-600 hover:text-indigo-800 hover:underline" 
                                               title="Buka titik koordinat presensi siswa di Google Maps">
                                                <svg class="w-3 h-3 text-rose-500 shrink-0" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5a2.5 2.5 0 010-5 2.5 2.5 0 010 5z"/></svg>
                                                <span>Peta GPS</span>
                                            </a>
                                        </div>
                                    @endif
                                </div>
                            </td>
                            <td class="py-3 px-3 max-w-[165px]">
                                <x-badge :variant="$a->status" size="xs">
                                    {{ strtoupper(str_replace('_', ' ', $a->status)) }}
                                </x-badge>
                                <x-shift-status-badge :attendance="$a" />
                                @if($a->isAnyFaceFlagged())
                                    <button type="button"
                                            onclick='showAttendanceDetail(@json($detailPayload))'
                                            class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-extrabold bg-rose-100 hover:bg-rose-200 text-rose-700 border border-rose-300 cursor-pointer"
                                            title="Klik untuk membuka foto perbandingan wajah siswa">
                                        <span>{{ $a->checkin_face_flag_label ?? $a->checkout_face_flag_label }}</span>
                                    </button>
                                @endif
                                @if($a->checkout_notes)
                                    <span class="block text-[10.5px] text-slate-500 truncate mt-1" title="{{ $a->checkout_notes }}">
                                        {{ $a->checkout_notes }}
                                    </span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-right">
                                <div class="flex flex-wrap items-center justify-end gap-1">
                                    @if(in_array($a->studentPkl->status, ['assigned', 'active'], true))
                                        <form method="POST" action="{{ route('guru.students.reset-password', $a->studentPkl->student) }}" class="inline" onsubmit="var p = prompt('Kata sandi sementara siswa (min. 8 karakter). Kosongkan untuk dibuatkan otomatis:'); if (p === null) return false; this.new_password.value = p; return confirm('Reset kata sandi siswa ini? Siswa wajib menggantinya saat login berikutnya.');">
                                            @csrf
                                            <input type="hidden" name="new_password" value="">
                                            <button type="submit" class="py-1 px-2 rounded-lg border border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-800 font-bold text-[10.5px] cursor-pointer whitespace-nowrap" title="Reset kata sandi siswa">Reset</button>
                                        </form>
                                    @endif
                                    @if($a->canOverrideCheckin())
                                        <button type="button"
                                                onclick='openOverrideAttendanceModal({{ $a->student_pkl_id }}, "{{ \Carbon\Carbon::parse($a->date)->toDateString() }}", "{{ $a->status }}", "{{ $a->checkin_time ? substr($a->checkin_time, 0, 5) : '07:30' }}", "", "checkin")'
                                                class="py-1 px-2 rounded-lg border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 font-bold text-[10.5px] shadow-2xs transition-all cursor-pointer inline-flex items-center gap-1 whitespace-nowrap"
                                                title="Override / Koreksi Presensi Masuk & Status (Kendala HP)">
                                            <svg class="w-3 h-3 text-indigo-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                            <span>Override Masuk</span>
                                        </button>
                                    @endif
                                    @if($a->canOverrideCheckout())
                                        <button type="button"
                                                onclick='openOverrideAttendanceModal({{ $a->student_pkl_id }}, "{{ \Carbon\Carbon::parse($a->date)->toDateString() }}", "{{ $a->status }}", "{{ $a->checkin_time ? substr($a->checkin_time, 0, 5) : '07:30' }}", "", "checkout")'
                                                class="py-1 px-2 rounded-lg border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-bold text-[10.5px] shadow-2xs transition-all cursor-pointer inline-flex items-center gap-1 whitespace-nowrap"
                                                title="Override Absen Pulang Siswa (Kendala HP)">
                                            <svg class="w-3 h-3 text-emerald-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                                            <span>Override Pulang</span>
                                        </button>
                                    @endif
                                    @if($a->isCheckinOverridden() || $a->isCheckoutOverridden())
                                        <span class="py-1 px-1.5 rounded-lg border border-slate-200 bg-slate-100 text-slate-600 font-bold text-[10px] inline-flex items-center whitespace-nowrap">
                                            {{ $a->isCheckinOverridden() && $a->isCheckoutOverridden() ? 'Masuk & Pulang Di-override' : ($a->isCheckoutOverridden() ? 'Pulang Di-override' : 'Masuk Di-override') }}
                                        </span>
                                    @endif
                                    @php
                                        $guruActiveShifts = $a->studentPkl?->company?->workGroups?->where('is_active', true)->values() ?? collect();
                                        $canVerifyShiftGuru = $a->isPresentForJournal() && ($a->is_flexible_shift || ($a->studentPkl?->company?->isFlexibleShiftEnabled() && $guruActiveShifts->isNotEmpty()));
                                        $shiftVerifyPayloadGuru = $canVerifyShiftGuru ? [
                                            'actionUrl' => route('guru.attendances.verify-shift', $a),
                                            'studentName' => $a->studentPkl->student->user->name ?? 'Siswa',
                                            'companyName' => $a->studentPkl->company->name ?? '',
                                            'dateLabel' => \Carbon\Carbon::parse($a->date)->format('d/m/Y'),
                                            'checkinTime' => $a->checkin_time ? substr($a->checkin_time, 0, 5) : null,
                                            'currentShiftName' => $a->effective_shift_label ?? 'Default DU/DI',
                                            'currentStatus' => $a->status,
                                            'currentWorkGroupId' => $a->work_group_id,
                                            'verificationStatus' => $a->shift_verification_status,
                                            'verificationNotes' => $a->shift_verification_notes ?? '',
                                            'shifts' => $guruActiveShifts->map(fn ($g) => [
                                                'id' => (int) $g->id,
                                                'name' => $g->name,
                                                'hours_label' => $g->override_hours && is_array($g->custom_work_hours)
                                                    ? substr((string) ($g->custom_work_hours['checkin_late'] ?? ''), 0, 5).'–'.substr((string) ($g->custom_work_hours['checkout_start'] ?? ''), 0, 5)
                                                    : 'Default DU/DI',
                                            ])->all(),
                                        ] : null;
                                    @endphp
                                    @if($canVerifyShiftGuru)
                                        <button type="button"
                                                onclick='openShiftVerifyModal(@json($shiftVerifyPayloadGuru))'
                                                class="py-1 px-2 rounded-lg border {{ $a->isShiftPendingVerification() ? 'border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-800' : 'border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800' }} font-bold text-[10.5px] shadow-2xs transition-all cursor-pointer inline-flex items-center gap-1 whitespace-nowrap"
                                                title="Konfirmasi atau koreksi shift kerja siswa ini">
                                            <span>{{ $a->isShiftPendingVerification() ? 'ACC Shift' : 'Shift' }}</span>
                                        </button>
                                    @endif
                                    <button type="button"
                                            onclick='showAttendanceDetail(@json($detailPayload))'
                                            class="py-1 px-2 rounded-lg border border-slate-200 bg-white hover:bg-indigo-50 hover:border-indigo-300 text-slate-700 hover:text-indigo-700 font-bold text-[10.5px] shadow-2xs transition-all cursor-pointer inline-flex items-center gap-1 whitespace-nowrap"
                                            title="Buka rincian lengkap foto swafoto, jam, dan titik lokasi presensi">
                                        <svg class="w-3 h-3 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        <span>Detail</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-12">
                                <x-empty-state 
                                    title="Tidak Ada Data Kehadiran" 
                                    description="Tidak ditemukan rekaman presensi siswa binaan yang sesuai dengan filter yang dipilih."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($attendances->hasPages())
            <div class="p-4 border-t border-slate-100 bg-slate-50/50">
                <x-pagination :paginator="$attendances" />
            </div>
        @endif
    </x-card>
    @endif

    <!-- Modal Reusable Detail Presensi -->
    <x-attendance-detail-modal />
    <x-shift-verify-modal />

    <!-- Modal Override Presensi Siswa (Kendala HP / Manual Guru) -->
    @include('teacher.partials.override-attendance-modal')

</div>
@endif
@endsection
