<?php

namespace App\Http\Controllers;

use App\Notifications\TestWebPushNotification;
use App\Rules\TrustedWebPushEndpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\MessageSentReport;
use NotificationChannels\WebPush\WebPushChannel;

class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000', new TrustedWebPushEndpoint],
            'keys.p256dh' => ['required', 'string', 'max:512'],
            'keys.auth' => ['required', 'string', 'max:256'],
            'content_encoding' => ['nullable', 'string', 'in:aesgcm,aes128gcm'],
        ]);

        $user = $request->user();
        $user->updatePushSubscription(
            $validated['endpoint'],
            $validated['keys']['p256dh'],
            $validated['keys']['auth'],
            $validated['content_encoding'] ?? null
        );

        return response()->json([
            'ok' => true,
            'subscribed' => true,
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        $user = $request->user();
        $endpointHash = strtolower(trim((string) $request->query('endpoint_hash', '')));

        $endpoints = $user->pushSubscriptions()->pluck('endpoint');
        $hasAny = $endpoints->isNotEmpty();
        $endpointRegistered = null;

        if ($endpointHash !== '' && preg_match('/^[a-f0-9]{64}$/', $endpointHash) === 1) {
            $endpointRegistered = $endpoints->contains(
                fn (string $ep): bool => hash_equals($endpointHash, hash('sha256', $ep))
            );
        }

        return response()->json([
            'ok' => true,
            'has_any' => $hasAny,
            'count' => $endpoints->count(),
            'endpoint_registered' => $endpointRegistered,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'url', 'max:2000'],
        ]);

        $request->user()->deletePushSubscription($validated['endpoint']);

        return response()->json([
            'ok' => true,
            'subscribed' => false,
        ]);
    }

    public function sendTest(Request $request): JsonResponse
    {
        $user = $request->user();

        if (blank(config('webpush.vapid.public_key')) || blank(config('webpush.vapid.private_key'))) {
            return response()->json([
                'ok' => false,
                'message' => 'Kunci VAPID Web Push belum dikonfigurasi di server.',
            ], 503);
        }

        if (! $user->pushSubscriptions()->exists()) {
            return response()->json([
                'ok' => false,
                'message' => 'Perangkat ini belum terdaftar menerima notifikasi push.',
            ], 422);
        }

        try {
            $user->loadMissing('pushSubscriptions');

            /** @var WebPushChannel $channel */
            $channel = app(WebPushChannel::class);
            $reports = $channel->send($user, new TestWebPushNotification());
        } catch (\Throwable $e) {
            Log::error('[WEBPUSH TEST] Gagal mengirim notifikasi uji coba', [
                'user_id' => $user->id,
                'role' => $user->role,
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'file' => $e->getFile() . ':' . $e->getLine(),
            ]);

            [$errorCode, $friendlyMessage] = $this->classifyWebPushException($e);

            $payload = [
                'ok' => false,
                'error_code' => $errorCode,
                'message' => $friendlyMessage,
            ];

            if (in_array($user->role, ['super-admin', 'admin-sekolah'], true) || config('app.debug')) {
                $shortClass = class_basename($e);
                $safeDetail = mb_substr(preg_replace('/\s+/', ' ', trim($e->getMessage())) ?: $shortClass, 0, 180);
                $payload['diagnostic'] = "{$shortClass}: {$safeDetail}";
                $payload['message'] = "{$friendlyMessage} [{$errorCode}: {$shortClass}]";
            }

            return response()->json($payload, 503);
        }

        $sentCount = 0;
        $expiredCount = 0;
        $reasons = [];

        foreach ($reports as $report) {
            if (! $report instanceof MessageSentReport) {
                continue;
            }

            if ($report->isSuccess()) {
                $sentCount++;
            } else {
                if ($report->isSubscriptionExpired()) {
                    $expiredCount++;
                }
                $reasons[] = $report->getReason();
            }
        }

        if ($sentCount > 0) {
            return response()->json([
                'ok' => true,
                'message' => 'Notifikasi uji coba telah dikirim ke perangkat Anda.',
            ]);
        }

        if ($expiredCount > 0 && $expiredCount === count($reports)) {
            return response()->json([
                'ok' => false,
                'resubscribe' => true,
                'message' => 'Langganan notifikasi perangkat ini sudah kedaluwarsa. Silakan ketuk Aktifkan Notifikasi ulang.',
            ], 410);
        }

        Log::warning('[WEBPUSH TEST] Layanan push menolak pengiriman uji coba', [
            'user_id' => $user->id,
            'reasons' => $reasons,
        ]);

        return response()->json([
            'ok' => false,
            'message' => 'Layanan push menolak pengiriman notifikasi. Coba matikan lalu aktifkan ulang notifikasi di perangkat ini.',
        ], 502);
    }

    /**
     * Petakan exception WebPush menjadi kode error & pesan ramah pengguna agar akar masalah cepat terdeteksi.
     *
     * @return array{0: string, 1: string}
     */
    protected function classifyWebPushException(\Throwable $e): array
    {
        $raw = $e->getMessage();
        $lower = strtolower($raw);

        if (str_contains($raw, '[VAPID]') || str_contains($lower, 'should start with a sequence') || str_contains($lower, 'fromasn1')) {
            return [
                'VAPID_INVALID',
                'Konfigurasi pasangan kunci VAPID Web Push di server tidak valid atau tidak cocok. Periksa VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY di .env lalu jalankan php artisan optimize.',
            ];
        }

        if (str_contains($lower, 'openssl') || str_contains($lower, 'local key') || str_contains($lower, 'agreement key')) {
            return [
                'OPENSSL_ERROR',
                'Server gagal mengenkripsi pesan Web Push (OpenSSL EC P-256). Periksa ekstensi OpenSSL & OPENSSL_CONF pada PHP server.',
            ];
        }

        if (str_contains($lower, 'uncompressed keys') || str_contains($lower, 'content encoding') || str_contains($lower, 'backing value')) {
            return [
                'SUBSCRIPTION_CORRUPT',
                'Data langganan perangkat tidak valid atau format lama. Silakan ketuk Matikan lalu Aktifkan Notifikasi ulang.',
            ];
        }

        if (str_contains($lower, 'unknown named parameter')) {
            return [
                'VENDOR_OUTDATED',
                'Versi pustaka minishlink/web-push di server belum sinkron dengan composer.lock. Jalankan composer install --no-dev di server.',
            ];
        }

        return [
            'WEBPUSH_EXCEPTION',
            'Gagal mengirim notifikasi uji coba dari server. Silakan cek log server atau aktifkan ulang notifikasi.',
        ];
    }
}
