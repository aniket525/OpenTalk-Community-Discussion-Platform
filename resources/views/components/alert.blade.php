@props(['type' => 'info'])

@php
    $class = match ($type) {
        'error' => 'adda-alert adda-alert--error',
        'success' => 'adda-alert adda-alert--success',
        default => 'adda-alert adda-alert--info',
    };
@endphp

<div {{ $attributes->merge(['class' => $class, 'role' => $type === 'error' ? 'alert' : 'status']) }}>
    {{ $slot }}
</div>
