<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace App\Services\PublicAml;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class PublicAmlClient
{
    /**
     * @return array<string, mixed>
     */
    public function enrich(string $address, string $chain, ?int $topN = null): array
    {
        return $this->post('/v2/enrich', [
            'addresses' => [
                ['wallet_address' => $address, 'chain' => $chain],
            ],
            'include' => config('publicaml.include', []),
            'top_n' => $topN ?? (int) config('publicaml.top_n', 5),
        ]);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function counterparties(string $address, string $chain, array $options = []): array
    {
        return $this->post('/v1/counterparties', array_merge([
            'wallet_address' => $address,
            'chain' => $chain,
        ], $options));
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function post(string $path, array $body): array
    {
        $attempts = max(1, (int) config('publicaml.retries', 2) + 1);
        $delayMs = max(0, (int) config('publicaml.retry_delay_ms', 300));
        $last = null;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $response = Http::baseUrl((string) config('publicaml.base_url'))
                    ->timeout((int) config('publicaml.timeout', 15))
                    ->acceptJson()
                    ->asJson()
                    ->post($path, $body);
            } catch (ConnectionException $e) {
                $last = new PublicAmlException(
                    'PublicAML connection failed: '.$e->getMessage(),
                    str_contains(strtolower($e->getMessage()), 'timed out') || str_contains(strtolower($e->getMessage()), 'timeout')
                        ? PublicAmlException::CODE_TIMEOUT
                        : PublicAmlException::CODE_NETWORK,
                    null,
                    $e,
                );
                if ($attempt < $attempts) {
                    $this->sleep($delayMs * $attempt);
                    continue;
                }
                throw $last;
            }

            $status = $response->status();
            if ($status === 429 || $status >= 500) {
                $last = new PublicAmlException(
                    'PublicAML HTTP '.$status,
                    $status >= 500 ? PublicAmlException::CODE_HTTP_SERVER : PublicAmlException::CODE_HTTP_CLIENT,
                    $status,
                );
                if ($attempt < $attempts) {
                    $this->sleep($delayMs * $attempt);
                    continue;
                }
                throw $last;
            }

            if ($status >= 400) {
                throw new PublicAmlException(
                    'PublicAML HTTP '.$status.': '.$response->body(),
                    PublicAmlException::CODE_HTTP_CLIENT,
                    $status,
                );
            }

            return $this->decode($response);
        }

        throw $last ?? new PublicAmlException('PublicAML request failed.', PublicAmlException::CODE_UNEXPECTED);
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        $data = $response->json();
        if (! is_array($data)) {
            throw new PublicAmlException(
                'PublicAML returned invalid JSON.',
                PublicAmlException::CODE_INVALID_JSON,
                $response->status(),
            );
        }

        return $data;
    }

    private function sleep(int $delayMs): void
    {
        if ($delayMs > 0) {
            usleep($delayMs * 1000);
        }
    }
}
