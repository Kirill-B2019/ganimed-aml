<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace App\Services\PublicAml;

class PublicAmlMapper
{
    /**
     * Normalize a /v2/enrich response for a single address into the
     * internal provider payload stored in check_provider_results.payload.
     *
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    public function map(array $response, string $address, string $chain): array
    {
        $entity = $this->findEntity($response, $address);

        if ($entity === null) {
            $notFound = $this->isNotFound($response, $address);

            return [
                'status' => $notFound ? 'not_found' : 'completed',
                'address' => $address,
                'chain' => $chain,
                'public_chain' => $this->publicChain($chain),
                'label' => null,
                'axes' => null,
                'risk' => null,
                'counterparties' => [],
                'counterparties_meta' => null,
                'source_of_funds' => null,
                'activity' => null,
                'risk_contact' => null,
                'note' => $notFound ? 'no_data' : 'no_entity',
                'raw_response' => $response,
                'checked_at' => now()->toIso8601String(),
            ];
        }

        $riskContact = is_array($entity['risk_contact'] ?? null) ? $entity['risk_contact'] : null;

        return [
            'status' => 'completed',
            'address' => $address,
            'chain' => $chain,
            'public_chain' => $this->publicChain($chain),
            'label' => $this->text($entity['label'] ?? null),
            'axes' => $this->mapAxes($entity['axes'] ?? null),
            'risk' => $this->mapRisk($entity['risk'] ?? null),
            'counterparties' => $this->mapCounterparties($entity['counterparties'] ?? []),
            'counterparties_meta' => $entity['counterparties_meta'] ?? null,
            'source_of_funds' => $this->mapSourceOfFunds($entity['source_of_funds'] ?? null),
            'sanction_direct' => $this->hasSanctionDirect($entity),
            'issuer_freeze' => $this->hasIssuerFreeze($entity),
            'tainted_funding' => $this->hasTaintedFunding($entity),
            'activity' => [
                'first_block' => $entity['first_block'] ?? $riskContact['first_block'] ?? null,
                'last_block' => $entity['last_block'] ?? $riskContact['last_block'] ?? null,
                'first_ts' => $entity['first_ts'] ?? $riskContact['first_ts'] ?? null,
                'last_ts' => $entity['last_ts'] ?? $riskContact['last_ts'] ?? null,
            ],
            'risk_contact' => $riskContact,
            'raw_response' => $entity,
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>|null
     */
    private function findEntity(array $response, string $address): ?array
    {
        $entities = $response['entities'] ?? [];
        if (! is_array($entities)) {
            return null;
        }

        $needle = strtolower(trim($address));
        foreach ($entities as $entity) {
            if (! is_array($entity)) {
                continue;
            }
            $candidate = $entity['wallet_address'] ?? null;
            if (is_string($candidate) && strtolower(trim($candidate)) === $needle) {
                return $entity;
            }
        }

        // Single-address request: accept the only entity even if the
        // address echo differs in case/format.
        if (count($entities) === 1 && is_array($entities[array_key_first($entities)])) {
            return $entities[array_key_first($entities)];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function isNotFound(array $response, string $address): bool
    {
        $notFound = $response['not_found'] ?? [];
        if (! is_array($notFound)) {
            return false;
        }
        $needle = strtolower(trim($address));
        foreach ($notFound as $item) {
            if (is_string($item) && strtolower(trim($item)) === $needle) {
                return true;
            }
            if (is_array($item)) {
                $candidate = $item['wallet_address'] ?? $item['address'] ?? null;
                if (is_string($candidate) && strtolower(trim($candidate)) === $needle) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function mapAxes(mixed $axes): ?array
    {
        if (! is_array($axes)) {
            return null;
        }

        $mapped = [];
        foreach ($axes as $name => $axis) {
            if (! is_array($axis)) {
                continue;
            }
            $mapped[$name] = [
                'category' => $this->text($axis['category'] ?? null),
                'source' => $axis['source'] ?? null,
                'confidence' => $axis['confidence'] ?? null,
                'source_confidence' => $axis['source_confidence'] ?? null,
                'source_rank' => $axis['source_rank'] ?? null,
            ];
            if (isset($axis['designation']) && is_array($axis['designation'])) {
                $mapped[$name]['designation'] = [
                    'authority' => $axis['designation']['authority'] ?? null,
                    'entity_name' => $axis['designation']['entity_name'] ?? null,
                    'list' => $axis['designation']['list'] ?? null,
                    'jurisdiction' => $axis['designation']['jurisdiction'] ?? null,
                    'reference_url' => $axis['designation']['reference_url'] ?? null,
                ];
            }
            if (isset($axis['issuers']) && is_array($axis['issuers'])) {
                $mapped[$name]['issuers'] = array_values(array_filter($axis['issuers'], 'is_string'));
            }
            if (isset($axis['assets']) && is_array($axis['assets'])) {
                $mapped[$name]['assets'] = array_map(fn ($a) => [
                    'issuer' => $a['issuer'] ?? null,
                    'token' => $a['token'] ?? null,
                    'state' => $a['state'] ?? null,
                ], array_filter($axis['assets'], 'is_array'));
            }
        }

        return $mapped === [] ? null : $mapped;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function mapRisk(mixed $risk): ?array
    {
        if (! is_array($risk)) {
            return null;
        }

        $breakdown = is_array($risk['breakdown'] ?? null) ? $risk['breakdown'] : [];

        return [
            'score' => isset($risk['score']) && is_numeric($risk['score']) ? (float) $risk['score'] : null,
            'level' => isset($risk['level']) ? strtoupper((string) $risk['level']) : null,
            'scored' => (bool) ($risk['scored'] ?? false),
            'direct_exposure' => $this->num($breakdown['direct_exposure'] ?? null),
            'indirect_exposure' => $this->num($breakdown['indirect_exposure'] ?? null),
            'exposure_direction' => $breakdown['exposure_direction'] ?? null,
            'sanction_direct' => is_array($breakdown['sanction_direct'] ?? null),
            'frozen_direct' => is_array($breakdown['frozen_direct'] ?? null)
                ? [
                    'issuers' => $breakdown['frozen_direct']['issuers'] ?? [],
                    'tokens' => $breakdown['frozen_direct']['tokens'] ?? [],
                ]
                : null,
            'propagated_sources' => $this->mapSources($breakdown['propagated_sources'] ?? []),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function mapSources(mixed $sources): array
    {
        if (! is_array($sources)) {
            return [];
        }

        $mapped = [];
        foreach ($sources as $source) {
            if (! is_array($source)) {
                continue;
            }
            $mapped[] = [
                'category' => $this->text($source['category'] ?? null),
                'source' => $source['source'] ?? null,
                'hops' => $source['hops'] ?? null,
                'direction' => $source['direction'] ?? null,
                'score' => $this->num($source['score'] ?? null),
                'severity' => $this->num($source['severity'] ?? null),
                'scored' => (bool) ($source['scored'] ?? false),
                'src' => $source['src'] ?? null,
                'src_label' => $this->text($source['src_label'] ?? null),
                'via' => $source['via'] ?? null,
                'via_label' => $this->text($source['via_label'] ?? null),
                'value_usd' => $source['value_usd'] ?? null,
                'source_confidence' => $source['source_confidence'] ?? null,
                'source_rank' => $source['source_rank'] ?? null,
            ];
        }

        return $mapped;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function mapCounterparties(mixed $counterparties): array
    {
        if (! is_array($counterparties)) {
            return [];
        }

        $mapped = [];
        foreach ($counterparties as $cp) {
            if (! is_array($cp)) {
                continue;
            }
            $tokens = [];
            foreach (($cp['tokens'] ?? []) as $token) {
                if (! is_array($token)) {
                    continue;
                }
                $tokens[] = [
                    'symbol' => $token['symbol'] ?? null,
                    'token' => $token['token'] ?? null,
                    'sent' => $token['sent'] ?? null,
                    'received' => $token['received'] ?? null,
                    'sent_tx_count' => $token['sent_tx_count'] ?? null,
                    'received_tx_count' => $token['received_tx_count'] ?? null,
                ];
            }
            $mapped[] = [
                'address' => $cp['address'] ?? null,
                'label' => $this->text($cp['label'] ?? null),
                'brand' => $this->text(is_array($cp['brand'] ?? null)
                    ? ($cp['brand']['display_name'] ?? $cp['brand']['name'] ?? null)
                    : ($cp['brand'] ?? null)),
                'category' => $this->text($cp['category'] ?? null),
                'sanctioned' => (bool) ($cp['sanctioned'] ?? false),
                'sanction' => is_array($cp['sanction'] ?? null) ? $cp['sanction'] : null,
                'sent_usd' => $cp['sent_usd'] ?? null,
                'received_usd' => $cp['received_usd'] ?? null,
                'tx_count' => $cp['tx_count'] ?? null,
                'tokens' => $tokens,
            ];
        }

        return $mapped;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function mapSourceOfFunds(mixed $sof): ?array
    {
        if (! is_array($sof)) {
            return null;
        }

        $top = [];
        foreach (($sof['top_sources'] ?? []) as $source) {
            if (! is_array($source)) {
                continue;
            }
            $top[] = [
                'category' => $this->text($source['category'] ?? null),
                'label' => $this->text($source['label'] ?? null),
                'percentage' => $this->num($source['percentage'] ?? null),
                'sanctioned' => (bool) ($source['sanctioned'] ?? false),
            ];
        }

        return [
            'basis' => $sof['basis'] ?? null,
            'risk_summary' => $sof['risk_summary'] ?? null,
            'inflow_risk' => $sof['inflow_risk'] ?? null,
            'coverage_complete' => (bool) ($sof['coverage']['complete'] ?? false),
            'top_sources' => $top,
        ];
    }

    /**
     * @param  array<string, mixed>  $entity
     */
    private function hasSanctionDirect(array $entity): bool
    {
        $legal = $entity['axes']['legal_status'] ?? null;
        if (! is_array($legal) || ($legal['category'] ?? null) !== 'sanction') {
            return false;
        }

        $breakdown = $entity['risk']['breakdown'] ?? null;

        // Direct sanction attribution or sanction_direct block present.
        return is_array($breakdown) && (
            is_array($breakdown['sanction_direct'] ?? null)
            || ($breakdown['direct_attribution']['category'] ?? null) === 'sanction'
        );
    }

    /**
     * @param  array<string, mixed>  $entity
     */
    private function hasIssuerFreeze(array $entity): bool
    {
        $asset = $entity['axes']['asset_control'] ?? null;

        return is_array($asset) && ($asset['category'] ?? null) === 'issuer-freeze';
    }

    /**
     * @param  array<string, mixed>  $entity
     */
    private function hasTaintedFunding(array $entity): bool
    {
        $sof = $entity['source_of_funds'] ?? null;
        if (! is_array($sof)) {
            return false;
        }

        foreach (($sof['top_sources'] ?? []) as $source) {
            if (is_array($source) && ($source['sanctioned'] ?? false) === true) {
                return true;
            }
            if (is_array($source) && in_array($source['category'] ?? null, ['sanction', 'mixer', 'scam'], true)) {
                return true;
            }
        }

        $summary = strtolower((string) ($sof['risk_summary'] ?? ''));

        return in_array($summary, ['high', 'critical'], true);
    }

    private function publicChain(string $chainId): ?string
    {
        $map = config('publicaml.chains', []);

        return is_array($map) ? ($map[$chainId] ?? null) : null;
    }

    private function num(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * PublicAML sometimes returns labels/categories as arrays of
     * strings or nested objects — flatten them to a single line.
     */
    private function text(mixed $value): ?string
    {
        if (is_array($value)) {
            $parts = [];
            foreach ($value as $item) {
                if (is_scalar($item) && trim((string) $item) !== '') {
                    $parts[] = trim((string) $item);
                } elseif (is_array($item)) {
                    $nested = $this->text($item);
                    if ($nested !== null) {
                        $parts[] = $nested;
                    }
                }
            }

            return $parts === [] ? null : implode(', ', $parts);
        }

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
