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

            <x-report-section :title="__('aml.provider_monitoring')" :hint="__('aml.provider_monitoring_hint')">
                <div class="grid gap-3 sm:grid-cols-3">
                    <div class="border border-line bg-elevated/40 px-4 py-3">
                        <div class="text-xs text-muted">{{ __('aml.providers_waiting') }}</div>
                        <div class="mt-1 text-2xl font-semibold tabular-nums text-sky">{{ $providerWaitingCount }}</div>
                    </div>
                    <div class="border border-line bg-elevated/40 px-4 py-3">
                        <div class="text-xs text-muted">{{ __('aml.providers_failed') }}</div>
                        <div class="mt-1 text-2xl font-semibold tabular-nums {{ $providerFailedCount > 0 ? 'text-rose' : 'text-mist' }}">{{ $providerFailedCount }}</div>
                    </div>
                    <div class="border border-line bg-elevated/40 px-4 py-3">
                        <div class="text-xs text-muted">{{ __('aml.providers_waiting_over', ['minutes' => 5]) }}</div>
                        <div class="mt-1 text-2xl font-semibold tabular-nums {{ $providerStaleCount > 0 ? 'text-amber' : 'text-mist' }}">{{ $providerStaleCount }}</div>
                    </div>
                </div>

                @if ($providerIssues->isNotEmpty())
                    <div class="mt-4 space-y-3">
                        @foreach ($providerIssues as $providerIssue)
                            @php
                                $issueStatusTone = match ($providerIssue->status) {
                                    'failed' => 'text-rose',
                                    'pending', 'processing' => 'text-amber',
                                    default => 'text-muted',
                                };
                            @endphp
                            <div class="border border-line bg-elevated/20 px-4 py-3">
                                <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                                            <a href="{{ route('checks.show', $providerIssue->check) }}" class="font-medium ui-link">{{ __('aml.publicaml.provider_'.$providerIssue->provider) }}</a>
                                            <span class="{{ $issueStatusTone }}">{{ __('aml.publicaml.status_'.$providerIssue->status) }}</span>
                                            <a href="{{ route('checks.show', $providerIssue->check) }}" class="text-xs text-muted hover:text-mist">#{{ $providerIssue->check_id }}</a>
                                        </div>
                                        <div class="mt-1 break-all font-mono text-xs text-muted">{{ $providerIssue->check->subject }}</div>
                                        @if ($providerIssue->error)
                                            <p class="mt-2 break-words text-xs text-rose">{{ $providerIssue->error }}</p>
                                        @endif
                                    </div>
                                    <span class="shrink-0 text-xs text-muted">
                                        @if (in_array($providerIssue->status, ['pending', 'processing'], true))
                                            {{ __('aml.provider_waiting_since', ['time' => $providerIssue->created_at?->locale(app()->getLocale())->diffForHumans() ?? '—']) }}
                                        @else
                                            {{ \App\Support\MskTime::format($providerIssue->checked_at ?? $providerIssue->updated_at) ?? '—' }}
                                        @endif
                                    </span>
                                </div>
                                @if ($providerIssue->status === 'failed' && $providerIssue->check->isCompleted())
                                    @if ($providerIssue->provider === \App\Models\CheckProviderResult::PROVIDER_GOPLUS && $providerIssue->check->type === \App\Enums\CheckType::Address)
                                        <form method="POST" action="{{ route('checks.providers.goplus.retry', $providerIssue->check) }}" class="mt-3">
                                            @csrf
                                            <button type="submit" class="text-sm ui-link">{{ __('aml.retry_provider', ['provider' => __('aml.publicaml.provider_goplus')]) }}</button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('checks.rerun', $providerIssue->check) }}" class="mt-3">
                                            @csrf
                                            <button type="submit" class="text-sm ui-link">{{ __('aml.retry_check') }}</button>
                                        </form>
                                    @endif
                                @endif
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="mt-4 text-sm text-muted">{{ __('aml.no_provider_issues') }}</p>
                @endif
                <a href="{{ route('checks.index', ['coverage' => 'incomplete']) }}" class="inline-flex text-sm ui-link">{{ __('aml.view_incomplete_checks') }}</a>
            </x-report-section>

            @if ($goplusUsage)
                @php
                    $goplusBudget = (int) $goplusUsage['budget'];
                    $goplusPct = $goplusBudget > 0
                        ? min(100, (int) round($goplusUsage['calls'] / $goplusBudget * 100))
                        : null;
                    [$goplusStripe, $goplusText, $goplusBar] = match (true) {
                        $goplusPct === null => ['border-l-line2', 'text-mist', 'bg-line2'],
                        $goplusPct >= 80 => ['border-l-rose', 'text-rose', 'bg-rose'],
                        $goplusPct >= 50 => ['border-l-amber', 'text-amber', 'bg-amber'],
                        default => ['border-l-teal', 'text-teal', 'bg-teal'],
                    };
                @endphp
                <div class="max-w-md border border-line border-l-[3px] {{ $goplusStripe }} bg-charcoal px-4 py-3">
                    <div class="flex items-start justify-between gap-4">
                        <div class="min-w-0">
                            <div class="text-[11px] uppercase tracking-[0.08em] text-muted">{{ __('aml.goplus_api') }}</div>
                            <div class="mt-1 text-xl font-semibold leading-tight tabular-nums {{ $goplusText }}">
                                {{ $goplusUsage['calls'] }}
                                @if ($goplusBudget > 0)
                                    <span class="text-sm font-normal text-muted">/ {{ $goplusBudget }}</span>
                                    <span class="ml-1 text-xs font-medium text-muted">({{ $goplusPct }}%)</span>
                                @endif
                            </div>
                        </div>
                        <div class="shrink-0 text-right text-[11px] leading-snug text-muted">
                            {{ __('aml.goplus_resets_at') }}<br>
                            <span class="font-medium text-mist">{{ \App\Support\MskTime::format($goplusUsage['resets_at']) ?? '—' }}</span>
                        </div>
                    </div>
                    @if ($goplusPct !== null)
                        <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-white/5">
                            <div class="h-full rounded-full {{ $goplusBar }} transition-all" style="width: {{ $goplusPct }}%"></div>
                        </div>
                    @endif
                </div>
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
                                    <th>{{ __('aml.queue_age') }}</th>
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
                                        <td class="text-muted whitespace-nowrap">{{ $check->created_at?->locale(app()->getLocale())->diffForHumans() ?? '—' }}</td>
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
