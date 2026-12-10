{{-- | KB @CerberRus00 - Nexus Invest Team --}}
@props(['active'])

@php
$classes = ($active ?? false)
    ? 'block w-full rounded-md px-3 py-2.5 text-start text-sm font-semibold text-lime bg-lime/10'
    : 'block w-full rounded-md px-3 py-2.5 text-start text-sm font-semibold text-muted3 transition hover:bg-white/5 hover:text-mist';
@endphp

<a {{ $attributes->merge(['class' => $classes, 'aria-current' => ($active ?? false) ? 'page' : null]) }}>
    {{ $slot }}
</a>
