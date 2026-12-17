<?php

namespace Tests\Unit;

use App\Enums\CheckType;
use App\Models\Check;
use App\Models\CheckProviderResult;
use App\Services\Checks\ProviderCoverageService;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

class ProviderCoverageServiceTest extends TestCase
{
    public function test_coverage_counts_expected_sources_and_marks_unmapped_chains_unknown(): void
    {
        config()->set('publicaml.enabled', true);
        config()->set('publicaml.chains', ['tron' => 'TRON']);
        config()->set('goplus.chains', ['tron' => 'Tron']);
        config()->set('goplus.unsupported_chains', []);

        $check = new Check(['type' => CheckType::Address, 'chain_id' => 'tron']);
        $check->setRelation('providerResults', new Collection([
            new CheckProviderResult([
                'provider' => CheckProviderResult::PROVIDER_PUBLICAML,
                'status' => CheckProviderResult::STATUS_COMPLETED,
            ]),
            new CheckProviderResult([
                'provider' => CheckProviderResult::PROVIDER_GOPLUS,
                'status' => CheckProviderResult::STATUS_COMPLETED,
            ]),
        ]));
        $coverage = (new ProviderCoverageService)->summary($check, ['fetched_at' => '2025-01-01T00:00:00Z']);

        $this->assertSame(3, $coverage['total']);
        $this->assertSame(3, $coverage['answered']);
        $this->assertFalse($coverage['incomplete']);
        $this->assertFalse($coverage['waiting']);

        $pending = new Check(['type' => CheckType::Address, 'chain_id' => 'tron']);
        $pending->setRelation('providerResults', new Collection([
            new CheckProviderResult([
                'provider' => CheckProviderResult::PROVIDER_PUBLICAML,
                'status' => CheckProviderResult::STATUS_PENDING,
                'created_at' => now()->subMinutes(5),
            ]),
            new CheckProviderResult([
                'provider' => CheckProviderResult::PROVIDER_GOPLUS,
                'status' => CheckProviderResult::STATUS_COMPLETED,
            ]),
        ]));
        $coverage = (new ProviderCoverageService)->summary($pending, ['fetched_at' => '2025-01-01T00:00:00Z']);

        $this->assertTrue($coverage['incomplete']);
        $this->assertTrue($coverage['waiting']);
        $this->assertSame(2, $coverage['answered']);

        $unknown = new Check(['type' => CheckType::Address, 'chain_id' => 'unmapped']);
        $unknown->setRelation('providerResults', new Collection);
        $coverage = (new ProviderCoverageService)->summary($unknown, []);

        $this->assertTrue($coverage['unknown']);
        $this->assertSame(0, $coverage['total']);
    }
}
