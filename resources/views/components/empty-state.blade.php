@props(['title', 'body' => null])

<div class="adda-empty">
    <h2 class="adda-empty-title">{{ $title }}</h2>
    @if ($body)
        <p class="adda-empty-body">{{ $body }}</p>
    @endif
    @if (trim($slot) !== '')
        <div style="margin-top: 1.25rem;">
            {{ $slot }}
        </div>
    @endif
</div>
