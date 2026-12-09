<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MediaUploadService
{
    /**
     * Allowed image MIME types mapped to safe canonical extensions.
     *
     * @var array<string, string>
     */
    private const ALLOWED_MIME_MAP = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * Store a validated image on the public disk with a randomized filename.
     *
     * @return array{path: string, mime_type: string, size_bytes: int}
     *
     * @throws ValidationException
     */
    public function storeImage(UploadedFile $file, string $directory, int $maxKilobytes = 4096, string $field = 'image'): array
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                $field => 'The uploaded image could not be processed.',
            ]);
        }

        $sizeBytes = (int) $file->getSize();
        if ($sizeBytes <= 0 || $sizeBytes > ($maxKilobytes * 1024)) {
            throw ValidationException::withMessages([
                $field => "The image must be smaller than {$maxKilobytes} KB.",
            ]);
        }

        $realPath = $file->getRealPath();
        if (! $realPath || ! is_file($realPath)) {
            throw ValidationException::withMessages([
                $field => 'Invalid image upload path.',
            ]);
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo ? (string) finfo_file($finfo, $realPath) : '';
        if ($finfo) {
            finfo_close($finfo);
        }

        if (! isset(self::ALLOWED_MIME_MAP[$detectedMime])) {
            throw ValidationException::withMessages([
                $field => 'Only valid JPG, JPEG, PNG, and WebP images are permitted.',
            ]);
        }

        $imageInfo = @getimagesize($realPath);
        if ($imageInfo === false) {
            throw ValidationException::withMessages([
                $field => 'Uploaded file failed image verification.',
            ]);
        }

        $allowedTypes = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];
        if (! in_array($imageInfo[2] ?? null, $allowedTypes, true)) {
            throw ValidationException::withMessages([
                $field => 'Unsupported image encoding detected.',
            ]);
        }

        [$width, $height] = [$imageInfo[0] ?? 0, $imageInfo[1] ?? 0];
        if ($width < 1 || $height < 1 || $width > 8000 || $height > 8000) {
            throw ValidationException::withMessages([
                $field => 'Image dimensions exceed permitted bounds.',
            ]);
        }

        $extension = self::ALLOWED_MIME_MAP[$detectedMime];
        $filename = Str::uuid()->toString().'.'.$extension;
        $cleanDir = trim($directory, '/');
        $storedPath = $file->storeAs($cleanDir, $filename, 'public');

        if (! is_string($storedPath) || $storedPath === '') {
            throw ValidationException::withMessages([
                $field => 'Unable to save image file.',
            ]);
        }

        return [
            'path' => $storedPath,
            'mime_type' => $detectedMime,
            'size_bytes' => $sizeBytes,
        ];
    }

    public function deletePath(?string $path): void
    {
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
