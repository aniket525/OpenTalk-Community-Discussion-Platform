<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Http\UploadedFile;

trait ValidatesMediaUploads
{
    /**
     * @return array<string, mixed>
     */
    protected function mediaUploadRules(bool $allowRemoval = false): array
    {
        $maxFiles = max(
            (int) config('adda.media.image_max_files', 4),
            (int) config('adda.media.video_max_files', 1),
        );
        $maxKilobytes = max(
            (int) config('adda.media.image_max_kb', 5120),
            (int) config('adda.media.video_max_kb', 51200),
        );

        $rules = [
            'media' => ['nullable', 'array', "max:{$maxFiles}"],
            'media.*' => [
                'file',
                'mimetypes:image/jpeg,image/png,image/webp,video/mp4,application/mp4,video/webm,video/quicktime,video/x-matroska',
                "max:{$maxKilobytes}",
            ],
            'images' => ['nullable', 'array', "max:{$maxFiles}"],
            'images.*' => [
                'file',
                'mimetypes:image/jpeg,image/png,image/webp,video/mp4,application/mp4,video/webm,video/quicktime,video/x-matroska',
                "max:{$maxKilobytes}",
            ],
        ];

        if ($allowRemoval) {
            $rules['remove_media'] = ['nullable', 'array'];
            $rules['remove_media.*'] = ['integer', 'exists:post_media,id'];
        }

        return $rules;
    }

    /**
     * @return list<UploadedFile>
     */
    public function uploadedMediaFiles(): array
    {
        $media = $this->file('media', []);
        $images = $this->file('images', []);

        return array_values(array_filter(
            array_merge(is_array($media) ? $media : [], is_array($images) ? $images : []),
            fn ($item) => $item instanceof UploadedFile
        ));
    }

    /**
     * @return list<int>
     */
    public function removedMediaIds(): array
    {
        $raw = $this->input('remove_media', []);

        return is_array($raw)
            ? array_values(array_unique(array_map('intval', $raw)))
            : [];
    }
}
