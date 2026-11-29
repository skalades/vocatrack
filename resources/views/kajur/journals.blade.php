@extends(\App\Services\DeviceService::teacherLayout())

@section('page_title', 'Monitoring & Override Jurnal Jurusan')
@section('page_subtitle', 'Pengawasan pengisian & override persetujuan jurnal kerja harian jurusan ' . $major->name)
@section('hide_header', true)

@section('content')
@if(\App\Services\DeviceService::isTeacherMobile())
    @include('kajur.partials.journals-mobile')
@else
<div class="w-full space-y-6 pb-20">

    <x-page-header
        title="Monitoring Jurnal Harian Jurusan"
        subtitle="Evaluasi aktivitas lapangan dan lakukan override approve jika pembimbing DU/DI atau guru pembimbing berhalangan pada jurusan {{ $major->name }}."
        badge="MONITORING & OVERRIDE KAJUR"
    >
        @if(($overrideableCount ?? 0) > 0)
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-amber-50 text-amber-800 border border-amber-200">
                <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                <span>{{ $overrideableCount }} Jurnal Dapat Di-Override</span>
            </span>
        @endif
    </x-page-header>

    <!-- Filter Form -->
    <x-card>
        <form method="GET" action="{{ route('kajur.journals') }}" class="grid grid-cols-1 sm:grid-cols-3 lg:grid-cols-4 gap-3">
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Rombel Kelas</label>
                <select name="class_id" class="w-full text-xs sm:text-sm px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 font-medium text-slate-900">
                    <option value="">-- Semua Kelas --</option>
                    @foreach($classes as $c)
                        <option value="{{ $c->id }}" {{ request('class_id') == $c->id ? 'selected' : '' }}>
                            {{ $c->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Status Verifikasi</label>
                <select name="status" class="w-full text-xs sm:text-sm px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 font-medium text-slate-900">
                    <option value="">-- Semua Status --</option>
                    <option value="pending_teacher" {{ request('status') === 'pending_teacher' ? 'selected' : '' }}>Menunggu Guru</option>
                    <option value="pending_dudi" {{ request('status') === 'pending_dudi' ? 'selected' : '' }}>Menunggu DU/DI</option>
                    <option value="approved" {{ request('status') === 'approved' ? 'selected' : '' }}>Disetujui (Approved)</option>
                    <option value="rejected" {{ request('status') === 'rejected' ? 'selected' : '' }}>Ditolak / Revisi</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Tanggal Kegiatan</label>
                <input type="date" name="date" value="{{ request('date') }}"
                       class="w-full text-xs sm:text-sm px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 font-mono text-slate-900">
            </div>

            <div class="flex items-end gap-2">
                <x-button type="submit" variant="primary" size="md" class="w-full justify-center">
                    Terapkan Filter
                </x-button>
                @if(request()->hasAny(['class_id', 'status', 'date']))
                    <a href="{{ route('kajur.journals') }}" class="px-3 py-2 text-xs font-bold text-slate-500 hover:text-slate-800 shrink-0">Reset</a>
                @endif
            </div>
        </form>
    </x-card>

    <!-- Journals List & Table -->
    <x-card :title="'Daftar Jurnal Kerja Siswa (' . $journals->total() . ' Jurnal Terdata)'">
        @if($journals->isEmpty())
            <x-empty-state
                title="Tidak Ada Data Jurnal"
                description="Belum ada catatan jurnal kerja yang sesuai dengan filter yang dipilih."
            />
        @else
            <!-- Desktop Table View -->
            <div class="hidden md:block overflow-x-auto -mx-6">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200/80 bg-slate-50/75 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                            <th class="py-3 pl-6 pr-2 w-10 text-center">
                                <input type="checkbox" id="master-checkbox-kajur-override" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 w-4 h-4 cursor-pointer" title="Pilih semua jurnal yang dapat di-override">
                            </th>
                            <th class="py-3 px-4">Siswa &amp; Kelas</th>
                            <th class="py-3 px-4">Tanggal</th>
                            <th class="py-3 px-4">Ringkasan Aktivitas / Pekerjaan</th>
                            <th class="py-3 px-4 text-center">Status Approval</th>
                            <th class="py-3 px-4">Pembimbing</th>
                            <th class="py-3 px-6 text-right">Aksi Kajur</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @foreach($journals as $j)
                            @php
                                $spkl = $j->studentPkl;
                                $student = $spkl?->student ?? $j->student;
                                $studentName = $student?->user?->name ?? $student?->name ?? 'Siswa';
                                $canOverride = in_array($j->status, ['submitted', 'review_guru', 'revision'], true);
                                $latestApproval = $j->approvals->first();
                                $isKajurOverridden = $j->status === 'approved' && $latestApproval?->role_level === 'kajur';
                                $statusVariant = match($j->status) {
                                    'approved' => 'emerald',
                                    'review_guru', 'pending_teacher' => 'amber',
                                    'submitted', 'pending_dudi' => 'blue',
                                    'revision' => 'rose',
                                    default => 'slate'
                                };
                                $statusLabel = match($j->status) {
                                    'approved' => 'Disetujui',
                                    'review_guru', 'pending_teacher' => 'Menunggu Guru',
                                    'submitted', 'pending_dudi' => 'Menunggu DU/DI',
                                    'revision' => 'Perlu Revisi',
                                    'draft' => 'Draft',
                                    default => ucfirst($j->status)
                                };
                                $singlePayload = [
                                    'id' => $j->id,
                                    'studentName' => $studentName,
                                    'className' => $student?->schoolClass?->name ?? '-',
                                    'date' => \Carbon\Carbon::parse($j->date)->isoFormat('dddd, D MMM Y'),
                                    'statusLabel' => $statusLabel,
                                    'activity' => \Illuminate\Support\Str::limit($j->activity_description ?? $j->activity ?? $j->content ?? '-', 180),
                                    'actionUrl' => route('kajur.journals.override-approve', $j),
                                ];
                            @endphp
                            <tr class="hover:bg-slate-50/80 transition-colors">
                                <td class="py-3 pl-6 pr-2 text-center">
                                    @if($canOverride)
                                        <input type="checkbox" value="{{ $j->id }}" class="bulk-checkbox-kajur-override rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 w-4 h-4 cursor-pointer">
                                    @else
                                        <span class="text-slate-300">—</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4">
                                    <div class="font-bold text-slate-900">{{ $studentName }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $student?->schoolClass?->name ?? '-' }} &bull; {{ $spkl?->company?->name ?? '-' }}</div>
                                </td>
                                <td class="py-3 px-4 font-mono text-slate-700 whitespace-nowrap">
                                    {{ \Carbon\Carbon::parse($j->date)->isoFormat('D MMM Y') }}
                                </td>
                                <td class="py-3 px-4">
                                    <p class="text-slate-800 line-clamp-2 leading-relaxed font-medium">
                                        {{ $j->activity_description ?? $j->activity ?? $j->content ?? '-' }}
                                    </p>
                                </td>
                                <td class="py-3 px-4 text-center whitespace-nowrap space-y-1">
                                    <div>
                                        <x-badge :variant="$statusVariant" size="xs">{{ $statusLabel }}</x-badge>
                                    </div>
                                    @if($isKajurOverridden)
                                        <div>
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200" title="{{ $latestApproval->notes }}">
                                                Override Kajur
                                            </span>
                                        </div>
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-slate-600 whitespace-nowrap">
                                    {{ $spkl?->teacher?->user->name ?? '-' }}
                                </td>
                                <td class="py-3 px-6 text-right whitespace-nowrap">
                                    @if($canOverride)
                                        <button type="button"
                                                data-journal='@json($singlePayload)'
                                                onclick="openKajurOverrideSingle(JSON.parse(this.dataset.journal))"
                                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-[#0B2B25] hover:bg-[#12382F] text-[#C6F26B] font-extrabold text-[11px] shadow-2xs transition-all cursor-pointer">
                                            <svg class="w-3.5 h-3.5 stroke-[2.5]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                            <span>Override Approve</span>
                                        </button>
                                    @elseif($j->status === 'approved')
                                        <span class="text-[11px] font-semibold text-emerald-700">Selesai</span>
                                    @else
                                        <span class="text-[11px] text-slate-400 italic">Draft</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <!-- Mobile Card View -->
            <div class="md:hidden space-y-2.5">
                @foreach($journals as $j)
                    @php
                        $spkl = $j->studentPkl;
                        $student = $spkl?->student ?? $j->student;
                        $studentName = $student?->user?->name ?? $student?->name ?? 'Siswa';
                        $canOverride = in_array($j->status, ['submitted', 'review_guru', 'revision'], true);
                        $latestApproval = $j->approvals->first();
                        $isKajurOverridden = $j->status === 'approved' && $latestApproval?->role_level === 'kajur';
                        $statusVariant = match($j->status) {
                            'approved' => 'emerald',
                            'review_guru', 'pending_teacher' => 'amber',
                            'submitted', 'pending_dudi' => 'blue',
                            'revision' => 'rose',
                            default => 'slate'
                        };
                        $statusLabel = match($j->status) {
                            'approved' => 'Disetujui',
                            'review_guru', 'pending_teacher' => 'Menunggu Guru',
                            'submitted', 'pending_dudi' => 'Menunggu DU/DI',
                            'revision' => 'Perlu Revisi',
                            'draft' => 'Draft',
                            default => ucfirst($j->status)
                        };
                        $singlePayload = [
                            'id' => $j->id,
                            'studentName' => $studentName,
                            'className' => $student?->schoolClass?->name ?? '-',
                            'date' => \Carbon\Carbon::parse($j->date)->isoFormat('dddd, D MMM Y'),
                            'statusLabel' => $statusLabel,
                            'activity' => \Illuminate\Support\Str::limit($j->activity_description ?? $j->activity ?? $j->content ?? '-', 180),
                            'actionUrl' => route('kajur.journals.override-approve', $j),
                        ];
                    @endphp
                    <div class="p-3 rounded-2xl bg-slate-50/70 border border-slate-200/80 space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-start gap-2 min-w-0">
                                @if($canOverride)
                                    <input type="checkbox" value="{{ $j->id }}" class="bulk-checkbox-kajur-override mt-0.5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 w-4 h-4 cursor-pointer shrink-0">
                                @endif
                                <div class="min-w-0">
                                    <div class="font-bold text-slate-900 text-xs truncate">{{ $studentName }}</div>
                                    <div class="text-[10px] text-slate-400 font-mono">
                                        {{ \Carbon\Carbon::parse($j->date)->isoFormat('D MMM Y') }} &bull; {{ $student?->schoolClass?->name ?? '-' }}
                                    </div>
                                </div>
                            </div>
                            <div class="flex flex-col items-end gap-1 shrink-0">
                                <x-badge :variant="$statusVariant" size="xs">{{ $statusLabel }}</x-badge>
                                @if($isKajurOverridden)
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">Override Kajur</span>
                                @endif
                            </div>
                        </div>

                        <p class="text-xs text-slate-700 leading-relaxed line-clamp-3">
                            {{ $j->activity_description ?? $j->activity ?? $j->content ?? '-' }}
                        </p>

                        <div class="flex items-center justify-between pt-2 border-t border-slate-200/70 gap-2">
                            <span class="text-[10px] text-slate-500 truncate">Pembimbing: {{ $spkl?->teacher?->user->name ?? '-' }}</span>
                            @if($canOverride)
                                <button type="button"
                                        data-journal='@json($singlePayload)'
                                        onclick="openKajurOverrideSingle(JSON.parse(this.dataset.journal))"
                                        class="px-3 py-1 rounded-xl bg-[#0B2B25] text-[#C6F26B] font-extrabold text-[10.5px] shrink-0 cursor-pointer">
                                    Override Approve
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="pt-4 border-t border-slate-100">
                {{ $journals->links() }}
            </div>
        @endif
    </x-card>

</div>
@endif

<!-- Sticky Floating Bulk Override Bar -->
<div id="kajur-bulk-override-bar" class="fixed bottom-20 lg:bottom-6 left-1/2 -translate-x-1/2 z-40 transition-all duration-300 transform translate-y-28 opacity-0 pointer-events-none w-[92%] max-w-xl">
    <div class="bg-[#0B2B25]/95 backdrop-blur-md text-white px-5 py-3.5 rounded-2xl shadow-2xl border border-[#1C5A4F]/80 flex flex-col sm:flex-row items-center justify-between gap-3">
        <div class="flex items-center space-x-3">
            <span class="flex h-3 w-3 relative">
                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-[#C6F26B] opacity-75"></span>
                <span class="relative inline-flex rounded-full h-3 w-3 bg-[#C6F26B]"></span>
            </span>
            <span class="text-xs font-bold text-slate-100">
                <span id="kajur-bulk-override-count">0</span> jurnal dipilih untuk override
            </span>
        </div>
        <div class="flex items-center gap-2 w-full sm:w-auto justify-end">
            <button type="button" onclick="deselectKajurOverrideBoxes()" class="px-3 py-1.5 rounded-xl bg-white/10 hover:bg-white/20 text-slate-200 text-xs font-semibold cursor-pointer">
                Batal
            </button>
            <button type="button" onclick="openKajurOverrideBulk()" class="px-3.5 py-1.5 rounded-xl bg-[#C6F26B] hover:bg-[#b5e855] text-[#0B2B25] text-xs font-extrabold shadow-sm cursor-pointer">
                Override Approve Terpilih
            </button>
        </div>
    </div>
</div>

<!-- Modal Override Approve Jurnal Kajur (Single & Bulk) -->
<div id="modal-kajur-override-journal" onclick="if(event.target === this) closeKajurOverrideModal()" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 backdrop-blur-xs hidden p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-lg w-full overflow-hidden border border-slate-100 animate-in fade-in zoom-in-95 duration-150">
        <div class="px-6 py-4 bg-[#0B2B25] text-white flex items-center justify-between">
            <div>
                <span class="text-[10px] font-extrabold uppercase tracking-wider text-[#C6F26B] block">Wewenang Kepala Jurusan</span>
                <h3 class="text-sm font-extrabold" id="kajur-override-modal-title">Override Approve Jurnal</h3>
            </div>
            <button type="button" onclick="closeKajurOverrideModal()" class="p-1.5 rounded-xl text-white/70 hover:text-white hover:bg-white/10 cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="kajur-override-form" method="POST" action="" class="p-6 space-y-4">
            @csrf
            <div id="kajur-override-bulk-inputs"></div>

            <!-- Info Preview -->
            <div id="kajur-override-preview" class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900" id="kajur-override-student"></span>
                    <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold" id="kajur-override-status"></span>
                </div>
                <p class="text-[11px] text-slate-500 font-mono" id="kajur-override-date"></p>
                <p class="text-xs text-slate-700 pt-1 leading-relaxed" id="kajur-override-activity"></p>
            </div>

            <!-- Preset Alasan Cepat -->
            <div class="space-y-1.5">
                <span class="block text-[11px] font-bold text-slate-600">Pilih Alasan Cepat (atau tulis manual):</span>
                <div class="flex flex-wrap gap-1.5">
                    @foreach([
                        'Pembimbing DU/DI berhalangan',
                        'Guru pembimbing berhalangan/dinas',
                        'Percepatan validasi akhir PKL',
                    ] as $preset)
                        <button type="button" onclick="setKajurOverrideReason('{{ $preset }}')"
                                class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-[11px] font-semibold cursor-pointer">
                            + {{ $preset }}
                        </button>
                    @endforeach
                </div>
            </div>

            <div>
                <label for="kajur-override-reason" class="block text-xs font-bold text-slate-700 mb-1.5">
                    Alasan Override Persetujuan <span class="text-rose-500">*</span>
                </label>
                <textarea name="reason" id="kajur-override-reason" rows="3" required minlength="5" maxlength="500"
                          placeholder="Tuliskan alasan mengapa Kajur langsung menyetujui jurnal ini (min. 5 karakter)..."
                          class="w-full text-xs px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600"></textarea>
                <p class="text-[10.5px] text-slate-400 mt-1">Tindakan override dicatat permanen di riwayat persetujuan jurnal dan log audit sekolah.</p>
            </div>

            <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                <button type="button" onclick="closeKajurOverrideModal()" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer">
                    Batal
                </button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#0B2B25] hover:bg-[#12382F] text-[#C6F26B] text-xs font-extrabold shadow-sm cursor-pointer">
                    Override &amp; Setujui Final
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function getKajurOverrideCheckedBoxes() {
        return Array.from(document.querySelectorAll('input.bulk-checkbox-kajur-override:checked'));
    }

    function updateKajurBulkOverrideBar() {
        const checked = getKajurOverrideCheckedBoxes();
        const bar = document.getElementById('kajur-bulk-override-bar');
        const counter = document.getElementById('kajur-bulk-override-count');
        if (counter) counter.textContent = checked.length;
        if (!bar) return;

        if (checked.length > 0) {
            bar.classList.remove('translate-y-28', 'opacity-0', 'pointer-events-none');
            bar.classList.add('translate-y-0', 'opacity-100', 'pointer-events-auto');
        } else {
            bar.classList.remove('translate-y-0', 'opacity-100', 'pointer-events-auto');
            bar.classList.add('translate-y-28', 'opacity-0', 'pointer-events-none');
        }
    }

    function deselectKajurOverrideBoxes() {
        document.querySelectorAll('input.bulk-checkbox-kajur-override').forEach(cb => cb.checked = false);
        const master = document.getElementById('master-checkbox-kajur-override');
        if (master) master.checked = false;
        updateKajurBulkOverrideBar();
    }

    function setKajurOverrideReason(text) {
        const input = document.getElementById('kajur-override-reason');
        if (input) {
            input.value = text;
            input.focus();
        }
    }

    function openKajurOverrideSingle(data) {
        const modal = document.getElementById('modal-kajur-override-journal');
        const form = document.getElementById('kajur-override-form');
        const bulkInputs = document.getElementById('kajur-override-bulk-inputs');

        document.getElementById('kajur-override-modal-title').textContent = 'Override Approve Jurnal';
        document.getElementById('kajur-override-student').textContent = data.studentName + ' (' + data.className + ')';
        document.getElementById('kajur-override-status').textContent = data.statusLabel;
        document.getElementById('kajur-override-date').textContent = data.date;
        document.getElementById('kajur-override-activity').textContent = data.activity;

        bulkInputs.innerHTML = '';
        form.action = data.actionUrl;
        document.getElementById('kajur-override-reason').value = '';
        modal.classList.remove('hidden');
        setTimeout(() => document.getElementById('kajur-override-reason').focus(), 50);
    }

    function openKajurOverrideBulk() {
        const checked = getKajurOverrideCheckedBoxes();
        if (checked.length === 0) return;

        const modal = document.getElementById('modal-kajur-override-journal');
        const form = document.getElementById('kajur-override-form');
        const bulkInputs = document.getElementById('kajur-override-bulk-inputs');

        document.getElementById('kajur-override-modal-title').textContent = 'Override Approve Massal (' + checked.length + ' Jurnal)';
        document.getElementById('kajur-override-student').textContent = checked.length + ' jurnal siswa terpilih';
        document.getElementById('kajur-override-status').textContent = 'Bulk Override';
        document.getElementById('kajur-override-date').textContent = 'Jurusan {{ addslashes($major->name) }}';
        document.getElementById('kajur-override-activity').textContent = 'Seluruh jurnal terpilih akan langsung disetujui final atas wewenang Kepala Jurusan.';

        bulkInputs.innerHTML = '';
        const seen = new Set();
        checked.forEach(cb => {
            if (seen.has(cb.value)) return;
            seen.add(cb.value);
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'journal_ids[]';
            input.value = cb.value;
            bulkInputs.appendChild(input);
        });

        form.action = "{{ route('kajur.journals.bulk-override-approve') }}";
        document.getElementById('kajur-override-reason').value = '';
        modal.classList.remove('hidden');
        setTimeout(() => document.getElementById('kajur-override-reason').focus(), 50);
    }

    function closeKajurOverrideModal() {
        document.getElementById('modal-kajur-override-journal').classList.add('hidden');
    }

    document.addEventListener('change', function(e) {
        if (!e.target) return;
        if (e.target.id === 'master-checkbox-kajur-override') {
            document.querySelectorAll('input.bulk-checkbox-kajur-override').forEach(cb => cb.checked = e.target.checked);
            updateKajurBulkOverrideBar();
        } else if (e.target.classList && e.target.classList.contains('bulk-checkbox-kajur-override')) {
            updateKajurBulkOverrideBar();
        }
    });
</script>
@endsection
