{{-- | KB @CerberRus00 - Nexus Invest Team --}}
<x-app-layout :title="__('aml.history')">
    <x-slot name="header">
        <h1 class="text-2xl font-semibold tracking-tight text-mist">{{ __('aml.history') }}</h1>
    </x-slot>

    <div class="py-8">
        <div class="page space-y-6">
            @php
                $filterValues = request()->only(['q', 'type', 'verdict', 'status', 'chain', 'coverage', 'score_min', 'score_max', 'from', 'to']);
                $filterNames = [
                    'q' => __('aml.search'),
                    'type' => __('aml.type'),
                    'verdict' => __('aml.verdict'),
                    'status' => __('aml.status'),
                    'chain' => __('aml.chain'),
                    'coverage' => __('aml.coverage'),
                    'score_min' => __('aml.score_min'),
                    'score_max' => __('aml.score_max'),
                    'from' => __('aml.date_from'),
                    'to' => __('aml.date_to'),
                ];
                $activeFilters = [];
                foreach ($filterValues as $key => $value) {
                    if ($value === null || $value === '') {
                        continue;
                    }
                    $displayValue = match ($key) {
                        'type' => \App\Enums\CheckType::tryFrom((string) $value)?->label() ?? $value,
                        'verdict' => \App\Enums\CheckVerdict::tryFrom((string) $value)?->label() ?? $value,
                        'status' => \App\Enums\CheckStatus::tryFrom((string) $value)?->label() ?? $value,
                        'chain' => config('goplus.chain_names.'.$value, $value),
                        'coverage' => __('aml.coverage_'.$value),
                        default => $value,
                    };
                    $activeFilters[] = ['key' => $key, 'label' => $filterNames[$key], 'value' => $displayValue];
                }
            @endphp

            @if (session('status'))
                <div class="ui-alert ui-alert-success">{{ session('status') }}</div>
            @endif

            @if ($activeFilters !== [])
                <div class="flex flex-wrap items-center gap-2" aria-label="{{ __('aml.active_filters') }}">
                    <span class="text-xs font-semibold uppercase tracking-wide text-muted">{{ __('aml.active_filters') }}</span>
                    @foreach ($activeFilters as $activeFilter)
                        @php
                            $remainingFilters = request()->query();
                            unset($remainingFilters[$activeFilter['key']], $remainingFilters['page']);
                        @endphp
                        <a href="{{ route('checks.index', $remainingFilters) }}" class="inline-flex items-center gap-2 rounded-full border border-line2 bg-elevated px-3 py-1 text-xs text-mist hover:border-lime/50">
                            <span>{{ $activeFilter['label'] }}: {{ $activeFilter['value'] }}</span>
                            <span aria-hidden="true" class="text-muted">×</span>
                            <span class="sr-only">{{ __('aml.remove_filter') }}: {{ $activeFilter['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            @endif

            <details class="ui-panel" @if ($activeFilters !== []) open @endif>
                <summary class="cursor-pointer text-sm font-semibold text-mist">
                    {{ __('aml.filters') }}
                    @if ($activeFilters !== [])
                        <span class="ml-1 text-xs font-normal text-muted">({{ count($activeFilters) }})</span>
                    @endif
                </summary>
                <form class="mt-4 grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4" method="GET" aria-label="{{ __('aml.filters') }}">
                <div class="sm:col-span-2">
                    <x-input-label for="q" :value="__('aml.search')" />
                    <x-text-input id="q" name="q" :value="request('q')" :placeholder="__('aml.search_placeholder')" class="mt-1 w-full" />
                </div>
                <div>
                    <x-input-label for="type" :value="__('aml.type')" />
                    <select id="type" name="type" class="ui-select mt-1 w-full">
                        <option value="">{{ __('aml.all_types') }}</option>
                        @foreach (\App\Enums\CheckType::cases() as $type)
                            <option value="{{ $type->value }}" @selected(request('type') === $type->value)>{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="verdict" :value="__('aml.verdict')" />
                    <select id="verdict" name="verdict" class="ui-select mt-1 w-full">
                        <option value="">{{ __('aml.all_verdicts') }}</option>
                        @foreach (\App\Enums\CheckVerdict::cases() as $verdict)
                            <option value="{{ $verdict->value }}" @selected(request('verdict') === $verdict->value)>{{ $verdict->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="status" :value="__('aml.status')" />
                    <select id="status" name="status" class="ui-select mt-1 w-full">
                        <option value="">{{ __('aml.all_statuses') }}</option>
                        @foreach (\App\Enums\CheckStatus::cases() as $status)
                            <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="chain" :value="__('aml.chain')" />
                    <select id="chain" name="chain" class="ui-select mt-1 w-full">
                        <option value="">{{ __('aml.any_chain') }}</option>
                        @foreach (config('goplus.chain_names', []) as $chainId => $chainName)
                            <option value="{{ $chainId }}" @selected(request('chain') === (string) $chainId)>{{ $chainName }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="coverage" :value="__('aml.coverage')" />
                    <select id="coverage" name="coverage" class="ui-select mt-1 w-full">
                        <option value="">{{ __('aml.coverage_all') }}</option>
                        <option value="complete" @selected(request('coverage') === 'complete')>{{ __('aml.coverage_complete') }}</option>
                        <option value="incomplete" @selected(request('coverage') === 'incomplete')>{{ __('aml.coverage_incomplete') }}</option>
                        <option value="unknown" @selected(request('coverage') === 'unknown')>{{ __('aml.coverage_unknown') }}</option>
                    </select>
                </div>
                <div>
                    <x-input-label for="score_min" :value="__('aml.score_min')" />
                    <x-text-input id="score_min" name="score_min" type="number" min="0" max="100" class="mt-1 w-full" :value="old('score_min', request('score_min'))" />
                    <x-input-error class="mt-1" :messages="$errors->get('score_min')" />
                </div>
                <div>
                    <x-input-label for="score_max" :value="__('aml.score_max')" />
                    <x-text-input id="score_max" name="score_max" type="number" min="0" max="100" class="mt-1 w-full" :value="old('score_max', request('score_max'))" />
                    <x-input-error class="mt-1" :messages="$errors->get('score_max')" />
                </div>
                <div>
                    <x-input-label for="from" :value="__('aml.date_from')" />
                    <x-text-input id="from" name="from" type="date" class="mt-1" :value="request('from')" />
                </div>
                <div>
                    <x-input-label for="to" :value="__('aml.date_to')" />
                    <x-text-input id="to" name="to" type="date" class="mt-1" :value="request('to')" />
                </div>
                <div class="flex gap-2 sm:col-span-2 lg:col-span-4">
                    <x-primary-button>{{ __('aml.filter') }}</x-primary-button>
                    <x-secondary-button :href="route('checks.index')">{{ __('aml.reset_filters') }}</x-secondary-button>
                    <x-secondary-button :href="route('checks.export', request()->query())">{{ __('aml.export_csv') }}</x-secondary-button>
                </div>
                </form>
            </details>

            <div class="hidden ui-panel overflow-x-auto md:block">
                <table class="ui-table">
                    <thead>
                        <tr>
                            <th>{{ __('aml.subject') }}</th>
                            <th>{{ __('aml.type') }}</th>
                            <th>{{ __('aml.status') }}</th>
                            <th>{{ __('aml.verdict') }}</th>
                            <th>{{ __('aml.score') }}</th>
                            <th>{{ __('aml.operator') }}</th>
                            <th>{{ __('aml.created') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($checks as $check)
                            <tr>
                                <td class="font-mono">
                                    <a class="ui-link" href="{{ route('checks.show', $check) }}">{{ \Illuminate\Support\Str::limit($check->subject, 36) }}</a>
                                </td>
                                <td>{{ $check->type->label() }}</td>
                                <td>{{ $check->status->label() }}</td>
                                <td><x-verdict-badge :verdict="$check->verdict" /></td>
                                <td class="font-mono text-muted tabular-nums">{{ $check->risk_score ?? '—' }}</td>
                                <td class="text-muted">{{ $check->user?->name ?? '—' }}</td>
                                <td class="text-muted whitespace-nowrap">{{ \App\Support\MskTime::format($check->created_at) ?? '—' }}</td>
                                <td>
                                    <div class="flex flex-wrap items-center gap-3">
                                        @if ($check->isCompleted())
                                            <form method="POST" action="{{ route('checks.rerun', $check) }}">
                                                @csrf
                                                <button type="submit" class="text-sm ui-link">{{ __('aml.rerun') }}</button>
                                            </form>
                                        @endif
                                        @if (auth()->user()->is_admin)
                                            <form method="POST" action="{{ route('checks.destroy', $check) }}" onsubmit="return confirm(@js(__('aml.delete_check_confirm')))">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-sm text-rose hover:underline">{{ __('aml.delete_check') }}</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-10 text-center">
                                    <p class="text-muted">{{ __('aml.no_checks') }}</p>
                                    <a href="{{ route('checks.create') }}" class="mt-3 inline-flex items-center rounded-md bg-lime px-4 py-2 text-sm font-semibold text-ink transition hover:bg-lime-hover">{{ __('aml.start_first') }}</a>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="space-y-3 md:hidden">
                @forelse ($checks as $check)
                    <article class="ui-panel space-y-3">
                        <div class="flex items-start justify-between gap-3">
                            <a class="min-w-0 break-all font-mono text-sm ui-link" href="{{ route('checks.show', $check) }}">{{ $check->subject }}</a>
                            <x-verdict-badge :verdict="$check->verdict" />
                        </div>
                        <div class="grid grid-cols-2 gap-3 text-sm">
                            <div>
                                <div class="text-xs text-muted">{{ __('aml.type') }}</div>
                                <div>{{ $check->type->label() }}</div>
                            </div>
                            <div>
                                <div class="text-xs text-muted">{{ __('aml.status') }}</div>
                                <div>{{ $check->status->label() }}</div>
                            </div>
                            <div>
                                <div class="text-xs text-muted">{{ __('aml.score') }}</div>
                                <div class="font-mono tabular-nums">{{ $check->risk_score ?? '—' }}</div>
                            </div>
                            <div>
                                <div class="text-xs text-muted">{{ __('aml.created') }}</div>
                                <div class="text-muted">{{ \App\Support\MskTime::format($check->created_at) ?? '—' }}</div>
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-4 border-t border-line pt-3">
                            @if ($check->isCompleted())
                                <form method="POST" action="{{ route('checks.rerun', $check) }}">
                                    @csrf
                                    <button type="submit" class="text-sm ui-link">{{ __('aml.rerun') }}</button>
                                </form>
                            @endif
                            @if (auth()->user()->is_admin)
                                <form method="POST" action="{{ route('checks.destroy', $check) }}" onsubmit="return confirm(@js(__('aml.delete_check_confirm')))">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-sm text-rose hover:underline">{{ __('aml.delete_check') }}</button>
                                </form>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="ui-panel py-8 text-center">
                        <p class="text-muted">{{ __('aml.no_checks') }}</p>
                        <a href="{{ route('checks.create') }}" class="mt-3 inline-flex items-center rounded-md bg-lime px-4 py-2 text-sm font-semibold text-ink transition hover:bg-lime-hover">{{ __('aml.start_first') }}</a>
                    </div>
                @endforelse
            </div>
            <div>{{ $checks->links() }}</div>
        </div>
    </div>
</x-app-layout>
