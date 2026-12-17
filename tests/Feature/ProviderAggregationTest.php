<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace Tests\Feature;

use App\Enums\CheckStatus;
use App\Enums\CheckType;
use App\Enums\CheckVerdict;
use App\Models\Check;
use App\Models\CheckProviderResult;
use App\Models\User;
use App\Services\Risk\ProviderAggregationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProviderAggregationTest extends TestCase
{
    use RefreshDatabase;

    private ProviderAggregationService $aggregation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->aggregation = app(ProviderAggregationService::class);
    }

    private function walletCheck(array $attrs = []): Check
    {
        return Check::factory()->create(array_merge([
            'user_id' => User::factory(),
            'type' => CheckType::Address,
            'subject' => '0x'.str_repeat('a', 40),
            'chain_id' => '1',
            'status' => CheckStatus::Completed,
            'verdict' => CheckVerdict::Clear,
            'risk_score' => 0,
            'flags' => [],
            'raw_response' => [],
        ], $attrs));
    }

    private function publicAmlResult(Check $check, string $status, array $payload = [], ?string $level = null, ?int $score = null): CheckProviderResult
    {
        return CheckProviderResult::query()->create([
            'check_id' => $check->id,
            'provider' => CheckProviderResult::PROVIDER_PUBLICAML,
            'status' => $status,
            'risk_level' => $level,
            'risk_score' => $score,
            'payload' => $payload,
            'checked_at' => now(),
        ]);
    }

    public function test_critical_publicaml_blocks_clear_check(): void
    {
        $check = $this->walletCheck();
        $this->publicAmlResult($check, 'completed', [
            'risk' => ['score' => 100.0, 'level' => 'CRITICAL', 'breakdown' => ['direct_exposure' => 100, 'indirect_exposure' => 0, 'propagated_sources' => []]],
            'label' => 'Bad Actor',
            'sanction_direct' => false,
            'issuer_freeze' => false,
            'tainted_funding' => false,
        ], 'CRITICAL', 100);

        $check = $this->aggregation->finalize($check);

        $this->assertSame(CheckVerdict::Block, $check->verdict);
        $this->assertSame(100, $check->risk_score);
        $keys = collect($check->flags)->pluck('key');
        $this->assertTrue($keys->contains('publicaml_critical'));
    }

    public function test_sanction_direct_blocks_even_without_critical_level(): void
    {
        $check = $this->walletCheck();
        $this->publicAmlResult($check, 'completed', [
            'risk' => ['score' => 95.0, 'level' => 'HIGH', 'breakdown' => []],
            'label' => 'Sanctioned',
            'sanction_direct' => true,
            'issuer_freeze' => false,
            'tainted_funding' => false,
        ], 'HIGH', 95);

        $check = $this->aggregation->finalize($check);

        $this->assertSame(CheckVerdict::Block, $check->verdict);
        $this->assertSame(100, $check->risk_score);
        $this->assertTrue(collect($check->flags)->pluck('key')->contains('publicaml_sanction_direct'));
    }

    public function test_high_publicaml_escalates_clear_to_review(): void
    {
        $check = $this->walletCheck();
        $this->publicAmlResult($check, 'completed', [
            'risk' => ['score' => 78.0, 'level' => 'HIGH', 'breakdown' => []],
            'label' => null,
            'sanction_direct' => false,
            'issuer_freeze' => false,
            'tainted_funding' => false,
        ], 'HIGH', 78);

        $check = $this->aggregation->finalize($check);

        $this->assertSame(CheckVerdict::Review, $check->verdict);
        $this->assertSame(78, $check->risk_score);
    }

    public function test_medium_publicaml_review_with_score(): void
    {
        $check = $this->walletCheck();
        $this->publicAmlResult($check, 'completed', [
            'risk' => ['score' => 45.0, 'level' => 'MEDIUM', 'breakdown' => []],
        ], 'MEDIUM', 45);

        $check = $this->aggregation->finalize($check);

        $this->assertSame(CheckVerdict::Review, $check->verdict);
        $this->assertSame(45, $check->risk_score);
    }

    public function test_low_publicaml_does_not_change_clear(): void
    {
        $check = $this->walletCheck();
        $this->publicAmlResult($check, 'completed', [
            'risk' => ['score' => 10.0, 'level' => 'LOW', 'breakdown' => []],
        ], 'LOW', 10);

        $check = $this->aggregation->finalize($check);

        $this->assertSame(CheckVerdict::Clear, $check->verdict);
        $this->assertSame(0, $check->risk_score);
    }

    public function test_goplus_block_not_lowered_by_publicaml_low(): void
    {
        $check = $this->walletCheck([
            'verdict' => CheckVerdict::Block,
            'risk_score' => 100,
            'flags' => [['key' => 'sanctioned', 'value' => '1', 'severity' => 'block']],
        ]);
        $this->publicAmlResult($check, 'completed', [
            'risk' => ['score' => 0.0, 'level' => 'LOW', 'breakdown' => []],
        ], 'LOW', 0);

        $check = $this->aggregation->finalize($check);

        $this->assertSame(CheckVerdict::Block, $check->verdict);
        $this->assertSame(100, $check->risk_score);
        $keys = collect($check->flags)->pluck('key');
        $this->assertTrue($keys->contains('sanctioned'));
        $this->assertFalse($keys->contains('publicaml_critical'));
    }

    public function test_goplus_review_strengthened_by_publicaml_high(): void
    {
        $check = $this->walletCheck([
            'verdict' => CheckVerdict::Review,
            'risk_score' => 35,
            'flags' => [['key' => 'mixer', 'value' => '1', 'severity' => 'review']],
        ]);
        $this->publicAmlResult($check, 'completed', [
            'risk' => ['score' => 80.0, 'level' => 'HIGH', 'breakdown' => []],
        ], 'HIGH', 80);

        $check = $this->aggregation->finalize($check);

        $this->assertSame(CheckVerdict::Review, $check->verdict);
        $this->assertSame(80, $check->risk_score);
        $keys = collect($check->flags)->pluck('key');
        $this->assertTrue($keys->contains('mixer'));
        $this->assertTrue($keys->contains('publicaml_high'));
    }

    public function test_not_found_is_not_clean(): void
    {
        $check = $this->walletCheck();
        $this->publicAmlResult($check, 'not_found', ['note' => 'no_data'], null, null);

        $check = $this->aggregation->finalize($check);

        $this->assertSame(CheckStatus::Completed, $check->status);
        $this->assertSame(CheckVerdict::Clear, $check->verdict);
        $flag = collect($check->flags)->firstWhere('key', 'publicaml_not_found');
        $this->assertNotNull($flag);
        $this->assertSame('info', $flag['severity']);
    }

    public function test_failed_provider_is_incomplete_not_failed_check(): void
    {
        $check = $this->walletCheck([
            'status' => CheckStatus::Pending,
            'verdict' => null,
            'risk_score' => 0,
        ]);
        $this->publicAmlResult($check, 'failed', [], null, null);
        $result = $check->providerResult(CheckProviderResult::PROVIDER_PUBLICAML);
        $result->update(['error' => 'HTTP 500']);

        $check = $this->aggregation->finalize($check->refresh());

        // No provider answered -> stays pending (job failure path owns it).
        $this->assertSame(CheckStatus::Pending, $check->status);
        $this->assertTrue(collect($check->flags ?? [])->pluck('key')->contains('publicaml_failed'));
    }

    public function test_pending_check_completes_from_publicaml_only(): void
    {
        $check = $this->walletCheck([
            'status' => CheckStatus::Pending,
            'verdict' => null,
            'risk_score' => 0,
        ]);
        CheckProviderResult::query()->create([
            'check_id' => $check->id,
            'provider' => CheckProviderResult::PROVIDER_GOPLUS,
            'status' => 'unsupported',
            'checked_at' => now(),
        ]);
        $this->publicAmlResult($check, 'completed', [
            'risk' => ['score' => 60.0, 'level' => 'MEDIUM', 'breakdown' => []],
        ], 'MEDIUM', 60);

        $check = $this->aggregation->finalize($check->refresh());

        $this->assertSame(CheckStatus::Completed, $check->status);
        $this->assertSame(CheckVerdict::Review, $check->verdict);
        $this->assertSame(60, $check->risk_score);
    }

    public function test_manual_override_verdict_is_respected(): void
    {
        $check = $this->walletCheck([
            'verdict' => CheckVerdict::Manual,
            'override' => ['verdict_locked' => true, 'by' => 1, 'at' => now()->toIso8601String(), 'note' => 'ok'],
        ]);
        $this->publicAmlResult($check, 'completed', [
            'risk' => ['score' => 100.0, 'level' => 'CRITICAL', 'breakdown' => []],
        ], 'CRITICAL', 100);

        // recompute keeps manual verdict? verdictRank(Manual)=0 < Block=2 →
        // escalation-only merge would raise it. Locked verdict must win.
        $check = $this->aggregation->recompute($check);

        $this->assertSame(CheckVerdict::Manual, $check->verdict);
    }

    public function test_sanctioned_counterparty_escalates_to_review(): void
    {
        $check = $this->walletCheck();
        $this->publicAmlResult($check, 'completed', [
            'risk' => ['score' => 10.0, 'level' => 'LOW', 'breakdown' => []],
            'counterparties' => [
                ['address' => '0xabc', 'sanctioned' => true, 'category' => 'exchange'],
            ],
        ], 'LOW', 10);

        $check = $this->aggregation->finalize($check);

        $this->assertSame(CheckVerdict::Review, $check->verdict);
        $this->assertTrue(collect($check->flags)->pluck('key')->contains('publicaml_counterparty_sanctioned'));
    }

    public function test_risky_category_escalates_to_review(): void
    {
        $check = $this->walletCheck();
        $this->publicAmlResult($check, 'completed', [
            'risk' => ['score' => 5.0, 'level' => 'LOW', 'breakdown' => []],
            'axes' => ['business' => ['category' => 'mixer', 'source' => 'test']],
        ], 'LOW', 5);

        $check = $this->aggregation->finalize($check);

        $this->assertSame(CheckVerdict::Review, $check->verdict);
        $this->assertTrue(collect($check->flags)->pluck('key')->contains('publicaml_risky_category'));
    }

    public function test_stale_activity_is_info_flag_only(): void
    {
        $check = $this->walletCheck();
        $this->publicAmlResult($check, 'completed', [
            'risk' => ['score' => 10.0, 'level' => 'LOW', 'breakdown' => []],
            'activity' => ['first_block' => '2020-01-01', 'last_block' => '2020-06-01'],
        ], 'LOW', 10);

        $check = $this->aggregation->finalize($check);

        $this->assertSame(CheckVerdict::Clear, $check->verdict);
        $flag = collect($check->flags)->firstWhere('key', 'publicaml_stale_activity');
        $this->assertNotNull($flag);
        $this->assertSame('info', $flag['severity']);
    }

    public function test_completed_check_with_only_failed_providers_is_not_clear(): void
    {
        $check = $this->walletCheck();
        $this->publicAmlResult($check, 'failed', [], null, null);

        $check = $this->aggregation->finalize($check);

        $this->assertSame(CheckVerdict::Review, $check->verdict);
        $this->assertTrue(collect($check->flags)->pluck('key')->contains('coverage_incomplete'));
    }

    public function test_partial_provider_failure_adds_coverage_flag(): void
    {
        $check = $this->walletCheck();
        $this->publicAmlResult($check, 'completed', [
            'risk' => ['score' => 10.0, 'level' => 'LOW', 'breakdown' => []],
        ], 'LOW', 10);
        CheckProviderResult::query()->create([
            'check_id' => $check->id,
            'provider' => CheckProviderResult::PROVIDER_TRONGRID,
            'status' => 'failed',
            'checked_at' => now(),
        ]);

        $check = $this->aggregation->finalize($check->refresh());

        $this->assertSame(CheckVerdict::Clear, $check->verdict);
        $flag = collect($check->flags)->firstWhere('key', 'coverage_incomplete');
        $this->assertNotNull($flag);
        $this->assertSame('info', $flag['severity']);
    }

    public function test_recompute_is_idempotent_for_publicaml_flags(): void
    {
        $check = $this->walletCheck();
        $this->publicAmlResult($check, 'completed', [
            'risk' => ['score' => 78.0, 'level' => 'HIGH', 'breakdown' => []],
        ], 'HIGH', 78);

        $check = $this->aggregation->finalize($check);
        $check = $this->aggregation->finalize($check->refresh());

        $keys = collect($check->flags)->pluck('key')->filter(fn ($k) => str_starts_with($k, 'publicaml_'));
        $this->assertSame(1, $keys->count());
    }
}
