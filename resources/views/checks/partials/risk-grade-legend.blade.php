{{-- | KB @CerberRus00 - Nexus Invest Team --}}
@php
    $grade = $riskGrade ?? null;
    $items = $riskGradeLegend ?? [];
@endphp
@if ($grade && $items !== [])
    <div>
        <div class="text-[11px] uppercase tracking-[0.08em] text-muted">{{ __('aml.risk_grade_legend') }}</div>
        <ul class="mt-2 flex flex-wrap gap-x-4 gap-y-2 text-xs text-mist">
            @foreach ($items as $item)
                <li @class([
                    'inline-flex items-center gap-1.5',
                    'font-semibold' => $grade->value === $item['key'],
                ])>
                    <span class="inline-block h-2.5 w-2.5 rounded-full" style="background-color: {{ $item['swatch'] }}"></span>
                    <span style="color: {{ $item['swatch'] }}">{{ $item['label'] }}</span>
                    <span class="text-muted">{{ $item['range'] }}</span>
                </li>
            @endforeach
        </ul>
        <p class="mt-2 text-xs text-muted">{{ $grade->hint() }}</p>
    </div>
@endif
