{{-- | KB @CerberRus00 - Nexus Invest Team --}}
@props(['active'])

@php
$classes = ($active ?? false)
    ? 'inline-flex items-center border-b-2 border-lime text-sm font-semibold text-lime'
    : 'inline-flex items-center border-b-2 border-transparent text-sm font-semibold text-muted3 hover:text-mist hover:border-white/25';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }} @if ($active ?? false) aria-current="page" @endif>
    {{ $slot }}
</a>
