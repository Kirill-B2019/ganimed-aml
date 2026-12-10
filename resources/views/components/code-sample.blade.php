{{-- | KB @CerberRus00 - Nexus Invest Team --}}
@props(['code'])

<div {{ $attributes->merge(['class' => 'overflow-hidden rounded-md border border-line bg-elevated']) }}>
    <div class="flex items-center justify-end border-b border-line px-3 py-1.5">
        <x-copy-button :text="$code" />
    </div>
    <pre class="overflow-x-auto p-3 text-[12px] leading-5 font-mono text-mist whitespace-pre">{{ $code }}</pre>
</div>
