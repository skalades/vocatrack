<?php

namespace App\Http\Requests\SuperAdmin;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePlatformSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('super-admin') ?? false;
    }

    public function rules(): array
    {
        return [
            'platform_name' => ['required', 'string', 'max:60'],
            'platform_tagline' => ['nullable', 'string', 'max:100'],
            'app_description' => ['nullable', 'string', 'max:255'],
            'system_logo' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'reset_logo' => ['nullable', 'boolean'],
            'maintenance_active' => ['nullable', 'boolean'],
            'maintenance_lock' => ['nullable', 'boolean'],
            'maintenance_notice' => ['nullable', 'string', 'max:500'],
            // SMTP Integrations
            'mail_host' => ['nullable', 'string', 'max:150'],
            'mail_port' => ['nullable', 'integer'],
            'mail_username' => ['nullable', 'string', 'max:100'],
            'mail_password' => ['nullable', 'string', 'max:100'],
            'mail_encryption' => ['nullable', 'string', 'in:tls,ssl,none'],
            'mail_from_address' => ['nullable', 'email', 'max:100'],
            'mail_from_name' => ['nullable', 'string', 'max:100'],
            // WhatsApp Gateway Integrations
            'wa_provider' => ['nullable', 'string', 'max:50'],
            'wa_api_endpoint' => [
                'nullable',
                'url:http,https',
                'max:200',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value) || trim($value) === '') {
                        return;
                    }

                    $parsed = parse_url($value);
                    $host = strtolower((string) ($parsed['host'] ?? ''));
                    $port = isset($parsed['port']) ? (int) $parsed['port'] : null;

                    if ($port !== null && in_array($port, [6379, 3306, 5432, 8001], true)) {
                        $fail('Port endpoint WhatsApp Gateway tidak diizinkan.');

                        return;
                    }

                    $blockedHosts = ['169.254.169.254', 'metadata.google.internal', 'metadata.goog'];
                    if (in_array($host, $blockedHosts, true)) {
                        $fail('Host endpoint WhatsApp Gateway tidak diizinkan.');

                        return;
                    }

                    $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : @gethostbyname($host);
                    if (is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP)) {
                        if (str_starts_with($ip, '169.254.') || $ip === 'fd00:ec2::254') {
                            $fail('Alamat IP metadata endpoint WhatsApp Gateway tidak diizinkan.');
                        }
                    }
                },
            ],
            'wa_api_token' => ['nullable', 'string', 'max:255'],
            'wa_sender_phone' => ['nullable', 'string', 'max:25'],
            'demo_whatsapp_number' => ['nullable', 'string', 'regex:/^(\+?62|0)8[0-9]{7,12}$/'],
            // Cloud Storage Settings
            'storage_driver' => ['nullable', 'string', 'in:public,s3,r2'],
            's3_bucket' => ['nullable', 'string', 'max:100'],
            's3_region' => ['nullable', 'string', 'max:50'],
            // Face Recognition Global Kill-Switch
            'face_recognition_global_enabled' => ['nullable', 'boolean'],
        ];
    }
}
