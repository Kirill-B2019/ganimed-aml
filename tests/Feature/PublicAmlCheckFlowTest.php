<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace Tests\Feature;

use App\Enums\CheckStatus;
use App\Enums\CheckVerdict;
use App\Jobs\ProcessPublicAmlCheck;
use App\Models\Check;
use App\Models\CheckProviderResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PublicAmlCheckFlowTest extends TestCase
{
    use RefreshDatabase;

    private const TRON_ADDRESS = 'TFq8GqCTiJA1PAnCJjtqDMHTRAsZgKNaYk';

    private const ETH_ADDRESS = '0x408e41876cccdc0f92210600ef50372656052a38';

    private const BTC_ADDRESS = 'bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq';

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('publicaml.enabled', true);
        config()->set('publicaml.cache_ttl', 86400);
        config()->set('publicaml.retries', 0);
        config()->set('publicaml.retry_delay_ms', 0);
        config()->set('onchain.min_interval_ms', 0);
        config()->set('onchain.retry_ms', 0);
    }

    private function fakeGoPlusClear(?array $publicAmlResponse = null): void
    {
        Http::fake([
            'https://api.gopluslabs.io/api/v1/address_security/*' => Http::response([
                'code' => 1,
                'message' => 'ok',
                'result' => [
                    'sanctioned' => '0',
                    'money_laundering' => '0',
                    'mixer' => '0',
                    'contract_address' => '0',
                ],
            ]),
            'https://api.gopluslabs.io/api/v1/address/scan/*' => Http::response([
                'code' => 1,
                'message' => 'ok',
                'result' => [],
            ]),
            'https://api.gopluslabs.io/api/v1/address/result*' => Http::response([
                'code' => 1,
                'message' => 'ok',
                'result' => [
                    'scan_time' => now()->toDateTimeString(),
                    'chain_id' => '1',
                    'approvals' => ['risk_num' => 0],
                ],
            ]),
            'https://intelapi.publicaml.org/*' => Http::response($publicAmlResponse ?? $this->publicAmlLow()),
            'https://api.trongrid.io/*' => Http::response(['data' => []], 200),
            'https://apilist.tronscanapi.com/*' => Http::response([], 200),
            'https://api.trongrid.io' => Http::response(['data' => []], 200),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function publicAmlResponse(string $level = 'LOW', float $score = 5.0, string $address = self::TRON_ADDRESS, string $chain = 'TRON'): array
    {
        return [
            'entities' => [[
                'wallet_address' => $address,
                'chain' => $chain,
                'label' => 'Regular Wallet',
                'axes' => ['legal_status' => null, 'asset_control' => null, 'business' => null],
                'risk' => [
                    'score' => $score,
                    'level' => $level,
                    'scored' => true,
                    'breakdown' => [
                        'direct_exposure' => $level === 'CRITICAL' ? 100.0 : 0.0,
                        'indirect_exposure' => 0.0,
                        'exposure_direction' => 'inbound',
                        'propagated_sources' => [],
                    ],
                ],
                'counterparties' => [],
                'source_of_funds' => ['risk_summary' => 'low', 'top_sources' => []],
            ]],
            'not_found' => [],
        ];
    }

    private function publicAmlLow(): array
    {
        return $this->publicAmlResponse();
    }

    public function test_tron_address_check_runs_publicaml_and_stores_provider_results(): void
    {
        $this->fakeGoPlusClear();
        $user = User::factory()->create();

        $this->actingAs($user)->post('/checks/address', [
            'address' => self::TRON_ADDRESS,
            'chain_id' => 'tron',
        ])->assertRedirect();

        $check = Check::query()->where('subject', self::TRON_ADDRESS)->latest()->first();
        $this->assertNotNull($check);
        $this->assertSame(CheckStatus::Completed, $check->status);

        $publicaml = $check->providerResult(CheckProviderResult::PROVIDER_PUBLICAML);
        $this->assertNotNull($publicaml);
        $this->assertSame(CheckProviderResult::STATUS_COMPLETED, $publicaml->status);
        $this->assertSame('LOW', $publicaml->risk_level);

        $goplus = $check->providerResult(CheckProviderResult::PROVIDER_GOPLUS);
        $this->assertNotNull($goplus);
        $this->assertSame('completed', $goplus->status);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'intelapi.publicaml.org/v2/enrich'));
    }

    public function test_queued_publicaml_check_is_visible_as_pending_until_worker_runs(): void
    {
        $this->fakeGoPlusClear();
        Queue::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->post('/checks/address', [
            'address' => self::TRON_ADDRESS,
            'chain_id' => 'tron',
        ])->assertRedirect();

        $check = Check::query()->where('subject', self::TRON_ADDRESS)->latest()->firstOrFail();
        $publicAml = $check->providerResult(CheckProviderResult::PROVIDER_PUBLICAML);

        $this->assertNotNull($publicAml);
        $this->assertSame(CheckProviderResult::STATUS_PENDING, $publicAml->status);
        Queue::assertPushed(ProcessPublicAmlCheck::class);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'intelapi.publicaml.org/v2/enrich'));
    }

    public function test_repeated_submission_reuses_existing_check_while_publicaml_is_queued(): void
    {
        $this->fakeGoPlusClear();
        Queue::fake();
        $user = User::factory()->create();
        $payload = [
            'address' => self::TRON_ADDRESS,
            'chain_id' => 'tron',
        ];

        $first = $this->actingAs($user)->post('/checks/address', $payload);
        $second = $this->post('/checks/address', $payload);

        $this->assertSame($first->headers->get('Location'), $second->headers->get('Location'));
        $second->assertSessionHas('status', __('aml.duplicate_check_reused'));
        $this->assertSame(1, Check::query()->where('user_id', $user->id)->where('subject', self::TRON_ADDRESS)->count());
        Queue::assertPushed(ProcessPublicAmlCheck::class, 1);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/api/v1/address_security/'));
        $addressSecurityRequests = Http::recorded()
            ->filter(fn ($recorded) => str_contains($recorded[0]->url(), '/api/v1/address_security/'));
        $this->assertCount(1, $addressSecurityRequests);
    }

    public function test_rerun_forces_a_fresh_publicaml_request_instead_of_reusing_previous_result(): void
    {
        $this->fakeGoPlusClear($this->publicAmlResponse('HIGH', 80));
        $user = User::factory()->create();
        $previous = Check::factory()->create([
            'user_id' => $user->id,
            'type' => \App\Enums\CheckType::Address,
            'subject' => self::TRON_ADDRESS,
            'chain_id' => 'tron',
            'status' => CheckStatus::Completed,
        ]);
        $previous->providerResults()->create([
            'provider' => CheckProviderResult::PROVIDER_PUBLICAML,
            'status' => CheckProviderResult::STATUS_COMPLETED,
            'risk_score' => 5,
            'risk_level' => 'LOW',
            'payload' => ['risk' => ['score' => 5, 'level' => 'LOW']],
            'checked_at' => now(),
        ]);

        $this->actingAs($user)->post(route('checks.rerun', $previous))->assertRedirect();

        $fresh = Check::query()->where('previous_check_id', $previous->id)->firstOrFail();
        $publicAml = $fresh->providerResult(CheckProviderResult::PROVIDER_PUBLICAML);

        $this->assertNotNull($publicAml);
        $this->assertSame('HIGH', $publicAml->risk_level);
        $this->assertSame(80, $publicAml->risk_score);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'intelapi.publicaml.org/v2/enrich'));
    }

    public function test_report_delta_includes_publicaml_metrics(): void
    {
        $user = User::factory()->create();

        $previous = Check::factory()->create([
            'user_id' => $user->id,
            'status' => CheckStatus::Completed,
            'verdict' => CheckVerdict::Clear,
            'risk_score' => 10,
        ]);
        $previous->providerResults()->create([
            'provider' => CheckProviderResult::PROVIDER_PUBLICAML,
            'status' => 'completed',
            'risk_score' => 10,
            'risk_level' => 'LOW',
            'checked_at' => now(),
            'payload' => [
                'risk' => [
                    'level' => 'LOW',
                    'score' => 10,
                    'propagated_sources' => [['category' => 'exchange']],
                ],
            ],
        ]);

        $current = Check::factory()->create([
            'user_id' => $user->id,
            'status' => CheckStatus::Completed,
            'verdict' => CheckVerdict::Review,
            'risk_score' => 78,
            'previous_check_id' => $previous->id,
        ]);
        $current->providerResults()->create([
            'provider' => CheckProviderResult::PROVIDER_PUBLICAML,
            'status' => 'completed',
            'risk_score' => 78,
            'risk_level' => 'HIGH',
            'checked_at' => now(),
            'payload' => [
                'risk' => [
                    'level' => 'HIGH',
                    'score' => 78,
                    'propagated_sources' => [
                        ['category' => 'exchange'],
                        ['category' => 'mixer'],
                    ],
                ],
            ],
        ]);

        $data = app(\App\Services\Reports\CheckReportPresenter::class)->data($current->fresh());

        $this->assertNotNull($data['delta']);
        $this->assertEquals(['from' => 10, 'to' => 78], $data['delta']['publicaml']['score']);
        $this->assertSame('LOW', $data['delta']['publicaml']['level']['from']);
        $this->assertSame('HIGH', $data['delta']['publicaml']['level']['to']);
        $this->assertSame(['mixer'], $data['delta']['publicaml']['sources_added']);
        $this->assertNotEmpty($data['publicAml']['summary']);
        $this->assertArrayHasKey('coverage', $data['publicAml']);
        $this->assertArrayHasKey('score_components', $data['publicAml']);
    }

    public function test_api_show_exposes_provider_aggregation(): void
    {
        $this->fakeGoPlusClear();
        $user = User::factory()->create();

        $this->actingAs($user)->post('/checks/address', [
            'address' => self::TRON_ADDRESS,
            'chain_id' => 'tron',
        ])->assertRedirect();

        $check = Check::query()->where('subject', self::TRON_ADDRESS)->latest()->first();
        $this->assertNotNull($check);

        $token = $user->createToken('tests')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/checks/'.$check->id)
            ->assertOk()
            ->assertJsonPath('data.providers.publicaml.status', 'completed')
            ->assertJsonStructure([
                'data' => [
                    'providers' => [
                        'publicaml' => ['aggregation'],
                    ],
                ],
            ]);
    }

    public function test_bitcoin_check_is_finalized_by_publicaml_only(): void
    {
        config()->set('queue.default', 'sync');
        Http::fake([
            'https://intelapi.publicaml.org/*' => Http::response($this->publicAmlResponse('MEDIUM', 55.0, self::BTC_ADDRESS, 'BTC')),
        ]);

        $user = User::factory()->create();
        $check = app(\App\Services\Screening\ScreeningService::class)
            ->runAddress($user, self::BTC_ADDRESS, 'bitcoin');

        // Provider-only path: stays pending until the queued job runs.
        // With sync queue the job already ran inside dispatch().
        $check = $check->refresh();
        $this->assertSame(CheckStatus::Completed, $check->status);
        $this->assertSame(CheckVerdict::Review, $check->verdict);
        $this->assertSame(55, $check->risk_score);

        $goplus = $check->providerResult(CheckProviderResult::PROVIDER_GOPLUS);
        $this->assertSame('unsupported', $goplus->status);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'gopluslabs.io'));
    }

    public function test_goplus_failure_does_not_fail_check_when_publicaml_answers(): void
    {
        Http::fake([
            'https://api.gopluslabs.io/*' => Http::response(['error' => 'down'], 500),
            'https://intelapi.publicaml.org/*' => Http::response($this->publicAmlResponse('HIGH', 72.0, self::ETH_ADDRESS, 'ETH')),
            'https://api.trongrid.io/*' => Http::response(['data' => []], 200),
            'https://apilist.tronscanapi.com/*' => Http::response([], 200),
        ]);

        $user = User::factory()->create();
        $check = app(\App\Services\Screening\ScreeningService::class)
            ->runAddress($user, self::ETH_ADDRESS, '1');

        $check = $check->refresh();
        $this->assertSame(CheckStatus::Completed, $check->status);
        $this->assertSame(CheckVerdict::Review, $check->verdict);

        $goplus = $check->providerResult(CheckProviderResult::PROVIDER_GOPLUS);
        $this->assertSame('failed', $goplus->status);
        $this->assertNotNull($goplus->error);
    }

    public function test_publicaml_failure_keeps_goplus_verdict_and_marks_incomplete(): void
    {
        Http::fake([
            'https://api.gopluslabs.io/api/v1/address_security/*' => Http::response([
                'code' => 1,
                'message' => 'ok',
                'result' => [
                    'sanctioned' => '1',
                    'money_laundering' => '0',
                    'contract_address' => '0',
                ],
            ]),
            'https://api.trongrid.io/*' => Http::response(['data' => []], 200),
            'https://apilist.tronscanapi.com/*' => Http::response([], 200),
            'https://intelapi.publicaml.org/*' => Http::response(['error' => 'down'], 500),
        ]);

        $user = User::factory()->create();
        $check = app(\App\Services\Screening\ScreeningService::class)
            ->runAddress($user, self::TRON_ADDRESS, 'tron');

        $check = $check->refresh();
        // GoPlus block verdict must survive PublicAML failure.
        $this->assertSame(CheckStatus::Completed, $check->status);
        $this->assertSame(CheckVerdict::Block, $check->verdict);

        $publicaml = $check->providerResult(CheckProviderResult::PROVIDER_PUBLICAML);
        $this->assertNotNull($publicaml);
        $this->assertSame(CheckProviderResult::STATUS_FAILED, $publicaml->status);
        $this->assertTrue(collect($check->flags)->pluck('key')->contains('publicaml_failed'));
    }

    public function test_publicaml_disabled_keeps_legacy_behavior(): void
    {
        config()->set('publicaml.enabled', false);
        $this->fakeGoPlusClear();
        Http::fake([
            'https://api.gopluslabs.io/api/v1/address_security/*' => Http::response([
                'code' => 1,
                'message' => 'ok',
                'result' => ['sanctioned' => '0', 'money_laundering' => '0', 'contract_address' => '0'],
            ]),
            'https://api.trongrid.io/*' => Http::response(['data' => []], 200),
            'https://apilist.tronscanapi.com/*' => Http::response([], 200),
        ]);

        $user = User::factory()->create();
        $check = app(\App\Services\Screening\ScreeningService::class)
            ->runAddress($user, self::TRON_ADDRESS, 'tron');

        $check = $check->refresh();
        $this->assertSame(CheckStatus::Completed, $check->status);
        $this->assertNull($check->providerResult(CheckProviderResult::PROVIDER_PUBLICAML));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'intelapi.publicaml.org'));
    }

    public function test_pdf_does_not_call_publicaml_again(): void
    {
        $this->fakeGoPlusClear();
        $user = User::factory()->create();

        $check = app(\App\Services\Screening\ScreeningService::class)
            ->runAddress($user, self::TRON_ADDRESS, 'tron');
        $check = $check->refresh();
        $this->assertSame(CheckStatus::Completed, $check->status);

        $publicAmlCalls = 0;
        Http::fake([
            'https://api.gopluslabs.io/*' => Http::response(['code' => 1, 'message' => 'ok', 'result' => []]),
            'https://api.trongrid.io/*' => Http::response(['data' => []], 200),
            'https://apilist.tronscanapi.com/*' => Http::response([], 200),
            'https://intelapi.publicaml.org/*' => function () use (&$publicAmlCalls) {
                $publicAmlCalls++;

                return Http::response($this->publicAmlLow());
            },
        ]);

        $this->actingAs($user)->get(route('checks.pdf', [$check, 'variant' => 'full']));
        $this->actingAs($user)->get(route('checks.pdf', [$check, 'variant' => 'full']));

        // PublicAML was called once during screening; PDF reads stored results.
        $this->assertSame(0, $publicAmlCalls);
    }

    public function test_process_publicaml_job_is_idempotent_for_fresh_result(): void
    {
        $user = User::factory()->create();
        $check = Check::factory()->create([
            'user_id' => $user->id,
            'type' => \App\Enums\CheckType::Address,
            'subject' => self::TRON_ADDRESS,
            'chain_id' => 'tron',
            'status' => CheckStatus::Completed,
            'verdict' => CheckVerdict::Clear,
            'risk_score' => 0,
        ]);

        CheckProviderResult::query()->create([
            'check_id' => $check->id,
            'provider' => CheckProviderResult::PROVIDER_PUBLICAML,
            'status' => CheckProviderResult::STATUS_COMPLETED,
            'risk_level' => 'LOW',
            'risk_score' => 5,
            'checked_at' => now(),
        ]);

        Http::fake();
        (new ProcessPublicAmlCheck($check->id))->handle(
            app(\App\Services\PublicAml\PublicAmlService::class),
            app(\App\Services\Risk\ProviderAggregationService::class),
            app(\App\Services\Ops\ActivityLogger::class),
        );

        Http::assertNothingSent();
    }

    public function test_check_status_endpoint_exposes_publicaml_status(): void
    {
        $user = User::factory()->create();
        $check = Check::factory()->create([
            'user_id' => $user->id,
            'type' => \App\Enums\CheckType::Address,
            'subject' => self::TRON_ADDRESS,
            'chain_id' => 'tron',
            'status' => CheckStatus::Completed,
        ]);
        CheckProviderResult::query()->create([
            'check_id' => $check->id,
            'provider' => CheckProviderResult::PROVIDER_PUBLICAML,
            'status' => CheckProviderResult::STATUS_COMPLETED,
            'checked_at' => now(),
        ]);

        $this->actingAs($user)
            ->getJson(route('checks.status', $check))
            ->assertOk()
            ->assertJsonPath('publicaml_status', 'completed');
    }
}
