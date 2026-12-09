@props([
    'inputId' => 'media-upload-input',
    'label' => 'Attach photo or video',
    'existingMedia' => null,
])

@php
    $imageMaxKb = (int) config('adda.media.image_max_kb', 5120);
    $imageMaxFiles = (int) config('adda.media.image_max_files', 4);
    $videoMaxKb = (int) config('adda.media.video_max_kb', 51200);
    $videoMaxFiles = (int) config('adda.media.video_max_files', 1);

    $imageMaxMb = rtrim(rtrim(number_format($imageMaxKb / 1024, 1), '0'), '.');
    $videoMaxMb = rtrim(rtrim(number_format($videoMaxKb / 1024, 1), '0'), '.');

    $existing = $existingMedia ?? collect();
    $existingImages = $existing->filter(fn ($m) => $m->isImage())->count();
    $existingVideos = $existing->filter(fn ($m) => $m->isVideo())->count();

    $serverMediaError = $errors->first('media')
        ?: $errors->first('media.*')
        ?: $errors->first('images')
        ?: $errors->first('images.*');
@endphp

<div
    class="adda-upload-field"
    data-media-upload-root
    data-max-images="{{ $imageMaxFiles }}"
    data-max-video="{{ $videoMaxFiles }}"
    data-max-image-kb="{{ $imageMaxKb }}"
    data-max-video-kb="{{ $videoMaxKb }}"
    data-existing-images="{{ $existingImages }}"
    data-existing-videos="{{ $existingVideos }}"
>
    @if ($existing->isNotEmpty())
        <div class="adda-media-preview-list" aria-label="Existing attachments">
            @foreach ($existing as $item)
                <div class="adda-media-preview-card">
                    @if ($item->isVideo())
                        <video class="adda-media-preview-thumb" src="{{ $item->url() }}" controls muted preload="metadata"></video>
                    @else
                        <img class="adda-media-preview-thumb" src="{{ $item->url() }}" alt="{{ $item->alt_text ?: 'Existing attachment' }}">
                    @endif
                    <div class="adda-media-preview-meta">
                        {{ $item->original_name ?: ($item->isVideo() ? 'Video' : 'Image') }} ({{ $item->humanSize() }})
                    </div>
                    <label class="adda-checkbox-row" style="font-size: 0.78rem;">
                        <input type="checkbox" name="remove_media[]" value="{{ $item->id }}">
                        <span>Remove</span>
                    </label>
                </div>
            @endforeach
        </div>
    @endif

    <div class="adda-upload-bar">
        <label for="{{ $inputId }}" class="adda-upload-label">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <rect x="3" y="5" width="18" height="14" rx="2"/>
                <circle cx="8.5" cy="10.5" r="1.5"/>
                <path d="m21 15-5-5-11 11"/>
            </svg>
            <span>{{ $label }}</span>
        </label>

        <input
            id="{{ $inputId }}"
            name="media[]"
            type="file"
            multiple
            accept=".jpg,.jpeg,.png,.webp,.mp4,.webm,.mov,image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime"
            class="adda-upload-input"
            aria-label="{{ $label }}"
        >

        <span class="adda-hint" style="font-size: 0.78rem;">
            JPG, PNG, WEBP up to {{ $imageMaxMb }} MB (max {{ $imageMaxFiles }}) or MP4, WEBM, MOV up to {{ $videoMaxMb }} MB (max {{ $videoMaxFiles }}).
        </span>

        <button type="button" class="adda-btn adda-btn--sm" data-upload-cancel hidden>
            Cancel upload
        </button>
    </div>

    <p class="adda-upload-error" data-upload-error @if (! $serverMediaError) hidden @endif>
        {{ $serverMediaError }}
    </p>

    <div class="adda-media-preview-list" data-media-preview-list hidden aria-live="polite"></div>
</div>
