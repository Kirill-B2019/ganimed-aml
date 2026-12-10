{{-- | KB @CerberRus00 - Nexus Invest Team --}}
@props(['tone' => 'neutral'])

@php
    $classes = match ($tone) {
        'success' => 'bg-teal/10 text-teal ring-teal/30',
        'caution' => 'bg-amber/10 text-amber ring-amber/30',
        'warning' => 'bg-amber/10 text-amber ring-amber/30',
        'severe' => 'bg-amber/15 text-amber ring-amber/30',
        'danger' => 'bg-rose/10 text-rose ring-rose/30',
        default => 'bg-elevated text-mist ring-line',
    };
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center px-2 py-0.5 text-[11px] font-medium tracking-[0.04em] ring-1 ring-inset '.$classes]) }}>
    {{ $slot }}
</span>
