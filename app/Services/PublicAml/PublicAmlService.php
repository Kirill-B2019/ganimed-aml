<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace App\Services\PublicAml;

use App\Enums\CheckStatus;
use App\Enums\CheckType;
use App\Models\Check;
use App\Models\CheckProviderResult;
use App\Support\TronAddress;
use Illuminate\Support\Facades\Log;

class PublicAmlService
{
    public function __construct(
        private PublicAmlClient $client,
        private PublicAmlMapper $mapper,
    ) {}

    public function enabled(): bool
    {
        return (bool) config('publicaml.enabled', true);
    }

    /**
     * PublicAML covers wallet checks (address / deep scan) on mapped chains.
     */
    public function supports(Check $check): bool
    {
        if (! $this->enabled() || ! $check->type->isWallet()) {
            return false;
        }

        return $this->publicChain((string) $check->chain_id) !== null;
    }

    public function publicChain(?string $chainId): ?string
    {
        if ($chainId === null) {
            return null;
        }
        $map = config('publicaml.chains', []);

        return is_array($map) ? ($map[$chainId] ?? null) : null;
    }

    /**
     * Whether the address format matches the selected network.
     */
    public function isValidAddress(string $address, string $chainId): bool
    {
        $address = trim($address);
        if ($address === '') {
            return false;
        }

        return match ($chainId) {
            'tron' => TronAddress::isTron($address),
            '1', '56' => (bool) preg_match('/^0x[0-9a-fA-F]{40}$/', $address),
            'bitcoin' => (bool) preg_match('/^(bc1[ac-hj-np-z02-9]{11,71}|[13][a-km-zA-HJ-NP-Z1-9]{25,34})$/', $address),
            default => false,
        };
    }

    /**
     * Run (or reuse a fresh cached) PublicAML check for a wallet check.
     * Idempotent: a fresh completed/not_found result is returned as-is
     * unless $force is set.
     */
    public function run(Check $check, bool $force = false): CheckProviderResult
    {
        $existing = $check->providerResult(CheckProviderResult::PROVIDER_PUBLICAML);
        if (! $force && $existing && $this->isFreshReusable($existing)) {
            return $existing;
        }

        $result = $existing ?? new CheckProviderResult([
            'check_id' => $check->id,
            'provider' => CheckProviderResult::PROVIDER_PUBLICAML,
        ]);
        $result->fill([
            'status' => CheckProviderResult::STATUS_PROCESSING,
            'error' => null,
            'checked_at' => now(),
        ]);
        $result->save();

        $chainId = (string) $check->chain_id;
        $publicChain = $this->publicChain($chainId);

        if ($publicChain === null) {
            return $this->finish($result, CheckProviderResult::STATUS_UNSUPPORTED, null, 'Chain is not supported by PublicAML.');
        }

        if (! $this->isValidAddress($check->subject, $chainId)) {
            return $this->finish($result, CheckProviderResult::STATUS_UNSUPPORTED, null, 'Address format does not match the selected chain.');
        }

        try {
            $topN = $check->type === CheckType::Scan
                ? max((int) config('publicaml.top_n', 5), 10)
                : (int) config('publicaml.top_n', 5);
            $response = $this->client->enrich($check->subject, $publicChain, $topN);

            if ($check->type === CheckType::Scan && config('publicaml.scan_counterparties')) {
                try {
                    $response['counterparties_detail'] = $this->client->counterparties(
                        $check->subject,
                        $publicChain,
                        ['kinds' => ['venue', 'exchange', 'mixer', 'sanction'], 'limit' => 20],
                    );
                } catch (PublicAmlException $e) {
                    Log::warning('PublicAML counterparties detail failed', [
                        'check_id' => $check->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $payload = $this->mapper->map($response, $check->subject, $chainId);
            $status = $payload['status'] === 'not_found'
                ? CheckProviderResult::STATUS_NOT_FOUND
                : CheckProviderResult::STATUS_COMPLETED;

            $risk = is_array($payload['risk'] ?? null) ? $payload['risk'] : [];

            return $this->finish(
                $result,
                $status,
                [
                    'verdict' => null, // resolved by ProviderAggregationService
                    'risk_score' => isset($risk['score']) ? (int) round((float) $risk['score']) : null,
                    'risk_level' => $risk['level'] ?? null,
                ],
                null,
                $payload,
            );
        } catch (PublicAmlException $e) {
            // Retryable errors bubble up so the queue job can retry;
            // permanent ones are recorded as failed provider results.
            if ($e->isRetryable()) {
                $result->fill([
                    'status' => CheckProviderResult::STATUS_PROCESSING,
                    'error' => $e->getMessage(),
                ])->save();
                throw $e;
            }

            return $this->finish($result, CheckProviderResult::STATUS_FAILED, null, $e->getMessage());
        }
    }

    /**
     * Record a terminal failure when the queued job exhausts its tries.
     */
    public function markFailed(Check $check, string $message): void
    {
        $result = $check->providerResult(CheckProviderResult::PROVIDER_PUBLICAML)
            ?? new CheckProviderResult([
                'check_id' => $check->id,
                'provider' => CheckProviderResult::PROVIDER_PUBLICAML,
            ]);
        $result->fill([
            'status' => CheckProviderResult::STATUS_FAILED,
            'error' => $message,
            'checked_at' => now(),
        ])->save();
    }

    private function isFreshReusable(CheckProviderResult $result): bool
    {
        if (! $result->isFinished()) {
            return false;
        }
        $ttl = (int) config('publicaml.cache_ttl', 86400);
        if ($result->checked_at === null) {
            return false;
        }

        return $result->checked_at->gt(now()->subSeconds($ttl));
    }

    /**
     * @param  array{verdict?: ?string, risk_score?: ?int, risk_level?: ?string}|null  $risk
     * @param  array<string, mixed>|null  $payload
     */
    private function finish(
        CheckProviderResult $result,
        string $status,
        ?array $risk,
        ?string $error,
        ?array $payload = null,
    ): CheckProviderResult {
        $result->fill([
            'status' => $status,
            'verdict' => $risk['verdict'] ?? null,
            'risk_score' => $risk['risk_score'] ?? null,
            'risk_level' => $risk['risk_level'] ?? null,
            'payload' => $payload,
            'error' => $error,
            'checked_at' => now(),
        ])->save();

        return $result;
    }
}
