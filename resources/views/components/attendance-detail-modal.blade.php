<!-- Leaflet Stylesheet & Script (Bundled Locally with CDN Fallback) -->
<x-leaflet-assets />

<style>
    /* Scoped Leaflet Controls & Popups inside Minimap */
    #adm-minimap .leaflet-control-zoom {
        border: 1px solid #e2e8f0 !important;
        box-shadow: 0 1px 3px rgba(0,0,0,0.08) !important;
        border-radius: 10px !important;
        overflow: hidden !important;
    }
    #adm-minimap .leaflet-control-zoom a {
        width: 26px !important;
        height: 26px !important;
        line-height: 26px !important;
        font-size: 13px !important;
        color: #334155 !important;
        background-color: #ffffff !important;
    }
    #adm-minimap .leaflet-control-zoom a:hover {
        background-color: #f8fafc !important;
        color: #4f46e5 !important;
    }
    #adm-minimap .leaflet-popup-content-wrapper {
        border-radius: 12px !important;
        padding: 2px !important;
        box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.15) !important;
        border: 1px solid #e2e8f0 !important;
    }
    #adm-minimap .leaflet-popup-content {
        margin: 8px 10px !important;
        line-height: 1.4 !important;
    }
</style>

<!-- Modal Detail Presensi & Geofencing GPS (Modular Reusable Component) -->
<div id="attendance-detail-modal" onclick="if(event.target === this) closeAttendanceDetailModal()" class="hidden fixed inset-0 z-[80] bg-slate-950/70 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4 transition-all duration-200">
    <div class="adm-modal-card bg-white w-full max-w-3xl rounded-3xl shadow-2xl max-h-[90dvh] flex flex-col border border-slate-200/80 animate-in zoom-in-95 duration-200 overflow-hidden">

        <!-- Header -->
        <div class="px-4 sm:px-5 py-3.5 sm:py-4 border-b border-slate-100 flex items-center justify-between shrink-0 bg-slate-50/70">
            <div class="flex items-center gap-2.5 sm:gap-3 min-w-0">
                <div class="w-9 h-9 rounded-2xl bg-[#0B2B25] text-[#C6F26B] flex items-center justify-center shrink-0 shadow-xs">
                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div class="min-w-0">
                    <h3 class="text-sm font-extrabold text-slate-900 tracking-tight truncate">Detail Bukti Presensi &amp; Lokasi</h3>
                    <p class="text-[11px] sm:text-xs text-slate-500 font-medium truncate" id="adm-student-info">Verifikasi swafoto dan validasi titik koordinat GPS</p>
                </div>
            </div>
            <button type="button" onclick="closeAttendanceDetailModal()" aria-label="Tutup Modal" class="w-8 h-8 rounded-full bg-white hover:bg-slate-100 border border-slate-200/80 flex items-center justify-center text-slate-500 hover:text-slate-800 transition-colors cursor-pointer shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Scrollable Content -->
        <div class="p-4 sm:p-6 overflow-y-auto space-y-4 sm:space-y-5 text-xs text-slate-700">
            
            <!-- Grid: Swafoto & Ringkasan Waktu -->
            <div class="adm-modal-grid grid grid-cols-1 md:grid-cols-12 gap-4 sm:gap-5 items-start">
                
                <!-- Swafoto Container (5 Cols) -->
                <div class="adm-modal-col md:col-span-5 space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><circle cx="12" cy="13" r="4"/></svg>
                            Swafoto Check-In
                        </span>
                        <span id="adm-photo-badge" class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-600">Resolusi Web</span>
                    </div>

                    <!-- Photo Viewport -->
                    <div id="adm-photo-container" class="relative aspect-4/3 w-full rounded-2xl bg-slate-100 border border-slate-200 overflow-hidden flex items-center justify-center group shadow-xs">
                        <img id="adm-photo-img" src="" alt="Swafoto Presensi" class="w-full h-full object-cover hidden">
                        <div id="adm-no-photo" class="text-center p-4">
                            <svg class="w-10 h-10 mx-auto text-slate-300 stroke-[1.5] mb-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            <span class="text-[11px] font-semibold text-slate-400 block">Tidak ada berkas swafoto</span>
                            <span id="adm-no-photo-sub" class="text-[10px] text-slate-400 block mt-0.5">Check-in tanpa unggahan foto</span>
                        </div>
                        <!-- Zoom Overlay Trigger (Touch-friendly pill + Desktop hover) -->
                        <button type="button" id="adm-photo-zoom-btn" onclick="openImageLightbox(document.getElementById('adm-photo-img').src)" class="hidden absolute inset-0 bg-slate-950/0 hover:bg-slate-950/35 transition-colors flex items-end justify-end p-2.5 cursor-pointer">
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-950/75 text-white text-[10px] font-bold backdrop-blur-xs shadow-xs">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM10 7v6m3-3H7"/></svg>
                                Perbesar
                            </span>
                        </button>
                    </div>

                    <!-- Ringkasan Waktu Presensi -->
                    <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2">
                        <span class="text-[10px] uppercase font-bold text-slate-400 block tracking-wider">Log Waktu Kehadiran</span>
                        <div class="grid grid-cols-2 gap-2 text-xs">
                            <div>
                                <span class="text-[10px] text-slate-400 block font-medium">Jam Masuk (In)</span>
                                <span class="font-bold text-indigo-700 font-mono text-[13px]" id="adm-checkin-time">-</span>
                            </div>
                            <div>
                                <span class="text-[10px] text-slate-400 block font-medium">Jam Pulang (Out)</span>
                                <span class="font-bold text-slate-800 font-mono text-[13px]" id="adm-checkout-time">-</span>
                            </div>
                        </div>
                    </div>

                    <!-- Swafoto Check-Out (Muncul jika tersedia) -->
                    <div id="adm-checkout-photo-section" class="hidden space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                                <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><circle cx="12" cy="13" r="4"/></svg>
                                Swafoto Pulang (Check-Out)
                            </span>
                            <span id="adm-checkout-radius-badge" class="hidden text-[10px] font-bold px-2 py-0.5 rounded-full"></span>
                        </div>
                        <div class="relative aspect-4/3 w-full rounded-2xl bg-slate-100 border border-slate-200 overflow-hidden flex items-center justify-center group shadow-xs">
                            <img id="adm-checkout-photo-img" src="" alt="Swafoto Pulang" class="w-full h-full object-cover">
                            <button type="button" onclick="openImageLightbox(document.getElementById('adm-checkout-photo-img').src)" class="absolute inset-0 bg-slate-950/0 hover:bg-slate-950/35 transition-colors flex items-end justify-end p-2.5 cursor-pointer">
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-950/75 text-white text-[10px] font-bold backdrop-blur-xs shadow-xs">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM10 7v6m3-3H7"/></svg>
                                    Perbesar
                                </span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Info DU/DI & Geofencing Minimap (7 Cols) -->
                <div class="adm-modal-col md:col-span-7 space-y-3">
                    <!-- Info Mitra & Status -->
                    <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2">
                        <div class="flex items-center justify-between pb-2 border-b border-slate-200/60">
                            <div>
                                <span class="text-[10px] uppercase font-bold text-slate-400 block tracking-wider">Mitra Tempat PKL</span>
                                <span class="font-extrabold text-slate-900 text-xs block" id="adm-company-name">-</span>
                            </div>
                            <div id="adm-status-badge">
                                <!-- Badge status injected here -->
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-2 text-xs">
                            <div>
                                <span class="text-[10px] text-slate-400 block font-medium">Tanggal Presensi</span>
                                <span class="font-bold text-slate-800 font-mono" id="adm-date">-</span>
                            </div>
                            <div>
                                <span class="text-[10px] text-slate-400 block font-medium">Status Geofencing</span>
                                <span id="adm-radius-pill" class="font-bold">-</span>
                            </div>
                        </div>
                    </div>

                    <!-- Geofencing & Interactive Minimap Box -->
                    <div class="p-3.5 rounded-2xl bg-indigo-50/50 border border-indigo-100 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-indigo-950 flex items-center gap-1.5">
                                <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><circle cx="12" cy="11" r="2"/></svg>
                                Titik Koordinat GPS & Minimap
                            </span>
                            <span class="text-[10px] text-slate-500 font-mono" id="adm-radius-info">Radius: - m</span>
                        </div>

                        <!-- Interactive Minimap Viewport -->
                        <div class="relative w-full h-48 rounded-xl overflow-hidden border border-indigo-200/80 shadow-2xs bg-slate-100">
                            <!-- Map Element -->
                            <div id="adm-minimap" class="w-full h-full z-0"></div>

                            <!-- Fallback if No Coordinates -->
                            <div id="adm-minimap-empty" class="hidden absolute inset-0 flex flex-col items-center justify-center p-3 text-center bg-slate-100 text-slate-400">
                                <svg class="w-8 h-8 mb-1.5 text-slate-300 stroke-[1.5]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                                <span class="text-[11px] font-semibold text-slate-600">Koordinat GPS Tidak Tersedia</span>
                                <span class="text-[10px] text-slate-400">Presensi ini tidak merekam data latitude & longitude</span>
                            </div>

                            <!-- Quick Map Legend Overlay -->
                            <div id="adm-minimap-legend" class="absolute bottom-2 left-2 z-[400] bg-white/95 backdrop-blur-xs px-2.5 py-1.5 rounded-lg border border-slate-200 shadow-xs flex items-center gap-2.5 text-[10px] font-bold text-slate-700 pointer-events-none">
                                <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-indigo-600 ring-2 ring-indigo-200"></span> Siswa</span>
                                <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-emerald-600 ring-2 ring-emerald-200"></span> DU/DI</span>
                                <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full border border-emerald-500 bg-emerald-100"></span> Radius</span>
                            </div>
                        </div>

                        <!-- Coordinates Bar -->
                        <div class="text-[11px] font-mono text-slate-700 bg-white p-2.5 rounded-xl border border-indigo-100/80 flex items-center justify-between">
                            <div>
                                <span class="text-slate-400">Lat, Lng:</span>
                                <strong id="adm-coords-text" class="text-slate-800 ml-1">-</strong>
                            </div>
                            <button type="button" onclick="copyModalCoords()" class="text-[10px] font-bold text-indigo-600 hover:text-indigo-800 px-2 py-0.5 rounded-md hover:bg-indigo-50 transition-colors cursor-pointer" title="Salin Koordinat">
                                Salin
                            </button>
                        </div>

                        <!-- Direct Maps Action Buttons -->
                        <div class="adm-modal-actions grid grid-cols-1 sm:grid-cols-2 gap-2 pt-0.5">
                            <a id="adm-btn-gmaps" href="#" target="_blank" rel="noopener noreferrer" class="flex items-center justify-center gap-1.5 py-2.5 px-3 rounded-xl bg-white hover:bg-slate-50 text-slate-800 font-bold border border-slate-200 text-xs shadow-2xs transition-all text-center">
                                <svg class="w-3.5 h-3.5 text-rose-500 shrink-0" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5a2.5 2.5 0 010-5 2.5 2.5 0 010 5z"/></svg>
                                <span>Google Maps</span>
                            </a>
                            <a id="adm-btn-route" href="#" target="_blank" rel="noopener noreferrer" class="flex items-center justify-center gap-1.5 py-2.5 px-3 rounded-xl bg-[#0B2B25] hover:bg-[#071E1A] text-[#C6F26B] font-extrabold text-xs shadow-2xs transition-all text-center">
                                <svg class="w-3.5 h-3.5 text-[#C6F26B] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                                <span>Rute ke DU/DI</span>
                            </a>
                        </div>
                    </div>

                </div>
            </div>

            <!-- Perbandingan Wajah AI Side-by-Side (Muncul saat verifikasi wajah tercatat) -->
            <div id="adm-face-compare-section" class="hidden p-3.5 sm:p-4 rounded-2xl border space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-extrabold text-slate-900 flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        <span>Verifikasi AI Wajah &amp; Perbandingan Side-by-Side</span>
                    </span>
                    <span id="adm-face-status-pill" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-extrabold">-</span>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">Foto Master Siswa (Referensi)</span>
                        <div class="relative aspect-4/3 w-full rounded-xl bg-slate-100 border border-slate-200 overflow-hidden flex items-center justify-center">
                            <img id="adm-face-ref-img" src="" alt="Foto Master Siswa" class="hidden w-full h-full object-cover cursor-pointer" onclick="openImageLightbox(this.src)">
                            <span id="adm-face-ref-empty" class="text-[10px] text-slate-400 font-semibold text-center px-2">Foto referensi belum tersedia</span>
                        </div>
                    </div>
                    <div class="space-y-1">
                        <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">Swafoto Presensi Hari Ini</span>
                        <div class="relative aspect-4/3 w-full rounded-xl bg-slate-100 border border-slate-200 overflow-hidden flex items-center justify-center">
                            <img id="adm-face-live-img" src="" alt="Swafoto Presensi" class="hidden w-full h-full object-cover cursor-pointer" onclick="openImageLightbox(this.src)">
                            <span id="adm-face-live-empty" class="text-[10px] text-slate-400 font-semibold text-center px-2">Swafoto tidak tersedia</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Catatan Harian & Keterangan Tambahan -->
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-1.5">
                <span class="text-xs font-bold text-slate-800 block">Catatan Capaian / Alasan Presensi:</span>
                <p id="adm-notes-text" class="text-xs text-slate-600 leading-relaxed italic bg-white p-3 rounded-xl border border-slate-200/60 min-h-[48px]">
                    -
                </p>
            </div>

        </div>

        <!-- Footer -->
        <div class="px-5 py-3.5 border-t border-slate-100 flex items-center justify-between shrink-0 bg-slate-50/60">
            <span class="text-[11px] text-slate-400 font-medium">VokaTrack Geofencing & Swafoto Verification</span>
            <button type="button" onclick="closeAttendanceDetailModal()" class="py-2 px-4 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-800 font-bold text-xs transition-colors cursor-pointer">
                Tutup
            </button>
        </div>

    </div>
</div>

<script>
    let currentCoordsText = '';
    let attendanceMap = null;
    let attendanceMapLayerGroup = null;

    function calcModalHaversineMeters(lat1, lon1, lat2, lon2) {
        const R = 6371000;
        const dLat = (lat2 - lat1) * Math.PI / 180;
        const dLon = (lon2 - lon1) * Math.PI / 180;
        const a = Math.sin(dLat / 2) * Math.sin(dLat / 2)
            + Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180)
            * Math.sin(dLon / 2) * Math.sin(dLon / 2);
        return Math.round(R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a)));
    }

    function formatModalDistance(meters) {
        if (meters === null || meters === undefined || isNaN(meters)) return null;
        const m = Math.round(Number(meters));
        if (m >= 1000) {
            return (m / 1000).toFixed(1).replace('.', ',') + ' km';
        }
        return m + ' m';
    }

    function resolveModalGeofenceMeta(data) {
        const sLat = (data.studentLat !== null && data.studentLat !== undefined && data.studentLat !== '') ? parseFloat(data.studentLat) : null;
        const sLng = (data.studentLng !== null && data.studentLng !== undefined && data.studentLng !== '') ? parseFloat(data.studentLng) : null;
        const hasCoords = sLat !== null && sLng !== null && !isNaN(sLat) && !isNaN(sLng) && !(sLat === 0 && sLng === 0);

        const cLat = (data.companyLat !== null && data.companyLat !== undefined && data.companyLat !== '') ? parseFloat(data.companyLat) : null;
        const cLng = (data.companyLng !== null && data.companyLng !== undefined && data.companyLng !== '') ? parseFloat(data.companyLng) : null;
        const hasCompany = cLat !== null && cLng !== null && !isNaN(cLat) && !isNaN(cLng) && !(cLat === 0 && cLng === 0);

        let distanceMeters = (data.distanceMeters !== null && data.distanceMeters !== undefined) ? parseInt(data.distanceMeters, 10) : null;
        if (distanceMeters === null && hasCoords && hasCompany) {
            distanceMeters = calcModalHaversineMeters(sLat, sLng, cLat, cLng);
        }

        if (data.geofenceState && data.geofenceLabel) {
            return {
                state: data.geofenceState,
                label: data.geofenceLabel,
                distanceMeters: distanceMeters,
                hasCoords: hasCoords,
            };
        }

        // Fallback untuk pemanggil lama yang belum menyertakan geofenceState
        const status = data.status || 'hadir';
        const notes = String(data.notes || '');
        const isFieldDuty = Boolean(data.hasFieldDutyContext)
            || ['dinas_luar', 'luar_kantor'].includes(status)
            || (['hadir', 'terlambat'].includes(status) && (
                notes.includes('Dinas/Tugas Luar Disetujui:')
                || notes.includes('Pengajuan disetujui Guru:')
                || notes.includes('Disetujui Mentor DU/DI:')
            ));

        if (['izin', 'sakit', 'alfa'].includes(status)) {
            return { state: 'non_working', label: 'Tidak Wajib Presensi', distanceMeters: null, hasCoords };
        }
        if (data.isWithinRadius === false) {
            return { state: 'outside_radius', label: 'Luar Radius', distanceMeters, hasCoords };
        }
        if (!hasCoords) {
            if (isFieldDuty) {
                return { state: 'field_duty_no_gps', label: 'Bebas Radius (Tanpa GPS)', distanceMeters: null, hasCoords };
            }
            return { state: 'no_gps', label: 'Tanpa Koordinat GPS', distanceMeters: null, hasCoords };
        }
        if (isFieldDuty) {
            const dutyLabel = status === 'luar_kantor' ? 'Luar Kantor' : 'Dinas Luar';
            return { state: 'field_duty', label: `Bebas Radius (${dutyLabel})`, distanceMeters, hasCoords };
        }
        if (data.isWithinRadius === true) {
            const rad = parseInt(data.radiusMeters, 10) || 150;
            if (distanceMeters !== null && distanceMeters > rad + 25) {
                return { state: 'gps_disabled', label: 'Bebas Radius', distanceMeters, hasCoords };
            }
            return { state: 'within_radius', label: 'Dalam Radius', distanceMeters, hasCoords };
        }
        return { state: 'no_gps', label: 'Tidak Terdata', distanceMeters, hasCoords };
    }

    function initOrUpdateMinimap(data, geoMeta) {
        const mapContainer = document.getElementById('adm-minimap');
        const emptyContainer = document.getElementById('adm-minimap-empty');
        const legend = document.getElementById('adm-minimap-legend');

        const studentLat = (data.studentLat !== null && data.studentLat !== undefined && data.studentLat !== '') ? parseFloat(data.studentLat) : null;
        const studentLng = (data.studentLng !== null && data.studentLng !== undefined && data.studentLng !== '') ? parseFloat(data.studentLng) : null;

        if (studentLat === null || studentLng === null || isNaN(studentLat) || isNaN(studentLng) || (studentLat === 0 && studentLng === 0)) {
            mapContainer.classList.add('hidden');
            emptyContainer.classList.remove('hidden');
            legend.classList.add('hidden');
            return;
        }

        mapContainer.classList.remove('hidden');
        emptyContainer.classList.add('hidden');
        legend.classList.remove('hidden');

        // Check if Leaflet library is ready
        if (typeof L === 'undefined') {
            setTimeout(() => initOrUpdateMinimap(data, geoMeta), 120);
            return;
        }

        const compLat = (data.companyLat !== null && data.companyLat !== undefined && data.companyLat !== '') ? parseFloat(data.companyLat) : null;
        const compLng = (data.companyLng !== null && data.companyLng !== undefined && data.companyLng !== '') ? parseFloat(data.companyLng) : null;
        const hasCompany = compLat !== null && compLng !== null && !isNaN(compLat) && !isNaN(compLng);
        const radius = parseInt(data.radiusMeters, 10) || 200;
        const geoState = geoMeta ? geoMeta.state : (data.isWithinRadius === true ? 'within_radius' : 'outside_radius');
        const isOutsideViolation = (geoState === 'outside_radius' || geoState === 'mock_gps');
        const isFieldOrExempt = (geoState === 'field_duty' || geoState === 'gps_disabled');

        // Initialize Map once with initial center and zoom
        if (!attendanceMap) {
            attendanceMap = L.map('adm-minimap', {
                zoomControl: true,
                attributionControl: false,
                scrollWheelZoom: false
            }).setView([studentLat, studentLng], 15);

            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19
            }).addTo(attendanceMap);

            attendanceMapLayerGroup = L.layerGroup().addTo(attendanceMap);
        } else {
            attendanceMap.setView([studentLat, studentLng], 15);
            attendanceMapLayerGroup.clearLayers();
        }

        // 1. Student Marker with Pulse Design
        const studentIcon = L.divIcon({
            className: 'custom-student-pin',
            html: `
                <div class="relative flex items-center justify-center -ml-2 -mt-2">
                    <span class="animate-ping absolute inline-flex h-7 w-7 rounded-full bg-indigo-400 opacity-75"></span>
                    <div class="w-8 h-8 rounded-full bg-indigo-600 text-white border-2 border-white shadow-lg flex items-center justify-center text-xs">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                    </div>
                </div>
            `,
            iconSize: [24, 24],
            iconAnchor: [12, 12],
            popupAnchor: [0, -16]
        });

        const escAdm = (v) => window.vtEscapeHtml
            ? window.vtEscapeHtml(v)
            : String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

        const studentMarker = L.marker([studentLat, studentLng], { icon: studentIcon })
            .bindPopup(`
                <div class="p-1 text-xs font-sans">
                    <span class="font-bold text-indigo-700 block">${escAdm(data.studentName || 'Siswa')}</span>
                    <span class="text-[11px] text-slate-600 block mt-0.5">Waktu: <b>${data.checkinTime ? escAdm(data.checkinTime) + ' WIB' : '-'}</b></span>
                    <span class="text-[10px] text-slate-400 font-mono block mt-0.5">${studentLat.toFixed(6)}, ${studentLng.toFixed(6)}</span>
                </div>
            `);
        attendanceMapLayerGroup.addLayer(studentMarker);

        // 2. DU/DI Company Marker & Geofencing Circle (if available)
        if (hasCompany) {
            const companyIcon = L.divIcon({
                className: 'custom-company-pin',
                html: `
                    <div class="relative flex items-center justify-center -ml-1 -mt-1">
                        <div class="w-7 h-7 rounded-full bg-emerald-600 text-white border-2 border-white shadow-md flex items-center justify-center text-xs">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                        </div>
                    </div>
                `,
                iconSize: [24, 24],
                iconAnchor: [12, 12],
                popupAnchor: [0, -14]
            });

            const companyMarker = L.marker([compLat, compLng], { icon: companyIcon })
                .bindPopup(`
                    <div class="p-1 text-xs font-sans">
                        <span class="font-bold text-slate-900 block">${escAdm(data.companyName || 'Kantor DU/DI')}</span>
                        <span class="text-[11px] text-emerald-700 font-semibold block mt-0.5">Radius Resmi: ${radius} m</span>
                    </div>
                `);
            attendanceMapLayerGroup.addLayer(companyMarker);

            // Geofencing Circle
            const circleColor = isOutsideViolation ? '#ef4444' : '#10b981';
            const circle = L.circle([compLat, compLng], {
                radius: radius,
                color: circleColor,
                weight: 2,
                fillColor: circleColor,
                fillOpacity: 0.16,
                dashArray: isOutsideViolation ? '4, 6' : null
            }).bindPopup(`Area Geofencing Kantor (${radius} meter)`);
            attendanceMapLayerGroup.addLayer(circle);

            // Path Line between Student and Company
            const lineColor = isOutsideViolation ? '#ef4444' : (isFieldOrExempt ? '#0d9488' : '#6366f1');
            const line = L.polyline([[studentLat, studentLng], [compLat, compLng]], {
                color: lineColor,
                weight: 2,
                dashArray: '5, 8',
                opacity: 0.8
            });
            attendanceMapLayerGroup.addLayer(line);

            // Safe bounds calculation using pure L.latLngBounds
            const bounds = L.latLngBounds([[studentLat, studentLng], [compLat, compLng]]);
            const latDelta = (radius / 111320);
            const lngDelta = (radius / (111320 * Math.max(0.1, Math.cos(compLat * (Math.PI / 180)))));
            bounds.extend([compLat - latDelta, compLng - lngDelta]);
            bounds.extend([compLat + latDelta, compLng + lngDelta]);

            attendanceMap.fitBounds(bounds, {
                padding: [24, 24],
                maxZoom: 17
            });
        } else {
            attendanceMap.setView([studentLat, studentLng], 16);
        }

        // Trigger Leaflet viewport recalculation after DOM transition
        setTimeout(() => {
            if (attendanceMap) {
                attendanceMap.invalidateSize();
            }
        }, 120);
        setTimeout(() => {
            if (attendanceMap) {
                attendanceMap.invalidateSize();
            }
        }, 320);
    }

    function showAttendanceDetail(data) {
        if (!data) return;

        const modal = document.getElementById('attendance-detail-modal');
        if (!modal) return;

        // Student Info
        document.getElementById('adm-student-info').textContent = `${data.studentName || 'Siswa'} (NISN: ${data.studentNisn || '-'}) • ${data.companyName || 'Mitra PKL'}`;
        document.getElementById('adm-company-name').textContent = data.companyName || '-';
        document.getElementById('adm-date').textContent = data.date || '-';
        document.getElementById('adm-checkin-time').textContent = data.checkinTime ? `${data.checkinTime} WIB` : '-';
        document.getElementById('adm-checkout-time').textContent = data.checkoutTime ? `${data.checkoutTime} WIB` : '-';
        document.getElementById('adm-notes-text').textContent = data.notes || 'Tidak ada catatan yang dicantumkan.';

        // Status Badge (beserta badge pendamping Dinas Luar apabila siswa check-in terlambat di hari Dinas Luar)
        const statusContainer = document.getElementById('adm-status-badge');
        let statusVariant = data.status || 'hadir';
        let statusLabel = (data.status || 'HADIR').toUpperCase().replace('_', ' ');
        let badgeColorClass = 'bg-emerald-50 text-emerald-700 border-emerald-200';
        if (['terlambat'].includes(statusVariant)) badgeColorClass = 'bg-amber-50 text-amber-700 border-amber-200';
        if (['dinas_luar'].includes(statusVariant)) badgeColorClass = 'bg-teal-50 text-teal-700 border-teal-200';
        if (['luar_kantor'].includes(statusVariant)) badgeColorClass = 'bg-indigo-50 text-indigo-700 border-indigo-200';
        if (['izin'].includes(statusVariant)) badgeColorClass = 'bg-sky-50 text-sky-700 border-sky-200';
        if (['sakit'].includes(statusVariant)) badgeColorClass = 'bg-purple-50 text-purple-700 border-purple-200';
        if (['alfa'].includes(statusVariant)) badgeColorClass = 'bg-rose-50 text-rose-700 border-rose-200';

        let companionLabel = data.companionFieldDutyLabel || null;
        if (!companionLabel && ['hadir', 'terlambat'].includes(statusVariant)) {
            const notesStr = String(data.notes || '');
            if (
                notesStr.includes('Dinas/Tugas Luar Disetujui:')
                || notesStr.includes('Pengajuan disetujui Guru:')
                || notesStr.includes('Disetujui Mentor DU/DI:')
            ) {
                companionLabel = 'Dinas Luar';
            }
        }

        let badgesHtml = `<span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full border text-[11px] font-bold ${badgeColorClass}"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>${statusLabel}</span>`;
        if (companionLabel) {
            badgesHtml += `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-[10.5px] font-bold bg-teal-50 text-teal-700 border-teal-200"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>${companionLabel.toUpperCase()}</span>`;
        }
        if (data.isFutureScheduled) {
            badgesHtml += `<span class="inline-flex items-center px-2 py-0.5 rounded-full border text-[10px] font-bold bg-slate-100 text-slate-600 border-slate-200">TERJADWAL</span>`;
        }
        statusContainer.className = 'flex flex-wrap items-center justify-end gap-1.5';
        statusContainer.innerHTML = badgesHtml;

        // Photo
        const photoImg = document.getElementById('adm-photo-img');
        const noPhoto = document.getElementById('adm-no-photo');
        const noPhotoSub = document.getElementById('adm-no-photo-sub');
        const zoomBtn = document.getElementById('adm-photo-zoom-btn');
        const photoBadge = document.getElementById('adm-photo-badge');

        if (data.photoUrl) {
            photoImg.src = data.photoUrl;
            photoImg.classList.remove('hidden');
            noPhoto.classList.add('hidden');
            zoomBtn.classList.remove('hidden');
            photoBadge.textContent = 'Terlampir';
            photoBadge.className = 'text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200';
        } else {
            photoImg.src = '';
            photoImg.classList.add('hidden');
            noPhoto.classList.remove('hidden');
            zoomBtn.classList.add('hidden');
            photoBadge.textContent = 'Tanpa Foto';
            photoBadge.className = 'text-[10px] font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-500';
            if (noPhotoSub) {
                if (['izin', 'sakit', 'alfa'].includes(statusVariant)) {
                    noPhotoSub.textContent = 'Status ini tidak mewajibkan swafoto';
                } else if (!data.checkinTime) {
                    noPhotoSub.textContent = 'Belum ada rekaman presensi masuk';
                } else {
                    noPhotoSub.textContent = 'Check-in tanpa unggahan foto';
                }
            }
        }

        // Checkout Photo & Checkout Radius
        const checkoutSection = document.getElementById('adm-checkout-photo-section');
        const checkoutImg = document.getElementById('adm-checkout-photo-img');
        const checkoutRadiusBadge = document.getElementById('adm-checkout-radius-badge');
        if (checkoutSection && checkoutImg) {
            if (data.checkoutPhotoUrl) {
                checkoutImg.src = data.checkoutPhotoUrl;
                checkoutSection.classList.remove('hidden');
                if (checkoutRadiusBadge) {
                    const showOutBadge = data.showCheckoutGeofenceBadge !== undefined
                        ? Boolean(data.showCheckoutGeofenceBadge)
                        : (data.isCheckoutWithinRadius === true || data.isCheckoutWithinRadius === false);

                    if (showOutBadge) {
                        const outLabel = data.checkoutGeofenceLabel || (data.isCheckoutWithinRadius === true ? 'Dalam Radius' : 'Luar Radius');
                        const outVariant = data.checkoutGeofenceVariant || (data.isCheckoutWithinRadius === true ? 'emerald' : 'rose');
                        const outClass = outVariant === 'rose'
                            ? 'bg-rose-50 text-rose-700 border border-rose-200'
                            : (outVariant === 'teal'
                                ? 'bg-teal-50 text-teal-700 border border-teal-200'
                                : 'bg-emerald-50 text-emerald-700 border border-emerald-200');
                        checkoutRadiusBadge.textContent = outLabel;
                        checkoutRadiusBadge.className = `text-[10px] font-bold px-2 py-0.5 rounded-full ${outClass}`;
                        checkoutRadiusBadge.classList.remove('hidden');
                    } else {
                        checkoutRadiusBadge.classList.add('hidden');
                    }
                }
            } else {
                checkoutImg.src = '';
                checkoutSection.classList.add('hidden');
                if (checkoutRadiusBadge) checkoutRadiusBadge.classList.add('hidden');
            }
        }

        // Radius & Geofencing (Bebas kontradiksi saat tanpa GPS maupun saat Dinas Luar)
        const geoMeta = resolveModalGeofenceMeta(data);
        const radiusPill = document.getElementById('adm-radius-pill');
        const checkSvg = `<svg class="w-3 h-3 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>`;
        const crossSvg = `<svg class="w-3 h-3 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/></svg>`;

        if (geoMeta.state === 'within_radius') {
            radiusPill.innerHTML = `<span class="text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-md inline-flex items-center gap-1 font-bold">${checkSvg} ${geoMeta.label}</span>`;
        } else if (geoMeta.state === 'field_duty') {
            radiusPill.innerHTML = `<span class="text-teal-700 bg-teal-50 border border-teal-200 px-2 py-0.5 rounded-md inline-flex items-center gap-1 font-bold">${checkSvg} ${geoMeta.label}</span>`;
        } else if (geoMeta.state === 'field_duty_no_gps' || geoMeta.state === 'gps_disabled') {
            radiusPill.innerHTML = `<span class="text-teal-700 bg-teal-50/80 border border-teal-200 px-2 py-0.5 rounded-md inline-flex items-center gap-1 font-bold">${geoMeta.label}</span>`;
        } else if (geoMeta.state === 'outside_radius' || geoMeta.state === 'mock_gps') {
            radiusPill.innerHTML = `<span class="text-rose-700 bg-rose-50 border border-rose-200 px-2 py-0.5 rounded-md inline-flex items-center gap-1 font-bold">${crossSvg} ${geoMeta.label}</span>`;
        } else {
            radiusPill.innerHTML = `<span class="text-slate-600 bg-slate-100 border border-slate-200 px-2 py-0.5 rounded-md inline-flex items-center gap-1 font-semibold text-[11px]">${geoMeta.label}</span>`;
        }

        // Coordinates & Map Buttons
        const coordsText = document.getElementById('adm-coords-text');
        const radiusInfo = document.getElementById('adm-radius-info');
        const btnGmaps = document.getElementById('adm-btn-gmaps');
        const btnRoute = document.getElementById('adm-btn-route');

        const formattedDist = formatModalDistance(geoMeta.distanceMeters);
        if ((geoMeta.state === 'field_duty' || geoMeta.state === 'outside_radius') && formattedDist) {
            radiusInfo.textContent = `Jarak: ${formattedDist} • Radius DU/DI: ${data.radiusMeters || 150} m`;
        } else {
            radiusInfo.textContent = data.radiusMeters ? `Radius Toleransi: ${data.radiusMeters} m` : 'Radius: Standar';
        }

        if (geoMeta.hasCoords) {
            currentCoordsText = `${data.studentLat}, ${data.studentLng}`;
            coordsText.textContent = currentCoordsText;
            btnGmaps.href = `https://www.google.com/maps?q=${data.studentLat},${data.studentLng}`;
            btnGmaps.classList.remove('pointer-events-none', 'opacity-50');

            if (data.companyLat && data.companyLng) {
                btnRoute.href = `https://www.google.com/maps/dir/?api=1&origin=${data.studentLat},${data.studentLng}&destination=${data.companyLat},${data.companyLng}`;
                btnRoute.classList.remove('hidden');
            } else {
                btnRoute.classList.add('hidden');
            }
        } else {
            currentCoordsText = '';
            coordsText.textContent = 'Koordinat tidak tercatat';
            btnGmaps.href = '#';
            btnGmaps.classList.add('pointer-events-none', 'opacity-50');
            btnRoute.classList.add('hidden');
        }

        // Face Verification Side-by-Side Comparison
        const faceSection = document.getElementById('adm-face-compare-section');
        if (faceSection) {
            const fStatus = data.faceStatus || null;
            const fFlagLabel = data.faceFlagLabel || data.checkoutFaceFlagLabel || null;
            const fScore = (data.faceScore !== null && data.faceScore !== undefined) ? Math.round(parseFloat(data.faceScore)) : null;

            if (fStatus && !['skipped', 'service_unavailable'].includes(fStatus)) {
                faceSection.classList.remove('hidden');
                const isFlagged = ['mismatch', 'no_face', 'multiple_faces'].includes(fStatus) || Boolean(fFlagLabel);
                faceSection.className = isFlagged
                    ? 'p-3.5 sm:p-4 rounded-2xl border border-rose-200 bg-rose-50/70 space-y-3'
                    : 'p-3.5 sm:p-4 rounded-2xl border border-emerald-200 bg-emerald-50/50 space-y-3';

                const pill = document.getElementById('adm-face-status-pill');
                if (isFlagged) {
                    pill.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-600 text-white';
                    pill.textContent = fFlagLabel || ('[FLAG] Wajah Tidak Cocok' + (fScore !== null ? ` - ${fScore}%` : ''));
                } else if (fStatus === 'matched') {
                    pill.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-200';
                    pill.textContent = 'Wajah Terverifikasi Cocok' + (fScore !== null ? ` (${fScore}%)` : '');
                } else {
                    pill.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-200 text-slate-700';
                    pill.textContent = 'Profil Wajah Belum Terkalibrasi';
                }

                const refImg = document.getElementById('adm-face-ref-img');
                const refEmpty = document.getElementById('adm-face-ref-empty');
                if (data.faceReferenceUrl) {
                    refImg.src = data.faceReferenceUrl;
                    refImg.classList.remove('hidden');
                    refEmpty.classList.add('hidden');
                } else {
                    refImg.src = '';
                    refImg.classList.add('hidden');
                    refEmpty.classList.remove('hidden');
                }

                const liveImg = document.getElementById('adm-face-live-img');
                const liveEmpty = document.getElementById('adm-face-live-empty');
                const liveSource = data.photoUrl || data.checkoutPhotoUrl || null;
                if (liveSource) {
                    liveImg.src = liveSource;
                    liveImg.classList.remove('hidden');
                    liveEmpty.classList.add('hidden');
                } else {
                    liveImg.src = '';
                    liveImg.classList.add('hidden');
                    liveEmpty.classList.remove('hidden');
                }
            } else {
                faceSection.classList.add('hidden');
            }
        }

        // Open Modal
        modal.classList.remove('hidden');
        document.body.style.overflow = 'hidden';

        // Render / Update Minimap after unhiding modal
        requestAnimationFrame(() => {
            initOrUpdateMinimap(data, geoMeta);
        });
    }

    function closeAttendanceDetailModal() {
        const modal = document.getElementById('attendance-detail-modal');
        if (modal) modal.classList.add('hidden');
        document.body.style.overflow = '';
    }

    function copyModalCoords() {
        if (!currentCoordsText) return;
        navigator.clipboard.writeText(currentCoordsText).then(() => {
            if (typeof window.showToast === 'function') {
                window.showToast('Titik koordinat disalin: ' + currentCoordsText, 'success');
            } else {
                alert('Titik koordinat berhasil disalin ke clipboard:\n' + currentCoordsText);
            }
        }).catch(() => {
            prompt('Salin koordinat berikut:', currentCoordsText);
        });
    }

    // Close on Escape key
    window.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const modal = document.getElementById('attendance-detail-modal');
            if (modal && !modal.classList.contains('hidden')) {
                closeAttendanceDetailModal();
            }
        }
    });
</script>