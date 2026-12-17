{{-- | KB @CerberRus00 - Nexus Invest Team --}}
@props(['title' => null, 'hint' => null])

<section {{ $attributes->merge(['class' => 'space-y-3 scroll-mt-32']) }}>
    @if ($title)
        <h2 class="text-base font-semibold tracking-tight text-mist">{{ $title }}</h2>
    @endif
    @if ($hint)
        <p class="text-xs text-muted leading-5">{{ $hint }}</p>
    @endif
    <div class="ui-panel">
        {{ $slot }}
    </div>
</section>
