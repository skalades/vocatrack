@php
    $currentStatus = request('status', '');
    $currentClassId = request('class_id', '');
    $currentSearch = request('search', '');
    $statusOptions = [
        '' => 'Semua',
        'hadir' => 'Hadir',
        'terlambat' => 'Terlambat',
        'izin' => 'Izin',
        'sakit' => 'Sakit',
        'alfa' => 'Alfa',
    ];
    $statusBadges = [
        'hadir'       => ['label' => 'Hadir',       'class' => 'bg-emerald-50 text-emerald-800 border-emerald-200/80', 'dot' => 'bg-emerald-500'],
        'terlambat'   => ['label' => 'Terlambat',   'class' => 'bg-amber-50 text-amber-800 border-amber-200/80',       'dot' => 'bg-amber-500'],
        'izin'        => ['label' => 'Izin',        'class' => 'bg-sky-50 text-sky-800 border-sky-200/80',             'dot' => 'bg-sky-500'],
        'sakit'       => ['label' => 'Sakit',       'class' => 'bg-purple-50 text-purple-800 border-purple-200/80',    'dot' => 'bg-purple-500'],
        'dinas_luar'  => ['label' => 'Dinas Luar',  'class' => 'bg-teal-50 text-teal-800 border-teal-200/80',          'dot' => 'bg-teal-500'],
        'luar_kantor' => ['label' => 'Luar Kantor', 'class' => 'bg-teal-50 text-teal-800 border-teal-200/80',          'dot' => 'bg-teal-500'],
        'alfa'        => ['label' => 'Alfa',        'class' => 'bg-rose-50 text-rose-800 border-rose-200/80',          'dot' => 'bg-rose-500'],
    ];
@endphp

<div class="space-y-3 pb-10">

    {{-- Search Bar & Quick Override --}}
    <div class="flex items-center gap-2">
        <form method="GET" action="{{ route('kajur.attendance') }}" class="flex items-center gap-2 flex-1 min-w-0">
            <input type="hidden" name="date" value="{{ $selectedDate }}">
            @if($currentStatus)<input type="hidden" name="status" value="{{ $currentStatus }}">@endif
            @if($currentClassId)<input type="hidden" name="class_id" value="{{ $currentClassId }}">@endif
            <div class="relative flex-1 min-w-0">
                <svg class="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                <input type="text" name="search" value="{{ $currentSearch }}" placeholder="Cari nama, NISN, atau DU/DI..."
                       class="w-full pl-9 pr-3 py-2 rounded-2xl bg-white border border-slate-200/80 text-xs font-medium text-slate-900 focus:outline-none focus:border-[#0B2B25]">
            </div>
            <button type="submit" class="px-3.5 py-2 rounded-2xl bg-[#0B2B25] text-[#C6F26B] text-xs font-extrabold shrink-0 cursor-pointer">Cari</button>
        </form>
        <button type="button"
                onclick="openOverrideAttendanceModal()"
                class="px-3 py-2 rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-extrabold shrink-0 cursor-pointer shadow-xs"
                title="Override presensi manual">
            Override
        </button>
    </div>

    {{-- Status & Class Filter Pills --}}
    <div class="flex items-center gap-1.5 overflow-x-auto py-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
        @foreach($statusOptions as $val => $label)
            <a href="{{ route('kajur.attendance', array_filter(['date' => $selectedDate, 'status' => $val, 'class_id' => $currentClassId, 'search' => $currentSearch])) }}"
               class="shrink-0 px-3 py-1.5 rounded-full text-[11px] font-bold transition-all {{ $currentStatus === $val ? 'bg-[#0B2B25] text-[#C6F26B] shadow-xs' : 'bg-white text-slate-600 border border-slate-200/80' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>

    {{-- Attendance Cards --}}
    <div class="space-y-2.5">
        @forelse($attendances as $a)
            @php
                $spkl = $a->studentPkl;
                $student = $spkl?->student ?? $a->student;
                $studentName = $student?->user?->name ?? $student?->name ?? 'Siswa';
                $studentNisn = $student?->nisn ?? '-';
                $companyName = $spkl?->company?->name ?? '-';
                $initial = collect(explode(' ', trim($studentName)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
                $badge = $statusBadges[$a->status] ?? ['label' => ucfirst(str_replace('_', ' ', $a->status)), 'class' => 'bg-slate-100 text-slate-700 border-slate-200', 'dot' => 'bg-slate-400'];

                $detailPayload = [
                    'studentName' => $studentName,
                    'studentNisn' => $studentNisn,
                    'companyName' => $companyName,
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
                    'companyLat' => $spkl?->company?->latitude ? (float) $spkl->company->latitude : null,
                    'companyLng' => $spkl?->company?->longitude ? (float) $spkl->company->longitude : null,
                    'radiusMeters' => $spkl?->company?->radius_meters ?? null,
                    'notes' => $a->checkout_notes ?? '',
                ];
            @endphp
            <div class="bg-white rounded-2xl border {{ $a->is_within_radius === false ? 'border-rose-200 bg-rose-50/20' : 'border-slate-200/80' }} p-3 shadow-2xs space-y-2">
                <div class="flex items-start justify-between gap-2">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="w-9 h-9 rounded-xl bg-[#0B2B25]/5 border border-[#0B2B25]/10 text-[#0B2B25] font-space font-bold text-xs flex items-center justify-center shrink-0">
                            {{ $initial }}
                        </div>
                        <div class="min-w-0">
                            <h4 class="font-bold text-slate-900 text-xs truncate">{{ $studentName }}</h4>
                            <p class="text-[10px] text-slate-500 truncate">{{ $companyName }}</p>
                        </div>
                    </div>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9.5px] font-bold border shrink-0 {{ $badge['class'] }}">
                        <span class="w-1.5 h-1.5 rounded-full {{ $badge['dot'] }}"></span>
                        {{ $badge['label'] }}
                    </span>
                </div>

                <div class="flex items-center justify-between gap-2 bg-slate-50 rounded-xl px-2.5 py-2 border border-slate-100 text-[11px]">
                    <div class="flex items-center gap-3 font-mono">
                        <span><strong class="text-slate-400 text-[9.5px] uppercase">In:</strong> <strong class="text-slate-800">{{ $a->checkin_time ? substr($a->checkin_time, 0, 5) : '—' }}</strong></span>
                        <span><strong class="text-slate-400 text-[9.5px] uppercase">Out:</strong> <strong class="text-slate-800">{{ $a->checkout_time ? substr($a->checkout_time, 0, 5) : '—' }}</strong></span>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        @if($student)
                            <form method="POST" action="{{ route('kajur.students.reset-password', $student) }}" class="inline" onsubmit="var p = prompt('Kata sandi sementara siswa (min. 8 karakter). Kosongkan untuk dibuatkan otomatis:'); if (p === null) return false; this.new_password.value = p; return confirm('Reset kata sandi siswa ini?');">
                                @csrf
                                <input type="hidden" name="new_password" value="">
                                <button type="submit" class="px-2 py-1 rounded-lg border border-amber-200 bg-amber-50 text-amber-900 font-bold text-[10px] cursor-pointer">Reset</button>
                            </form>
                        @endif
                        @if($spkl && $a->canOverrideCheckin())
                            <button type="button"
                                    onclick='openOverrideAttendanceModal({{ $a->student_pkl_id }}, "{{ \Carbon\Carbon::parse($a->date)->toDateString() }}", "{{ $a->status }}", "{{ $a->checkin_time ? substr($a->checkin_time, 0, 5) : '07:30' }}", "", "checkin")'
                                    class="px-2 py-1 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 font-bold text-[10px] cursor-pointer">
                                Override Masuk
                            </button>
                        @endif
                        @if($spkl && $a->canOverrideCheckout())
                            <button type="button"
                                    onclick='openOverrideAttendanceModal({{ $a->student_pkl_id }}, "{{ \Carbon\Carbon::parse($a->date)->toDateString() }}", "{{ $a->status }}", "{{ $a->checkin_time ? substr($a->checkin_time, 0, 5) : '07:30' }}", "", "checkout")'
                                    class="px-2 py-1 rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700 font-bold text-[10px] cursor-pointer">
                                Override Pulang
                            </button>
                        @endif
                        @if($a->isCheckinOverridden() || $a->isCheckoutOverridden())
                            <span class="px-1.5 py-0.5 rounded-lg border border-slate-200 bg-slate-100 text-slate-600 font-bold text-[9.5px]">
                                {{ $a->isCheckinOverridden() && $a->isCheckoutOverridden() ? 'Masuk & Pulang Di-override' : ($a->isCheckoutOverridden() ? 'Pulang Di-override' : 'Masuk Di-override') }}
                            </span>
                        @endif
                        <button type="button"
                                data-payload="{{ json_encode($detailPayload) }}"
                                onclick="showAttendanceDetail(JSON.parse(this.dataset.payload))"
                                class="px-2.5 py-1 rounded-lg bg-[#0B2B25] text-[#C6F26B] font-extrabold text-[10.5px] cursor-pointer">
                            Detail
                        </button>
                    </div>
                </div>
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-slate-200/80 p-8 text-center">
                <p class="text-xs font-bold text-slate-700">Tidak Ada Data Presensi</p>
                <p class="text-[11px] text-slate-400 mt-1">Belum ada catatan presensi siswa jurusan pada filter ini.</p>
            </div>
        @endforelse
    </div>

    @if($attendances->hasPages())
        <div class="pt-1">
            {{ $attendances->links() }}
        </div>
    @endif

</div>
