{{-- The O'VerSol mark: an open book with the sun rising from its spine. --}}

@props([
    'variant' => 'outline',
])

<svg
    {{ $attributes->class('shrink-0') }}
    data-flux-icon
    xmlns="http://www.w3.org/2000/svg"
    viewBox="0 0 32 32"
    fill="none"
    stroke="currentColor"
    stroke-width="1.6"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
    data-slot="icon"
>
    {{-- Sun rising over the book --}}
    <path d="M12.4 9.2a3.6 3.6 0 0 1 7.2 0" />
    <path d="M16 3.4v2.2" />
    <path d="m11.1 5.1 1.5 1.6" />
    <path d="m20.9 5.1-1.5 1.6" />

    {{-- Open book --}}
    <path d="M16 12.4c-2.1-1.6-4.6-2.4-7.4-2.4H4.4v14.2h4.2c2.8 0 5.3.8 7.4 2.4" />
    <path d="M16 12.4c2.1-1.6 4.6-2.4 7.4-2.4h4.2v14.2h-4.2c-2.8 0-5.3.8-7.4 2.4" />
    <path d="M16 12.4v14.2" />
</svg>
