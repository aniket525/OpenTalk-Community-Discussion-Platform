@props(['post'])

@php
    $media = $post->media;
    $videos = $media->filter(fn ($item) => $item->isVideo());
    $images = $media->filter(fn ($item) => $item->isImage());
@endphp

@if ($videos->isNotEmpty())
    @foreach ($videos as $video)
        <div class="adda-post-video-wrap">
            <video
                class="adda-post-video"
                controls
                playsinline
                preload="metadata"
                aria-label="{{ $video->original_name ?: 'Attached video' }}"
            >
                <source src="{{ $video->url() }}" type="{{ $video->mime_type }}">
                Your browser does not support embedded video playback.
            </video>
        </div>
    @endforeach
@endif

@if ($images->isNotEmpty())
    <div class="adda-post-media-grid adda-post-media-grid--{{ min($images->count(), 4) }}">
        @foreach ($images as $mediaItem)
            <button
                type="button"
                class="adda-post-media-item adda-post-media-trigger"
                data-lightbox-src="{{ $mediaItem->url() }}"
                data-lightbox-alt="{{ $mediaItem->alt_text ?: ($mediaItem->original_name ?: 'Attached image') }}"
                aria-label="Open full-size image"
            >
                <img
                    src="{{ $mediaItem->url() }}"
                    alt="{{ $mediaItem->alt_text ?: ($mediaItem->original_name ?: 'Post image attachment') }}"
                    loading="lazy"
                >
            </button>
        @endforeach
    </div>
@endif
