@props(['content'])

@php
    $html = app(\App\Services\MarkdownService::class)->toHtml((string) $content);
@endphp

<div {{ $attributes->merge(['class' => 'adda-prose']) }}>
    {!! $html !!}
</div>
