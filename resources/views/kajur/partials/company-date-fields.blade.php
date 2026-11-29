<div class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3.5 rounded-2xl bg-emerald-50/50 border border-emerald-100">
    <div>
        <label class="block text-[11px] font-bold text-slate-700 mb-1">Tanggal Mulai DU/DI (Opsional)</label>
        <input type="date" name="default_start_date" @if(!empty($startId)) id="{{ $startId }}" @endif
               class="w-full text-xs p-2.5 rounded-xl bg-white border border-slate-200 font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600">
        <p class="text-[10px] text-slate-400 mt-0.5">Jadwal mulai khusus perusahaan ini.</p>
    </div>
    <div>
        <label class="block text-[11px] font-bold text-slate-700 mb-1">Tanggal Berakhir DU/DI (Opsional)</label>
        <input type="date" name="default_end_date" @if(!empty($endId)) id="{{ $endId }}" @endif
               class="w-full text-xs p-2.5 rounded-xl bg-white border border-slate-200 font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600">
        <p class="text-[10px] text-slate-400 mt-0.5">Jadwal selesai / penarikan siswa.</p>
    </div>
</div>
