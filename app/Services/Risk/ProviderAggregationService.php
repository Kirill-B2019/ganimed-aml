<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace App\Services\Risk;

use App\Enums\CheckStatus;
use App\Enums\CheckType;
use App\Enums\CheckVerdict;
use App\Models\Check;
use App\Models\CheckProviderResult;
use App\Services\Ops\ActivityLogger;
use App\Jobs\DispatchAmlWebhookJob;

/**
 * Central aggregation of all provider results into the check verdict.
 *
 * PublicAML is the primary instrument: its risk score/level form the
 * baseline. GoPlus flags and on-chain hygiene only strengthen (escalate)
 * the outcome — they never lower it.
 */
class ProviderAggregationService
{
    public function __construct(
        private RiskScoringService $scoring,
        private ActivityLogger $activity,
    ) {}

    /**
     * Recompute verdict/risk_score/flags from all provider results.
     * Escalation-only: the outcome can move up, never down.
     */
    public function recompute(Check $check): Check
    {
        $check->loadMissing('providerResults');

        if (! in_array($check->status, [CheckStatus::Pending, CheckStatus::Completed], true)) {
            return $check;
        }

        [$verdict, $score, $flags, $signals, $notes] = $this->aggregate($check);

        // No provider signal keeps the stored (GoPlus/on-chain) outcome;
        // escalation-only: the outcome can move up, never down.
        $baseVerdict = $check->verdict;
        $baseScore = (int) ($check->risk_score ?? 0);

        if ($verdict === null || Check::verdictRank($verdict) < Check::verdictRank($baseVerdict)) {
            $verdict = $baseVerdict;
        }
        // A locked (analyst) verdict is never changed by providers.
        if ($check->verdictIsLocked() && $baseVerdict !== null) {
            $verdict = $baseVerdict;
        }
        $score = max($score, $baseScore);

        // Merge flags: keep existing (GoPlus/on-chain), replace publicaml_*.
        $existing = is_array($check->flags) ? $check->flags : [];
        $existing = array_values(array_filter(
            $existing,
            fn ($f) => ! is_array($f) || ! str_starts_with((string) ($f['key'] ?? ''), 'publicaml_')
        ));
        $flags = array_merge($existing, $flags);

        $changed = $check->isPending()
            || $check->verdict !== $verdict
            || (int) $check->risk_score !== $score
            || $check->flags !== $flags;

        if ($changed) {
            $check->update([
                'verdict' => $verdict,
                'risk_score' => $score,
                'flags' => $flags,
                'error_message' => null,
            ]);
        }

        $this->storeAggregation($check, $signals, $notes);

        return $check->refresh();
    }

    /**
     * If the check is still pending after aggregation (provider-only
     * path, e.g. Bitcoin), finalize it and notify.
     */
    public function finalize(Check $check): Check
    {
        $before = [
            'verdict' => $check->verdict?->value,
            'score' => $check->risk_score,
        ];
        $check = $this->recompute($check);

        if ($check->isPending()) {
            // No provider produced a verdict — complete only when at
            // least one provider answered; otherwise stay pending.
            $answered = $check->providerResults()
                ->whereIn('status', [
                    CheckProviderResult::STATUS_COMPLETED,
                    CheckProviderResult::STATUS_NOT_FOUND,
                ])
                ->exists();

            if (! $answered) {
                return $check;
            }

            $check->update([
                'status' => CheckStatus::Completed,
                'verdict' => $check->verdict ?? CheckVerdict::Clear,
                'risk_score' => $check->risk_score ?? 0,
                'error_message' => null,
            ]);
            $this->notify($check->refresh(), 'check.completed');
            $this->activity->record($check->user, 'provider_aggregated', $check);

            return $check->refresh();
        }

        $escalated = ($before['verdict'] ?? null) !== ($check->verdict?->value)
            || (int) ($before['score'] ?? 0) !== (int) ($check->risk_score ?? 0);

        if ($escalated) {
            $this->notify($check, 'check.provider_completed');
            $this->activity->record($check->user, 'provider_aggregated', $check);
        }

        return $check->refresh();
    }

    /**
     * @return array{0: ?CheckVerdict, 1: int, 2: list<array{key: string, value: mixed, severity: string}>, 3: list<array<string, mixed>>, 4: list<string>}
     */
    private function aggregate(Check $check): array
    {
        $verdict = null;
        $score = 0;
        $flags = [];
        $signals = [];
        $notes = [];

        $publicAml = $check->providerResult(CheckProviderResult::PROVIDER_PUBLICAML);
        if ($publicAml) {
            [$v, $s, $f, $sig, $note] = $this->publicAmlContribution($publicAml);
            $verdict = $this->maxVerdict($verdict, $v);
            $score = max($score, $s);
            $flags = array_merge($flags, $f);
            $signals[] = $sig;
            if ($note !== null) {
                $notes[] = $note;
            }
        }

        // Coverage: providers that failed or are stuck pending mean the
        // result is incomplete. When no provider answered at all the
        // check must not stay Clear.
        [$coverageFlags, $coverageNote, $coverageAnswered] = $this->coverageContribution($check);
        $flags = array_merge($flags, $coverageFlags);
        if ($coverageNote !== null) {
            $notes[] = $coverageNote;
        }
        // A completed check with zero provider answers must not stay
        // Clear — nothing was actually verified.
        if (! $coverageAnswered && $check->isCompleted()) {
            $verdict = $this->maxVerdict($verdict, CheckVerdict::Review);
            $score = max($score, RiskScoringService::REVIEW_BASE);
        }

        // GoPlus contribution is already materialized in check.flags /
        // verdict / risk_score by ScreeningService — it participates via
        // the escalation-only merge in recompute().

        return [$verdict, $score, $flags, $signals, $notes];
    }

    /**
     * @return array{0: ?CheckVerdict, 1: int, 2: list<array{key: string, value: mixed, severity: string}>, 3: array<string, mixed>, 4: ?string}
     */
    private function publicAmlContribution(CheckProviderResult $result): array
    {
        $payload = is_array($result->payload) ? $result->payload : [];
        $risk = is_array($payload['risk'] ?? null) ? $payload['risk'] : [];
        $level = $result->risk_level ?? ($risk['level'] ?? null);
        $rawScore = $result->risk_score ?? (isset($risk['score']) ? (int) round((float) $risk['score']) : null);

        $signal = [
            'provider' => 'publicaml',
            'status' => $result->status,
            'risk_score' => $rawScore,
            'risk_level' => $level,
            'checked_at' => $result->checked_at?->toIso8601String(),
        ];

        $flags = [];
        $verdict = null;
        $score = 0;
        $note = null;

        switch ($result->status) {
            case CheckProviderResult::STATUS_COMPLETED:
                [$verdict, $score, $flags] = $this->scorePublicAmlRisk(
                    $level,
                    $rawScore,
                    $payload,
                );
                break;

            case CheckProviderResult::STATUS_NOT_FOUND:
                $flags[] = ['key' => 'publicaml_not_found', 'value' => 'not_found', 'severity' => 'info'];
                $note = 'publicaml_not_found';
                break;

            case CheckProviderResult::STATUS_FAILED:
                $flags[] = ['key' => 'publicaml_failed', 'value' => $result->error, 'severity' => 'info'];
                $note = 'publicaml_failed';
                break;

            case CheckProviderResult::STATUS_UNSUPPORTED:
                $flags[] = ['key' => 'publicaml_unsupported', 'value' => $result->error, 'severity' => 'info'];
                $note = 'publicaml_unsupported';
                break;

            default:
                $flags[] = ['key' => 'publicaml_pending', 'value' => $result->status, 'severity' => 'info'];
                $note = 'publicaml_pending';
        }

        $signal['verdict'] = $verdict?->value;
        $signal['score'] = $score;
        $signal['flags'] = array_column($flags, 'key');

        return [$verdict, $score, $flags, $signal, $note];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{0: ?CheckVerdict, 1: int, 2: list<array{key: string, value: mixed, severity: string}>}
     */
    private function scorePublicAmlRisk(?string $level, ?int $score, array $payload): array
    {
        $flags = [];
        $verdict = null;
        $outScore = 0;
        $scoring = config('publicaml.scoring', []);
        $isArray = is_array($scoring) ? $scoring : [];

        $sanctionDirect = (bool) ($payload['sanction_direct'] ?? false);
        $issuerFreeze = (bool) ($payload['issuer_freeze'] ?? false);
        $taintedFunding = (bool) ($payload['tainted_funding'] ?? false);
        $counterpartySanctioned = $this->hasSanctionedCounterparty($payload);
        $riskyCategory = $this->riskyCategory($payload);
        $staleDays = $this->activityAgeDays($payload);

        $normalized = strtoupper((string) $level);
        $levelScore = $score ?? 0;
        $scoreLevels = is_array($isArray['score_levels'] ?? null) ? $isArray['score_levels'] : ['MEDIUM', 'HIGH', 'CRITICAL'];

        if ($normalized === 'CRITICAL' && ($isArray['critical_blocks'] ?? true)) {
            $flags[] = ['key' => 'publicaml_critical', 'value' => $levelScore, 'severity' => 'block'];
            $verdict = CheckVerdict::Block;
            $outScore = max($outScore, RiskScoringService::BLOCK_SCORE);
        } elseif ($normalized === 'HIGH') {
            $severity = ($isArray['high_blocks'] ?? false) ? 'block' : 'review';
            $flags[] = ['key' => 'publicaml_high', 'value' => $levelScore, 'severity' => $severity];
            $verdict = ($isArray['high_blocks'] ?? false) ? CheckVerdict::Block : CheckVerdict::Review;
        } elseif ($normalized === 'MEDIUM') {
            $flags[] = ['key' => 'publicaml_medium', 'value' => $levelScore, 'severity' => 'review'];
            $verdict = CheckVerdict::Review;
        }

        if ($sanctionDirect && ($isArray['sanction_direct_blocks'] ?? true)) {
            $flags[] = ['key' => 'publicaml_sanction_direct', 'value' => $payload['label'] ?? 'sanction', 'severity' => 'block'];
            if (Check::verdictRank(CheckVerdict::Block) > Check::verdictRank($verdict)) {
                $verdict = CheckVerdict::Block;
            }
            $outScore = max($outScore, RiskScoringService::BLOCK_SCORE);
        }

        if ($issuerFreeze && ($isArray['issuer_freeze_reviews'] ?? true)) {
            $flags[] = ['key' => 'publicaml_issuer_freeze', 'value' => $payload['axes']['asset_control']['issuers'] ?? null, 'severity' => 'review'];
            if (Check::verdictRank(CheckVerdict::Review) > Check::verdictRank($verdict)) {
                $verdict = CheckVerdict::Review;
            }
        }

        if ($taintedFunding && ($isArray['tainted_funding_reviews'] ?? true)) {
            $sof = is_array($payload['source_of_funds'] ?? null) ? $payload['source_of_funds'] : [];
            $flags[] = ['key' => 'publicaml_tainted_funding', 'value' => $sof['risk_summary'] ?? 'tainted', 'severity' => 'review'];
            if (Check::verdictRank(CheckVerdict::Review) > Check::verdictRank($verdict)) {
                $verdict = CheckVerdict::Review;
            }
        }

        if ($counterpartySanctioned && ($isArray['counterparty_sanctioned_reviews'] ?? true)) {
            $flags[] = ['key' => 'publicaml_counterparty_sanctioned', 'value' => 'counterparty', 'severity' => 'review'];
            if (Check::verdictRank(CheckVerdict::Review) > Check::verdictRank($verdict)) {
                $verdict = CheckVerdict::Review;
            }
        }

        if ($riskyCategory !== null && ($isArray['risky_category_reviews'] ?? true)) {
            $flags[] = ['key' => 'publicaml_risky_category', 'value' => $riskyCategory, 'severity' => 'review'];
            if (Check::verdictRank(CheckVerdict::Review) > Check::verdictRank($verdict)) {
                $verdict = CheckVerdict::Review;
            }
        }

        $staleThreshold = (int) ($isArray['stale_days'] ?? 730);
        if ($staleDays !== null && $staleDays > $staleThreshold) {
            $flags[] = ['key' => 'publicaml_stale_activity', 'value' => $staleDays, 'severity' => 'info'];
        }

        // Propagation hops: distant (>=3 hops) sources are informational.
        $sources = is_array($payload['risk']['propagated_sources'] ?? null) ? $payload['risk']['propagated_sources'] : [];
        $minHops = null;
        foreach ($sources as $src) {
            if (is_array($src) && isset($src['hops']) && is_numeric($src['hops'])) {
                $h = (int) $src['hops'];
                $minHops = $minHops === null ? $h : min($minHops, $h);
            }
        }
        if ($minHops !== null && $minHops >= 3) {
            $flags[] = ['key' => 'publicaml_indirect_only', 'value' => $minHops, 'severity' => 'info'];
        }

        if ($verdict !== null && in_array($normalized, $scoreLevels, true)) {
            $outScore = max($outScore, $levelScore);
        }

        return [$verdict, $outScore, $flags];
    }

    /**
     * Provider coverage: a failed/pending provider means the check is
     * incomplete; zero answered providers means nothing was verified.
     *
     * @return array{0: list<array{key: string, value: mixed, severity: string}>, 1: ?string, 2: bool}
     */
    private function coverageContribution(Check $check): array
    {
        $results = $check->providerResults;
        if ($results->isEmpty()) {
            // Legacy checks without provider rows: GoPlus/on-chain data
            // already lives on the check itself.
            return [[], null, true];
        }

        $answered = $results->filter(fn (CheckProviderResult $r) => in_array($r->status, [
            CheckProviderResult::STATUS_COMPLETED,
            CheckProviderResult::STATUS_NOT_FOUND,
        ], true));
        $incomplete = $results->filter(fn (CheckProviderResult $r) => in_array($r->status, [
            CheckProviderResult::STATUS_FAILED,
            CheckProviderResult::STATUS_PROCESSING,
            CheckProviderResult::STATUS_PENDING,
        ], true));

        if ($answered->isEmpty()) {
            return [
                [['key' => 'coverage_incomplete', 'value' => 'no_provider_answered', 'severity' => 'review']],
                'coverage_no_provider',
                false,
            ];
        }

        // 'unsupported' is by design (e.g. GoPlus on Bitcoin) — not a gap.
        if ($incomplete->isNotEmpty()) {
            $names = $incomplete->pluck('provider')->unique()->values()->all();

            return [
                [['key' => 'coverage_incomplete', 'value' => implode(',', $names), 'severity' => 'info']],
                'coverage_partial',
                true,
            ];
        }

        return [[], null, true];
    }

    private function maxVerdict(?CheckVerdict $a, ?CheckVerdict $b): ?CheckVerdict
    {
        if ($a === null) {
            return $b;
        }
        if ($b === null) {
            return $a;
        }

        return Check::verdictRank($b) > Check::verdictRank($a) ? $b : $a;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function hasSanctionedCounterparty(array $payload): bool
    {
        $counterparties = is_array($payload['counterparties'] ?? null) ? $payload['counterparties'] : [];
        foreach ($counterparties as $cp) {
            if (is_array($cp) && ($cp['sanctioned'] ?? false) === true) {
                return true;
            }
        }

        return false;
    }

    /**
     * First risky category found across PublicAML axes and counterparties.
     *
     * @param  array<string, mixed>  $payload
     */
    private function riskyCategory(array $payload): ?string
    {
        $risky = config('publicaml.scoring.risky_categories', []);
        if (! is_array($risky) || $risky === []) {
            return null;
        }
        $risky = array_map('strtolower', $risky);

        $axes = is_array($payload['axes'] ?? null) ? $payload['axes'] : [];
        foreach ($axes as $axis) {
            if (! is_array($axis)) {
                continue;
            }
            $cat = strtolower((string) ($axis['category'] ?? ''));
            if ($cat !== '' && in_array($cat, $risky, true)) {
                return $cat;
            }
        }

        $counterparties = is_array($payload['counterparties'] ?? null) ? $payload['counterparties'] : [];
        foreach ($counterparties as $cp) {
            if (! is_array($cp)) {
                continue;
            }
            $cat = strtolower((string) ($cp['category'] ?? ''));
            if ($cat !== '' && in_array($cat, $risky, true)) {
                return $cat;
            }
            if (($cp['sanctioned'] ?? false) === true) {
                return 'sanction';
            }
        }

        return null;
    }

    /**
     * Age in days of the entity's last observed activity, or null when
     * the timestamp cannot be determined.
     *
     * @param  array<string, mixed>  $payload
     */
    private function activityAgeDays(array $payload): ?int
    {
        $activity = is_array($payload['activity'] ?? null) ? $payload['activity'] : [];
        $last = $activity['last_block'] ?? null;
        if ($last === null || $last === '') {
            return null;
        }

        try {
            if (is_numeric($last) && (float) $last > 946684800) {
                // Unix timestamp (seconds).
                return (int) floor((time() - (int) $last) / 86400);
            }
            $ts = strtotime((string) $last);

            return $ts === false ? null : (int) floor((time() - $ts) / 86400);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  list<array<string, mixed>>  $signals
     * @param  list<string>  $notes
     */
    private function storeAggregation(Check $check, array $signals, array $notes): void
    {
        $publicAml = $check->providerResult(CheckProviderResult::PROVIDER_PUBLICAML);
        if (! $publicAml) {
            return;
        }

        $action = match ($check->verdict) {
            CheckVerdict::Block => 'block',
            CheckVerdict::Review => 'manual_review',
            CheckVerdict::Manual => 'manual_review',
            default => 'proceed',
        };

        $publicAml->update([
            'aggregation' => [
                'final_verdict' => $check->verdict?->value,
                'final_score' => $check->risk_score,
                'recommended_action' => $action,
                'signals' => $signals,
                'notes' => $notes,
                'aggregated_at' => now()->toIso8601String(),
            ],
        ]);
    }

    private function notify(Check $check, string $event): void
    {
        DispatchAmlWebhookJob::forCheck($event, $check->loadMissing('user'));
    }
}
