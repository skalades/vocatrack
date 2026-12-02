<?php

namespace App\Services;

use App\Models\School;
use Illuminate\Support\Facades\Storage;

class PdfReportAssetService
{
    /**
     * Build a complete, ready-to-bind asset payload for PDF report Blade views.
     *
     * @return array{
     *   logoUri: ?string,
     *   logoWidth: int,
     *   logoHeight: int,
     *   hasCustomSchoolLogo: bool,
     *   watermarkLogoUri: ?string,
     *   watermarkLogoWidth: int,
     *   watermarkLogoHeight: int,
     *   watermarkSchoolName: string,
     * }
     */
    public function buildReportViewAssets(?School $school, int $badgeMaxPx = 60, int $watermarkMaxPx = 200): array
    {
        $logo = $this->prepareSchoolLogo($school);
        $badge = $this->fitDimensions($logo['width'], $logo['height'], $badgeMaxPx);
        $watermark = $this->fitDimensions($logo['width'], $logo['height'], $watermarkMaxPx);

        return [
            'logoUri' => $logo['data_uri'],
            'logoWidth' => $badge['width'],
            'logoHeight' => $badge['height'],
            'hasCustomSchoolLogo' => $logo['has_custom_logo'],
            'watermarkLogoUri' => $logo['data_uri'],
            'watermarkLogoWidth' => $watermark['width'],
            'watermarkLogoHeight' => $watermark['height'],
            'watermarkSchoolName' => $school?->name ?: 'VokaTrack',
        ];
    }

    /**
     * Prepare normalized school logo metadata and base64 data URI for DomPDF reports.
     *
     * Automatically trims excessive transparent or uniform white outer margins so
     * school crests fill header logo badges proportionally without distortion.
     *
     * @return array{data_uri: ?string, width: int, height: int, has_custom_logo: bool}
     */
    public function prepareSchoolLogo(?School $school): array
    {
        $resolved = $this->readRawLogo($school);

        if ($resolved === null) {
            return [
                'data_uri' => null,
                'width' => 0,
                'height' => 0,
                'has_custom_logo' => false,
            ];
        }

        $trimmed = $this->trimOuterPadding($resolved['bytes'], $resolved['mime']);

        return [
            'data_uri' => 'data:' . $trimmed['mime'] . ';base64,' . base64_encode($trimmed['bytes']),
            'width' => $trimmed['width'],
            'height' => $trimmed['height'],
            'has_custom_logo' => $resolved['has_custom_logo'],
        ];
    }

    /**
     * Compute aspect-ratio-preserving pixel dimensions so the logo fills its container cleanly.
     *
     * @return array{width: int, height: int}
     */
    public function fitDimensions(int $sourceWidth, int $sourceHeight, int $targetBoxPx): array
    {
        if ($sourceWidth <= 0 || $sourceHeight <= 0 || $targetBoxPx <= 0) {
            return ['width' => $targetBoxPx, 'height' => $targetBoxPx];
        }

        if ($sourceWidth >= $sourceHeight) {
            $width = $targetBoxPx;
            $height = max(1, (int) round(($sourceHeight / $sourceWidth) * $targetBoxPx));
        } else {
            $height = $targetBoxPx;
            $width = max(1, (int) round(($sourceWidth / $sourceHeight) * $targetBoxPx));
        }

        return ['width' => $width, 'height' => $height];
    }

    /**
     * Build a ready-to-render data URI for a public image path (e.g., footer brand logo).
     */
    public function publicImageDataUri(string $relativePath): ?string
    {
        $fullPath = public_path(ltrim($relativePath, '/'));
        if (!is_file($fullPath)) {
            return null;
        }

        $bytes = @file_get_contents($fullPath);
        if ($bytes === false || $bytes === '') {
            return null;
        }

        $mime = $this->detectMime($fullPath, $bytes);

        return 'data:' . $mime . ';base64,' . base64_encode($bytes);
    }

    /**
     * Resolve raw logo bytes from the school's public storage or default system logo.
     *
     * @return array{bytes: string, mime: string, has_custom_logo: bool}|null
     */
    protected function readRawLogo(?School $school): ?array
    {
        if ($school?->logo_path) {
            $storagePath = ltrim($school->logo_path, '/');
            if (Storage::disk('public')->exists($storagePath)) {
                $bytes = Storage::disk('public')->get($storagePath);
                if (is_string($bytes) && $bytes !== '') {
                    $mime = Storage::disk('public')->mimeType($storagePath) ?: $this->detectMime($storagePath, $bytes);

                    return [
                        'bytes' => $bytes,
                        'mime' => $mime,
                        'has_custom_logo' => true,
                    ];
                }
            }
        }

        $fallbackPath = public_path('images/logo.png');
        if (is_file($fallbackPath)) {
            $bytes = @file_get_contents($fallbackPath);
            if (is_string($bytes) && $bytes !== '') {
                return [
                    'bytes' => $bytes,
                    'mime' => 'image/png',
                    'has_custom_logo' => false,
                ];
            }
        }

        return null;
    }

    /**
     * Trim empty transparent margins (or solid white outer borders on opaque images) using GD.
     *
     * @return array{bytes: string, mime: string, width: int, height: int}
     */
    protected function trimOuterPadding(string $bytes, string $mime): array
    {
        $info = @getimagesizefromstring($bytes);
        $origW = $info[0] ?? 0;
        $origH = $info[1] ?? 0;

        if (!extension_loaded('gd') || $origW < 24 || $origH < 24 || str_contains($mime, 'svg')) {
            return [
                'bytes' => $bytes,
                'mime' => $mime,
                'width' => $origW,
                'height' => $origH,
            ];
        }

        $src = @imagecreatefromstring($bytes);
        if (!$src) {
            return [
                'bytes' => $bytes,
                'mime' => $mime,
                'width' => $origW,
                'height' => $origH,
            ];
        }

        $w = imagesx($src);
        $h = imagesy($src);

        // Downsample scan stride on very large uploads to keep PDF generation fast.
        $step = ($w > 800 || $h > 800) ? 2 : 1;

        $hasTransparentCorners = $this->cornersAreTransparent($src, $w, $h);
        $hasWhiteCorners = !$hasTransparentCorners && $this->cornersAreNearWhite($src, $w, $h);

        if (!$hasTransparentCorners && !$hasWhiteCorners) {
            imagedestroy($src);

            return [
                'bytes' => $bytes,
                'mime' => $mime,
                'width' => $w,
                'height' => $h,
            ];
        }

        $minX = $w;
        $minY = $h;
        $maxX = -1;
        $maxY = -1;

        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                $rgba = imagecolorat($src, $x, $y);
                $alpha = ($rgba >> 24) & 0x7F;
                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;

                $isEmpty = $hasTransparentCorners
                    ? ($alpha >= 120)
                    : ($alpha >= 120 || ($r >= 246 && $g >= 246 && $b >= 246));

                if (!$isEmpty) {
                    if ($x < $minX) {
                        $minX = $x;
                    }
                    if ($x > $maxX) {
                        $maxX = $x;
                    }
                    if ($y < $minY) {
                        $minY = $y;
                    }
                    if ($y > $maxY) {
                        $maxY = $y;
                    }
                }
            }
        }

        if ($maxX <= $minX || $maxY <= $minY) {
            imagedestroy($src);

            return [
                'bytes' => $bytes,
                'mime' => $mime,
                'width' => $w,
                'height' => $h,
            ];
        }

        // Expand slightly to preserve anti-aliased edges when stride > 1.
        $pad = $step > 1 ? $step : 1;
        $minX = max(0, $minX - $pad);
        $minY = max(0, $minY - $pad);
        $maxX = min($w - 1, $maxX + $pad);
        $maxY = min($h - 1, $maxY + $pad);

        $cropW = $maxX - $minX + 1;
        $cropH = $maxY - $minY + 1;

        // Skip cropping if padding is negligible or bounding box is unexpectedly tiny.
        if ($cropW < 16 || $cropH < 16 || ($cropW >= $w - 4 && $cropH >= $h - 4)) {
            imagedestroy($src);

            return [
                'bytes' => $bytes,
                'mime' => $mime,
                'width' => $w,
                'height' => $h,
            ];
        }

        $dst = imagecreatetruecolor($cropW, $cropH);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $cropW, $cropH, $transparent);
        imagecopy($dst, $src, 0, 0, $minX, $minY, $cropW, $cropH);

        ob_start();
        imagepng($dst);
        $croppedBytes = (string) ob_get_clean();

        imagedestroy($src);
        imagedestroy($dst);

        if ($croppedBytes === '') {
            return [
                'bytes' => $bytes,
                'mime' => $mime,
                'width' => $w,
                'height' => $h,
            ];
        }

        return [
            'bytes' => $croppedBytes,
            'mime' => 'image/png',
            'width' => $cropW,
            'height' => $cropH,
        ];
    }

    protected function cornersAreTransparent(\GdImage $img, int $w, int $h): bool
    {
        foreach ($this->sampleCorners($w, $h) as [$x, $y]) {
            $alpha = (imagecolorat($img, $x, $y) >> 24) & 0x7F;
            if ($alpha < 120) {
                return false;
            }
        }

        return true;
    }

    protected function cornersAreNearWhite(\GdImage $img, int $w, int $h): bool
    {
        foreach ($this->sampleCorners($w, $h) as [$x, $y]) {
            $rgba = imagecolorat($img, $x, $y);
            $alpha = ($rgba >> 24) & 0x7F;
            $r = ($rgba >> 16) & 0xFF;
            $g = ($rgba >> 8) & 0xFF;
            $b = $rgba & 0xFF;
            if ($alpha >= 120 || $r < 246 || $g < 246 || $b < 246) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<int, array{int, int}>
     */
    protected function sampleCorners(int $w, int $h): array
    {
        return [
            [0, 0],
            [$w - 1, 0],
            [0, $h - 1],
            [$w - 1, $h - 1],
        ];
    }

    protected function detectMime(string $path, string $bytes): string
    {
        $info = @getimagesizefromstring($bytes);
        if (!empty($info['mime'])) {
            return $info['mime'];
        }

        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            default => 'image/png',
        };
    }
}
