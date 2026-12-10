{{-- | KB @CerberRus00 - Nexus Invest Team --}}
@props(['title' => null])

<div {{ $attributes->merge(['class' => 'rounded-lg border border-line bg-charcoal p-4']) }}>
    @if ($title)
        <h3 class="text-sm font-semibold text-mist">{{ $title }}</h3>
    @endif
    <div @class(['mt-2 text-sm leading-6 text-mist/80' => (bool) $title])>
        {{ $slot }}
    </div>
</div>
