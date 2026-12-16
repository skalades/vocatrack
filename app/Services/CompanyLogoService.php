<?php

namespace App\Services;

use App\Models\Company;
use App\Models\School;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CompanyLogoService
{
    /**
     * Shared validation rules for company logo upload & removal.
     *
     * @return array<string, array<int, string>>
     */
    public static function validationRules(): array
    {
        return [
            'logo' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Store a new company logo on the public disk, replacing any previous logo and updating storage quota.
     */
    public function store(School $school, UploadedFile $file, ?string $oldPath = null): string
    {
        $fileSize = (int) $file->getSize();
        $quotaService = app(StorageQuotaService::class);

        if (! $quotaService->canUpload($school, $fileSize)) {
            throw ValidationException::withMessages([
                'logo' => 'Kapasitas penyimpanan sekolah Anda telah penuh. Tidak dapat mengunggah logo perusahaan.',
            ]);
        }

        if ($oldPath) {
            $this->delete($school, $oldPath);
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
        $filename = 'logo_'.time().'_'.Str::random(8).'.'.$ext;
        $path = $file->storeAs("schools/{$school->id}/companies", $filename, 'public');

        $quotaService->recordUpload($school, $fileSize);

        return $path;
    }

    /**
     * Delete a company logo from the public disk and deduct its size from school storage quota.
     */
    public function delete(School $school, ?string $logoPath): void
    {
        if (empty($logoPath)) {
            return;
        }

        $disk = Storage::disk('public');
        if ($disk->exists($logoPath)) {
            $oldSize = (int) $disk->size($logoPath);
            $disk->delete($logoPath);
            app(StorageQuotaService::class)->recordDeletion($school, $oldSize);
        }
    }

    /**
     * Resolve a company's logo as a base64 Data URI ready for PDF certificate rendering.
     */
    public function toDataUri(?Company $company): ?string
    {
        if (! $company || empty($company->logo_path)) {
            return null;
        }

        try {
            $disk = Storage::disk('public');
            $content = null;
            $sourcePath = $company->logo_path;

            if ($disk->exists($sourcePath)) {
                $content = $disk->get($sourcePath);
            } else {
                $fullPath = storage_path('app/public/'.$sourcePath);
                if (file_exists($fullPath)) {
                    $content = file_get_contents($fullPath);
                }
            }

            if ($content === null || $content === false) {
                return null;
            }

            $ext = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'jpg', 'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
                'svg' => 'image/svg+xml',
                default => 'image/png',
            };

            return 'data:'.$mime.';base64,'.base64_encode($content);
        } catch (\Throwable $e) {
            Log::warning('CompanyLogoService: Gagal memuat logo perusahaan: '.$e->getMessage());

            return null;
        }
    }
}
