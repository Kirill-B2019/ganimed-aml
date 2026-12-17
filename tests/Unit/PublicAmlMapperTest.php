<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace Tests\Unit;

use App\Services\PublicAml\PublicAmlMapper;
use Tests\TestCase;

class PublicAmlMapperTest extends TestCase
{
    private PublicAmlMapper $mapper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mapper = new PublicAmlMapper;
    }

    /**
     * @return array<string, mixed>
     */
    private function entity(array $overrides = []): array
    {
        return array_replace_recursive([
            'wallet_address' => '0xABC',
            'chain' => 'ETH',
            'label' => 'Lazarus Group',
            'axes' => [
                'legal_status' => [
                    'category' => 'sanction',
                    'source' => 'ofac:sdn_advanced',
                    'confidence' => 0.8,
                    'designation' => [
                        'authority' => 'OFAC',
                        'entity_name' => 'Lazarus Group',
                        'list' => 'SDN',
                        'jurisdiction' => 'US',
                    ],
                ],
                'asset_control' => [
                    'category' => 'issuer-freeze',
                    'source' => 'circle:blacklist',
                    'issuers' => ['circle', 'tether'],
                ],
                'business' => null,
            ],
            'risk' => [
                'score' => 100.0,
                'level' => 'CRITICAL',
                'scored' => true,
                'breakdown' => [
                    'direct_exposure' => 100.0,
                    'indirect_exposure' => 90.0,
                    'exposure_direction' => 'inbound',
                    'sanction_direct' => ['score' => 100.0, 'source' => 'ofac:sdn_advanced'],
                    'propagated_sources' => [
                        [
                            'category' => 'sanction',
                            'source' => 'ofac:sdn_advanced',
                            'hops' => 0,
                            'direction' => 'inbound',
                            'score' => 100.0,
                            'src' => '0xABC',
                            'src_label' => 'Lazarus Group',
                        ],
                        [
                            'category' => 'mixer',
                            'source' => 'walletexplorer:mixer',
                            'hops' => 3,
                            'direction' => 'inbound',
                            'score' => 25.0,
                            'src' => '0xDEF',
                        ],
                    ],
                ],
            ],
            'counterparties' => [
                [
                    'address' => '0x098b716b8aaf21512996dc57eb0615e2383e2f96',
                    'label' => 'Lazarus Group',
                    'category' => 'sanction',
                    'sanctioned' => true,
                    'sent_usd' => 0.0,
                    'received_usd' => 35951404.63,
                    'tx_count' => 1,
                    'tokens' => [
                        ['symbol' => 'ETH', 'sent' => 0.0, 'received' => 12595.3],
                    ],
                ],
            ],
            'counterparties_meta' => ['returned' => 1, 'complete' => false],
            'first_block' => 12345678,
            'last_block' => 23456789,
            'risk_contact' => ['level' => 'medium', 'note' => 'frequent mixer contact'],
            'source_of_funds' => [
                'basis' => 'usd',
                'risk_summary' => 'high',
                'inflow_risk' => 'high',
                'coverage' => ['complete' => true],
                'top_sources' => [
                    ['category' => 'sanction', 'label' => 'Lazarus Group', 'percentage' => 100.0, 'sanctioned' => true],
                ],
            ],
        ], $overrides);
    }

    public function test_maps_completed_entity(): void
    {
        $payload = $this->mapper->map([
            'entities' => [$this->entity()],
            'not_found' => [],
        ], '0xABC', '1');

        $this->assertSame('completed', $payload['status']);
        $this->assertSame('Lazarus Group', $payload['label']);
        $this->assertSame('ETH', $payload['public_chain']);
        $this->assertSame(100.0, $payload['risk']['score']);
        $this->assertSame('CRITICAL', $payload['risk']['level']);
        $this->assertSame(100.0, $payload['risk']['direct_exposure']);
        $this->assertSame(90.0, $payload['risk']['indirect_exposure']);
        $this->assertSame('inbound', $payload['risk']['exposure_direction']);
        $this->assertCount(2, $payload['risk']['propagated_sources']);
        $this->assertSame(3, $payload['risk']['propagated_sources'][1]['hops']);
        $this->assertSame('sanction', $payload['axes']['legal_status']['category']);
        $this->assertSame('OFAC', $payload['axes']['legal_status']['designation']['authority']);
        $this->assertSame(['circle', 'tether'], $payload['axes']['asset_control']['issuers']);
        $this->assertTrue($payload['sanction_direct']);
        $this->assertTrue($payload['issuer_freeze']);
        $this->assertTrue($payload['tainted_funding']);
        $this->assertCount(1, $payload['counterparties']);
        $this->assertTrue($payload['counterparties'][0]['sanctioned']);
        $this->assertSame('high', $payload['source_of_funds']['risk_summary']);
        $this->assertSame('sanction', $payload['source_of_funds']['top_sources'][0]['category']);
        $this->assertSame(12345678, $payload['activity']['first_block']);
        $this->assertSame(23456789, $payload['activity']['last_block']);
        $this->assertSame('medium', $payload['risk_contact']['level']);
    }

    public function test_maps_not_found(): void
    {
        $payload = $this->mapper->map([
            'entities' => [],
            'not_found' => ['0xabc'],
        ], '0xABC', '1');

        $this->assertSame('not_found', $payload['status']);
        $this->assertSame('no_data', $payload['note']);
        $this->assertNull($payload['risk']);
    }

    public function test_empty_entities_without_not_found_is_completed_no_entity(): void
    {
        $payload = $this->mapper->map([
            'entities' => [],
            'not_found' => [],
        ], '0xABC', '1');

        $this->assertSame('completed', $payload['status']);
        $this->assertSame('no_entity', $payload['note']);
    }

    public function test_matches_entity_case_insensitive(): void
    {
        $payload = $this->mapper->map([
            'entities' => [$this->entity(['wallet_address' => '0xAbC'])],
            'not_found' => [],
        ], '0xabc', '1');

        $this->assertSame('completed', $payload['status']);
        $this->assertSame('Lazarus Group', $payload['label']);
    }

    public function test_low_risk_entity_has_no_risk_flags(): void
    {
        $entity = $this->entity();
        $entity['label'] = 'Regular Wallet';
        $entity['axes'] = ['legal_status' => null, 'asset_control' => null, 'business' => null];
        $entity['risk'] = [
            'score' => 5.0,
            'level' => 'LOW',
            'scored' => true,
            'breakdown' => [
                'direct_exposure' => 0.0,
                'indirect_exposure' => 0.0,
                'exposure_direction' => 'inbound',
                'propagated_sources' => [],
            ],
        ];
        $entity['counterparties'] = [];
        $entity['source_of_funds'] = ['risk_summary' => 'low', 'top_sources' => []];

        $payload = $this->mapper->map(['entities' => [$entity], 'not_found' => []], '0xABC', '1');

        $this->assertSame('completed', $payload['status']);
        $this->assertSame('LOW', $payload['risk']['level']);
        $this->assertFalse($payload['sanction_direct']);
        $this->assertFalse($payload['issuer_freeze']);
        $this->assertFalse($payload['tainted_funding']);
    }

    public function test_indirect_only_sanction_is_not_direct(): void
    {
        $entity = $this->entity();
        $entity['risk']['score'] = 45.0;
        $entity['risk']['level'] = 'MEDIUM';
        $entity['risk']['breakdown'] = [
            'direct_exposure' => 0.0,
            'indirect_exposure' => 45.0,
            'exposure_direction' => 'inbound',
            // no sanction_direct / direct_attribution
            'propagated_sources' => [
                ['category' => 'sanction', 'source' => 'ofac:sdn', 'hops' => 4, 'direction' => 'inbound', 'score' => 45.0],
            ],
        ];
        $entity['axes']['legal_status'] = ['category' => 'unknown'];

        $payload = $this->mapper->map(['entities' => [$entity], 'not_found' => []], '0xABC', '1');

        $this->assertFalse($payload['sanction_direct']);
        $this->assertSame('MEDIUM', $payload['risk']['level']);
        $this->assertSame(4, $payload['risk']['propagated_sources'][0]['hops']);
    }

    public function test_array_labels_are_flattened_to_strings(): void
    {
        $entity = $this->entity();
        $entity['label'] = ['Tornado Cash', ['nested' => 'label']];
        $entity['counterparties'][0]['label'] = ['Binance', 'Hot Wallet'];
        $entity['counterparties'][0]['category'] = ['exchange', 'cex'];
        $entity['risk']['breakdown']['propagated_sources'][0]['src_label'] = ['Lazarus', 'Group'];
        $entity['source_of_funds']['top_sources'][0]['label'] = ['OFAC SDN'];

        $payload = $this->mapper->map(['entities' => [$entity], 'not_found' => []], '0xABC', '1');

        $this->assertSame('Tornado Cash, label', $payload['label']);
        $this->assertSame('Binance, Hot Wallet', $payload['counterparties'][0]['label']);
        $this->assertSame('exchange, cex', $payload['counterparties'][0]['category']);
        $this->assertSame('Lazarus, Group', $payload['risk']['propagated_sources'][0]['src_label']);
        $this->assertSame('OFAC SDN', $payload['source_of_funds']['top_sources'][0]['label']);
    }
}
