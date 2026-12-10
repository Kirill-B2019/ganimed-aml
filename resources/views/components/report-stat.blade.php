{{-- | KB @CerberRus00 - Nexus Invest Team --}}
@props(['label', 'tone' => 'neutral', 'href' => null, 'color' => null, 'fill' => null])

@php
    $valueClass = $color ? '' : match ($tone) {
        'success' => 'text-teal',
        'caution' => 'text-amber',
        'warning' => 'text-amber',
        'severe' => 'text-amber',
        'danger' => 'text-rose',
        default => 'text-mist',
    };
    $stripe = $color ? '' : match ($tone) {
        'success' => 'border-l-teal',
        'caution' => 'border-l-amber',
        'warning' => 'border-l-amber',
        'severe' => 'border-l-amber',
        'danger' => 'border-l-rose',
        default => 'border-l-line2',
    };
    $classes = 'border border-line border-l-[3px] px-4 py-3 '.($fill ? '' : 'bg-charcoal ').$stripe.($href ? ' block transition hover:bg-white/5' : '');
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }} @style(['border-left-color: '.$color => (bool) $color, 'background-color: '.$fill => (bool) $fill])>
        <div class="text-[11px] uppercase tracking-[0.08em] text-muted">{{ $label }}</div>
        <div @class(['mt-1 text-xl font-semibold leading-tight tabular-nums', $valueClass]) @style(['color: '.$color => (bool) $color])>{{ $slot }}</div>
    </a>
@else
    <div {{ $attributes->merge(['class' => $classes]) }} @style(['border-left-color: '.$color => (bool) $color, 'background-color: '.$fill => (bool) $fill])>
        <div class="text-[11px] uppercase tracking-[0.08em] text-muted">{{ $label }}</div>
        <div @class(['mt-1 text-xl font-semibold leading-tight tabular-nums', $valueClass]) @style(['color: '.$color => (bool) $color])>{{ $slot }}</div>
    </div>
@endif
