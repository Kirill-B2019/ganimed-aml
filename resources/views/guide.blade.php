{{-- | KB @CerberRus00 - Nexus Invest Team --}}
<x-app-layout :title="__('aml.guide')">
    <x-slot name="header">
        <h1 class="text-2xl font-semibold tracking-tight text-mist">{{ __('aml.guide') }}</h1>
        <p class="mt-1 text-sm text-muted">{{ __('aml.guide_intro') }}</p>
    </x-slot>

    <div class="py-8">
        <div class="page space-y-8 max-w-4xl">
            @foreach (__('aml.guide_sections') as $section)
                <x-report-section :title="$section['title']">
                    <div class="space-y-3 text-sm leading-relaxed text-mist/90">
                        @foreach ($section['blocks'] as $block)
                            @if ($block['type'] === 'list')
                                <ul class="list-disc space-y-1.5 ps-5">
                                    @foreach ($block['items'] as $item)
                                        <li>{{ $item }}</li>
                                    @endforeach
                                </ul>
                            @else
                                <p>{{ $block['text'] }}</p>
                            @endif
                        @endforeach
                    </div>
                </x-report-section>
            @endforeach
        </div>
    </div>
</x-app-layout>
