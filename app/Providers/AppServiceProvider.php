<?php

namespace App\Providers;

use App\Models\PlatformSetting;
use App\Services\SchoolThemeService;
use Carbon\Carbon;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Minishlink\WebPush\WebPush;
use NotificationChannels\WebPush\Events\NotificationFailed;
use NotificationChannels\WebPush\WebPushChannel;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Carbon::setLocale('id');

        // Prevent N+1 queries during development and automated tests
        Model::preventLazyLoading(! $this->app->isProduction());

        $this->applyPlatformMailSettings();
        $this->configureWebPush();

        // Share system branding globally across all views
        View::composer('*', function ($view) {
            $view->with([
                'systemLogo' => PlatformSetting::getLogoUrl(),
                'systemName' => PlatformSetting::get('platform_name', 'VokaTrack'),
                'systemTagline' => PlatformSetting::get('platform_tagline', 'Enterprise Cloud'),
            ]);
        });

        // Share resolved school color theme with layouts and theme-aware views
        View::composer(['layouts.*', 'auth.first-login-password', 'adminsekolah.settings'], function ($view) {
            $schoolTheme = app(SchoolThemeService::class)->resolveForUser(auth()->user());
            $view->with([
                'schoolThemeKey' => $schoolTheme['key'],
                'schoolTheme' => $schoolTheme,
                'schoolThemeMetaColor' => $schoolTheme['meta_color'],
                'schoolThemeBgColor' => $schoolTheme['background_color'],
            ]);
        });
    }

    /**
     * Terapkan konfigurasi SMTP yang diatur Super Admin (Pengaturan Platform) di atas nilai .env.
     * Bila host SMTP belum diisi dari panel, konfigurasi .env tetap dipakai apa adanya.
     */
    protected function applyPlatformMailSettings(): void
    {
        if ($this->app->runningUnitTests()) {
            return;
        }

        $host = PlatformSetting::get('mail_host');
        if (! $host) {
            return;
        }

        $encryption = PlatformSetting::get('mail_encryption', 'tls');

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => $host,
            'mail.mailers.smtp.port' => (int) PlatformSetting::get('mail_port', 587),
            'mail.mailers.smtp.username' => PlatformSetting::get('mail_username') ?: null,
            'mail.mailers.smtp.password' => PlatformSetting::getSecret('mail_password'),
            // Symfony Mailer: 'smtps' = SSL implisit (port 465); 'smtp' = STARTTLS otomatis bila didukung.
            'mail.mailers.smtp.scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'mail.from.address' => PlatformSetting::get('mail_from_address') ?: config('mail.from.address'),
            'mail.from.name' => PlatformSetting::get('mail_from_name') ?: config('mail.from.name'),
        ]);
    }

    /**
     * Pasang PSR-3 logger ke Minishlink\WebPush agar peringatan lingkungan PHP (mis. tanpa
     * ekstensi gmp/bcmath di aaPanel) dicatat ke log Laravel, bukan memicu trigger_error()
     * E_USER_NOTICE yang dikonversi Laravel menjadi ErrorException 500.
     */
    protected function configureWebPush(): void
    {
        $this->app->booted(function (): void {
            $this->app->when(WebPushChannel::class)
                ->needs(WebPush::class)
                ->give(function (): WebPush {
                    $webpush = (array) config('webpush', []);
                    $vapid = (array) ($webpush['vapid'] ?? []);
                    $publicKey = trim((string) ($vapid['public_key'] ?? ''));
                    $privateKey = trim((string) ($vapid['private_key'] ?? ''));

                    $auth = [];
                    if ($publicKey !== '' && $privateKey !== '') {
                        $subject = trim((string) ($vapid['subject'] ?? ''));
                        if ($subject === '') {
                            $subject = url('/');
                        }

                        $auth['VAPID'] = [
                            'subject' => $subject,
                            'publicKey' => $publicKey,
                            'privateKey' => $privateKey,
                        ];

                        $pemFile = trim((string) ($vapid['pem_file'] ?? ''));
                        if ($pemFile !== '') {
                            $auth['VAPID']['pemFile'] = Str::startsWith($pemFile, 'storage')
                                ? base_path($pemFile)
                                : $pemFile;
                        }
                    }

                    $clientOptions = (array) ($webpush['client_options'] ?? []);
                    $httpFactory = new HttpFactory;
                    $ctorParams = array_map(
                        static fn (\ReflectionParameter $p): string => $p->getName(),
                        (new \ReflectionMethod(WebPush::class, '__construct'))->getParameters()
                    );

                    if (in_array('logger', $ctorParams, true)) {
                        $instance = new WebPush(
                            auth: $auth,
                            defaultOptions: [],
                            client: new Client(['connect_timeout' => 3, 'timeout' => 8, ...$clientOptions]),
                            requestFactory: $httpFactory,
                            streamFactory: $httpFactory,
                            asyncClient: null,
                            logger: Log::getLogger(),
                        );
                    } else {
                        $instance = new WebPush(
                            $auth,
                            [],
                            (int) ($clientOptions['timeout'] ?? 8),
                            ['connect_timeout' => 3, 'timeout' => 8, ...$clientOptions]
                        );
                    }

                    $automaticPadding = $webpush['automatic_padding'] ?? true;
                    if (is_string($automaticPadding)) {
                        $automaticPadding = is_numeric($automaticPadding)
                            ? (int) $automaticPadding
                            : filter_var($automaticPadding, FILTER_VALIDATE_BOOLEAN);
                    }

                    return $instance
                        ->setReuseVAPIDHeaders(true)
                        ->setAutomaticPadding($automaticPadding);
                });
        });

        Event::listen(NotificationFailed::class, function (NotificationFailed $event): void {
            $report = $event->report;
            $statusCode = $report->getResponse()?->getStatusCode();
            $endpointHost = parse_url($report->getEndpoint(), PHP_URL_HOST) ?: 'unknown';

            // Subscription expired (404/410) sudah otomatis dihapus oleh ReportHandler — catat sebagai info ringan
            if ($report->isSubscriptionExpired()) {
                Log::info('[WEBPUSH] Subscription kedaluwarsa dihapus otomatis', [
                    'subscribable_id' => $event->subscription->subscribable_id,
                    'host' => $endpointHost,
                    'status_code' => $statusCode,
                ]);

                return;
            }

            Log::warning('[WEBPUSH] Pengiriman notifikasi push gagal', [
                'subscribable_id' => $event->subscription->subscribable_id,
                'host' => $endpointHost,
                'status_code' => $statusCode,
                'reason' => $report->getReason(),
            ]);
        });
    }
}
