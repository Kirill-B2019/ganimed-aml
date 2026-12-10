{{-- | KB @CerberRus00 - Nexus Invest Team --}}
@if ($attributes->has('href'))
    <a {{ $attributes->merge(['class' => 'inline-flex items-center justify-center rounded-md border border-line2 bg-transparent px-3 py-2 text-sm font-semibold text-mist transition hover:border-lime hover:text-lime']) }}>
        {{ $slot }}
    </a>
@else
    <button {{ $attributes->merge(['type' => 'button', 'class' => 'inline-flex items-center justify-center rounded-md border border-line2 bg-transparent px-3 py-2 text-sm font-semibold text-mist transition hover:border-lime hover:text-lime']) }}>
        {{ $slot }}
    </button>
@endif
