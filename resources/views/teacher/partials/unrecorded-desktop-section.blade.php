@php
    $unrecordedCount = $unrecordedStudents->count();
    $dateLabel = $unrecordedDateIsToday
        ? 'Hari Ini'
        : \Carbon\Carbon::parse($unrecordedTargetDate)->isoFormat('dddd, D MMM Y');
    $isDedicatedFilter = $isDedicatedFilter ?? false;
@endphp

<x-card noPadding class="{{ $unrecordedCount > 0 ? 'border-rose-200/80' : 'border-slate-200/80' }} overflow-hidden">
    <div class="px-5 py-3.5 {{ $unrecordedCount > 0 ? 'bg-rose-50/60 border-b border-rose-200/70' : 'bg-slate-50/80 border-b border-slate-200/80' }} flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2.5 min-w-0">
            <span class="w-2.5 h-2.5 rounded-full {{ $unrecordedCount > 0 ? 'bg-rose-500 animate-pulse' : 'bg-emerald-500' }} shrink-0"></span>
            <div class="min-w-0">
                <h3 class="text-sm font-extrabold {{ $unrecordedCount > 0 ? 'text-rose-950' : 'text-slate-900' }} truncate">
                    Siswa Belum Absen ({{ $unrecordedCount }} Siswa)
                </h3>
                <p class="text-[11px] {{ $unrecordedCount > 0 ? 'text-rose-700' : 'text-slate-500' }} font-medium">
                    Evaluasi kehadiran untuk {{ $dateLabel }} ({{ \Carbon\Carbon::parse($unrecordedTargetDate)->format('d/m/Y') }})
                </p>
            </div>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            @if(!$isDedicatedFilter)
                <a href="{{ route('guru.monitoring', array_filter(['date' => request('date'), 'status' => 'belum_absen'])) }}"
                   class="px-3 py-1.5 rounded-xl bg-white border border-rose-200 hover:bg-rose-100/70 text-rose-700 font-bold text-xs transition-colors shadow-2xs">
                    Fokus Belum Absen
                </a>
                <button type="button"
                        onclick="const el = document.getElementById('desktopUnrecordedBody'); el.classList.toggle('hidden'); this.querySelector('svg').classList.toggle('rotate-180');"
                        class="p-1.5 rounded-xl bg-white border border-rose-200 text-rose-700 hover:bg-rose-100/70 transition-colors cursor-pointer"
                        title="Tampilkan/sembunyikan daftar belum absen">
                    <svg class="w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
            @endif
        </div>
    </div>

    <div id="desktopUnrecordedBody">
        @if($unrecordedStudents->isEmpty())
            <div class="py-12 px-4">
                <x-empty-state
                    title="Semua Siswa Sudah Absen"
                    :description="$unrecordedDateIsFuture
                        ? 'Tanggal yang dipilih belum tiba, sehingga belum ada kewajiban presensi.'
                        : 'Seluruh siswa binaan aktif yang terjadwal pada ' . $dateLabel . ' sudah melakukan presensi atau memiliki izin resmi.'"
                />
            </div>
        @else
            {{-- Mobile Fallback Cards inside Desktop View --}}
            <div class="block lg:hidden p-3.5 space-y-2.5 bg-slate-50/50">
                @foreach($unrecordedStudents as $item)
                    @include('teacher.partials.unrecorded-mobile-card', ['item' => $item])
                @endforeach
            </div>

            {{-- Desktop Table --}}
            <div class="hidden lg:block overflow-x-auto custom-scrollbar">
                <table class="w-full text-left text-xs min-w-[900px]">
                    <thead class="bg-slate-50/80 text-slate-500 border-b border-slate-200/80 font-extrabold uppercase text-[10px] tracking-wider">
                        <tr>
                            <th class="py-3 px-5 min-w-[220px]">Identitas Siswa</th>
                            <th class="py-3 px-4 min-w-[110px]">Tanggal</th>
                            <th class="py-3 px-4 min-w-[160px]">Jadwal Masuk</th>
                            <th class="py-3 px-4 min-w-[180px]">Mitra DU/DI</th>
                            <th class="py-3 px-4 min-w-[140px]">Status</th>
                            <th class="py-3 px-4 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700 font-medium">
                        @foreach($unrecordedStudents as $item)
                            @php
                                $subState = $item['sub_state'] ?? 'waiting';
                                $badgeVariant = match ($subState) {
                                    'overdue' => 'danger',
                                    'pending_request' => 'info',
                                    default => 'warning',
                                };
                                $badgeLabel = match ($subState) {
                                    'overdue' => 'LEWAT JAM MASUK',
                                    'pending_request' => 'PENGAJUAN ' . strtoupper((string) ($item['pending_request_type'] ?? 'IZIN')),
                                    default => 'BELUM ABSEN',
                                };
                            @endphp
                            <tr class="hover:bg-rose-50/30 transition-colors">
                                <td class="py-3 px-5">
                                    <div class="flex items-center space-x-3">
                                        <div class="w-9 h-9 rounded-2xl bg-rose-50 border border-rose-200/70 text-rose-700 font-black text-xs flex items-center justify-center shrink-0">
                                            {{ strtoupper(substr($item['student_name'] ?? 'S', 0, 1)) }}
                                        </div>
                                        <div class="min-w-0">
                                            <span class="font-bold text-slate-900 block truncate text-sm">{{ $item['student_name'] }}</span>
                                            <span class="text-[11px] text-slate-400 font-mono">NISN: {{ $item['student_nisn'] }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3 px-4 font-mono font-bold text-slate-800 whitespace-nowrap">
                                    {{ \Carbon\Carbon::parse($item['date'])->format('d/m/Y') }}
                                </td>
                                <td class="py-3 px-4 font-mono text-[11px] whitespace-nowrap">
                                    <span class="font-bold text-slate-800">{{ $item['checkin_start'] }}</span>
                                    <span class="text-slate-400 mx-1">&bull;</span>
                                    <span class="text-slate-500">Batas {{ $item['checkin_late'] }} WIB</span>
                                </td>
                                <td class="py-3 px-4">
                                    <span class="font-bold text-indigo-950 block truncate max-w-[200px]" title="{{ $item['company_name'] }}">{{ $item['company_name'] }}</span>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <x-badge :variant="$badgeVariant" size="xs">
                                        {{ $badgeLabel }}
                                    </x-badge>
                                </td>
                                <td class="py-3 px-4 text-center whitespace-nowrap">
                                    <button type="button"
                                            onclick='openOverrideAttendanceModal({{ $item["student_pkl_id"] }}, "{{ $item["date"] }}", "hadir", "{{ $item["checkin_start"] ?? "07:30" }}", "", "checkin")'
                                            class="py-1.5 px-3 rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 font-bold text-xs shadow-2xs transition-all cursor-pointer inline-flex items-center gap-1"
                                            title="Input atau override presensi masuk siswa ini">
                                        <svg class="w-3.5 h-3.5 text-indigo-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        <span>Override Masuk</span>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-card>
