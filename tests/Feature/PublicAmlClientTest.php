<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace Tests\Feature;

use App\Services\PublicAml\PublicAmlClient;
use App\Services\PublicAml\PublicAmlException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublicAmlClientTest extends TestCase
{
    private PublicAmlClient $client;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('publicaml.enabled', true);
        config()->set('publicaml.base_url', 'https://intelapi.publicaml.org');
        config()->set('publicaml.timeout', 5);
        config()->set('publicaml.retries', 1);
        config()->set('publicaml.retry_delay_ms', 0);
        config()->set('publicaml.include', ['risk', 'axes']);
        config()->set('publicaml.top_n', 5);
        $this->client = new PublicAmlClient;
    }

    public function test_successful_enrich(): void
    {
        Http::fake([
            'https://intelapi.publicaml.org/v2/enrich' => Http::response([
                'entities' => [['wallet_address' => '0xabc', 'chain' => 'ETH']],
                'not_found' => [],
            ]),
        ]);

        $result = $this->client->enrich('0xabc', 'ETH');

        $this->assertCount(1, $result['entities']);
        Http::assertSent(fn ($request) => $request->url() === 'https://intelapi.publicaml.org/v2/enrich'
            && $request['addresses'][0]['wallet_address'] === '0xabc'
            && $request['addresses'][0]['chain'] === 'ETH'
            && $request['include'] === ['risk', 'axes']
            && $request['top_n'] === 5);
    }

    public function test_http_400_throws_client_error(): void
    {
        Http::fake([
            'https://intelapi.publicaml.org/*' => Http::response(['error' => 'bad request'], 400),
        ]);

        $this->expectException(PublicAmlException::class);
        try {
            $this->client->enrich('bad', 'ETH');
        } catch (PublicAmlException $e) {
            $this->assertSame(400, $e->httpStatus);
            $this->assertFalse($e->isRetryable());
            throw $e;
        }
    }

    public function test_http_429_retries_then_succeeds(): void
    {
        Http::fake([
            'https://intelapi.publicaml.org/*' => Http::sequence()
                ->push(['error' => 'rate limited'], 429)
                ->push(['entities' => [], 'not_found' => ['0xabc']]),
        ]);

        $result = $this->client->enrich('0xabc', 'ETH');

        $this->assertSame(['0xabc'], $result['not_found']);
        Http::assertSentCount(2);
    }

    public function test_http_500_exhausts_retries(): void
    {
        config()->set('publicaml.retries', 2);
        Http::fake([
            'https://intelapi.publicaml.org/*' => Http::response(['error' => 'boom'], 500),
        ]);

        try {
            $this->client->enrich('0xabc', 'ETH');
            $this->fail('Expected PublicAmlException');
        } catch (PublicAmlException $e) {
            $this->assertSame(500, $e->httpStatus);
            $this->assertTrue($e->isRetryable());
        }
        Http::assertSentCount(3);
    }

    public function test_timeout_throws_network_error(): void
    {
        Http::fake([
            'https://intelapi.publicaml.org/*' => function () {
                throw new ConnectionException('cURL error 28: Operation timed out');
            },
        ]);

        try {
            $this->client->enrich('0xabc', 'ETH');
            $this->fail('Expected PublicAmlException');
        } catch (PublicAmlException $e) {
            $this->assertSame(PublicAmlException::CODE_TIMEOUT, $e->errorCode);
            $this->assertTrue($e->isRetryable());
        }
    }

    public function test_invalid_json_throws(): void
    {
        Http::fake([
            'https://intelapi.publicaml.org/*' => Http::response('this is not json', 200, ['Content-Type' => 'text/html']),
        ]);

        $this->expectException(PublicAmlException::class);
        try {
            $this->client->enrich('0xabc', 'ETH');
        } catch (PublicAmlException $e) {
            $this->assertSame(PublicAmlException::CODE_INVALID_JSON, $e->errorCode);
            throw $e;
        }
    }

    public function test_counterparties_endpoint(): void
    {
        Http::fake([
            'https://intelapi.publicaml.org/v1/counterparties' => Http::response([
                'counterparties' => [['address' => '0xdef']],
            ]),
        ]);

        $result = $this->client->counterparties('0xabc', 'ETH', ['kinds' => ['venue'], 'limit' => 20]);

        $this->assertCount(1, $result['counterparties']);
        Http::assertSent(fn ($request) => $request['wallet_address'] === '0xabc'
            && $request['chain'] === 'ETH'
            && $request['kinds'] === ['venue']);
    }
}
