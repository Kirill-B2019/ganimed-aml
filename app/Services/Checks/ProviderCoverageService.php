<?php

// | KB @CerberRus00 - Nexus Invest Team

namespace App\Services\Checks;

use App\Enums\CheckType;
use App\Models\Check;
use App\Models\CheckProviderResult;
use App\Support\MskTime;
use Illuminate\Database\Eloquent\Builder;

class ProviderCoverageService
{
    /**
     * @return list<string>
     */
    public function expectedProviders(Check $check): array
    {
        if (! $check->type->isWallet()) {
            return [];
        }

        $chain = (string) $check->chain_id;
        $expected = [];
        $publicChains = config('publicaml.chains', []);
        if (config('publicaml.enabled', true) && is_array($publicChains) && isset($publicChains[$chain])) {
            $expected[] = CheckProviderResult::PROVIDER_PUBLICAML;
        }

        $goplusChains = config('goplus.chains', []);
        $unsupported = (array) config('goplus.unsupported_chains', []);
        if (is_array($goplusChains) && array_key_exists($chain, $goplusChains) && ! in_array($chain, $unsupported, true)) {
            $expected[] = CheckProviderResult::PROVIDER_GOPLUS;
        }

        if ($chain === 'tron') {
            $expected[] = CheckProviderResult::PROVIDER_TRONGRID;
        }

        return $expected;
    }

    /**
     * @param  array<string, mixed>  $onchain
     * @return array{incomplete: bool, waiting: bool, unknown: bool, expected: list<string>, missing: list<string>, answered: int, total: int}
     */
    public function summary(Check $check, array $onchain): array
    {
        $expected = $this->expectedProviders($check);
        $results = $check->providerResults->keyBy('provider');
        $answered = 0;
        $waiting = false;
        $missing = [];

        foreach ($expected as $provider) {
            $status = $provider === CheckProviderResult::PROVIDER_TRONGRID
                ? $this->onchainStatus($onchain)
                : $results->get($provider)?->status;

            if (in_array($status, [CheckProviderResult::STATUS_COMPLETED, CheckProviderResult::STATUS_NOT_FOUND], true)) {
                $answered++;

                continue;
            }

            $waiting = $waiting || in_array($status, [
                CheckProviderResult::STATUS_PENDING,
                CheckProviderResult::STATUS_PROCESSING,
            ], true);
            $missing[] = __('aml.publicaml.provider_'.$provider);
        }

        return [
            'incomplete' => $expected !== [] && $answered < count($expected),
            'waiting' => $waiting,
            'unknown' => $expected === [],
            'expected' => $expected,
            'missing' => $missing,
            'answered' => $answered,
            'total' => count($expected),
        ];
    }

    /**
     * @param  array<string, mixed>  $onchain
     * @return list<array<string, mixed>>
     */
    public function providersSummary(Check $check, array $onchain): array
    {
        $summary = $check->providerResults()
            ->orderBy('provider')
            ->get()
            ->map(fn (CheckProviderResult $result) => [
                'provider' => $result->provider,
                'status' => $result->status,
                'verdict' => $result->verdict,
                'risk_score' => $result->risk_score,
                'risk_level' => $result->risk_level,
                'checked_at' => $result->checked_at ? MskTime::format($result->checked_at) : null,
                'waiting_for' => in_array($result->status, [
                    CheckProviderResult::STATUS_PENDING,
                    CheckProviderResult::STATUS_PROCESSING,
                ], true) && $result->created_at
                    ? $result->created_at->locale(app()->getLocale())->diffForHumans()
                    : null,
                'waiting_since' => in_array($result->status, [
                    CheckProviderResult::STATUS_PENDING,
                    CheckProviderResult::STATUS_PROCESSING,
                ], true) && $result->created_at
                    ? $result->created_at->timestamp
                    : null,
                'error' => $result->error,
            ])
            ->values()
            ->all();

        if (in_array(CheckProviderResult::PROVIDER_TRONGRID, $this->expectedProviders($check), true)) {
            $summary[] = [
                'provider' => CheckProviderResult::PROVIDER_TRONGRID,
                'status' => $this->onchainStatus($onchain),
                'verdict' => null,
                'risk_score' => null,
                'risk_level' => null,
                'checked_at' => isset($onchain['fetched_at'])
                    ? MskTime::format((string) $onchain['fetched_at'])
                    : null,
                'waiting_for' => null,
                'waiting_since' => null,
                'error' => $onchain['error'] ?? null,
            ];
        }

        return $summary;
    }

    /**
     * Apply the same expected-provider definition used by the report.
     *
     * @param  Builder<Check>  $query
     * @return Builder<Check>
     */
    public function filter(Builder $query, string $filter): Builder
    {
        $groups = $this->expectedProviderGroups();
        $walletTypes = [CheckType::Address->value, CheckType::Scan->value];

        if ($filter === 'unknown') {
            $query->whereIn('type', $walletTypes);

            return $groups === []
                ? $query
                : $query->where(function (Builder $query) use ($groups) {
                    $query->whereNull('chain_id')
                        ->orWhereNotIn('chain_id', array_keys($groups));
                });
        }

        $query->whereIn('type', $walletTypes);

        if ($groups === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $query) use ($groups, $filter) {
            foreach ($groups as $chain => $providers) {
                $query->orWhere(function (Builder $chainQuery) use ($chain, $providers, $filter) {
                    $chainQuery->where('chain_id', $chain);
                    if ($filter === 'complete') {
                        foreach ($providers as $provider) {
                            $this->requireSuccessfulProvider($chainQuery, $provider);
                        }

                        return;
                    }

                    $chainQuery->where(function (Builder $missingQuery) use ($providers) {
                        foreach ($providers as $provider) {
                            $missingQuery->orWhere(function (Builder $providerQuery) use ($provider) {
                                $this->requireMissingProvider($providerQuery, $provider);
                            });
                        }
                    });
                });
            }
        });
    }

    /**
     * @param  array<string, mixed>  $onchain
     */
    private function onchainStatus(array $onchain): string
    {
        if (! empty($onchain['error'])) {
            return CheckProviderResult::STATUS_FAILED;
        }
        if (! empty($onchain['skipped'])) {
            return CheckProviderResult::STATUS_UNSUPPORTED;
        }
        if (! empty($onchain['fetched_at'])) {
            return CheckProviderResult::STATUS_COMPLETED;
        }

        return CheckProviderResult::STATUS_PENDING;
    }

    /**
     * @return array<string, list<string>>
     */
    private function expectedProviderGroups(): array
    {
        $chains = [];
        $publicChains = config('publicaml.chains', []);
        $publicChainIds = config('publicaml.enabled', true) && is_array($publicChains)
            ? array_keys($publicChains)
            : [];
        $goplusChains = config('goplus.chains', []);
        $goplusChainIds = is_array($goplusChains) ? array_keys($goplusChains) : [];

        foreach (array_unique(array_merge($publicChainIds, $goplusChainIds, ['tron'])) as $chain) {
            $expected = [];
            if (config('publicaml.enabled', true) && is_array($publicChains) && isset($publicChains[$chain])) {
                $expected[] = CheckProviderResult::PROVIDER_PUBLICAML;
            }
            if (is_array($goplusChains)
                && array_key_exists($chain, $goplusChains)
                && ! in_array($chain, (array) config('goplus.unsupported_chains', []), true)) {
                $expected[] = CheckProviderResult::PROVIDER_GOPLUS;
            }
            if ($chain === 'tron') {
                $expected[] = CheckProviderResult::PROVIDER_TRONGRID;
            }
            if ($expected !== []) {
                $chains[(string) $chain] = $expected;
            }
        }

        return $chains;
    }

    /**
     * @param  Builder<Check>  $query
     */
    private function requireSuccessfulProvider(Builder $query, string $provider): void
    {
        if ($provider === CheckProviderResult::PROVIDER_TRONGRID) {
            $query->whereNotNull('enrichment->fetched_at')
                ->where('enrichment->fetched_at', '!=', '')
                ->where(function (Builder $query) {
                    $query->whereNull('enrichment->error')
                        ->orWhere('enrichment->error', '');
                })
                ->where(function (Builder $query) {
                    $query->whereNull('enrichment->skipped')
                        ->orWhere('enrichment->skipped', false);
                });

            return;
        }

        $query->whereHas('providerResults', fn (Builder $results) => $results
            ->where('provider', $provider)
            ->whereIn('status', [CheckProviderResult::STATUS_COMPLETED, CheckProviderResult::STATUS_NOT_FOUND]));
    }

    /**
     * @param  Builder<Check>  $query
     */
    private function requireMissingProvider(Builder $query, string $provider): void
    {
        if ($provider === CheckProviderResult::PROVIDER_TRONGRID) {
            $query->where(function (Builder $query) {
                $query->whereNull('enrichment->fetched_at')
                    ->orWhere('enrichment->fetched_at', '')
                    ->orWhereNotNull('enrichment->error')
                    ->orWhere('enrichment->skipped', true);
            });

            return;
        }

        $query->whereDoesntHave('providerResults', fn (Builder $results) => $results
            ->where('provider', $provider)
            ->whereIn('status', [CheckProviderResult::STATUS_COMPLETED, CheckProviderResult::STATUS_NOT_FOUND]));
    }
}
