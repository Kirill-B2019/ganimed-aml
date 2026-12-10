{{-- | KB @CerberRus00 - Nexus Invest Team --}}
@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'toast-success font-medium mb-4']) }}>
        {{ $status }}
    </div>
@endif
