{{-- | KB @CerberRus00 - Nexus Invest Team --}}
@php
    $peerKey = $peerKey ?? 'from';
@endphp
<div class="mt-4 overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead>
            <tr class="text-left text-xs text-muted">
                <th class="pb-2 pr-3 font-medium">{{ $peerKey === 'to' ? __('aml.outflow_to') : __('aml.inflow_from') }}</th>
                <th class="pb-2 pr-3 font-medium">{{ __('aml.inflow_asset') }}</th>
                <th class="pb-2 pr-3 font-medium text-right">{{ __('aml.inflow_amount') }}</th>
                <th class="pb-2 pr-3 font-medium">{{ __('aml.inflow_count') }}</th>
                <th class="pb-2 font-medium">{{ __('aml.comment') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                @php
                    $rowBg = match ($row['tone'] ?? '') {
                        'success' => 'bg-teal/10',
                        'warning' => 'bg-amber/10',
                        'danger' => 'bg-rose/10',
                        default => '',
                    };
                    $peer = $row[$peerKey] ?? '';
                @endphp
                <tr class="border-t border-line align-top {{ $rowBg }}">
                    <td class="py-2 pr-3">
                        <x-tronscan-link :address="$peer" />
                    </td>
                    <td class="py-2 pr-3">
                        <div>{{ $row['symbol'] }}</div>
                        @if (! empty($row['contract']))
                            <x-tronscan-link :address="$row['contract']" :short="true" class="text-muted" />
                        @endif
                    </td>
                    <td class="py-2 pr-3 font-mono text-right">{{ $row['amount'] }}</td>
                    <td class="py-2 pr-3">{{ $row['tx_count'] ?? '' }}</td>
                    <td class="py-2 text-muted">{{ $row['comment'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
