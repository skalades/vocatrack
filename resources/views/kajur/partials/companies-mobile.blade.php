<div class="space-y-3 pb-10">

    {{-- Top Action & Search --}}
    <button type="button" onclick="openAddCompanyModal()"
            class="w-full py-2.5 px-4 rounded-2xl bg-[#0B2B25] text-[#C6F26B] text-xs font-extrabold flex items-center justify-center gap-1.5 shadow-2xs active:scale-[0.99] transition-all cursor-pointer">
        <svg class="w-4 h-4 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
        <span>Tambah Mitra DU/DI ({{ $major->code }})</span>
    </button>

    <form method="GET" action="{{ route('kajur.companies') }}" class="flex items-center gap-2">
        <div class="relative flex-1">
            <svg class="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari perusahaan, PIC, atau alamat..."
                   class="w-full pl-9 pr-3 py-2 rounded-2xl bg-white border border-slate-200/80 text-xs font-medium text-slate-900 focus:outline-none focus:border-[#0B2B25]">
        </div>
        <button type="submit" class="px-3.5 py-2 rounded-2xl bg-[#0B2B25] text-[#C6F26B] text-xs font-extrabold shrink-0 cursor-pointer">Cari</button>
    </form>

    {{-- Company Cards --}}
    <div class="space-y-2.5">
        @forelse($companies as $c)
            <div class="bg-white rounded-2xl border border-slate-200/80 p-3.5 shadow-2xs space-y-2">
                <div class="flex items-start justify-between gap-2">
                    <div class="flex items-center gap-2.5 min-w-0">
                        @if($c->logo_url)
                            <div class="w-9 h-9 rounded-xl bg-white border border-slate-200/90 p-1 flex items-center justify-center shrink-0 overflow-hidden shadow-2xs">
                                <img src="{{ $c->logo_url }}" alt="Logo {{ $c->name }}" class="w-full h-full object-contain">
                            </div>
                        @else
                            <div class="w-9 h-9 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-800 font-space font-bold text-xs flex items-center justify-center shrink-0">
                                {{ strtoupper(substr($c->name, 0, 2)) }}
                            </div>
                        @endif
                        <div class="min-w-0">
                            <h4 class="font-bold text-slate-900 text-xs truncate">{{ $c->name }}</h4>
                            <p class="text-[10px] text-slate-500 truncate">{{ $c->contact_person }} &bull; {{ $c->phone }}</p>
                        </div>
                    </div>
                    <x-badge :variant="$c->work_days === '7_days' ? 'purple' : ($c->work_days === '6_days' ? 'indigo' : ($c->work_days === 'custom' ? 'amber' : 'blue'))" size="xs">
                        {{ $c->work_days_label }}
                    </x-badge>
                </div>

                <p class="text-[11px] text-slate-600 line-clamp-2 leading-relaxed">{{ $c->address }}</p>

                <div class="flex items-center justify-between pt-2 border-t border-slate-100 text-[11px] gap-2">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="font-extrabold text-emerald-700">{{ $c->active_students_count }} Siswa</span>
                        <span class="text-slate-300">&bull;</span>
                        <span class="font-semibold {{ $c->is_pkl_started ? 'text-emerald-700' : 'text-slate-500' }}">
                            {{ $c->is_pkl_started ? 'PKL Jalan' : 'Belum Mulai' }}
                        </span>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <a href="{{ route('kajur.companies.schedule', $c) }}"
                           class="px-2.5 py-1 rounded-xl bg-emerald-50 text-emerald-700 font-bold text-[10.5px]">
                            Shift
                        </a>
                        <button type="button"
                                onclick="openEditCompanyModal({{ json_encode([
                                    'id' => $c->id,
                                    'name' => $c->name,
                                    'address' => $c->address,
                                    'contact_person' => $c->contact_person,
                                    'phone' => $c->phone,
                                    'logo_url' => $c->logo_url,
                                    'work_days' => $c->work_days,
                                    'custom_work_days' => $c->custom_work_days ?? [],
                                    'override_hours' => (bool) $c->override_hours,
                                    'custom_work_hours' => $c->custom_work_hours ?? [],
                                    'default_start_date' => $c->default_start_date?->format('Y-m-d'),
                                    'default_end_date' => $c->default_end_date?->format('Y-m-d'),
                                    'requires_industry_approval' => (bool) $c->requires_industry_approval,
                                    'is_pkl_started' => (bool) $c->is_pkl_started,
                                    'gps_enabled' => $c->gps_enabled,
                                    'latitude' => $c->latitude,
                                    'longitude' => $c->longitude,
                                    'radius_meters' => $c->radius_meters,
                                    'update_url' => route('kajur.companies.update', $c),
                                ]) }})"
                                class="px-2.5 py-1 rounded-xl bg-slate-100 hover:bg-emerald-50 text-slate-700 hover:text-emerald-700 font-bold text-[10.5px] cursor-pointer">
                            Edit
                        </button>
                        @if($c->active_students_count === 0)
                            <form action="{{ route('kajur.companies.destroy', $c) }}" method="POST" class="inline" onsubmit="return confirm('Lepas mitra {{ $c->name }} dari jurusan Anda?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-2.5 py-1 rounded-xl bg-rose-50 text-rose-700 font-bold text-[10.5px] cursor-pointer">
                                    Hapus
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-slate-200/80 p-8 text-center">
                <p class="text-xs font-bold text-slate-700">Belum Ada Mitra Perusahaan</p>
                <p class="text-[11px] text-slate-400 mt-1">Tambahkan mitra DU/DI jurusan {{ $major->name }}.</p>
            </div>
        @endforelse
    </div>

    @if($companies->hasPages())
        <div class="pt-1">
            {{ $companies->links() }}
        </div>
    @endif

</div>
