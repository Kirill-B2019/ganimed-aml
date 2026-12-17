{{-- | KB @CerberRus00 - Nexus Invest Team --}}
<div
    x-cloak
    x-show="open"
    x-bind:aria-hidden="(!open).toString()"
    class="processing-overlay"
    role="alertdialog"
    aria-modal="true"
    aria-labelledby="processing-title"
    aria-describedby="processing-body"
    aria-busy="true"
>
    <div class="processing-card">
        <div class="processing-spinner" aria-hidden="true"></div>
        <h2 id="processing-title" class="mt-4 text-base font-semibold text-mist" x-text="title"></h2>
        <p id="processing-body" class="mt-2 text-sm leading-6 text-muted" x-text="body"></p>
        <div x-cloak x-show="showWaitTimer" class="mt-4 space-y-2 text-left">
            <p class="text-xs text-muted">
                {{ __('aml.provider_elapsed') }}
                <span class="font-mono font-semibold tabular-nums text-mist" x-text="formattedElapsed"></span>
                <span>{{ __('aml.provider_elapsed_units') }}</span>
            </p>
            <div x-cloak x-show="delayed" class="border-l-2 border-amber pl-3 text-xs leading-5 text-amber" role="status">
                <p x-show="waitStatus === 'pending'" x-text="queueDelayedText"></p>
                <p x-show="waitStatus === 'processing'" x-text="processingDelayedText"></p>
            </div>
        </div>
        <button
            type="button"
            x-cloak
            x-show="canClose"
            @click="hide()"
            class="mt-4 rounded-md border border-line2 px-3 py-1.5 text-sm font-medium text-mist hover:bg-white/5"
        >{{ __('aml.processing_close') }}</button>
    </div>
</div>
