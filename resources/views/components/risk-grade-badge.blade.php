{{-- | KB @CerberRus00 - Nexus Invest Team --}}
@props(['grade'])

@if ($grade)
    <span class="ui-badge {{ $grade->css() }}">
        {{ $grade->label() }}
    </span>
@endif
