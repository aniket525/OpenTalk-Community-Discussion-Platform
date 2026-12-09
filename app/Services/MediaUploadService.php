<?php

namespace App\Services;

use App\Models\Post;
use App\Models\PostMedia;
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
     * Allowed video MIME types mapped to safe canonical extensions.
     *
     * @var array<string, string>
     */
    private const ALLOWED_VIDEO_MIME_MAP = [
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/quicktime' => 'mov',
    ];

    /**
     * Store a validated public image asset (avatars, covers, groups).
     *
     * @return array{path: string, mime_type: string, size_bytes: int}
     *
     * @throws ValidationException
     */
    public function storeImage(UploadedFile $file, string $directory, int $maxKilobytes = 4096, string $field = 'image'): array
    {
        $validated = $this->validateImageFile($file, $maxKilobytes, $field);
        $storedPath = $this->persistUploadedFile($file, $directory, $validated['extension'], 'public', $field);

        return [
            'path' => $storedPath,
            'mime_type' => $validated['mime_type'],
            'size_bytes' => $validated['size_bytes'],
        ];
    }

    /**
     * Validate and attach media files to a post or remove selected existing items.
     *
     * @param  list<UploadedFile>  $files
     * @param  list<int|string>  $removeMediaIds
     * @return list<string> Newly stored media paths for outer-transaction rollback cleanup
     *
     * @throws ValidationException
     */
    public function attachMedia(
        Post $post,
        array $files,
        array $removeMediaIds = [],
        string $field = 'media'
    ): array {
        $files = array_values(array_filter($files, fn ($item) => $item instanceof UploadedFile));
        $removeIds = array_values(array_unique(array_map('intval', $removeMediaIds)));

        $post->load('media');
        $retainedMedia = $post->media->reject(fn (PostMedia $item): bool => in_array($item->id, $removeIds, true));

        $retainedImages = $retainedMedia->filter(fn (PostMedia $item): bool => $item->isImage())->count();
        $retainedVideos = $retainedMedia->filter(fn (PostMedia $item): bool => $item->isVideo())->count();

        $imageMaxKb = max(1, (int) config('adda.media.image_max_kb', 5120));
        $imageMaxFiles = max(1, (int) config('adda.media.image_max_files', 4));
        $videoMaxKb = max(1, (int) config('adda.media.video_max_kb', 51200));
        $videoMaxFiles = max(1, (int) config('adda.media.video_max_files', 1));

        $validatedFiles = [];
        $newImagesCount = 0;
        $newVideosCount = 0;

        foreach ($files as $file) {
            $detected = $this->detectAndValidatePostMediaFile($file, $imageMaxKb, $videoMaxKb, $field);
            if ($detected['media_type'] === 'video') {
                $newVideosCount++;
            } else {
                $newImagesCount++;
            }
            $validatedFiles[] = ['file' => $file, 'meta' => $detected];
        }

        $totalImages = $retainedImages + $newImagesCount;
        $totalVideos = $retainedVideos + $newVideosCount;

        if ($totalImages > 0 && $totalVideos > 0) {
            throw ValidationException::withMessages([
                $field => 'Images and videos cannot be mixed in the same post.',
            ]);
        }

        if ($totalImages > $imageMaxFiles) {
            throw ValidationException::withMessages([
                $field => "You can attach up to {$imageMaxFiles} images per post.",
            ]);
        }

        if ($totalVideos > $videoMaxFiles) {
            throw ValidationException::withMessages([
                $field => "You can attach up to {$videoMaxFiles} video per post.",
            ]);
        }

        if (empty($validatedFiles) && empty($removeIds)) {
            return [];
        }

        $disk = (string) config('adda.media.disk', 'local');
        $directory = (string) config('adda.media.directory', 'media/posts');
        $nextSortOrder = (int) ($retainedMedia->max('sort_order') ?? -1) + 1;
        $storedRollbackPaths = [];

        try {
            foreach ($validatedFiles as $entry) {
                /** @var UploadedFile $file */
                $file = $entry['file'];
                $meta = $entry['meta'];
                $storedPath = $this->persistUploadedFile($file, $directory, $meta['extension'], $disk, $field);
                $storedRollbackPaths[] = $storedPath;

                $safeOriginalName = Str::limit(basename((string) $file->getClientOriginalName()), 240, '');

                $post->media()->create([
                    'disk' => $disk,
                    'path' => $storedPath,
                    'media_type' => $meta['media_type'],
                    'original_name' => $safeOriginalName !== '' ? $safeOriginalName : null,
                    'mime_type' => $meta['mime_type'],
                    'size_bytes' => $meta['size_bytes'],
                    'sort_order' => $nextSortOrder++,
                ]);
            }
        } catch (\Throwable $e) {
            foreach ($storedRollbackPaths as $rollbackPath) {
                if (Storage::disk($disk)->exists($rollbackPath)) {
                    Storage::disk($disk)->delete($rollbackPath);
                }
            }
            throw $e;
        }

        // Delete removed attachments strictly belonging to this post only after new uploads succeed
        if (! empty($removeIds)) {
            $toDelete = $post->media->whereIn('id', $removeIds);
            foreach ($toDelete as $item) {
                $item->delete();
                $this->deletePostMediaFile($item);
            }
        }

        return $storedRollbackPaths;
    }

    /**
     * @param  list<string>  $paths
     */
    public function deleteMediaPaths(array $paths, ?string $disk = null): void
    {
        $targetDisk = $disk ?: (string) config('adda.media.disk', 'local');
        foreach (array_unique($paths) as $path) {
            $this->deletePath($path, $targetDisk);
        }
    }

    public function deletePath(?string $path, string $disk = 'public'): void
    {
        if ($path && Storage::disk($disk)->exists($path)) {
            Storage::disk($disk)->delete($path);
        }
    }

    public function deletePostMediaFile(PostMedia $media): void
    {
        $disk = $media->disk ?: 'public';
        $this->deletePath($media->path, $disk);
    }

    /**
     * @return array{media_type: string, mime_type: string, extension: string, size_bytes: int}
     *
     * @throws ValidationException
     */
    private function detectAndValidatePostMediaFile(
        UploadedFile $file,
        int $imageMaxKb,
        int $videoMaxKb,
        string $field
    ): array {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                $field => 'An uploaded file could not be processed.',
            ]);
        }

        $realPath = $file->getRealPath();
        if (! $realPath || ! is_file($realPath)) {
            throw ValidationException::withMessages([
                $field => 'Invalid upload path.',
            ]);
        }

        $detectedMime = $this->detectMimeType($realPath);

        if (isset(self::ALLOWED_MIME_MAP[$detectedMime])) {
            $img = $this->validateImageFile($file, $imageMaxKb, $field);

            return [
                'media_type' => 'image',
                'mime_type' => $img['mime_type'],
                'extension' => $img['extension'],
                'size_bytes' => $img['size_bytes'],
            ];
        }

        $normalizedVideoMime = $this->normalizeVideoMime($detectedMime, $realPath);
        if ($normalizedVideoMime !== null && isset(self::ALLOWED_VIDEO_MIME_MAP[$normalizedVideoMime])) {
            $vid = $this->validateVideoFile($file, $normalizedVideoMime, $videoMaxKb, $field);

            return [
                'media_type' => 'video',
                'mime_type' => $vid['mime_type'],
                'extension' => $vid['extension'],
                'size_bytes' => $vid['size_bytes'],
            ];
        }

        throw ValidationException::withMessages([
            $field => 'Unsupported media format. Allowed images: JPG, JPEG, PNG, WEBP. Allowed videos: MP4, WEBM, MOV.',
        ]);
    }

    /**
     * @return array{mime_type: string, extension: string, size_bytes: int}
     *
     * @throws ValidationException
     */
    private function validateImageFile(UploadedFile $file, int $maxKilobytes, string $field): array
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                $field => 'The uploaded image could not be processed.',
            ]);
        }

        $sizeBytes = (int) $file->getSize();
        if ($sizeBytes <= 0 || $sizeBytes > ($maxKilobytes * 1024)) {
            $maxMb = round($maxKilobytes / 1024, 1);
            throw ValidationException::withMessages([
                $field => "Each image must be smaller than {$maxMb} MB.",
            ]);
        }

        $realPath = $file->getRealPath();
        if (! $realPath || ! is_file($realPath)) {
            throw ValidationException::withMessages([
                $field => 'Invalid image upload path.',
            ]);
        }

        $detectedMime = $this->detectMimeType($realPath);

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

        return [
            'mime_type' => $detectedMime,
            'extension' => self::ALLOWED_MIME_MAP[$detectedMime],
            'size_bytes' => $sizeBytes,
        ];
    }

    /**
     * @return array{mime_type: string, extension: string, size_bytes: int}
     *
     * @throws ValidationException
     */
    private function validateVideoFile(UploadedFile $file, string $mimeType, int $maxKilobytes, string $field): array
    {
        $sizeBytes = (int) $file->getSize();
        if ($sizeBytes <= 0 || $sizeBytes > ($maxKilobytes * 1024)) {
            $maxMb = round($maxKilobytes / 1024, 1);
            throw ValidationException::withMessages([
                $field => "Each video must be smaller than {$maxMb} MB.",
            ]);
        }

        $realPath = $file->getRealPath();
        if (! $realPath || ! is_file($realPath) || ! $this->hasValidVideoHeader($realPath, $mimeType)) {
            throw ValidationException::withMessages([
                $field => 'Uploaded file failed video container verification.',
            ]);
        }

        return [
            'mime_type' => $mimeType,
            'extension' => self::ALLOWED_VIDEO_MIME_MAP[$mimeType],
            'size_bytes' => $sizeBytes,
        ];
    }

    private function detectMimeType(string $realPath): string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo ? (string) finfo_file($finfo, $realPath) : '';
        if ($finfo) {
            finfo_close($finfo);
        }

        return strtolower(trim($detectedMime));
    }

    private function normalizeVideoMime(string $detectedMime, string $realPath): ?string
    {
        if (isset(self::ALLOWED_VIDEO_MIME_MAP[$detectedMime])) {
            return $detectedMime;
        }

        if ($detectedMime === 'application/mp4') {
            return 'video/mp4';
        }

        if ($detectedMime === 'video/x-matroska') {
            $head = $this->readHeaderBytes($realPath, 64);
            if ($head !== '' && str_starts_with($head, "\x1A\x45\xDF\xA3") && str_contains(strtolower($head), 'webm')) {
                return 'video/webm';
            }
        }

        return null;
    }

    private function hasValidVideoHeader(string $realPath, string $mimeType): bool
    {
        $head = $this->readHeaderBytes($realPath, 32);
        if (strlen($head) < 8) {
            return false;
        }

        if ($mimeType === 'video/webm') {
            return str_starts_with($head, "\x1A\x45\xDF\xA3");
        }

        // ISO Base Media File Format (MP4 / QuickTime MOV) starts with a 4-byte atom size + 4-byte box type
        $boxType = substr($head, 4, 4);

        return in_array($boxType, ['ftyp', 'moov', 'mdat', 'free', 'wide', 'skip', 'pnot'], true);
    }

    private function readHeaderBytes(string $realPath, int $length): string
    {
        $handle = @fopen($realPath, 'rb');
        if (! $handle) {
            return '';
        }

        $bytes = fread($handle, $length);
        fclose($handle);

        return is_string($bytes) ? $bytes : '';
    }

    /**
     * @throws ValidationException
     */
    private function persistUploadedFile(
        UploadedFile $file,
        string $directory,
        string $extension,
        string $disk,
        string $field
    ): string {
        $filename = Str::uuid()->toString().'.'.$extension;
        $cleanDir = trim($directory, '/');
        $storedPath = $file->storeAs($cleanDir, $filename, $disk);

        if (! is_string($storedPath) || $storedPath === '') {
            throw ValidationException::withMessages([
                $field => 'Unable to save media file.',
            ]);
        }

        return $storedPath;
    }
}
