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
    <path d="M10.5 11h11a2.5 2.5 0 0 1 2.5 2.5v4.5a2.5 2.5 0 0 1-2.5 2.5H15l-4 3v-3h-.5A2.5 2.5 0 0 1 8 18v-4.5A2.5 2.5 0 0 1 10.5 11Z" stroke="currentColor" stroke-width="2.1" stroke-linejoin="round" />
    <circle cx="16" cy="15.8" r="2" fill="#0a99ff" />
</svg>
