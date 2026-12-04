@extends(\App\Services\DeviceService::teacherLayout())

@section('page_title', 'Daftar Siswa Binaan')
@section('page_subtitle', 'Kelola daftar siswa bimbingan PKL yang sudah mulai maupun belum mulai, serta reset kata sandi akun siswa')

@section('content')
@if(\App\Services\DeviceService::isTeacherMobile())
    @include('teacher.partials.students-mobile')
@else
<div class="w-full space-y-6">

    <x-page-header
        title="Daftar Siswa Binaan"
        subtitle="Seluruh siswa bimbingan PKL Anda, baik yang sudah mulai maupun belum mulai, beserta akses reset kata sandi akun siswa."
        badge="GURU PEMBIMBING"
    >
        <x-button type="button" variant="secondary" size="sm" onclick="window.location.href='{{ route('guru.monitoring') }}'">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
            <span>Monitoring Absensi</span>
        </x-button>
    </x-page-header>

    @if(isset($pendingResetRequests) && $pendingResetRequests->isNotEmpty())
        <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 shadow-sm">
            <div class="flex items-center gap-2 mb-2 font-bold text-sm">
                <svg class="w-5 h-5 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span>Permohonan Reset Kata Sandi Siswa Masuk ({{ $pendingResetRequests->count() }})</span>
            </div>
            <p class="text-xs text-amber-800 mb-3">Siswa bimbingan berikut mengajukan reset kata sandi melalui halaman lupa password:</p>
            <div class="space-y-2">
                @foreach($pendingResetRequests as $req)
                    <div class="flex flex-wrap items-center justify-between gap-2 p-2.5 bg-white rounded-xl border border-amber-100 text-xs">
                        <div>
                            <span class="font-bold text-slate-800">{{ $req->student->user?->name ?? 'Siswa' }}</span>
                            <span class="text-slate-500 font-mono ml-1">({{ $req->student->nisn ?? '-' }})</span>
                            <span class="text-slate-400 mx-1">&middot;</span>
                            <span class="text-slate-600">{{ $req->email }}</span>
                            <span class="text-slate-400 text-[10px] ml-2">Diajukan: {{ $req->created_at->diffForHumans() }}</span>
                        </div>
                        <form method="POST" action="{{ route('guru.students.reset-password', $req->student) }}" class="inline" onsubmit="var p = prompt('Kata sandi baru sementara siswa (min. 8 karakter). Kosongkan untuk dibuatkan otomatis:'); if (p === null) return false; this.new_password.value = p; return confirm('Reset kata sandi siswa ini sekarang?');">
                            @csrf
                            <input type="hidden" name="new_password" value="">
                            <button type="submit" class="px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs transition-colors shadow-sm cursor-pointer">
                                Reset Password Sekarang
                            </button>
                        </form>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <x-stat-card
            title="Total Siswa Binaan"
            :value="$stats['total'] ?? 0"
            subtitle="Seluruh siswa bimbingan Anda"
            color="indigo"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Sudah Mulai PKL"
            :value="$stats['started'] ?? 0"
            subtitle="Mitra DU/DI telah memulai PKL"
            color="emerald"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Belum Mulai PKL"
            :value="$stats['not_started'] ?? 0"
            subtitle="Menunggu mulai pelaksanaan PKL"
            color="amber"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>
    </div>

    <x-card>
        <form method="GET" action="{{ route('guru.students') }}" class="grid grid-cols-1 sm:grid-cols-3 lg:grid-cols-4 gap-3">
            <div class="relative sm:col-span-2">
                <input type="text" name="search" value="{{ $search }}" placeholder="Cari nama siswa, email, NISN, NIS, atau nama DU/DI..."
                       class="w-full pl-9 pr-4 py-2.5 text-xs sm:text-sm rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 font-medium text-slate-900">
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </div>

            <div>
                <select name="status" class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 font-medium text-slate-900">
                    <option value="">-- Semua Status PKL --</option>
                    <option value="started" {{ $status === 'started' ? 'selected' : '' }}>Sudah Mulai</option>
                    <option value="not_started" {{ $status === 'not_started' ? 'selected' : '' }}>Belum Mulai</option>
                </select>
            </div>

            <div class="flex items-center gap-2">
                <x-button type="submit" variant="primary" size="md" class="w-full justify-center">Filter</x-button>
                @if($search !== '' || $status !== '')
                    <a href="{{ route('guru.students') }}" class="px-3 py-2.5 text-xs font-semibold text-slate-500 hover:text-slate-800 whitespace-nowrap">Reset</a>
                @endif
            </div>
        </form>
    </x-card>

    @php
        $pendingResetStudentIds = isset($pendingResetRequests)
            ? $pendingResetRequests->pluck('student_id')->flip()
            : collect();
    @endphp

    <x-card :title="'Daftar Siswa Binaan (' . $placements->total() . ' Siswa)'">
        @if($placements->isEmpty())
            <x-empty-state title="Belum Ada Siswa Binaan" description="Tidak ada siswa bimbingan yang sesuai dengan filter pencarian saat ini." />
        @else
            <div class="overflow-x-auto -mx-6">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200/80 bg-slate-50/75 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                            <th class="py-3 px-6">Identitas Siswa</th>
                            <th class="py-3 px-4">Kelas / Jurusan</th>
                            <th class="py-3 px-4">Mitra DU/DI</th>
                            <th class="py-3 px-4 text-center">Status PKL</th>
                            <th class="py-3 px-6 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @foreach($placements as $sp)
                            @php
                                $student = $sp->student;
                                $studentUser = $student?->user;
                                $computedStatus = $sp->computed_status;
                                $badgeVariant = match ($computedStatus) {
                                    'active' => 'emerald',
                                    'completed' => 'indigo',
                                    'withdrawn', 'canceled' => 'rose',
                                    default => 'amber',
                                };
                                $statusText = match ($computedStatus) {
                                    'active' => 'Sudah Mulai',
                                    'completed' => 'Selesai',
                                    'withdrawn', 'canceled' => 'Dibatalkan',
                                    default => 'Belum Mulai',
                                };
                                $hasPendingReset = $student && $pendingResetStudentIds->has($student->id);
                            @endphp
                            <tr class="hover:bg-slate-50/80 transition-colors">
                                <td class="py-3.5 px-6">
                                    <div class="flex items-center gap-2">
                                        @if($student)
                                            <a href="{{ route('guru.students.show', $student) }}" class="font-bold text-slate-900 hover:text-emerald-700 hover:underline transition-colors">{{ $studentUser?->name ?? 'Siswa' }}</a>
                                        @else
                                            <span class="font-bold text-slate-900">{{ $studentUser?->name ?? 'Siswa' }}</span>
                                        @endif
                                        @if($hasPendingReset)
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold">Minta Reset</span>
                                        @endif
                                    </div>
                                    <div class="text-[11px] text-slate-500">{{ $studentUser?->email ?? '-' }}</div>
                                    <div class="text-[11px] text-slate-400 font-mono">NISN: {{ $student?->nisn ?? '-' }} &bull; NIS: {{ $student?->nis ?? '-' }}</div>
                                </td>
                                <td class="py-3.5 px-4">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md font-semibold text-slate-700 bg-slate-100 text-[11px]">
                                        {{ $student?->class?->name ?? '-' }}
                                    </span>
                                    @if($student?->class?->major?->name)
                                        <div class="text-[11px] text-slate-400 mt-0.5">{{ $student->class->major->name }}</div>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4">
                                    @if($sp->company)
                                        <div class="font-semibold text-slate-900">{{ $sp->company->name }}</div>
                                        @if($sp->effective_start_date && $sp->effective_end_date)
                                            <div class="text-[11px] text-slate-400">
                                                {{ $sp->effective_start_date->format('d M Y') }} – {{ $sp->effective_end_date->format('d M Y') }}
                                            </div>
                                        @endif
                                    @else
                                        <span class="text-slate-400 italic text-xs">Belum ditempatkan</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    <x-badge :variant="$badgeVariant" size="xs">
                                        {{ $statusText }}
                                    </x-badge>
                                </td>
                                <td class="py-3.5 px-6 text-right whitespace-nowrap">
                                    @if($student)
                                        <a href="{{ route('guru.students.show', $student) }}" class="inline-flex items-center gap-1.5 py-1.5 px-3 rounded-xl bg-[#0B2B25] hover:bg-[#071E1A] text-[#C6F26B] font-bold text-xs shadow-2xs transition-all mr-1">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                            <span>Detail Siswa</span>
                                        </a>
                                        <form method="POST" action="{{ route('guru.students.reset-password', $student) }}" class="inline" onsubmit="var p = prompt('Kata sandi baru sementara siswa (min. 8 karakter). Kosongkan untuk dibuatkan otomatis:'); if (p === null) return false; this.new_password.value = p; return confirm('Reset kata sandi siswa {{ addslashes($studentUser?->name ?? 'ini') }} sekarang? Siswa wajib menggantinya saat login berikutnya.');">
                                            @csrf
                                            <input type="hidden" name="new_password" value="">
                                            <button type="submit" class="inline-flex items-center gap-1.5 py-1.5 px-3 rounded-xl border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-900 font-bold text-xs cursor-pointer shadow-2xs transition-all">
                                                <svg class="w-3.5 h-3.5 text-amber-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                                                <span>Reset Password</span>
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($placements->hasPages())
                <div class="pt-4 border-t border-slate-100">
                    {{ $placements->links() }}
                </div>
            @endif
        @endif
    </x-card>

</div>
@endif
@endsection
