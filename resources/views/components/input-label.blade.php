{{-- | KB @CerberRus00 - Nexus Invest Team --}}
@props(['value'])

<label {{ $attributes->merge(['class' => 'block text-sm font-semibold text-muted3']) }}>
    {{ $value ?? $slot }}
</label>
