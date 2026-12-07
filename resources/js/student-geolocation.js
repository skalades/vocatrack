/**
 * VokaTrack Modular Student Geolocation Engine
 *
 * Satu sumber kebenaran untuk:
 * - Perhitungan jarak Haversine & radius efektif (selaras dengan GeolocationGuardService di backend)
 * - Seleksi fix GPS terbaik (best-fix selection) agar posisi satelit akurat tidak tertimpa drift Wi-Fi/BTS
 * - Resiliensi timeout / cold-start GPS untuk berbagai chipset HP Android & iOS
 * - Deteksi Fake GPS / Mock Location tanpa false-positive saat kalibrasi awal GPS
 * - Deteksi lingkungan browser (in-app browser WA/IG/Opera Mini/UC, iOS vs Android)
 */

export const MAX_ACCURACY_METERS = 80;
export const MAX_RADIUS_ACCURACY_BUFFER_METERS = 25;
export const BEST_FIX_MAX_AGE_MS = 25000;
export const WATCH_TIMEOUT_MS = 20000;
export const RETRY_DELAY_MS = 2500;
export const MAX_AUTO_RETRIES = 5;

const STORAGE_KEY = 'vt_last_geo_fix';

/**
 * Hitung jarak Haversine dalam meter (bulat).
 */
export function calculateDistanceM(lat1, lon1, lat2, lon2) {
    const R = 6371000;
    const dLat = ((lat2 - lat1) * Math.PI) / 180;
    const dLon = ((lon2 - lon1) * Math.PI) / 180;
    const a =
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos((lat1 * Math.PI) / 180) *
            Math.cos((lat2 * Math.PI) / 180) *
            Math.sin(dLon / 2) *
            Math.sin(dLon / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    return Math.round(R * c);
}

/**
 * Validasi pasangan koordinat WGS84 (non-null, dalam rentang, bukan Null Island 0,0).
 */
export function hasValidCoordinates(lat, lng) {
    const nLat = Number(lat);
    const nLng = Number(lng);
    if (!Number.isFinite(nLat) || !Number.isFinite(nLng)) return false;
    if (nLat < -90 || nLat > 90 || nLng < -180 || nLng > 180) return false;
    return !(nLat === 0 && nLng === 0);
}

/**
 * Hitung radius efektif dengan buffer ketidakpastian GPS terbatas (maks 25m).
 * Selaras dengan GeolocationGuardService::calculateEffectiveRadius().
 */
export function calculateEffectiveRadius(baseRadius, accuracyMeters = null) {
    const base = Math.max(0, Number(baseRadius) || 0);
    const acc = Number(accuracyMeters);
    const buffer = Number.isFinite(acc) && acc > 0 ? Math.min(acc, MAX_RADIUS_ACCURACY_BUFFER_METERS) : 0;
    return Math.round(base + buffer);
}

/**
 * Evaluasi apakah posisi pengguna berada di dalam radius DU/DI.
 */
export function evaluateRadius(userLat, userLng, targetLat, targetLng, baseRadius, accuracyMeters = null) {
    const distance = calculateDistanceM(userLat, userLng, targetLat, targetLng);
    const effectiveRadius = calculateEffectiveRadius(baseRadius, accuracyMeters);
    const accuracyBuffer = Math.max(0, effectiveRadius - (Number(baseRadius) || 0));
    return {
        distance,
        baseRadius: Number(baseRadius) || 0,
        effectiveRadius,
        accuracyBuffer,
        isWithin: distance <= effectiveRadius,
    };
}

export function formatDistance(meters) {
    const m = Math.max(0, Math.round(Number(meters) || 0));
    if (m >= 1000) {
        return `${(m / 1000).toLocaleString('id-ID', { maximumFractionDigits: 2 })} km`;
    }
    return `${m.toLocaleString('id-ID')} m`;
}

export function formatAccuracy(meters) {
    const m = Math.max(0, Math.round(Number(meters) || 0));
    if (m >= 1000) {
        return `±${(m / 1000).toLocaleString('id-ID', { maximumFractionDigits: 1 })} km`;
    }
    return `±${m.toLocaleString('id-ID')} m`;
}

export function formatCoords(lat, lng) {
    if (!hasValidCoordinates(lat, lng)) return '-';
    return `${Number(lat).toFixed(6)}, ${Number(lng).toFixed(6)}`;
}

export function googleMapsUrl(lat, lng) {
    if (!hasValidCoordinates(lat, lng)) return null;
    return `https://www.google.com/maps?q=${Number(lat).toFixed(6)},${Number(lng).toFixed(6)}`;
}

/**
 * Deteksi lingkungan browser & OS untuk membantu diagnosa penyebab akurasi GPS rendah.
 */
export function detectEnvironment() {
    const ua = navigator.userAgent || '';
    const isIOS = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const isAndroid = /Android/i.test(ua);
    const isInAppBrowser = /\b(FBAN|FBAV|Instagram|Line|WhatsApp|Snapchat|TikTok|BytedanceWebview|MicroMessenger|wv)\b/i.test(ua);
    const isProxyBrowser = /\b(Opera Mini|UCBrowser|OPR\/|SamsungBrowser.*Lite)\b/i.test(ua);

    return {
        isIOS,
        isAndroid,
        isInAppBrowser,
        isProxyBrowser,
        warningHint: isInAppBrowser
            ? 'Anda membuka VokaTrack dari browser dalam aplikasi (WhatsApp/IG). Buka langsung di Chrome atau Safari agar GPS akurat.'
            : isProxyBrowser
                ? 'Browser hemat data (Opera Mini/UC) sering menggeser lokasi ke IP operator. Gunakan Chrome atau Safari.'
                : null,
    };
}

/**
 * Anti-Fake GPS Guard yang tahan terhadap kalibrasi awal GPS (tidak false-positive saat transisi BTS -> satelit).
 */
export function createAntiFakeGpsGuard() {
    let sampleHistory = [];

    function getLastKnownFromStorage() {
        try {
            const raw = localStorage.getItem(STORAGE_KEY);
            if (raw) return JSON.parse(raw);
        } catch (e) {
            // Abaikan error storage (Private Browsing / quota)
        }
        return null;
    }

    function saveLastKnownToStorage(lat, lng, accuracy, time) {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify({ lat, lng, accuracy, time }));
        } catch (e) {
            // Abaikan error storage
        }
    }

    return {
        evaluate(pos) {
            const now = Date.now();
            const coords = pos && pos.coords ? pos.coords : {};
            const lat = Number(coords.latitude);
            const lng = Number(coords.longitude);
            const accuracy = Math.round(coords.accuracy !== undefined ? Number(coords.accuracy) : 0);

            // Vector 0: Parameter simulasi pengujian (?test_fake_gps=1 atau ?mock=1)
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('test_fake_gps') === '1' || urlParams.get('mock') === '1') {
                return {
                    isMock: true,
                    reason: 'Mode Simulasi Fake GPS aktif (?test_fake_gps=1)',
                    code: 'SIMULATED_TEST',
                };
            }

            // Vector 1: Flag native mock location provider (Android WebView / wrapper)
            const hasMockFlag = Boolean(
                pos?.mocked ||
                    pos?.isMocked ||
                    coords.mocked ||
                    coords.isMock ||
                    coords.isFromMockProvider
            );
            if (hasMockFlag) {
                return {
                    isMock: true,
                    reason: 'Penyedia lokasi tiruan (Mock Location Provider) terdeteksi aktif pada perangkat',
                    code: 'MOCK_PROVIDER_FLAG',
                };
            }

            // Vector 2: Akurasi 0 atau negatif (artefak khas aplikasi Fake GPS)
            if (accuracy <= 0 && (lat !== 0 || lng !== 0)) {
                return {
                    isMock: true,
                    reason: 'Akurasi sensor GPS tidak wajar (0 meter), terindikasi perangkat lunak tiruan',
                    code: 'ZERO_ACCURACY',
                };
            }

            // Vector 3: Otomatisasi Webdriver / DevTools sensor override
            if (navigator.webdriver) {
                return {
                    isMock: true,
                    reason: 'Otomatisasi peramban (Webdriver / DevTools sensor override) terdeteksi',
                    code: 'WEBDRIVER_AUTOMATION',
                };
            }

            // Vector 4: Null Island (0, 0)
            if (lat === 0 && lng === 0) {
                return {
                    isMock: true,
                    reason: 'Koordinat lokasi tidak valid (Null Island 0,0)',
                    code: 'NULL_ISLAND',
                };
            }

            // Vector 5: Deteksi teleportasi — HANYA bandingkan jika KEDUA sampel adalah fix GPS akurat (<= 80m).
            // Ini mencegah false-positive saat HP beralih dari fix kasar BTS (meleset 500m) ke satelit GPS akurat.
            const isCurrentAccurate = accuracy > 0 && accuracy <= MAX_ACCURACY_METERS;
            if (isCurrentAccurate) {
                const prevSample =
                    sampleHistory.length > 0 ? sampleHistory[sampleHistory.length - 1] : getLastKnownFromStorage();

                const prevAcc = prevSample && Number.isFinite(Number(prevSample.accuracy)) ? Number(prevSample.accuracy) : null;
                const isPrevAccurate = prevAcc !== null && prevAcc > 0 && prevAcc <= MAX_ACCURACY_METERS;

                if (prevSample && isPrevAccurate && prevSample.lat !== null && prevSample.lng !== null && prevSample.time) {
                    const dtSeconds = Math.max(1, (now - prevSample.time) / 1000);
                    if (dtSeconds < 1800) {
                        const distJumpM = calculateDistanceM(prevSample.lat, prevSample.lng, lat, lng);
                        const combinedUncertainty = accuracy + prevAcc;
                        const effectiveJumpM = Math.max(0, distJumpM - combinedUncertainty);
                        const speedMps = effectiveJumpM / dtSeconds;

                        // Lompatan efektif > 300m dan kecepatan > 50 m/s (~180 km/jam)
                        if (effectiveJumpM > 300 && speedMps > 50) {
                            const speedKmh = Math.round(speedMps * 3.6);
                            return {
                                isMock: true,
                                reason: `Lompatan posisi tidak realistis terdeteksi (${distJumpM} m dalam ${Math.round(dtSeconds)} detik, kecepatan ~${speedKmh} km/jam)`,
                                code: 'TELEPORTATION',
                            };
                        }
                    }
                }

                // Hanya simpan sampel akurat sebagai baseline teleportasi berikutnya
                sampleHistory.push({ lat, lng, accuracy, time: now });
                if (sampleHistory.length > 10) sampleHistory.shift();
                saveLastKnownToStorage(lat, lng, accuracy, now);
            }

            return { isMock: false, reason: null, code: 'CLEAN' };
        },

        reset() {
            sampleHistory = [];
        },
    };
}

/**
 * Tracker GPS tangguh berbasis watchPosition dengan best-fix selection & auto-retry.
 *
 * @param {object} config
 * @param {function} config.onFix          Dipanggil saat ada fix baru yang dipilih ({ latitude, longitude, accuracy, timestamp, receivedAt, isWeakAccuracy, sampleCount })
 * @param {function} [config.onMock]       Dipanggil saat terdeteksi lokasi palsu (evalResult, pos)
 * @param {function} [config.onError]      Dipanggil saat izin ditolak / GPS mati / belum ada fix ({ code, type, hasExistingFix, message })
 * @param {function} [config.onCalibrating] Dipanggil saat kalibrasi dimulai atau restart
 * @param {boolean}  [config.enableAntiMock=true]
 * @param {number}   [config.maxAccuracy=80]
 * @param {number}   [config.timeoutMs=20000]
 */
export function createLocationTracker(config = {}) {
    const {
        onFix = () => {},
        onMock = () => {},
        onError = () => {},
        onCalibrating = () => {},
        enableAntiMock = true,
        maxAccuracy = MAX_ACCURACY_METERS,
        timeoutMs = WATCH_TIMEOUT_MS,
    } = config;

    const antiMockGuard = createAntiFakeGpsGuard();
    let watchId = null;
    let retryTimer = null;
    let retryCount = 0;
    let sampleCount = 0;
    let bestFix = null;
    let stopped = false;

    function clearWatchInternal() {
        if (watchId !== null && navigator.geolocation) {
            navigator.geolocation.clearWatch(watchId);
            watchId = null;
        }
        if (retryTimer !== null) {
            clearTimeout(retryTimer);
            retryTimer = null;
        }
    }

    function handlePosition(pos) {
        if (stopped || !pos || !pos.coords) return;

        retryCount = 0;
        sampleCount += 1;

        if (enableAntiMock) {
            const evalResult = antiMockGuard.evaluate(pos);
            if (evalResult.isMock) {
                onMock(evalResult, pos);
                return;
            }
        }

        const lat = Number(pos.coords.latitude);
        const lng = Number(pos.coords.longitude);
        const accuracy = Math.max(0, Math.round(Number(pos.coords.accuracy) || 0));
        const receivedAt = Date.now();
        const fixTimestamp = Number(pos.timestamp) || receivedAt;

        if (!hasValidCoordinates(lat, lng)) return;

        // Tolak fix usang yang lebih tua > 5 detik dari bestFix saat ini (sering terjadi di beberapa WebView Android)
        if (bestFix && pos.timestamp && fixTimestamp + 5000 < bestFix.timestamp) {
            return;
        }

        const candidate = {
            latitude: lat,
            longitude: lng,
            accuracy,
            timestamp: fixTimestamp,
            receivedAt,
            isWeakAccuracy: accuracy > maxAccuracy,
            sampleCount,
        };

        let shouldPromote = false;
        if (!bestFix) {
            shouldPromote = true;
        } else {
            const ageMs = receivedAt - bestFix.receivedAt;
            const prevWasAccurate = bestFix.accuracy <= maxAccuracy;
            const curIsAccurate = accuracy <= maxAccuracy;

            if (!prevWasAccurate && curIsAccurate) {
                // Upgrade dari fix kasar (BTS/Wi-Fi) ke fix GPS akurat
                shouldPromote = true;
            } else if (accuracy <= bestFix.accuracy) {
                // Akurasi membaik atau sama
                shouldPromote = true;
            } else if (curIsAccurate && accuracy <= 30) {
                // Kedua fix sama-sama sangat akurat (<= 30m): ikuti pergerakan siswa secara real-time
                shouldPromote = true;
            } else if (ageMs >= BEST_FIX_MAX_AGE_MS && (curIsAccurate || !prevWasAccurate)) {
                // Fix sebelumnya sudah > 25 detik: segarkan dengan pembacaan terbaru (tanpa menimpa akurat dengan lemah)
                shouldPromote = true;
            } else if (prevWasAccurate && curIsAccurate && accuracy <= bestFix.accuracy + 15 && ageMs >= 6000) {
                // Sedikit fluktuasi normal GPS (selisih <= 15m) setelah 6 detik
                shouldPromote = true;
            }
        }

        if (shouldPromote) {
            bestFix = candidate;
            onFix(bestFix);
        }
    }

    function handleWatchError(err) {
        if (stopped) return;
        const code = err?.code || 0;

        if (code === 1) {
            onError({
                code,
                type: 'denied',
                hasExistingFix: Boolean(bestFix),
                message: 'Izin lokasi ditolak oleh browser atau perangkat.',
            });
            return;
        }

        const type = code === 2 ? 'unavailable' : 'timeout';
        const hasExistingFix = Boolean(bestFix);

        onError({
            code,
            type,
            hasExistingFix,
            message:
                type === 'unavailable'
                    ? 'Sensor GPS perangkat tidak aktif atau sinyal satelit terhalang.'
                    : 'Sinyal GPS membutuhkan waktu lebih lama untuk mengunci lokasi.',
        });

        // Restart watcher secara otomatis pada error transien tanpa membuang bestFix yang sudah valid
        if (retryCount < MAX_AUTO_RETRIES) {
            retryCount += 1;
            clearWatchInternal();
            retryTimer = setTimeout(() => {
                if (!stopped) startWatch();
            }, RETRY_DELAY_MS);
        }
    }

    function startWatch() {
        if (!navigator.geolocation) {
            onError({
                code: 0,
                type: 'unsupported',
                hasExistingFix: false,
                message: 'Peramban ini tidak mendukung Geolocation API.',
            });
            return;
        }

        clearWatchInternal();
        watchId = navigator.geolocation.watchPosition(handlePosition, handleWatchError, {
            enableHighAccuracy: true,
            timeout: timeoutMs,
            maximumAge: 0,
        });
    }

    function start() {
        stopped = false;
        retryCount = 0;
        onCalibrating({ isRecalibration: false });
        startWatch();
    }

    function recalibrate() {
        stopped = false;
        retryCount = 0;
        sampleCount = 0;
        bestFix = null;
        antiMockGuard.reset();
        onCalibrating({ isRecalibration: true });

        if (!navigator.geolocation) {
            handleWatchError({ code: 0 });
            return;
        }

        startWatch();

        // Nudge tambahan untuk membangunkan chipset GNSS pada beberapa HP Android/iOS yang lambat merespons watchPosition
        navigator.geolocation.getCurrentPosition(
            (pos) => handlePosition(pos),
            () => {},
            { enableHighAccuracy: true, timeout: Math.min(timeoutMs, 15000), maximumAge: 0 }
        );
    }

    function stop() {
        stopped = true;
        clearWatchInternal();
    }

    function simulateMock(pos) {
        if (!enableAntiMock) return;
        const evalResult = antiMockGuard.evaluate(pos);
        if (evalResult.isMock) {
            onMock(evalResult, pos);
        }
    }

    return {
        start,
        recalibrate,
        stop,
        simulateMock,
        getBestFix: () => bestFix,
    };
}

export const VokaGeo = {
    MAX_ACCURACY_METERS,
    MAX_RADIUS_ACCURACY_BUFFER_METERS,
    calculateDistanceM,
    hasValidCoordinates,
    calculateEffectiveRadius,
    evaluateRadius,
    formatDistance,
    formatAccuracy,
    formatCoords,
    googleMapsUrl,
    detectEnvironment,
    createAntiFakeGpsGuard,
    createLocationTracker,
};

export default VokaGeo;
