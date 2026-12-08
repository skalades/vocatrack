<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class GeolocationGuardService
{
    /**
     * Threshold in meters beyond which GPS signal is deemed too weak/unreliable for valid checkin.
     */
    public const MAX_ACCURACY_THRESHOLD_METERS = 80;

    /**
     * Maximum extra radius allowance (in meters) granted to absorb legitimate indoor GPS accuracy drift.
     * Effective radius = company.radius_meters + min(device_accuracy, MAX_RADIUS_ACCURACY_BUFFER_METERS).
     */
    public const MAX_RADIUS_ACCURACY_BUFFER_METERS = 25;

    /**
     * Validate whether a lat/lng pair represents a real, non-zero WGS84 coordinate.
     */
    public function hasValidCoordinates(?float $lat, ?float $lng): bool
    {
        if ($lat === null || $lng === null) {
            return false;
        }

        if ($lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0) {
            return false;
        }

        return ! ($lat === 0.0 && $lng === 0.0);
    }

    /**
     * Compute effective geofence radius including a bounded GPS uncertainty buffer.
     */
    public function calculateEffectiveRadius(float $radiusMeters, ?int $accuracyMeters = null): float
    {
        $buffer = ($accuracyMeters !== null && $accuracyMeters > 0)
            ? min((float) $accuracyMeters, (float) self::MAX_RADIUS_ACCURACY_BUFFER_METERS)
            : 0.0;

        return $radiusMeters + $buffer;
    }

    /**
     * Calculate Haversine distance in meters between two lat/lng coordinates.
     */
    public function calculateDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000; // Earth's radius in meters
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) ** 2 +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLon / 2) ** 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }

    /**
     * Validate client GPS accuracy readings.
     */
    public function validateAccuracy(?int $accuracyMeters): array
    {
        if ($accuracyMeters === null) {
            return [
                'level' => 'unknown',
                'is_blocked' => false,
                'message' => 'Tingkat akurasi GPS tidak dilaporkan oleh peramban.',
            ];
        }

        if ($accuracyMeters > self::MAX_ACCURACY_THRESHOLD_METERS) {
            return [
                'level' => 'weak',
                'is_blocked' => true,
                'message' => "Sinyal GPS tidak akurat (±{$accuracyMeters} meter, batas toleransi maksimal: ".self::MAX_ACCURACY_THRESHOLD_METERS.'m). Silakan melangkah ke area terbuka untuk kalibrasi sinyal satelit.',
            ];
        }

        if ($accuracyMeters > 30) {
            return [
                'level' => 'moderate',
                'is_blocked' => false,
                'message' => "Sinyal GPS sedang (±{$accuracyMeters} meter).",
            ];
        }

        return [
            'level' => 'accurate',
            'is_blocked' => false,
            'message' => "Sinyal GPS sangat akurat (±{$accuracyMeters} meter).",
        ];
    }

    /**
     * Detect mock location / GPS spoofing indicators from client payload and headers.
     */
    public function detectMockLocation(array $data, ?string $userAgent = null): bool
    {
        // 1. Explicit client flag (supported by client anti-spoof guard or Android WebView/Cordova wrappers)
        if (! empty($data['is_mocked']) || ! empty($data['is_mock_detected'])) {
            Log::warning('[GeolocationGuard] Mock location flagged by client', [
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'accuracy' => $data['accuracy'] ?? null,
                'user_agent' => $userAgent,
            ]);

            return true;
        }

        // 2. Suspicious 0-meter or negative accuracy with non-zero lat/lng (typical fake GPS app artifact)
        if (isset($data['accuracy']) && (float) $data['accuracy'] <= 0.0 && ! empty($data['latitude'])) {
            Log::warning('[GeolocationGuard] Mock location detected via zero or negative accuracy', [
                'accuracy' => $data['accuracy'],
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
            ]);

            return true;
        }

        // 3. Implausibly corrupt accuracy value (> 10,000 meters)
        if (isset($data['accuracy']) && (float) $data['accuracy'] > 10000.0) {
            Log::warning('[GeolocationGuard] Mock location detected via implausible accuracy', [
                'accuracy' => $data['accuracy'],
            ]);

            return true;
        }

        // 4. Null Island coordinates (0.0, 0.0)
        if (isset($data['latitude'], $data['longitude']) && (float) $data['latitude'] === 0.0 && (float) $data['longitude'] === 0.0) {
            Log::warning('[GeolocationGuard] Mock location detected via Null Island coordinates (0,0)');

            return true;
        }

        // 5. Obvious emulator / developer instrumentation artifacts in User Agent if present
        if ($userAgent) {
            $uaLower = strtolower($userAgent);
            $emulatorKeywords = [
                'fakegps', 'mocklocation', 'bluestacks', 'nox', 'genymotion',
                'headlesstron', 'selenium', 'puppeteer', 'phantomjs', 'playwright',
            ];
            foreach ($emulatorKeywords as $keyword) {
                if (str_contains($uaLower, $keyword)) {
                    Log::warning('[GeolocationGuard] Mock location detected via emulator User-Agent signature', [
                        'keyword' => $keyword,
                        'user_agent' => $userAgent,
                    ]);

                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Comprehensive evaluation of check-in geolocation coordinates, radius, accuracy, and spoof detection.
     */
    public function evaluateCheckinLocation(Company $company, array $data, ?string $userAgent = null, ?bool $overrideGpsEnabled = null): array
    {
        $accuracy = isset($data['accuracy']) ? (int) round((float) $data['accuracy']) : null;
        $isMock = $this->detectMockLocation($data, $userAgent);

        $isGpsEnforced = $overrideGpsEnabled !== null ? $overrideGpsEnabled : (bool) $company->gps_enabled;

        $effectiveRadius = (float) ($company->radius_meters ?? 100);
        $accuracyBuffer = 0.0;

        // Guard against weak GPS signal if GPS enforcement is enabled
        if ($isGpsEnforced) {
            $companyLat = $company->latitude !== null ? (float) $company->latitude : null;
            $companyLng = $company->longitude !== null ? (float) $company->longitude : null;

            if (! $this->hasValidCoordinates($companyLat, $companyLng)) {
                throw ValidationException::withMessages([
                    'location' => 'Titik koordinat GPS lokasi DU/DI belum dikonfigurasi dengan benar oleh sekolah. Hubungi admin sekolah atau guru pembimbing Anda.',
                ]);
            }

            if (! isset($data['latitude']) || ! isset($data['longitude']) || ! is_numeric($data['latitude']) || ! is_numeric($data['longitude'])) {
                throw ValidationException::withMessages([
                    'location' => 'Data koordinat GPS perangkat diperlukan untuk presensi di DU/DI ini.',
                ]);
            }

            $clientLat = (float) $data['latitude'];
            $clientLng = (float) $data['longitude'];
            if ($clientLat < -90.0 || $clientLat > 90.0 || $clientLng < -180.0 || $clientLng > 180.0) {
                throw ValidationException::withMessages([
                    'location' => 'Format koordinat GPS perangkat tidak valid. Muat ulang halaman lalu coba lagi.',
                ]);
            }

            if ($accuracy !== null) {
                $accuracyCheck = $this->validateAccuracy($accuracy);
                if ($accuracyCheck['is_blocked']) {
                    throw ValidationException::withMessages([
                        'accuracy' => $accuracyCheck['message'],
                    ]);
                }
            }

            $distance = $this->calculateDistance(
                $clientLat,
                $clientLng,
                $companyLat,
                $companyLng
            );

            $baseRadius = (float) $company->radius_meters;
            $effectiveRadius = $this->calculateEffectiveRadius($baseRadius, $accuracy);
            $accuracyBuffer = max(0.0, $effectiveRadius - $baseRadius);
            $isWithinRadius = ($distance <= $effectiveRadius);
        } else {
            $distance = 0.0;
            $isWithinRadius = true;
        }

        return [
            'is_within_radius' => $isWithinRadius,
            'distance_meters' => $distance,
            'effective_radius_meters' => $effectiveRadius,
            'accuracy_buffer_meters' => $accuracyBuffer,
            'accuracy_meters' => $accuracy,
            'is_mock_detected' => $isMock,
        ];
    }
}
