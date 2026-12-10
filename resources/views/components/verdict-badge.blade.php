{{-- | KB @CerberRus00 - Nexus Invest Team --}}
@props(['verdict'])

@if ($verdict)
    <span class="ui-badge {{ $verdict->css() }}">
        {{ $verdict->label() }}
    </span>
@else
    <span class="text-muted">—</span>
@endif
