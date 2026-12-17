{{-- | KB @CerberRus00 - Nexus Invest Team --}}
<x-app-layout :title="__('aml.dashboard')">
    <x-slot name="header">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-mist">{{ __('aml.dashboard') }}</h1>
            <p class="mt-1 text-sm text-muted">{{ __('aml.period') }}: {{ $from }} — {{ $to }}</p>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="page space-y-8">
            <form method="GET" class="flex flex-wrap gap-3 items-end">
                <div>
                    <x-input-label for="from" :value="__('aml.date_from')" />
                    <x-text-input id="from" name="from" type="date" class="mt-1" :value="$from" />
                </div>
                <div>
                    <x-input-label for="to" :value="__('aml.date_to')" />
                    <x-text-input id="to" name="to" type="date" class="mt-1" :value="$to" />
                </div>
                <x-primary-button>{{ __('aml.filter') }}</x-primary-button>
            </form>

            <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
                <x-report-stat :label="__('aml.stats_total')" :href="route('checks.index')">{{ $stats['total'] }}</x-report-stat>
                <x-report-stat :label="__('aml.stats_clear')" tone="success" :href="route('checks.index', ['verdict' => 'clear'])">{{ $stats['clear'] }}</x-report-stat>
                <x-report-stat :label="__('aml.stats_review')" tone="warning" :href="route('checks.index', ['verdict' => 'review'])">{{ $stats['review'] }}</x-report-stat>
                <x-report-stat :label="__('aml.stats_block')" tone="danger" :href="route('checks.index', ['verdict' => 'block'])">{{ $stats['block'] }}</x-report-stat>
                <x-report-stat :label="__('aml.stats_pending')" :href="route('checks.index', ['status' => 'pending'])">{{ $stats['pending'] }}</x-report-stat>
            </div>

            @if ($goplusUsage)
                <x-report-section :title="__('aml.goplus_api')">
                    <div class="flex flex-wrap gap-x-8 gap-y-2 text-sm">
                        <div>
                            <span class="text-muted">{{ __('aml.goplus_calls_today') }}:</span>
                            <span class="font-semibold text-mist">{{ $goplusUsage['calls'] }}</span>
                            @if ($goplusUsage['budget'] > 0)
                                <span class="text-muted">/ {{ $goplusUsage['budget'] }}</span>
                            @endif
                        </div>
                        <div>
                            <span class="text-muted">{{ __('aml.goplus_resets_at') }}:</span>
                            <span class="font-semibold text-mist">{{ \App\Support\MskTime::format($goplusUsage['resets_at']) ?? '—' }}</span>
                        </div>
                    </div>
                </x-report-section>
            @endif

            <x-report-section :title="__('aml.queue_review')">
                @if ($queue->isEmpty())
                    <p class="text-sm text-muted">{{ __('aml.no_checks') }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="ui-table">
                            <thead>
                                <tr>
                                    <th>{{ __('aml.subject') }}</th>
                                    <th>{{ __('aml.verdict') }}</th>
                                    <th>{{ __('aml.created') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($queue as $check)
                                    <tr>
                                        <td class="font-mono">
                                            <a class="ui-link" href="{{ route('checks.show', $check) }}">{{ \Illuminate\Support\Str::limit($check->subject, 28) }}</a>
                                        </td>
                                        <td><x-verdict-badge :verdict="$check->verdict" /></td>
                                        <td class="text-muted whitespace-nowrap">{{ \App\Support\MskTime::format($check->created_at) ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-report-section>

            <x-report-section :title="__('aml.latest_checks')">
                @if ($latest->isEmpty())
                    <div class="py-6 text-center space-y-3">
                        <p class="text-muted text-sm">{{ __('aml.no_checks') }}</p>
                        <p class="text-muted text-sm">{{ __('aml.empty_cta') }}</p>
                        <a href="{{ route('checks.create') }}" class="inline-flex items-center rounded-md bg-lime px-4 py-2 text-sm font-semibold text-ink transition hover:bg-lime-hover">{{ __('aml.start_first') }}</a>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="ui-table">
                            <thead>
                                <tr>
                                    <th>{{ __('aml.subject') }}</th>
                                    <th>{{ __('aml.type') }}</th>
                                    <th>{{ __('aml.verdict') }}</th>
                                    <th>{{ __('aml.created') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($latest as $check)
                                    <tr>
                                        <td class="font-mono">
                                            <a class="ui-link" href="{{ route('checks.show', $check) }}">{{ \Illuminate\Support\Str::limit($check->subject, 28) }}</a>
                                        </td>
                                        <td>{{ $check->type->label() }}</td>
                                        <td><x-verdict-badge :verdict="$check->verdict" /></td>
                                        <td class="text-muted whitespace-nowrap">{{ \App\Support\MskTime::format($check->created_at) ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="pt-3">
                        <a href="{{ route('checks.index') }}" class="text-sm ui-link">{{ __('aml.view_all') }}</a>
                    </div>
                @endif
            </x-report-section>
        </div>
    </div>
</x-app-layout>
