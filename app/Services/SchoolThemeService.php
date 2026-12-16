<?php

namespace App\Services;

use App\Models\School;
use App\Models\SchoolSetting;
use App\Models\Supervisor;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

class SchoolThemeService
{
    /**
     * Return all configured system themes keyed by theme identifier.
     *
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        return config('themes.themes', []);
    }

    /**
     * Return allowed theme keys.
     *
     * @return list<string>
     */
    public function allowedKeys(): array
    {
        return array_keys($this->all());
    }

    public function defaultKey(): string
    {
        return (string) config('themes.default', 'forest');
    }

    public function settingKey(): string
    {
        return (string) config('themes.setting_key', 'system_theme');
    }

    public function isValid(?string $key): bool
    {
        return is_string($key) && $key !== '' && array_key_exists($key, $this->all());
    }

    /**
     * Retrieve a theme definition with its resolved key.
     *
     * @return array<string, mixed>
     */
    public function get(?string $key): array
    {
        $themes = $this->all();
        $resolvedKey = $this->isValid($key) ? $key : $this->defaultKey();

        $theme = $themes[$resolvedKey] ?? reset($themes) ?: [];
        $theme['key'] = $resolvedKey;

        return $theme;
    }

    public function resolveKeyForSchoolId(?int $schoolId): string
    {
        if (! $schoolId) {
            return $this->defaultKey();
        }

        $value = SchoolSetting::allForSchool($schoolId)[$this->settingKey()] ?? null;

        return $this->isValid($value) ? (string) $value : $this->defaultKey();
    }

    /**
     * @return array<string, mixed>
     */
    public function resolveForSchoolId(?int $schoolId): array
    {
        return $this->get($this->resolveKeyForSchoolId($schoolId));
    }

    /**
     * Resolve school ID for a user without triggering Eloquent lazy loading.
     */
    public function resolveSchoolIdForUser(?User $user): ?int
    {
        if (! $user) {
            return null;
        }

        if ($user->school_id !== null) {
            return (int) $user->school_id;
        }

        if ($user->role === 'pembimbing-dudi') {
            $schoolId = Supervisor::query()
                ->where('supervisors.user_id', $user->id)
                ->join('companies', 'companies.id', '=', 'supervisors.company_id')
                ->value('companies.school_id');

            return $schoolId !== null ? (int) $schoolId : null;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function resolveForUser(?User $user): array
    {
        return $this->resolveForSchoolId($this->resolveSchoolIdForUser($user));
    }

    /**
     * Resolve cached school branding (name & logo URL) without triggering lazy loading.
     *
     * @return array{school_id: int|null, name: string|null, logo_path: string|null, logo_url: string|null}
     */
    public function resolveBrandingForSchoolId(?int $schoolId): array
    {
        if (! $schoolId) {
            return [
                'school_id' => null,
                'name' => null,
                'logo_path' => null,
                'logo_url' => null,
            ];
        }

        return Cache::remember("school_branding_{$schoolId}", 3600, function () use ($schoolId): array {
            $school = School::query()
                ->select(['id', 'name', 'logo_path'])
                ->find($schoolId);

            return [
                'school_id' => $school?->id,
                'name' => $school?->name,
                'logo_path' => $school?->logo_path,
                'logo_url' => $school?->logo_url,
            ];
        });
    }

    /**
     * @return array{school_id: int|null, name: string|null, logo_path: string|null, logo_url: string|null}
     */
    public function resolveBrandingForUser(?User $user): array
    {
        return $this->resolveBrandingForSchoolId($this->resolveSchoolIdForUser($user));
    }

    /**
     * Persist the selected theme key for a school and flush its cached settings.
     *
     * @return array<string, mixed>
     */
    public function updateForSchool(School $school, string $themeKey): array
    {
        if (! $this->isValid($themeKey)) {
            throw new InvalidArgumentException("Invalid theme key [{$themeKey}].");
        }

        SchoolSetting::updateOrCreate(
            ['school_id' => $school->id, 'key' => $this->settingKey()],
            ['value' => $themeKey]
        );

        Cache::forget(SchoolSetting::cacheKey((int) $school->id));

        return $this->get($themeKey);
    }
}
