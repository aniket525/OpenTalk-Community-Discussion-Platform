@props(['size' => 28])

<svg
    width="{{ $size }}"
    height="{{ $size }}"
    viewBox="0 0 32 32"
    fill="none"
    xmlns="http://www.w3.org/2000/svg"
    aria-hidden="true"
    {{ $attributes->merge(['class' => 'adda-logo-mark']) }}
>
    <rect x="2" y="2" width="28" height="28" rx="9" stroke="#0a99ff" stroke-width="2.2" />
    <path d="M9.5 23L16 8.5L22.5 23" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" />
    <circle cx="16" cy="18" r="2.2" fill="#0a99ff" />
</svg>
