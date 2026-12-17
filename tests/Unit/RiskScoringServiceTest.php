<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace Tests\Unit;

use App\Enums\CheckType;
use App\Enums\CheckVerdict;
use App\Services\Risk\RiskScoringService;
use PHPUnit\Framework\TestCase;

class RiskScoringServiceTest extends TestCase
{
    public function test_sanctioned_address_is_blocked(): void
    {
        $result = (new RiskScoringService)->score(CheckType::Address, [
            'sanctioned' => '1',
            'money_laundering' => '0',
        ]);

        $this->assertSame(CheckVerdict::Block, $result['verdict']);
        $this->assertSame(100, $result['score']);
    }

    public function test_clean_address_is_clear(): void
    {
        $result = (new RiskScoringService)->score(CheckType::Address, [
            'sanctioned' => '0',
            'money_laundering' => '0',
            'mixer' => '0',
        ]);

        $this->assertSame(CheckVerdict::Clear, $result['verdict']);
        $this->assertSame(0, $result['score']);
    }

    public function test_mixer_address_is_review(): void
    {
        $result = (new RiskScoringService)->score(CheckType::Address, [
            'mixer' => '1',
        ]);

        $this->assertSame(CheckVerdict::Review, $result['verdict']);
    }

    public function test_phishing_site_is_blocked(): void
    {
        $result = (new RiskScoringService)->score(CheckType::Phishing, [
            'phishing_site' => 1,
        ]);

        $this->assertSame(CheckVerdict::Block, $result['verdict']);
    }

    public function test_scan_spam_axes_are_info_only(): void
    {
        $result = (new RiskScoringService)->score(CheckType::Scan, [
            'scan_time' => '2026-01-01 00:00:00',
            'token_attention' => ['risk_num' => 1790],
            'nft_attention' => ['risk_num' => 12],
        ]);

        $this->assertSame(CheckVerdict::Clear, $result['verdict']);
        $this->assertSame(0, $result['score']);
        $this->assertContains('token_attention', array_column($result['flags'], 'key'));
        $this->assertSame('info', $result['flags'][0]['severity']);
    }

    public function test_scan_hard_axis_still_reviews(): void
    {
        $result = (new RiskScoringService)->score(CheckType::Scan, [
            'risky_address_interaction' => ['risk_num' => 2],
            'token_attention' => ['risk_num' => 500],
        ]);

        $this->assertSame(CheckVerdict::Review, $result['verdict']);
        $this->assertContains('risky_address_interaction', array_column($result['flags'], 'key'));
    }

    public function test_token_approval_security_malicious_behavior_blocks(): void
    {
        $result = (new RiskScoringService)->score(CheckType::Token, [
            '0xabc' => ['is_honeypot' => '0'],
            'approval_security' => [
                '0xabc' => [
                    'malicious_behavior' => ['reinit'],
                    'trust_list' => '0',
                ],
            ],
        ]);

        $this->assertSame(CheckVerdict::Block, $result['verdict']);
        $this->assertContains('approval_malicious_behavior', array_column($result['flags'], 'key'));
    }

    public function test_token_approval_security_risky_approval_reviews(): void
    {
        $result = (new RiskScoringService)->score(CheckType::Token, [
            '0xabc' => ['is_honeypot' => '0'],
            'approval_security' => [
                '0xabc' => [
                    'risky_approval' => ['value' => '1', 'risk' => 'can drain'],
                    'trust_list' => '1',
                ],
            ],
        ]);

        $this->assertSame(CheckVerdict::Review, $result['verdict']);
        $keys = array_column($result['flags'], 'key');
        $this->assertContains('risky_approval', $keys);
        $this->assertContains('approval_trust_list', $keys);
    }

    public function test_dapp_not_found_is_review_not_failure(): void
    {
        $result = (new RiskScoringService)->score(CheckType::Dapp, [
            'not_found' => true,
        ]);

        $this->assertSame(CheckVerdict::Review, $result['verdict']);
        $this->assertContains('dapp_not_found', array_column($result['flags'], 'key'));
    }
}
