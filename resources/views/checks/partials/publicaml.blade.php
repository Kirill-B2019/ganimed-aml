{{-- | KB @CerberRus00 - Nexus Invest Team --}}
@php
    $pa = $publicAml ?? null;
    $paSources = $pa['propagated_sources'] ?? [];
    $paCounterparties = $pa['counterparties'] ?? [];
    $paSof = $pa['source_of_funds'] ?? null;
    $paAxes = $pa['axes'] ?? null;
    $paStatus = $pa['status'] ?? null;
    $paLevel = $pa['level'] ?? null;
    $levelTone = $pa['level_tone'] ?? 'none';
    $levelColor = match ($levelTone) {
        'low' => '#22c55e',
        'medium' => '#eab308',
        'high' => '#f97316',
        'critical' => '#f43f5e',
        default => null,
    };
    $statusBadge = match ($paStatus) {
        'completed' => $levelColor ?? '#22c55e',
        'not_found', 'unsupported' => '#64748b',
        'failed' => '#f43f5e',
        default => '#38bdf8',
    };
    $direct = isset($pa['direct_exposure']) ? (float) $pa['direct_exposure'] : null;
    $indirect = isset($pa['indirect_exposure']) ? (float) $pa['indirect_exposure'] : null;
    $exposureMax = max(1.0, (float) max($direct ?? 0, $indirect ?? 0));
    $paIncomplete = in_array($paStatus, ['failed', 'unsupported'], true);
    $paWaitingFor = collect($providersSummary ?? [])->firstWhere('provider', 'publicaml')['waiting_for'] ?? null;
    $paProfile = is_array($pa['entity_profile'] ?? null) ? $pa['entity_profile'] : [];
    $paDesignation = is_array($pa['designation'] ?? null) ? $pa['designation'] : null;
    $paChains = is_array($pa['propagation_chains'] ?? null) ? $pa['propagation_chains'] : [];
    $paCpBars = is_array($pa['counterparty_bars'] ?? null) ? $pa['counterparty_bars'] : [];
    $paSofSlices = is_array($pa['sof_slices'] ?? null) ? $pa['sof_slices'] : [];
    $paExposureBars = is_array($pa['exposure_bars'] ?? null) ? $pa['exposure_bars'] : [];
    $paProfileAxes = is_array($pa['radar_axes'] ?? null) ? $pa['radar_axes'] : [];
    $paAction = is_string($pa['recommended_action'] ?? null) ? $pa['recommended_action'] : null;
    $paSummary = is_array($pa['summary'] ?? null) ? array_values(array_filter($pa['summary'], 'is_string')) : [];
    $paCoverage = is_array($pa['coverage'] ?? null) ? $pa['coverage'] : [];
    $paComponents = is_array($pa['score_components'] ?? null) ? $pa['score_components'] : [];
    $paSpan = is_array($pa['activity_span'] ?? null) ? $pa['activity_span'] : [];
@endphp

@if ($pa !== null)
    @if (! empty($coverage['incomplete']) && empty($coverage['waiting']))
        <div class="border-l-[3px] border-amber bg-amber/10 px-4 py-3 text-sm leading-6 text-amber">
            {{ __('aml.publicaml.coverage_incomplete') }}
            @if (! empty($coverage['missing']))
                <span class="text-xs">({{ implode(', ', $coverage['missing']) }})</span>
            @endif
        </div>
    @endif
    <x-report-section id="publicaml-section" :title="__('aml.publicaml.title')" :hint="__('aml.publicaml.primary_hint')">
        <div class="space-y-5">
            <div class="flex flex-wrap items-center gap-3">
                <span class="inline-flex items-center rounded-md px-2.5 py-1 text-xs font-semibold"
                      style="color: {{ $statusBadge }}; background-color: {{ $statusBadge }}1f; box-shadow: inset 0 0 0 1px {{ $statusBadge }}55;">
                    {{ $pa['status_label'] }}
                </span>
                @if ($paLevel)
                    <span class="inline-flex items-center rounded-md px-2.5 py-1 text-xs font-semibold"
                          title="{{ __('aml.publicaml.level_scale_note') }}"
                          @if ($levelColor) style="color: {{ $levelColor }}; background-color: {{ $levelColor }}1f; box-shadow: inset 0 0 0 1px {{ $levelColor }}55;" @endif>
                        {{ __('aml.publicaml.level_'.$levelTone) }}
                    </span>
                @endif
                @if ($pa['score'] !== null)
                    <span class="text-sm text-mist">{{ __('aml.publicaml.score') }}: <span class="font-mono font-semibold">{{ $pa['score'] }}</span><span class="text-xs text-muted"> / 100</span></span>
                @endif
                @if ($pa['checked_at'])
                    <span class="text-xs text-muted">{{ __('aml.publicaml.checked_at') }}: {{ $pa['checked_at'] }}</span>
                @endif
                @if ($paAction)
                    <span class="inline-flex items-center rounded-md bg-elevated px-2.5 py-1 text-xs font-medium text-mist">
                        {{ __('aml.publicaml.action_'.$paAction) }}
                    </span>
                @endif
            </div>
            @if ($paLevel)
                <p class="-mt-2 text-[11px] leading-4 text-muted">{{ __('aml.publicaml.level_scale_note') }}</p>
            @endif
            @if (in_array($paStatus, ['pending', 'processing'], true))
                <p class="-mt-1 text-xs text-sky">
                    {{ __('aml.publicaml.status_'.($paStatus === 'pending' ? 'pending' : 'processing').'_hint', [
                        'time' => $paWaitingFor ?? __('aml.publicaml.waiting_time_unknown'),
                    ]) }}
                </p>
            @endif

            <details class="rounded-lg border border-line bg-elevated/30 px-4 py-2.5 text-xs">
                <summary class="cursor-pointer font-medium text-muted">{{ __('aml.publicaml.legend_title') }}</summary>
                <ul class="mt-2 space-y-1.5 text-muted">
                    <li><span class="text-mist">{{ __('aml.publicaml.legend_score') }}</span> {{ __('aml.publicaml.legend_score_desc') }}</li>
                    <li><span class="text-mist">{{ __('aml.publicaml.legend_exposure') }}</span> {{ __('aml.publicaml.legend_exposure_desc') }}</li>
                    <li><span class="text-mist">{{ __('aml.publicaml.legend_chains') }}</span> {{ __('aml.publicaml.legend_chains_desc') }}</li>
                    <li><span class="text-mist">{{ __('aml.publicaml.legend_counterparties') }}</span> {{ __('aml.publicaml.legend_counterparties_desc') }}</li>
                    <li><span class="text-mist">{{ __('aml.publicaml.legend_sof') }}</span> {{ __('aml.publicaml.legend_sof_desc') }}</li>
                    <li><span class="text-mist">{{ __('aml.publicaml.legend_coverage') }}</span> {{ __('aml.publicaml.legend_coverage_desc') }}</li>
                </ul>
            </details>

            @if ($paSummary !== [])
                <div class="rounded-lg border border-line bg-elevated/40 px-4 py-3">
                    <div class="mb-1.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">{{ __('aml.publicaml.summary_title') }}</div>
                    <div class="space-y-1 text-sm leading-6 text-mist">
                        @foreach ($paSummary as $sentence)
                            <p>{{ $sentence }}</p>
                        @endforeach
                    </div>
                </div>
            @endif

            @php
                $paCoverageChips = [];
                if (($paCoverage['scored'] ?? null) !== null) {
                    $paCoverageChips[] = __('aml.publicaml.cov_scored_'.($paCoverage['scored'] ? 'yes' : 'no'));
                }
                if (($paCoverage['sof_complete'] ?? null) !== null) {
                    $paCoverageChips[] = __('aml.publicaml.cov_sof_'.($paCoverage['sof_complete'] ? 'full' : 'partial'));
                }
                if (($paCoverage['counterparties_returned'] ?? null) !== null) {
                    $paCoverageChips[] = __('aml.publicaml.cov_counterparties', [
                        'returned' => $paCoverage['counterparties_returned'],
                        'total' => $paCoverage['counterparties_total'] ?? $paCoverage['counterparties_returned'],
                    ]);
                }
            @endphp
            @if ($paCoverageChips !== [])
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($paCoverageChips as $chip)
                        <span class="inline-flex items-center rounded bg-elevated px-2 py-0.5 text-[11px] text-muted">{{ $chip }}</span>
                    @endforeach
                </div>
            @endif

            @if (($pa['activity_first'] ?? null) || ($pa['activity_last'] ?? null) || ($pa['risk_contact'] ?? null))
                <div class="flex flex-wrap gap-x-5 gap-y-1 text-xs text-muted">
                    @if ($pa['activity_first'] || $pa['activity_last'])
                        <span>{{ __('aml.publicaml.activity') }}: {{ $pa['activity_first'] ?? '—' }} → {{ $pa['activity_last'] ?? '—' }}</span>
                    @endif
                    @if ($pa['risk_contact_card'] ?? null)
                        @php $paRc = $pa['risk_contact_card']; @endphp
                        <div class="w-full">
                            <span class="text-muted">{{ __('aml.publicaml.risk_contact') }}:</span>
                            <span class="ml-1 inline-flex flex-wrap items-center gap-x-2 gap-y-1">
                                @if ($paRc['category'])
                                    <span class="rounded bg-elevated px-1.5 py-0.5 text-[11px]">{{ $paRc['category'] }}</span>
                                @endif
                                @if ($paRc['direction'])
                                    <span class="text-[11px] text-muted">{{ __('aml.publicaml.direction_'.$paRc['direction']) !== 'aml.publicaml.direction_'.$paRc['direction'] ? __('aml.publicaml.direction_'.$paRc['direction']) : $paRc['direction'] }}</span>
                                @endif
                                @if ($paRc['hops'] !== null)
                                    <span class="font-mono text-[11px] text-muted">{{ __('aml.publicaml.rc_hops', ['hops' => $paRc['hops']]) }}</span>
                                @endif
                                @if ($paRc['counterparty'])
                                    <span class="font-mono text-[11px] text-mist">{{ \Illuminate\Support\Str::limit($paRc['counterparty'], 12, '') }}{{ $paRc['counterparty_label'] ? ' ('.$paRc['counterparty_label'].')' : '' }}</span>
                                @endif
                                @if ($paRc['first_counterparty'] && $paRc['first_counterparty'] !== $paRc['counterparty'])
                                    <span class="text-[11px] text-muted">{{ __('aml.publicaml.rc_first') }}: <span class="font-mono">{{ \Illuminate\Support\Str::limit($paRc['first_counterparty'], 12, '') }}</span>@if ($paRc['first_label']) ({{ $paRc['first_label'] }})@endif @if ($paRc['first_hops'] !== null)· {{ $paRc['first_hops'] }} {{ __('aml.publicaml.hops_unit') }}@endif</span>
                                @endif
                                @if ($paRc['first_at'] || $paRc['last_at'])
                                    <span class="text-[11px] text-muted">{{ $paRc['first_at'] ?? '—' }} → {{ $paRc['last_at'] ?? '—' }}</span>
                                @endif
                                @if ($paRc['neighbours'] !== null)
                                    <span class="text-[11px] text-muted">{{ __('aml.publicaml.rc_neighbours', ['count' => $paRc['neighbours']]) }}</span>
                                @endif
                            </span>
                        </div>
                    @elseif ($pa['risk_contact'] && ! is_array($pa['risk_contact']))
                        <span>{{ __('aml.publicaml.risk_contact') }}: {{ $pa['risk_contact'] }}</span>
                    @endif
                </div>
                @php
                    $paStart = $paSpan['start'] ?? null;
                    $paEnd = $paSpan['end'] ?? null;
                    $paChecked = $paSpan['checked'] ?? null;
                    $paShowTimeline = is_int($paStart) && is_int($paEnd) && $paEnd > $paStart && is_int($paChecked);
                    $paSpanRange = $paEnd - $paStart;
                    $paStartPct = $paShowTimeline ? max(0, min(100, (int) round(100 * max(0, min($paChecked, $paEnd) - $paStart) / $paSpanRange))) : 0;
                @endphp
                @if ($paShowTimeline)
                    <div>
                        <div class="relative h-1.5 rounded-full bg-elevated">
                            <div class="absolute inset-y-0 left-0 rounded-full bg-sky/50" style="width: {{ $paStartPct }}%"></div>
                            <div class="absolute top-1/2 h-3 w-3 -translate-y-1/2 rounded-full border-2 border-surface bg-amber" style="left: {{ $paStartPct }}%"></div>
                        </div>
                        <div class="mt-1 flex justify-between text-[10px] text-muted">
                            <span>{{ $pa['activity_first'] }}</span>
                            <span>{{ __('aml.publicaml.timeline_checked') }}: {{ $pa['checked_at'] ?? '' }}</span>
                            <span>{{ $pa['activity_last'] }}</span>
                        </div>
                    </div>
                @endif
            @endif

            @if ($paIncomplete)
                <div class="border-l-[3px] border-amber bg-amber/10 px-4 py-3 text-sm leading-6 text-amber">
                    {{ __('aml.publicaml.incomplete_note') }}
                    @if ($pa['error'])
                        <div class="mt-1 text-xs">{{ $pa['error'] }}</div>
                    @endif
                </div>
            @endif

            @if ($paStatus === 'not_found')
                <p class="text-sm text-muted">{{ __('aml.publicaml.not_found_note') }}</p>
            @endif

            @if ($paStatus === 'completed')
                @if ($pa['label'])
                    <div class="text-sm">
                        <span class="text-muted">{{ __('aml.publicaml.entity_label') }}:</span>
                        <span class="ml-2 font-medium text-mist">{{ $pa['label'] }}</span>
                        @if ($pa['sanction_direct'])
                            <span class="ml-2 inline-flex items-center rounded bg-rose/15 px-2 py-0.5 text-xs font-semibold text-rose">{{ __('aml.publicaml.sanction_direct') }}</span>
                        @endif
                    </div>
                @endif

                @if ($paDesignation || array_filter($paProfile))
                    <div class="grid gap-3 rounded-lg border border-line bg-elevated/40 p-4 sm:grid-cols-2">
                        @if ($paDesignation)
                            <div class="sm:col-span-2">
                                <div class="mb-1 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">{{ __('aml.publicaml.designation_title') }}</div>
                                <div class="text-sm text-mist">
                                    @if ($paDesignation['entity_name'] ?? null){{ $paDesignation['entity_name'] }}@endif
                                    @if ($paDesignation['list'] ?? null)<span class="text-muted"> · {{ $paDesignation['list'] }}</span>@endif
                                    @if ($paDesignation['authority'] ?? null)<span class="text-muted"> · {{ $paDesignation['authority'] }}</span>@endif
                                    @if ($paDesignation['jurisdiction'] ?? null)<span class="text-muted"> · {{ $paDesignation['jurisdiction'] }}</span>@endif
                                    @if ($paDesignation['reference_url'] ?? null)
                                        <a href="{{ $paDesignation['reference_url'] }}" target="_blank" rel="noopener" class="ml-1 text-sky underline">{{ __('aml.publicaml.designation_ref') }}</a>
                                    @endif
                                </div>
                            </div>
                        @endif
                        @foreach ($paProfile as $axisName => $category)
                            @if ($category)
                                <div class="text-sm">
                                    <span class="text-muted">{{ __('aml.publicaml.axis_'.$axisName) !== 'aml.publicaml.axis_'.$axisName ? __('aml.publicaml.axis_'.$axisName) : $axisName }}:</span>
                                    <span class="ml-1 font-medium text-mist">{{ $category }}</span>
                                </div>
                            @endif
                        @endforeach
                    </div>
                @endif

                @if ($direct !== null || $indirect !== null)
                    <div>
                        <div class="mb-1 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">{{ __('aml.publicaml.exposure') }}</div>
                        <p class="mb-2 text-[11px] leading-4 text-muted">{{ __('aml.publicaml.hint_exposure') }}</p>
                        <div class="space-y-2">
                            @if ($direct !== null)
                                <div>
                                    <x-report-hbar
                                        :label="__('aml.publicaml.direct_exposure')"
                                        :value="$direct"
                                        :max="$exposureMax"
                                        :tone="$direct > 0 ? 'danger' : 'success'"
                                    />
                                    <p class="mt-0.5 text-[11px] leading-4 text-muted">{{ __('aml.publicaml.exposure_direct_desc') }}</p>
                                </div>
                            @endif
                            @if ($indirect !== null)
                                <div>
                                    <x-report-hbar
                                        :label="__('aml.publicaml.indirect_exposure')"
                                        :value="$indirect"
                                        :max="$exposureMax"
                                        :tone="$indirect > 0 ? 'warning' : 'success'"
                                    />
                                    <p class="mt-0.5 text-[11px] leading-4 text-muted">{{ __('aml.publicaml.exposure_indirect_desc') }}</p>
                                </div>
                            @endif
                        </div>
                        @if ($direct !== null && $indirect !== null && (float) $direct <= 0 && (float) $indirect > 0)
                            <p class="mt-2 rounded-md bg-elevated/60 px-3 py-2 text-xs leading-5 text-mist">{{ __('aml.publicaml.exposure_indirect_only') }}</p>
                        @endif
                        @if ($pa['exposure_direction'])
                            @php $paDir = (string) $pa['exposure_direction']; @endphp
                            <p class="mt-2 text-xs text-muted">
                                {{ __('aml.publicaml.direction') }}: {{ __('aml.publicaml.direction_'.$paDir) !== 'aml.publicaml.direction_'.$paDir ? __('aml.publicaml.direction_'.$paDir) : $paDir }}
                                @if (__('aml.publicaml.direction_'.$paDir.'_desc') !== 'aml.publicaml.direction_'.$paDir.'_desc')
                                    — {{ __('aml.publicaml.direction_'.$paDir.'_desc') }}
                                @endif
                            </p>
                        @endif
                        @if ($paExposureBars !== [])
                            <div class="mt-3 space-y-1.5">
                                @foreach ($paExposureBars as $bar)
                                    <x-report-hbar
                                        :label="__('aml.publicaml.exposure_'.$bar['key'])"
                                        :value="$bar['value']"
                                        :max="$bar['scale_max']"
                                        :tone="$bar['tone']"
                                    />
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif

                @if ($paComponents !== [])
                    <div>
                        <div class="mb-2 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">{{ __('aml.publicaml.components_title') }}</div>
                        <div class="flex flex-wrap items-center gap-1.5 text-xs">
                            @foreach ($paComponents as $comp)
                                <span class="inline-flex items-center gap-1.5 rounded-md bg-elevated px-2 py-1 {{ $comp['tone'] === 'danger' ? 'text-rose' : ($comp['tone'] === 'warning' ? 'text-amber' : 'text-mist') }}">
                                    <span class="text-muted">{{ $comp['label'] }}:</span>
                                    <span class="font-mono font-semibold">{{ $comp['value'] }}</span>
                                </span>
                            @endforeach
                        </div>
                    </div>
                @endif

                @php $paHotProfile = array_filter($paProfileAxes, fn ($a) => ($a['value'] ?? 0) > 0); @endphp
                @if ($paHotProfile !== [])
                    <div>
                        <div class="mb-1 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">{{ __('aml.publicaml.radar_title') }}</div>
                        <p class="mb-2 text-[11px] leading-4 text-muted">{{ __('aml.publicaml.hint_radar') }}</p>
                        <div class="space-y-1.5">
                            @foreach ($paProfileAxes as $axis)
                                <x-report-hbar
                                    :label="__('aml.radar.'.$axis['key'])"
                                    :value="$axis['value']"
                                    :max="100"
                                    :tone="$axis['value'] > 50 ? 'danger' : ($axis['value'] > 0 ? 'warning' : 'success')"
                                />
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($paAxes !== null && $paAxes !== [])
                    <div>
                        <div class="mb-1 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">{{ __('aml.publicaml.axes_title') }}</div>
                        <p class="mb-2 text-[11px] leading-4 text-muted">{{ __('aml.publicaml.hint_axes') }}</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($paAxes as $axisName => $axis)
                                @if (! is_array($axis))
                                    @continue
                                @endif
                                @php $cat = $axis['category'] ?? null; @endphp
                                @if ($cat)
                                    <span class="inline-flex items-center gap-1 rounded-md bg-elevated px-2.5 py-1 text-xs text-mist">
                                        <span class="text-muted">{{ __('aml.publicaml.axis_'.$axisName) !== 'aml.publicaml.axis_'.$axisName ? __('aml.publicaml.axis_'.$axisName) : $axisName }}:</span>
                                        {{ $cat }}
                                        @if (! empty($axis['source']))
                                            <span class="text-muted">· {{ $axis['source'] }}</span>
                                        @endif
                                    </span>
                                @endif
                            @endforeach
                        </div>
                        @if (! empty($pa['issuer_freeze']))
                            <p class="mt-2 text-xs text-amber">{{ __('aml.publicaml.issuer_freeze_note') }}</p>
                        @endif
                    </div>
                @endif

                @if ($paSources !== [])
                    <div>
                        <div class="mb-1 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">{{ __('aml.publicaml.propagated_sources') }}</div>
                        <p class="mb-2 text-[11px] leading-4 text-muted">{{ __('aml.publicaml.hint_sources') }}</p>
                        @if ($paChains !== [])
                            <div class="mt-3 space-y-2">
                                @foreach ($paChains as $chain)
                                    @php
                                        $chainCat = (string) ($chain['category'] ?? '');
                                        $chainCatKey = 'aml.publicaml.cat_'.str_replace('-', '_', $chainCat);
                                        $chainDirKey = match ($chain['direction'] ?? null) {
                                            'inbound' => 'direction_inbound',
                                            'outbound' => 'direction_outbound',
                                            'both' => 'direction_both',
                                            default => null,
                                        };
                                        $chainFlowKey = match ($chain['direction'] ?? null) {
                                            'inbound' => 'chain_flow_in',
                                            'outbound' => 'chain_flow_out',
                                            default => 'chain_flow_unknown',
                                        };
                                        $chainRegistry = (string) ($chain['source'] ?? '');
                                        $chainRegistryLabel = $chainRegistry === '' ? null : (\Illuminate\Support\Str::contains($chainRegistry, ':')
                                            ? \Illuminate\Support\Str::upper(\Illuminate\Support\Str::before($chainRegistry, ':')).' · '.\Illuminate\Support\Str::headline(\Illuminate\Support\Str::after($chainRegistry, ':'))
                                            : \Illuminate\Support\Str::headline($chainRegistry));
                                        $chainFlowParams = array_filter([
                                            'hops' => $chain['hops'] ?? '—',
                                            'amount' => isset($chain['value_usd']) && $chain['value_usd'] > 0 ? ' (≈ $'.number_format($chain['value_usd'], 0).')' : '',
                                        ]);
                                    @endphp
                                    <div class="rounded-md bg-elevated/60 px-3 py-2 text-xs">
                                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                            <span class="font-medium text-mist">{{ __($chainCatKey) !== $chainCatKey ? __($chainCatKey) : ($chainCat !== '' ? $chainCat : '—') }}</span>
                                            @if ($chainRegistryLabel)
                                                <span class="text-muted">· {{ $chainRegistryLabel }}</span>
                                            @endif
                                            @if ($chainDirKey)
                                                <span class="rounded bg-line px-1.5 py-0.5 text-[10px] text-muted">{{ __('aml.publicaml.'.$chainDirKey) }}</span>
                                            @endif
                                            <span class="ml-auto flex items-center gap-1">
                                                @if ($chain['severity'] !== null && $chain['severity'] >= 90)
                                                    <span class="rounded bg-rose/15 px-1.5 py-0.5 font-mono text-[10px] text-rose" title="{{ __('aml.publicaml.col_severity') }}">sev {{ $chain['severity'] }}</span>
                                                @endif
                                                @if ($chain['hops'] !== null)
                                                    <span class="rounded bg-line px-1.5 py-0.5 font-mono text-[10px] text-muted" title="{{ __('aml.publicaml.hops_tooltip') }}">{{ $chain['hops'] }} {{ __('aml.publicaml.hops_unit') }}</span>
                                                @endif
                                                @if ($chain['score'] !== null)
                                                    <span class="rounded bg-line px-1.5 py-0.5 font-mono text-[10px] text-muted" title="{{ __('aml.publicaml.col_score') }}">score {{ $chain['score'] }}</span>
                                                @endif
                                                @if ($chain['value_usd'] !== null && $chain['value_usd'] > 0)
                                                    <span class="rounded bg-line px-1.5 py-0.5 font-mono text-[10px] text-muted" title="{{ __('aml.publicaml.col_value_usd') }}">${{ number_format($chain['value_usd'], 0) }}</span>
                                                @endif
                                            </span>
                                        </div>
                                        <div class="mt-1.5 flex flex-wrap items-center gap-x-1.5 gap-y-1">
                                            @foreach ($chain['nodes'] as $i => $node)
                                                @if ($i > 0)<span class="text-muted">→</span>@endif
                                                <span class="inline-flex flex-wrap items-center gap-1">
                                                    <span class="text-mist">{{ $node['display'] }}</span>
                                                    @if ($node['address'])
                                                        @php $nodeExplorer = \App\Support\TronAddress::explorerUrl((string) $node['address']); @endphp
                                                        <a href="{{ route('checks.create', ['tab' => 'address', 'address' => $node['address'], 'chain_id' => $check->chain_id ?? null]) }}"
                                                           class="text-sky hover:underline"
                                                           title="{{ $node['address'] }} — {{ __('aml.publicaml.check_counterparty') }}">↗</a>
                                                        @if ($nodeExplorer)
                                                            <a href="{{ $nodeExplorer }}" target="_blank" rel="noopener"
                                                               class="inline-flex items-center text-muted hover:text-sky"
                                                               title="{{ $node['address'] }} — {{ __('aml.publicaml.open_explorer') }}">
                                                                <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                                                            </a>
                                                        @endif
                                                    @endif
                                                </span>
                                            @endforeach
                                            <span class="text-muted">→</span>
                                            <span class="font-mono text-[11px] text-muted" title="{{ $check->subject }}">{{ \Illuminate\Support\Str::limit($check->subject ?? '', 12, '…') }}</span>
                                        </div>
                                        <p class="mt-1 text-[11px] leading-4 text-muted">
                                            {{ __('aml.publicaml.'.$chainFlowKey, $chainFlowParams) }}
                                        </p>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                        <details class="mt-3">
                            <summary class="cursor-pointer text-[11px] text-muted hover:text-mist">{{ __('aml.publicaml.sources_details') }}</summary>
                            <div class="mt-2 overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead>
                                        <tr class="text-left text-xs text-muted">
                                            <th class="pb-2 pr-4 font-medium">{{ __('aml.publicaml.col_category') }}</th>
                                            <th class="pb-2 pr-4 font-medium">{{ __('aml.publicaml.col_source') }}</th>
                                            <th class="pb-2 pr-4 font-medium">{{ __('aml.publicaml.col_label') }}</th>
                                            <th class="pb-2 pr-4 font-medium text-right">{{ __('aml.publicaml.col_hops') }}</th>
                                            <th class="pb-2 pr-4 font-medium text-right">{{ __('aml.publicaml.col_score') }}</th>
                                            <th class="pb-2 font-medium">{{ __('aml.publicaml.col_direction') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach (array_slice($paSources, 0, 10) as $src)
                                            <tr class="border-t border-line">
                                                <td class="py-2 pr-4 text-mist">{{ $src['category'] ?? '—' }}</td>
                                                <td class="py-2 pr-4 font-mono text-[11px] text-muted">{{ $src['source'] ?? '—' }}</td>
                                                <td class="py-2 pr-4 text-mist">{{ $src['src_label'] ?? $src['via_label'] ?? '—' }}</td>
                                                <td class="py-2 pr-4 text-right font-mono">{{ $src['hops'] ?? '—' }}</td>
                                                <td class="py-2 pr-4 text-right font-mono">{{ isset($src['score']) ? $src['score'] : '—' }}</td>
                                                <td class="py-2 text-muted">{{ $src['direction'] ?? '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    </div>
                @endif

                @if ($paCounterparties !== [])
                    <div>
                        <div class="mb-1 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">
                            {{ __('aml.publicaml.counterparties') }}
                            @if (($pa['counterparties_total'] ?? null) !== null && $pa['counterparties_total'] > count($paCounterparties))
                                {{ __('aml.publicaml.counterparties_shown', ['shown' => count($paCounterparties), 'total' => $pa['counterparties_total']]) }}
                            @else
                                ({{ count($paCounterparties) }})
                            @endif
                            @if (! empty($pa['counterparties_meta']['window_capped']))
                                <span class="ml-2 text-[10px] font-normal normal-case tracking-normal text-muted">· {{ __('aml.publicaml.counterparties_capped') }}</span>
                            @endif
                        </div>
                        <p class="mb-2 text-[11px] leading-4 text-muted">{{ __('aml.publicaml.hint_counterparties') }}</p>
                        @if ($paCpBars !== [])
                            <div class="mb-3 space-y-1.5">
                                @foreach ($paCpBars as $bar)
                                    @php
                                        $cpBarLabel = (string) $bar['label'];
                                        $cpBarIsAddr = ! str_contains($cpBarLabel, ' ') && strlen($cpBarLabel) > 20;
                                    @endphp
                                    <x-report-hbar
                                        :label="$cpBarIsAddr ? \Illuminate\Support\Str::limit($cpBarLabel, 14, '…') : $cpBarLabel"
                                        :value="$bar['pct']"
                                        :max="100"
                                        :tone="$bar['sanctioned'] ? 'danger' : 'info'"
                                        :hint="'$'.number_format($bar['value'], 0)"
                                        :title="$cpBarLabel"
                                    />
                                @endforeach
                            </div>
                        @endif
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead>
                                    <tr class="text-left text-xs text-muted">
                                        <th class="pb-2 pr-4 font-medium">{{ __('aml.publicaml.col_address') }}</th>
                                        <th class="pb-2 pr-4 font-medium">{{ __('aml.publicaml.col_label') }}</th>
                                        <th class="pb-2 pr-4 font-medium">{{ __('aml.publicaml.col_category') }}</th>
                                        <th class="pb-2 pr-4 font-medium text-right">{{ __('aml.publicaml.col_sent_usd') }}</th>
                                        <th class="pb-2 pr-4 font-medium text-right">{{ __('aml.publicaml.col_received_usd') }}</th>
                                        <th class="pb-2 font-medium text-right">{{ __('aml.publicaml.col_tx') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach (array_slice($paCounterparties, 0, 10) as $cp)
                                        <tr class="border-t border-line {{ ! empty($cp['sanctioned']) ? 'bg-rose/10' : '' }}">
                                            <td class="py-2 pr-4 font-mono text-[11px] text-muted break-all">
                                                {{ \Illuminate\Support\Str::limit((string) ($cp['address'] ?? ''), 14, '') }}
                                                @if (! empty($cp['address']))
                                                    @php $cpExplorer = \App\Support\TronAddress::explorerUrl((string) $cp['address']); @endphp
                                                    <a href="{{ route('checks.create', ['tab' => 'address', 'address' => $cp['address'], 'chain_id' => $check->chain_id ?? null]) }}"
                                                       class="ml-1 inline-block align-middle text-sky hover:underline"
                                                       title="{{ __('aml.publicaml.check_counterparty') }}">↗</a>
                                                    @if ($cpExplorer)
                                                        <a href="{{ $cpExplorer }}" target="_blank" rel="noopener"
                                                           class="ml-0.5 inline-flex items-center align-middle text-muted hover:text-sky"
                                                           title="{{ __('aml.publicaml.open_explorer') }}">
                                                            <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                                                        </a>
                                                    @endif
                                                @endif
                                            </td>
                                            <td class="py-2 pr-4 text-mist">{{ $cp['label'] ?? '—' }}{{ ! empty($cp['brand']) ? ' ('.$cp['brand'].')' : '' }}</td>
                                            <td class="py-2 pr-4 text-muted">{{ $cp['category'] ?? '—' }}</td>
                                            <td class="py-2 pr-4 text-right font-mono">{{ isset($cp['sent_usd']) ? '$'.number_format((float) $cp['sent_usd'], 0) : '—' }}</td>
                                            <td class="py-2 pr-4 text-right font-mono">{{ isset($cp['received_usd']) ? '$'.number_format((float) $cp['received_usd'], 0) : '—' }}</td>
                                            <td class="py-2 text-right font-mono">{{ $cp['tx_count'] ?? '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                @if ($paSof !== null)
                    <div>
                        <div class="mb-2 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">{{ __('aml.publicaml.source_of_funds') }}</div>
                        <div class="flex flex-wrap items-center gap-2 text-sm">
                            @if ($paSof['risk_summary'] ?? null)
                                <span class="text-muted">{{ __('aml.publicaml.sof_risk') }}:</span>
                                <span class="font-medium {{ in_array(strtolower((string) $paSof['risk_summary']), ['high', 'critical'], true) ? 'text-amber' : 'text-mist' }}">{{ strtoupper((string) $paSof['risk_summary']) }}</span>
                            @endif
                            @if (($paSof['inflow_risk'] ?? null) && $paSof['inflow_risk'] !== $paSof['risk_summary'])
                                <span class="text-muted">· {{ __('aml.publicaml.sof_inflow') }}: {{ strtoupper((string) $paSof['inflow_risk']) }}</span>
                            @endif
                            @if (! ($paSof['coverage_complete'] ?? false))
                                <span class="text-xs text-muted">({{ __('aml.publicaml.sof_partial') }})</span>
                            @endif
                        </div>
                        @if ($paSofSlices !== [])
                            @php
                                $paDonutStops = [];
                                $paAcc = 0;
                                foreach ($paSofSlices as $slice) {
                                    $paDonutStops[] = ($slice['color'] ?? '#38bdf8').' '.($paAcc).'% '.($paAcc + $slice['pct']).'%';
                                    $paAcc += $slice['pct'];
                                }
                                $paDonutBg = implode(', ', $paDonutStops);
                            @endphp
                            <div class="mt-3 flex flex-wrap items-center gap-4">
                                <div class="h-24 w-24 rounded-full" style="background: conic-gradient({{ $paDonutBg }});">
                                    <div class="m-[22%] flex h-[56%] w-[56%] items-center justify-center rounded-full bg-elevated text-[10px] font-semibold text-mist">{{ __('aml.publicaml.sof_donut') }}</div>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($paSofSlices as $slice)
                                        <span class="inline-flex items-center gap-1.5 rounded-md bg-elevated px-2 py-1 text-xs {{ $slice['sanctioned'] ? 'text-rose' : 'text-mist' }}">
                                            <span class="inline-block h-2 w-2 rounded-full" style="background: {{ $slice['color'] ?? '#38bdf8' }};"></span>
                                            {{ $slice['label'] }} · {{ $slice['pct'] }}%
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                        @elseif (! empty($paSof['top_sources']))
                            <div class="mt-2 flex flex-wrap gap-2">
                                @foreach ($paSof['top_sources'] as $ts)
                                    <span class="inline-flex items-center gap-1 rounded-md bg-elevated px-2 py-1 text-xs {{ ! empty($ts['sanctioned']) ? 'text-rose' : 'text-mist' }}">
                                        {{ $ts['label'] ?? $ts['category'] ?? '—' }}
                                        @if (isset($ts['percentage']))
                                            <span class="text-muted">· {{ $ts['percentage'] }}%</span>
                                        @endif
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif

                @if ($pa['tainted_funding'])
                    <div class="border-l-[3px] border-amber bg-amber/10 px-4 py-3 text-sm text-amber">
                        {{ __('aml.publicaml.tainted_funding_note') }}
                    </div>
                @endif
            @endif

            @if (! empty($pa['aggregation']['signals']))
                <details class="border-t border-line pt-3">
                    <summary class="cursor-pointer text-xs font-medium text-muted">{{ __('aml.publicaml.aggregation_title') }}</summary>
                    <pre class="mt-2 overflow-x-auto rounded bg-elevated p-3 text-[11px] text-muted">{{ json_encode($pa['aggregation']['signals'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                </details>
            @endif
        </div>
    </x-report-section>
@endif
