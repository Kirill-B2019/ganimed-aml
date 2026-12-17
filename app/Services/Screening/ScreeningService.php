<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace App\Services\Screening;

use App\Enums\CheckStatus;
use App\Enums\CheckType;
use App\Enums\CheckVerdict;
use App\Jobs\PollAddressScanJob;
use App\Jobs\ProcessPublicAmlCheck;
use App\Jobs\DispatchAmlWebhookJob;
use App\Models\Check;
use App\Models\CheckProviderResult;
use App\Models\User;
use App\Support\TronAddress;
use App\Services\GoPlus\GoPlusClient;
use App\Services\GoPlus\GoPlusException;
use App\Services\Onchain\OnchainEnrichmentService;
use App\Services\PublicAml\PublicAmlService;
use App\Services\Risk\ProviderAggregationService;
use App\Services\Risk\RiskScoringService;
use Illuminate\Support\Facades\Cache;
use Throwable;

class ScreeningService
{
    public function __construct(
        private GoPlusClient $client,
        private RiskScoringService $scoring,
        private OnchainEnrichmentService $enrichment,
        private PublicAmlService $publicAml,
        private ProviderAggregationService $aggregation,
    ) {}

    public function retryGoPlusAddress(Check $check): CheckProviderResult
    {
        if ($check->type !== CheckType::Address) {
            throw new \InvalidArgumentException('GoPlus address retry only supports address checks.');
        }

        try {
            $result = $this->client->addressSecurity($check->subject, $check->chain_id);
            $scored = $this->scoring->score(CheckType::Address, $result);
            $check->update([
                'status' => CheckStatus::Completed,
                'verdict' => $scored['verdict'],
                'risk_score' => $scored['score'],
                'flags' => $scored['flags'],
                'raw_response' => $result,
                'error_message' => null,
            ]);
            $this->recordGoPlusResult($check, CheckProviderResult::STATUS_COMPLETED, $scored);
            $this->aggregation->recompute($check->refresh());
        } catch (Throwable $e) {
            report($e);
            $this->recordGoPlusResult($check, CheckProviderResult::STATUS_FAILED, null, $e->getMessage());
        }

        return $check->refresh()->providerResult(CheckProviderResult::PROVIDER_GOPLUS)
            ?? throw new \LogicException('GoPlus retry did not persist its provider result.');
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function runAddress(User $user, string $address, ?string $chainId, array $meta = []): Check
    {
        if ($this->isProviderOnlyChain($chainId)) {
            return $this->runProviderOnly($user, CheckType::Address, $address, $chainId, $meta);
        }

        return $this->runSync($user, CheckType::Address, $address, $chainId, fn () => $this->client->addressSecurity($address, $chainId), $meta);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function runToken(User $user, string $contract, string $chainId, array $meta = []): Check
    {
        return $this->runSync($user, CheckType::Token, $contract, $chainId, function () use ($contract, $chainId) {
            $result = $this->client->tokenSecurity($chainId, $contract);

            // Approval Security (v1) audits the contract as an approval
            // spender — EVM chains only, best-effort.
            if ($this->client->supportsApprovalSecurity($chainId)) {
                try {
                    $approval = $this->client->approvalSecurity($chainId, $contract);
                    if ($approval !== []) {
                        $result['approval_security'] = $approval;
                    }
                } catch (Throwable) {
                    // Token data stands alone when approval check fails.
                }
            }

            return $result;
        }, $meta);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function runPhishing(User $user, string $url, array $meta = []): Check
    {
        return $this->runSync($user, CheckType::Phishing, $url, null, fn () => $this->client->phishingSite($url), $meta);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function runDapp(User $user, string $url, array $meta = []): Check
    {
        return $this->runSync($user, CheckType::Dapp, $url, null, function () use ($url) {
            try {
                return $this->client->dappSecurity($url);
            } catch (GoPlusException $e) {
                if (stripos($e->getMessage(), 'not found') !== false) {
                    return ['not_found' => true];
                }
                throw $e;
            }
        }, $meta);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function startScan(User $user, string $address, string $chainId, array $meta = []): Check
    {
        if ($this->isProviderOnlyChain($chainId)) {
            return $this->runProviderOnly($user, CheckType::Scan, $address, $chainId, $meta);
        }

        if ($this->usesImmediateScan($address, $chainId)) {
            return $this->runScanFallback($user, $address, $chainId, null, $meta);
        }

        [$check, $reused] = $this->createOrReuseActiveCheck($user, CheckType::Scan, $address, $chainId, $meta);
        if ($reused) {
            return $check;
        }

        PollAddressScanJob::dispatch($check);

        return $check;
    }

    public function rerun(Check $source, User $user): Check
    {
        $meta = [
            'previous_check_id' => $source->id,
            'case_id' => $source->case_id,
        ];

        return match ($source->type) {
            CheckType::Token => $this->runToken($user, $source->subject, (string) $source->chain_id, $meta),
            CheckType::Phishing => $this->runPhishing($user, $source->subject, $meta),
            CheckType::Dapp => $this->runDapp($user, $source->subject, $meta),
            CheckType::Scan => $this->startScan($user, $source->subject, (string) ($source->chain_id ?: 'tron'), $meta),
            default => $this->runAddress($user, $source->subject, $source->chain_id, $meta),
        };
    }

    /**
     * GoPlus Address Scan (approvals / NFT / depeg) is EVM-only.
     * Tron deep scan is synchronous: Address Security + on-chain, no queue, no 4012.
     */
    public function usesImmediateScan(string $address, string $chainId): bool
    {
        $chain = strtolower($chainId);

        return $chain === 'tron'
            || $chain === 'solana'
            || TronAddress::isTron($address);
    }

    public function addressScanUnsupported(string $chainId): bool
    {
        return $this->usesImmediateScan('', $chainId);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function runScanFallback(User $user, string $address, string $chainId, ?Check $check = null, array $meta = []): Check
    {
        if ($check === null) {
            [$check, $reused] = $this->createOrReuseActiveCheck($user, CheckType::Scan, $address, $chainId, $meta);
            if ($reused) {
                return $check;
            }
        }

        try {
            $result = $this->fallbackPayload(
                $this->client->addressSecurity($address, $chainId),
                $chainId,
            );
            $scored = $this->scoring->score(CheckType::Scan, $result);
            $check->update([
                'status' => CheckStatus::Completed,
                'verdict' => $scored['verdict'],
                'risk_score' => $scored['score'],
                'flags' => $scored['flags'],
                'raw_response' => $result,
                'error_message' => null,
            ]);
            $this->recordGoPlusResult($check, 'completed', $scored);
            $this->dispatchPublicAml($check);
            $this->enrichment->fill($check->refresh());
            $this->notify($check->refresh(), 'check.completed');
        } catch (GoPlusException|Throwable $e) {
            if ($this->canDeferToPublicAml($check)) {
                $this->recordGoPlusResult($check, 'failed', null, $e->getMessage());
                $this->dispatchPublicAml($check);

                return $check->refresh();
            }
            $check->update([
                'status' => CheckStatus::Failed,
                'error_message' => $e->getMessage(),
            ]);
            $this->notify($check->refresh(), 'check.failed');
        }

        return $check->refresh();
    }

    /**
     * @param  array<string, mixed>  $addressSecurity
     * @return array<string, mixed>
     */
    public function fallbackPayload(array $addressSecurity, string $chainId): array
    {
        return [
            'scan_mode' => 'address_security_fallback',
            'scan_time' => now()->toDateTimeString(),
            'chain_id' => $chainId,
            ...$addressSecurity,
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     */
    public function completeScan(Check $check, array $result): Check
    {
        $scored = $this->scoring->score(CheckType::Scan, $result);

        $check->update([
            'status' => CheckStatus::Completed,
            'verdict' => $scored['verdict'],
            'risk_score' => $scored['score'],
            'flags' => $scored['flags'],
            'raw_response' => $result,
            'error_message' => null,
        ]);
        $this->recordGoPlusResult($check, 'completed', $scored);
        $this->dispatchPublicAml($check);

        return $this->notify($this->enrichment->fill($check->refresh()), 'check.completed');
    }

    public function fail(Check $check, string $message): Check
    {
        $check->update([
            'status' => CheckStatus::Failed,
            'error_message' => $message,
        ]);

        return $this->notify($check->refresh(), 'check.failed');
    }

    /**
     * @param  callable(): array<string, mixed>  $resolver
     * @param  array<string, mixed>  $meta
     */
    private function runSync(User $user, CheckType $type, string $subject, ?string $chainId, callable $resolver, array $meta = []): Check
    {
        [$check, $reused] = $this->createOrReuseActiveCheck($user, $type, $subject, $chainId, $meta);
        if ($reused) {
            return $check;
        }

        try {
            $result = $resolver();
            $scored = $this->scoring->score($type, $result);
            $check->update([
                'status' => CheckStatus::Completed,
                'verdict' => $scored['verdict'],
                'risk_score' => $scored['score'],
                'flags' => $scored['flags'],
                'raw_response' => $result,
            ]);
            $this->recordGoPlusResult($check, 'completed', $scored);
            $this->dispatchPublicAml($check);
            $this->enrichment->fill($check->refresh());
            $this->notify($check->refresh(), 'check.completed');
        } catch (GoPlusException|Throwable $e) {
            if ($this->canDeferToPublicAml($check)) {
                $this->recordGoPlusResult($check, 'failed', null, $e->getMessage());
                $this->dispatchPublicAml($check);

                return $check->refresh();
            }
            $check->update([
                'status' => CheckStatus::Failed,
                'error_message' => $e->getMessage(),
            ]);
            $this->notify($check->refresh(), 'check.failed');
        }

        return $check->refresh();
    }

    /**
     * Chains GoPlus cannot screen but PublicAML can (e.g. Bitcoin):
     * the check is finalized solely by the PublicAML provider job.
     */
    private function isProviderOnlyChain(?string $chainId): bool
    {
        if ($chainId === null || $chainId === '') {
            return false;
        }
        $unsupported = (array) config('goplus.unsupported_chains', []);
        $supported = (array) config('goplus.chains', []);
        $goplusOk = ! in_array($chainId, $unsupported, true) && array_key_exists($chainId, $supported);

        return ! $goplusOk
            && $this->publicAml->enabled()
            && $this->publicAml->publicChain($chainId) !== null;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function runProviderOnly(User $user, CheckType $type, string $subject, ?string $chainId, array $meta = []): Check
    {
        [$check, $reused] = $this->createOrReuseActiveCheck($user, $type, $subject, $chainId, $meta);
        if ($reused) {
            return $check;
        }

        $this->recordGoPlusResult($check, 'unsupported', null, 'GoPlus does not support this chain.');
        $this->dispatchPublicAml($check);

        return $check;
    }

    private function canDeferToPublicAml(Check $check): bool
    {
        return $check->type->isWallet() && $this->publicAml->supports($check);
    }

    private function dispatchPublicAml(Check $check): void
    {
        if ($this->canDeferToPublicAml($check)) {
            $result = $check->providerResult(CheckProviderResult::PROVIDER_PUBLICAML)
                ?? new CheckProviderResult([
                    'check_id' => $check->id,
                    'provider' => CheckProviderResult::PROVIDER_PUBLICAML,
                ]);
            if (! $result->exists) {
                $result->fill([
                    'status' => CheckProviderResult::STATUS_PENDING,
                    'error' => null,
                    'checked_at' => null,
                ])->save();
            }

            ProcessPublicAmlCheck::dispatch($check->id, $check->previous_check_id !== null);
        }
    }

    /**
     * @param  array{verdict?: CheckVerdict, score?: int, flags?: mixed}|null  $scored
     */
    private function recordGoPlusResult(Check $check, string $status, ?array $scored, ?string $error = null): void
    {
        $result = $check->providerResult(CheckProviderResult::PROVIDER_GOPLUS)
            ?? new CheckProviderResult([
                'check_id' => $check->id,
                'provider' => CheckProviderResult::PROVIDER_GOPLUS,
            ]);
        $result->fill([
            'status' => $status,
            'verdict' => $scored['verdict']?->value ?? null,
            'risk_score' => isset($scored['score']) ? (int) $scored['score'] : null,
            'risk_level' => null,
            'error' => $error,
            'checked_at' => now(),
        ])->save();
    }

    /**
     * Reuse an in-flight identical request; explicit reruns remain separate checks.
     *
     * @param  array<string, mixed>  $meta
     * @return array{Check, bool}
     */
    private function createOrReuseActiveCheck(User $user, CheckType $type, string $subject, ?string $chainId, array $meta): array
    {
        $attributes = [
            'user_id' => $user->id,
            'type' => $type,
            'subject' => $subject,
            'chain_id' => $chainId,
            'status' => CheckStatus::Pending,
            'locale' => app()->getLocale(),
            'previous_check_id' => $meta['previous_check_id'] ?? null,
            'case_id' => $meta['case_id'] ?? null,
        ];

        if (! empty($attributes['previous_check_id'])) {
            return [Check::query()->create($attributes), false];
        }

        $identitySubject = in_array($type, [CheckType::Address, CheckType::Scan, CheckType::Token], true)
            ? mb_strtolower(trim($subject))
            : trim($subject);
        $identity = hash('sha256', implode("\0", [
            $user->id,
            $type->value,
            $identitySubject,
            strtolower((string) $chainId),
            (string) ($attributes['case_id'] ?? ''),
        ]));

        return Cache::lock('screening-active-'.$identity, 15)->block(5, function () use ($attributes, $identitySubject, $type): array {
            $active = Check::query()
                ->where('user_id', $attributes['user_id'])
                ->where('type', $type->value)
                ->where(function ($query) use ($identitySubject, $type) {
                    if (in_array($type, [CheckType::Address, CheckType::Scan, CheckType::Token], true)) {
                        $query->whereRaw('LOWER(subject) = ?', [$identitySubject]);
                    } else {
                        $query->where('subject', $identitySubject);
                    }
                })
                ->when(
                    $attributes['chain_id'] === null,
                    fn ($query) => $query->whereNull('chain_id'),
                    fn ($query) => $query->where('chain_id', $attributes['chain_id']),
                )
                ->when(
                    $attributes['case_id'] === null,
                    fn ($query) => $query->whereNull('case_id'),
                    fn ($query) => $query->where('case_id', $attributes['case_id']),
                )
                ->where(function ($query) {
                    $query->where('status', CheckStatus::Pending->value)
                        ->orWhereHas('providerResults', fn ($results) => $results->whereIn('status', [
                            CheckProviderResult::STATUS_PENDING,
                            CheckProviderResult::STATUS_PROCESSING,
                        ]));
                })
                ->latest('id')
                ->first();

            if ($active) {
                $active->setAttribute('request_reused', true);

                return [$active, true];
            }

            return [Check::query()->create($attributes), false];
        });
    }

    private function notify(Check $check, string $event): Check
    {
        DispatchAmlWebhookJob::forCheck($event, $check->loadMissing('user'));

        return $check;
    }
}
