<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace App\Services\Reports;

use App\Enums\CheckType;
use App\Enums\CheckVerdict;
use App\Enums\RiskGrade;
use App\Models\Check;
use App\Models\CheckProviderResult;
use App\Models\User;
use App\Support\MskTime;
use App\Support\TronAddress;
use App\Services\Onchain\AssetNarrativeService;
use App\Services\Onchain\TokenCompositionChart;
use App\Services\Onchain\WalletGraphChart;
use App\Services\Onchain\WalletUsdValuationService;
use App\Services\Risk\RiskRadarService;
use App\Services\Risk\RiskScoringService;
use Illuminate\Support\Carbon;

class CheckReportPresenter
{
    /** @var list<string> */
    private const ADDRESS_FIELDS = [
        'sanctioned',
        'money_laundering',
        'mixer',
        'cybercrime',
        'financial_crime',
        'darkweb_transactions',
        'phishing_activities',
        'stealing_attack',
        'blackmail_activities',
        'fake_kyc',
        'blacklist_doubt',
        'honeypot_related_address',
        'fake_token',
        'fake_standard_interface',
        'gas_abuse',
        'malicious_mining_activities',
        'number_of_malicious_contracts_created',
        'contract_address',
        'reinit',
        'data_source',
    ];

    public function __construct(
        private RiskRadarService $radar,
        private AssetNarrativeService $narrative,
        private TokenCompositionChart $pie,
        private WalletUsdValuationService $usd,
        private RiskScoringService $scoring,
        private WalletGraphChart $graphChart,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function data(Check $check, bool $pdf = false, bool $compact = false): array
    {
        $onchain = is_array($check->enrichment) ? $check->enrichment : [];
        $isWalletReport = $check->type->isWallet();
        $isTokenReport = $check->type === CheckType::Token;
        $hasOnchain = $isWalletReport && $onchain !== [] && empty($onchain['skipped']) && empty($onchain['error']);
        $usdSummary = $isWalletReport ? $this->usd->summarize($check) : null;
        $radarAxes = $isWalletReport ? $this->radar->axes($check) : [];
        $tokenPieSlices = $isWalletReport ? $this->withShares($this->pie->slices($check)) : [];
        $flagRows = $this->flagRows($check);
        [$hotFlags, $quietFlags] = $this->partitionFlags($flagRows);
        [$hotRadar, $quietRadarCount] = $this->partitionRadar($radarAxes);
        $riskGrade = $isWalletReport && $check->isCompleted()
            ? RiskGrade::fromScore((int) $check->risk_score)
            : null;

        $balanceRows = $isWalletReport && $hasOnchain ? $this->balanceRows($check, $onchain, $usdSummary) : [];
        $inflowRows = $isWalletReport && $hasOnchain ? $this->inflowRows($check, $onchain) : [];
        $outflowRows = $isWalletReport && $hasOnchain ? $this->outflowRows($check, $onchain) : [];
        $publicAml = $isWalletReport ? $this->publicAmlData($check) : null;
        $walletGraph = $isWalletReport && $hasOnchain && is_array($onchain['graph'] ?? null)
            ? $onchain['graph']
            : [];
        if ($walletGraph !== []) {
            $walletGraph = $this->annotateGraphSanctions($walletGraph, $publicAml);
        }
        $walletGraphPeers = $walletGraph !== [] ? $this->graphChart->peers($walletGraph) : [];
        $graphDefault = null;
        $graphDefaultCount = 0;
        $graphDustCount = 0;
        $graphNodeTotal = 0;
        if ($walletGraph !== [] && ($walletGraph['nodes'] ?? []) !== []) {
            [$graphDefault, $graphDefaultCount, $graphDustCount, $graphNodeTotal] = $this->defaultWalletGraph($walletGraph);
        }
        $nativeRow = collect($balanceRows)->first(fn ($row) => ($row['kind'] ?? '') === 'native');
        $previous = $check->previousCheck;

        return [
            'check' => $check,
            'compact' => $compact,
            'generatedAt' => MskTime::stamp(now()),
            'footer' => (string) config('report.footer'),
            'brand' => 'GANIMED AML',
            'logoMark' => public_path('images/logo-gnd-mark.png'),
            'reportTitle' => $this->reportTitle($check),
            'sources' => $this->sourcesLabel($check),
            'isWalletReport' => $isWalletReport,
            'showRadar' => $isWalletReport,
            'showOnchain' => $isWalletReport && $hasOnchain,
            'showTokenOnchain' => $isTokenReport,
            'radarAxes' => $radarAxes,
            'hotRadarAxes' => $hotRadar,
            'quietRadarCount' => $quietRadarCount,
            'assetNarrative' => $isWalletReport ? $this->narrative->describe($check) : '',
            'tokenPieSlices' => $tokenPieSlices,
            'tokenPieSvg' => $tokenPieSlices !== [] ? $this->pie->svg($tokenPieSlices, 180) : '',
            'onchain' => $onchain,
            'hasOnchain' => $hasOnchain,
            'usdSummary' => $usdSummary,
            'nativeRow' => $nativeRow,
            'pills' => $this->pills($check, $isWalletReport && $hasOnchain, $onchain, $riskGrade),
            'readingNote' => $this->readingNote($check, $isWalletReport && $hasOnchain, $onchain),
            'flagRows' => $flagRows,
            'hotFlags' => $hotFlags,
            'quietFlags' => $quietFlags,
            'publicAml' => $publicAml,
            'providersSummary' => $isWalletReport ? $this->providersSummary($check) : [],
            'coverage' => $isWalletReport ? $this->coverageData($check) : null,
            'scoreBreakdown' => $check->isCompleted() ? $this->scoring->breakdown($check) : null,
            'riskGrade' => $riskGrade,
            'riskGradeLegend' => $riskGrade ? RiskGrade::legend() : [],
            'canOverrideVerdict' => $check->canOverrideVerdict(),
            'overrideNote' => is_string($check->overridePayload()['note'] ?? null) ? $check->overridePayload()['note'] : '',
            'objectRows' => $this->objectRows($check, $isWalletReport && $hasOnchain, $onchain, $usdSummary),
            'tokenPassport' => $isTokenReport ? $this->tokenPassport($check) : [],
            'tronscanContract' => $isTokenReport ? $this->tronscanContract($onchain) : [],
            'tokenTronscanError' => $isTokenReport ? (string) ($onchain['error'] ?? '') : '',
            'tokenTronscanSkipped' => $isTokenReport && ! empty($onchain['skipped']),
            'balanceRows' => $balanceRows,
            'inflowRows' => $inflowRows,
            'outflowRows' => $outflowRows,
            'inflowBars' => $this->withBarPercents($this->inflowBars($inflowRows)),
            'walletGraph' => $walletGraph,
            'walletGraphSvg' => $walletGraph === []
                ? ''
                : ($pdf ? $this->graphChart->pdfMarkup($graphDefault ?? $walletGraph) : $this->graphChart->svg($walletGraph)),
            'walletGraphSvgCompact' => $graphDefault === null || $pdf
                ? ''
                : $this->graphChart->svg($graphDefault),
            'walletGraphCompactCount' => $graphDefaultCount,
            'walletGraphDustCount' => $graphDustCount,
            'walletGraphNodeCount' => $graphNodeTotal,
            'walletGraphPeers' => $walletGraphPeers,
            'walletGraphLegend' => $walletGraphPeers !== [] ? $this->graphChart->legend($walletGraphPeers) : [],
            'walletGraphPending' => (bool) ($walletGraph['pending'] ?? false),
            'signerRows' => $isWalletReport && $hasOnchain ? $this->signerRows($check, $onchain) : [],
            'controlNarrative' => $isWalletReport && $hasOnchain ? $this->controlNarrative($check, $onchain) : '',
            'conclusion' => $this->conclusion($check, $isWalletReport && $hasOnchain, $onchain, $usdSummary, $riskGrade),
            'outcome' => $this->walletOutcome(
                $check,
                $isWalletReport && $hasOnchain,
                $onchain,
                $usdSummary,
                $riskGrade,
                $publicAml,
                $walletGraphPeers,
                $graphNodeTotal,
                $graphDefaultCount,
                $graphDustCount,
            ),
            'freshness' => $this->freshness($check, $onchain, $isWalletReport),
            'delta' => $previous ? $this->delta($previous, $check, $usdSummary, $inflowRows) : null,
        ];
    }

    private function reportTitle(Check $check): string
    {
        return match ($check->type) {
            CheckType::Token => __('aml.report_title_token'),
            CheckType::Phishing, CheckType::Dapp => __('aml.report_title_url'),
            CheckType::Scan => __('aml.report_title_scan'),
            default => __('aml.report_title_address'),
        };
    }

    /**
     * @param  array<string, mixed>  $onchain
     * @return list<array{label: string, tone: string}>
     */
    private function pills(Check $check, bool $hasOnchain, array $onchain, ?RiskGrade $riskGrade = null): array
    {
        $goplus = $this->goplusVerdict($check);
        $pills = [[
            'label' => 'GoPlus: '.$goplus->label(),
            'tone' => match ($goplus) {
                CheckVerdict::Block => 'danger',
                CheckVerdict::Review => 'warning',
                default => 'success',
            },
        ]];

        $publicAmlResult = $check->providerResult(CheckProviderResult::PROVIDER_PUBLICAML);
        if ($publicAmlResult) {
            $paRisk = is_array($publicAmlResult->payload) && is_array($publicAmlResult->payload['risk'] ?? null)
                ? $publicAmlResult->payload['risk']
                : [];
            $paLevel = $publicAmlResult->risk_level ?? ($paRisk['level'] ?? null);
            $pills[] = [
                'label' => 'PublicAML: '.($paLevel ?? $publicAmlResult->status),
                'tone' => match (true) {
                    $publicAmlResult->status === CheckProviderResult::STATUS_FAILED => 'danger',
                    $paLevel === 'CRITICAL' => 'danger',
                    $paLevel === 'HIGH' => 'warning',
                    $paLevel === 'MEDIUM' => 'warning',
                    $publicAmlResult->status === CheckProviderResult::STATUS_COMPLETED => 'success',
                    default => 'neutral',
                },
            ];
        }

        if ($riskGrade) {
            $pills[] = [
                'label' => __('aml.pill_risk_grade', ['grade' => $riskGrade->label()]),
                'tone' => $riskGrade->tone(),
                'color' => $riskGrade->swatch(),
                'fill' => $riskGrade->fill(),
            ];
        }

        if ($check->verdict === CheckVerdict::Review && $goplus === CheckVerdict::Clear) {
            $pills[] = ['label' => __('aml.pill_file_review'), 'tone' => 'warning'];
        }

        if ($hasOnchain) {
            $needsReview = $this->narrative->needsReview($onchain, $check);
            $pills[] = [
                'label' => $needsReview ? __('aml.pill_onchain_review') : __('aml.pill_onchain_ok'),
                'tone' => $needsReview ? 'warning' : 'success',
            ];
        }

        if ($check->type === CheckType::Token && $this->isCanonicalUsdt($check->subject)) {
            $pills[] = ['label' => __('aml.pill_canonical_usdt'), 'tone' => 'success'];
        }

        $tronscan = is_array($onchain['contract'] ?? null) ? $onchain['contract'] : [];
        if ($check->type === CheckType::Token && $tronscan !== [] && empty($onchain['error']) && empty($onchain['skipped'])) {
            $verified = ! empty($tronscan['verified']);
            $pills[] = [
                'label' => $verified ? __('aml.pill_tronscan_verified') : __('aml.pill_tronscan_unverified'),
                'tone' => $verified ? 'success' : 'neutral',
            ];
            if (! empty($tronscan['vip'])) {
                $pills[] = ['label' => __('aml.tronscan_vip'), 'tone' => 'success'];
            }
        }

        if ($check->verdictIsLocked()) {
            $pills[] = [
                'label' => $check->verdict === CheckVerdict::Manual
                    ? __('aml.verdicts.manual')
                    : __('aml.pill_analyst'),
                'tone' => $check->verdict?->isClearLike() ? 'success' : 'warning',
            ];
        }

        $raw = is_array($check->raw_response) ? $check->raw_response : [];
        if (($raw['scan_mode'] ?? null) === 'address_security_fallback') {
            $pills[] = ['label' => __('aml.pill_scan_fallback'), 'tone' => 'neutral'];
        }

        if (
            in_array($check->type, [CheckType::Address, CheckType::Scan], true)
            && (($raw['contract_address'] ?? '0') === '0' || ($raw['contract_address'] ?? null) === 0)
        ) {
            $pills[] = ['label' => __('aml.pill_eoa'), 'tone' => 'neutral'];
        }

        return $pills;
    }

    /**
     * @param  array<string, mixed>  $onchain
     */
    private function readingNote(Check $check, bool $hasOnchain, array $onchain): string
    {
        if ($check->type === CheckType::Token) {
            return __('aml.reading_token');
        }
        if (in_array($check->type, [CheckType::Phishing, CheckType::Dapp], true)) {
            return __('aml.reading_url');
        }

        $raw = is_array($check->raw_response) ? $check->raw_response : [];
        if ($check->verdict === CheckVerdict::Manual) {
            return __('aml.reading_manual');
        }
        if ($check->verdict === CheckVerdict::Block) {
            return __('aml.reading_block');
        }
        if ($hasOnchain && $this->narrative->needsReview($onchain, $check)) {
            return __('aml.reading_clear_with_noise');
        }
        if (($raw['scan_mode'] ?? null) === 'address_security_fallback') {
            return __('aml.reading_scan_tron');
        }

        return __('aml.reading_clear');
    }

    /**
     * @return list<array{field: string, value: string, meaning: string, points: int}>
     */
    private function flagRows(Check $check): array
    {
        $raw = is_array($check->raw_response) ? $check->raw_response : [];
        $useAddressDecode = $check->type === CheckType::Address
            || ($raw['scan_mode'] ?? null) === 'address_security_fallback';
        $pointsByKey = $this->flagPoints($check);

        if (! $useAddressDecode) {
            $rows = [];
            foreach ($check->flags ?? [] as $flag) {
                $key = (string) ($flag['key'] ?? '');
                $rows[] = $this->flagRow($key, is_array($flag['value'] ?? null) ? json_encode($flag['value']) : (string) ($flag['value'] ?? ''), __('aml.flags.'.$key), $pointsByKey);
            }

            return $rows;
        }

        $rows = [];
        foreach (self::ADDRESS_FIELDS as $field) {
            $value = $raw[$field] ?? '';
            if ($value === '' || $value === null) {
                $value = '—';
            }
            $rows[] = $this->flagRow(
                $field,
                is_scalar($value) ? (string) $value : json_encode($value),
                __('aml.flag_help.'.$field),
                $pointsByKey,
            );
        }

        foreach ($check->flags ?? [] as $flag) {
            $key = (string) ($flag['key'] ?? '');
            if ($key === '' || in_array($key, self::ADDRESS_FIELDS, true)) {
                continue;
            }
            $rows[] = $this->flagRow(
                $key,
                is_array($flag['value'] ?? null) ? json_encode($flag['value']) : (string) ($flag['value'] ?? ''),
                __('aml.flag_help.'.$key) !== 'aml.flag_help.'.$key
                    ? __('aml.flag_help.'.$key)
                    : __('aml.flags.'.$key),
                $pointsByKey,
            );
        }

        return $rows;
    }

    /**
     * @param  list<array{field: string, value: string, meaning: string, points: int}>  $rows
     * @return array{0: list<array{field: string, value: string, meaning: string, points: int}>, 1: list<array{field: string, value: string, meaning: string, points: int}>}
     */
    private function partitionFlags(array $rows): array
    {
        $hot = [];
        $quiet = [];
        foreach ($rows as $row) {
            if ($this->isHotFlag($row)) {
                $hot[] = $row;
            } else {
                $quiet[] = $row;
            }
        }

        return [$hot, $quiet];
    }

    /**
     * @param  array<string, int>  $pointsByKey
     * @return array{field: string, value: string, meaning: string, points: int, points_mode: string}
     */
    private function flagRow(string $field, string $value, string $meaning, array $pointsByKey): array
    {
        return [
            'field' => $field,
            'value' => $value,
            'meaning' => $meaning,
            'points' => $pointsByKey[$field] ?? 0,
            'points_mode' => $field === 'onchain_hygiene' ? 'floor' : 'add',
        ];
    }

    /**
     * @param  array{value?: string, points?: int}  $row
     */
    public static function isHotFlag(array $row): bool
    {
        if ((int) ($row['points'] ?? 0) > 0) {
            return true;
        }

        return ! in_array((string) ($row['value'] ?? ''), ['0', '—', '', '[]', 'null'], true);
    }

    /**
     * @param  list<array{key: string, value: int}>  $axes
     * @return array{0: list<array{key: string, value: int}>, 1: int}
     */
    private function partitionRadar(array $axes): array
    {
        $hot = [];
        foreach ($axes as $axis) {
            if ((int) ($axis['value'] ?? 0) > 0) {
                $hot[] = $axis;
            }
        }

        return [$hot, max(0, count($axes) - count($hot))];
    }

    /**
     * @param  array<string, mixed>  $onchain
     * @return array{goplus: ?string, trongrid: ?string, tx_window: ?int}
     */
    private function freshness(Check $check, array $onchain, bool $isWalletReport): array
    {
        $goplus = MskTime::format($check->updated_at);
        $trongrid = $isWalletReport && ! empty($onchain['fetched_at'])
            ? MskTime::format((string) $onchain['fetched_at'])
            : null;

        $publicAml = $isWalletReport ? $check->providerResult(CheckProviderResult::PROVIDER_PUBLICAML) : null;

        return [
            'goplus' => $goplus !== null ? $goplus.' '.__('aml.timezone_msk') : null,
            'trongrid' => $trongrid !== null ? $trongrid.' '.__('aml.timezone_msk') : null,
            'publicaml' => $publicAml?->checked_at
                ? MskTime::format($publicAml->checked_at).' '.__('aml.timezone_msk')
                : null,
            'tx_window' => $isWalletReport ? ($onchain['tx_window'] ?? null) : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function publicAmlData(Check $check): ?array
    {
        $result = $check->providerResult(CheckProviderResult::PROVIDER_PUBLICAML);
        if (! $result) {
            return null;
        }

        $payload = is_array($result->payload) ? $result->payload : [];
        $risk = is_array($payload['risk'] ?? null) ? $payload['risk'] : [];
        $risk['exposure_direction'] = $this->paText($risk['exposure_direction'] ?? null);
        $level = $risk['level'] ?? $result->risk_level;
        $score = $result->risk_score ?? ($risk['score'] ?? null);
        $axes = is_array($payload['axes'] ?? null) ? $this->paSanitizeAxes($payload['axes']) : null;
        $counterparties = is_array($payload['counterparties'] ?? null)
            ? array_map(fn ($cp) => is_array($cp) ? $this->paSanitizeCounterparty($cp) : $cp, $payload['counterparties'])
            : [];
        $counterpartiesMeta = is_array($payload['counterparties_meta'] ?? null) ? $payload['counterparties_meta'] : null;
        $sof = is_array($payload['source_of_funds'] ?? null) ? $this->paSanitizeSof($payload['source_of_funds']) : null;
        $activity = is_array($payload['activity'] ?? null) ? $payload['activity'] : null;
        $riskContactRaw = is_array($payload['risk_contact'] ?? null) ? $payload['risk_contact'] : null;
        if ($activity === null || (($activity['first_block'] ?? null) === null && ($activity['last_block'] ?? null) === null && ($activity['first_ts'] ?? null) === null)) {
            $activity = [
                'first_block' => $activity['first_block'] ?? $riskContactRaw['first_block'] ?? null,
                'last_block' => $activity['last_block'] ?? $riskContactRaw['last_block'] ?? null,
                'first_ts' => $activity['first_ts'] ?? $riskContactRaw['first_ts'] ?? null,
                'last_ts' => $activity['last_ts'] ?? $riskContactRaw['last_ts'] ?? null,
            ];
        }
        $propagatedSources = is_array($risk['propagated_sources'] ?? null)
            ? array_map(fn ($s) => is_array($s) ? $this->paSanitizeSource($s) : $s, $risk['propagated_sources'])
            : [];
        $aggregation = is_array($result->aggregation) ? $result->aggregation : null;

        return [
            'status' => $result->status,
            'status_label' => __('aml.publicaml.status_'.$result->status),
            'tone' => $this->publicAmlTone($result->status, is_string($level) ? $level : null),
            'level' => is_string($level) ? $level : null,
            'level_tone' => $this->publicAmlLevelTone(is_string($level) ? $level : null),
            'score' => $score !== null ? (float) $score : null,
            'checked_at' => $result->checked_at ? MskTime::format($result->checked_at) : null,
            'error' => $result->error,
            'label' => $this->paText($payload['label'] ?? null),
            'axes' => $axes,
            'entity_profile' => $this->publicAmlEntityProfile($axes),
            'designation' => $this->publicAmlDesignation($axes),
            'activity' => $activity,
            'activity_first' => $this->formatBlockRef($activity['first_ts'] ?? $activity['first_block'] ?? null),
            'activity_last' => $this->formatBlockRef($activity['last_ts'] ?? $activity['last_block'] ?? null),
            'risk_contact' => $payload['risk_contact'] ?? null,
            'risk_contact_card' => $this->paRiskContactCard($riskContactRaw),
            'direct_exposure' => $risk['direct_exposure'] ?? null,
            'indirect_exposure' => $risk['indirect_exposure'] ?? null,
            'exposure_direction' => $risk['exposure_direction'] ?? null,
            'exposure_bars' => $this->publicAmlExposureBars($risk, $score),
            'propagated_sources' => $propagatedSources,
            'propagation_chains' => $this->publicAmlPropagationChains($propagatedSources),
            'sanction_direct' => (bool) ($payload['sanction_direct'] ?? false),
            'issuer_freeze' => (bool) ($payload['issuer_freeze'] ?? false),
            'frozen_direct' => is_array($risk['frozen_direct'] ?? null) ? $risk['frozen_direct'] : null,
            'tainted_funding' => (bool) ($payload['tainted_funding'] ?? false),
            'counterparties' => $counterparties,
            'counterparties_total' => $this->counterpartiesTotal($counterpartiesMeta, $counterparties),
            'counterparties_meta' => $counterpartiesMeta,
            'counterparty_bars' => $this->publicAmlCounterpartyBars($counterparties),
            'source_of_funds' => $sof,
            'sof_slices' => $this->publicAmlSofSlices($sof),
            'aggregation' => $aggregation,
            'recommended_action' => is_string($aggregation['recommended_action'] ?? null)
                ? $aggregation['recommended_action']
                : null,
            'radar_axes' => $this->publicAmlRadarAxes($axes),
            'summary' => $this->publicAmlSummary($payload, $risk, $level, $score, $axes, $sof, $counterparties, $propagatedSources, $activity),
            'coverage' => $this->publicAmlCoverage($risk, $sof, $counterpartiesMeta, $counterparties),
            'score_components' => $this->publicAmlScoreComponents($risk, $score, $propagatedSources),
            'activity_span' => $this->publicAmlActivitySpan($activity, $result->checked_at?->getTimestamp()),
        ];
    }

    /**
     * Structured view of PublicAML risk_contact (nearest risky
     * counterparty contact) instead of a raw JSON dump.
     *
     * @return array<string, mixed>|null
     */
    private function paRiskContactCard(mixed $rc): ?array
    {
        if (! is_array($rc) || $rc === []) {
            return null;
        }
        $first = is_array($rc['first'] ?? null) ? $rc['first'] : null;

        return [
            'category' => $this->paText($rc['category'] ?? null),
            'direction' => $this->paText($rc['direction'] ?? null),
            'hops' => is_numeric($rc['hops'] ?? null) ? (int) $rc['hops'] : null,
            'counterparty' => is_string($rc['counterparty'] ?? null) ? $rc['counterparty'] : null,
            'counterparty_label' => $this->paText($rc['counterparty_label'] ?? null),
            'first_counterparty' => is_string($first['counterparty'] ?? null) ? $first['counterparty'] : null,
            'first_label' => $this->paText($first['counterparty_label'] ?? null),
            'first_hops' => is_numeric($first['hops'] ?? null) ? (int) $first['hops'] : null,
            'first_at' => $this->formatBlockRef($rc['first_ts'] ?? $rc['first_block'] ?? null),
            'last_at' => $this->formatBlockRef($rc['last_ts'] ?? $rc['last_block'] ?? null),
            'neighbours' => is_numeric($rc['neighbours'] ?? null) ? (int) $rc['neighbours'] : null,
            'looked_up' => is_numeric($rc['looked_up'] ?? null) ? (int) $rc['looked_up'] : null,
            'unlocated' => is_numeric($rc['unlocated'] ?? null) ? (int) $rc['unlocated'] : null,
            'considered' => is_array($rc['considered'] ?? null)
                ? implode(', ', array_map('strval', $rc['considered']))
                : null,
        ];
    }

    /**
     * PublicAML sometimes stores labels/categories as arrays — older
     * payloads predate mapper normalization, so flatten them here too.
     */
    private function paText(mixed $value): ?string
    {
        if (is_array($value)) {
            $parts = [];
            foreach ($value as $item) {
                if (is_scalar($item) && trim((string) $item) !== '') {
                    $parts[] = trim((string) $item);
                } elseif (is_array($item)) {
                    $nested = $this->paText($item);
                    if ($nested !== null) {
                        $parts[] = $nested;
                    }
                }
            }

            return $parts === [] ? null : implode(', ', $parts);
        }

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : (is_string($value) ? $value : null);
    }

    /**
     * @param  array<string, mixed>  $axes
     * @return array<string, mixed>
     */
    private function paSanitizeAxes(array $axes): array
    {
        foreach ($axes as $name => $axis) {
            if (is_array($axis) && array_key_exists('category', $axis)) {
                $axes[$name]['category'] = $this->paText($axis['category']);
            }
        }

        return $axes;
    }

    /**
     * @param  array<string, mixed>  $cp
     * @return array<string, mixed>
     */
    private function paSanitizeCounterparty(array $cp): array
    {
        if (is_array($cp['brand'] ?? null)) {
            $brand = $cp['brand'];
            $cp['brand'] = $this->paText($brand['display_name'] ?? $brand['name'] ?? $brand['detail'] ?? null);
        }
        foreach (['label', 'brand', 'category'] as $key) {
            if (array_key_exists($key, $cp)) {
                $cp[$key] = $this->paText($cp[$key]);
            }
        }
        if (is_string($cp['brand'] ?? null)) {
            $norm = fn (string $s): string => mb_strtolower((string) preg_replace('/[^a-z0-9]/u', '', $s));
            $labelNorm = $norm((string) ($cp['label'] ?? ''));
            $parts = [];
            $seen = [];
            $skipWords = ['label', 'brand', 'slug', 'name', 'id', 'type'];
            foreach (explode(',', $cp['brand']) as $part) {
                $part = trim($part);
                $key = $norm($part);
                if ($part === '' || str_starts_with($part, '/') || isset($seen[$key]) || in_array($key, $skipWords, true) || ($labelNorm !== '' && $key === $labelNorm)) {
                    continue;
                }
                $seen[$key] = true;
                $parts[] = $part;
            }
            $cp['brand'] = $parts === [] ? null : implode(', ', $parts);
        }

        return $cp;
    }

    /**
     * @param  array<string, mixed>  $source
     * @return array<string, mixed>
     */
    private function paSanitizeSource(array $source): array
    {
        foreach (['category', 'src_label', 'via_label', 'direction', 'source'] as $key) {
            if (array_key_exists($key, $source)) {
                $source[$key] = $this->paText($source[$key]);
            }
        }

        return $source;
    }

    /**
     * @param  array<string, mixed>  $sof
     * @return array<string, mixed>
     */
    private function paSanitizeSof(array $sof): array
    {
        if (is_array($sof['top_sources'] ?? null)) {
            $sof['top_sources'] = array_map(
                fn ($s) => is_array($s) ? $this->paSanitizeSource($s) : $s,
                $sof['top_sources'],
            );
        }

        return $sof;
    }

    /**
     * Executive summary: 3-6 plain-language sentences assembled from
     * already-mapped PublicAML fields.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $risk
     * @param  array<string, mixed>|null  $axes
     * @param  array<string, mixed>|null  $sof
     * @param  list<array<string, mixed>>  $counterparties
     * @param  list<array<string, mixed>>  $propagatedSources
     * @param  array<string, mixed>|null  $activity
     * @return list<string>
     */
    private function publicAmlSummary(
        array $payload,
        array $risk,
        mixed $level,
        mixed $score,
        ?array $axes,
        ?array $sof,
        array $counterparties,
        array $propagatedSources,
        ?array $activity,
    ): array {
        $sentences = [];

        if ((bool) ($payload['sanction_direct'] ?? false)) {
            $sentences[] = __('aml.publicaml.summary_sanction', [
                'label' => $payload['label'] ?? '—',
            ]);
        }

        $levelStr = is_string($level) ? strtoupper($level) : null;
        if ($levelStr !== null) {
            $sentences[] = __('aml.publicaml.summary_level', [
                'level' => $levelStr,
                'score' => $score !== null ? (int) round((float) $score) : '—',
            ]);
        }

        $first = $this->formatBlockRef($activity['first_ts'] ?? $activity['first_block'] ?? null);
        $last = $this->formatBlockRef($activity['last_ts'] ?? $activity['last_block'] ?? null);
        if ($first !== null && $last !== null) {
            $sentences[] = __('aml.publicaml.summary_activity', [
                'first' => $first,
                'last' => $last,
            ]);
        }

        $topSource = null;
        $topPct = null;
        foreach (is_array($sof['top_sources'] ?? null) ? $sof['top_sources'] : [] as $src) {
            if (is_array($src) && isset($src['percentage']) && is_numeric($src['percentage'])) {
                if ($topPct === null || (float) $src['percentage'] > $topPct) {
                    $topPct = (float) $src['percentage'];
                    $topSource = (string) ($src['label'] ?? $src['category'] ?? '—');
                }
            }
        }
        $sofRisk = null;
        foreach (['risk_summary', 'inflow_risk'] as $sofKey) {
            if (is_string($sof[$sofKey] ?? null) && $sof[$sofKey] !== '') {
                $sofRisk = $sof[$sofKey];
                break;
            }
        }
        if ($sofRisk !== null || $topSource !== null) {
            $sentences[] = __('aml.publicaml.summary_sof', [
                'risk' => $sofRisk ?? '—',
                'label' => $topSource ?? '—',
                'pct' => $topPct !== null ? (int) round($topPct) : '—',
            ]);
        }

        $sanctionedCps = count(array_filter($counterparties, fn ($cp) => is_array($cp) && ($cp['sanctioned'] ?? false)));
        if ($sanctionedCps > 0) {
            $sentences[] = __('aml.publicaml.summary_counterparties', ['count' => $sanctionedCps]);
        }

        $direction = $risk['exposure_direction'] ?? null;
        if (is_string($direction) && $direction !== '') {
            $sentences[] = __('aml.publicaml.summary_exposure', ['direction' => $direction]);
        }

        $minHops = null;
        foreach ($propagatedSources as $src) {
            if (is_array($src) && isset($src['hops']) && is_numeric($src['hops'])) {
                $hops = (int) $src['hops'];
                $minHops = $minHops === null ? $hops : min($minHops, $hops);
            }
        }
        if ($minHops !== null && $minHops >= 1) {
            $sentences[] = __('aml.publicaml.summary_hops', ['hops' => $minHops]);
        }

        if ($sentences === [] && in_array($levelStr, ['LOW', null], true)) {
            $sentences[] = __('aml.publicaml.summary_clean');
        }

        return $sentences;
    }

    /**
     * Data-coverage chips: how much of the PublicAML payload actually
     * answered (scored flag, SoF coverage, counterparties completeness).
     *
     * @param  array<string, mixed>  $risk
     * @param  array<string, mixed>|null  $sof
     * @param  array<string, mixed>|null  $meta
     * @param  list<array<string, mixed>>  $counterparties
     * @return array<string, mixed>
     */
    private function publicAmlCoverage(array $risk, ?array $sof, ?array $meta, array $counterparties): array
    {
        $scored = $risk['scored'] ?? null;
        $sofComplete = $sof['coverage_complete'] ?? null;
        $returned = null;
        $total = null;
        if (is_array($meta)) {
            foreach (['returned', 'count'] as $key) {
                if (isset($meta[$key]) && is_numeric($meta[$key])) {
                    $returned = (int) $meta[$key];
                    break;
                }
            }
            foreach (['total', 'total_count', 'in_window'] as $key) {
                if (isset($meta[$key]) && is_numeric($meta[$key])) {
                    $total = (int) $meta[$key];
                    break;
                }
            }
        }
        if ($returned === null && $counterparties !== []) {
            $returned = count($counterparties);
        }

        return [
            'scored' => is_bool($scored) ? $scored : (is_numeric($scored) ? (bool) $scored : null),
            'sof_complete' => is_bool($sofComplete) ? $sofComplete : (is_numeric($sofComplete) ? (bool) $sofComplete : null),
            'counterparties_returned' => $returned,
            'counterparties_total' => $total,
            'sanctioned_counterparties' => count(array_filter($counterparties, fn ($cp) => is_array($cp) && ($cp['sanctioned'] ?? false))),
        ];
    }

    /**
     * Score explainability: main drivers behind the PublicAML score.
     *
     * @param  array<string, mixed>  $risk
     * @param  list<array<string, mixed>>  $propagatedSources
     * @return list<array{key: string, label: string, value: float, tone: string}>
     */
    private function publicAmlScoreComponents(array $risk, mixed $score, array $propagatedSources): array
    {
        $components = [];
        foreach ([
            'direct' => ['value' => $risk['direct_exposure'] ?? null, 'tone' => 'danger'],
            'indirect' => ['value' => $risk['indirect_exposure'] ?? null, 'tone' => 'warning'],
        ] as $key => $cfg) {
            if (isset($cfg['value']) && is_numeric($cfg['value']) && (float) $cfg['value'] > 0) {
                $components[] = [
                    'key' => $key,
                    'label' => __('aml.publicaml.comp_'.$key),
                    'value' => (float) $cfg['value'],
                    'tone' => $cfg['tone'],
                ];
            }
        }

        $topSource = null;
        foreach ($propagatedSources as $src) {
            if (! is_array($src) || ! isset($src['score']) || ! is_numeric($src['score'])) {
                continue;
            }
            if ($topSource === null || (float) $src['score'] > (float) $topSource['score']) {
                $topSource = $src;
            }
        }
        if ($topSource !== null && (float) $topSource['score'] > 0) {
            $components[] = [
                'key' => 'top_source',
                'label' => __('aml.publicaml.comp_top_source', [
                    'category' => (string) ($topSource['category'] ?? '—'),
                ]),
                'value' => (float) $topSource['score'],
                'tone' => 'warning',
            ];
        }

        if ($components !== [] && is_numeric($score)) {
            $components[] = [
                'key' => 'score',
                'label' => __('aml.publicaml.comp_score'),
                'value' => (float) $score,
                'tone' => 'info',
            ];
        }

        return $components;
    }

    /**
     * Activity window as unix timestamps for the timeline bar.
     *
     * @param  array<string, mixed>|null  $activity
     * @return array{start: ?int, end: ?int, checked: ?int}
     */
    private function publicAmlActivitySpan(?array $activity, ?int $checkedAt = null): array
    {
        $parse = function (mixed $value): ?int {
            if ($value === null || $value === '') {
                return null;
            }
            if (is_numeric($value) && (float) $value > 946684800) {
                return (int) $value;
            }
            $ts = strtotime((string) $value);

            return $ts === false ? null : $ts;
        };

        return [
            'start' => $parse($activity['first_ts'] ?? $activity['first_block'] ?? null),
            'end' => $parse($activity['last_ts'] ?? $activity['last_block'] ?? null),
            'checked' => $checkedAt ?? time(),
        ];
    }

    /**
     * @return array{incomplete: bool, missing: list<string>, answered: int, total: int}
     */
    private function coverageData(Check $check): array
    {
        $results = $check->providerResults;
        $answered = $results->filter(fn (CheckProviderResult $r) => in_array($r->status, [
            CheckProviderResult::STATUS_COMPLETED,
            CheckProviderResult::STATUS_NOT_FOUND,
        ], true));
        $missing = $results
            ->filter(fn (CheckProviderResult $r) => in_array($r->status, [
                CheckProviderResult::STATUS_FAILED,
                CheckProviderResult::STATUS_PROCESSING,
                CheckProviderResult::STATUS_PENDING,
            ], true))
            ->pluck('provider')
            ->unique()
            ->values()
            ->all();

        return [
            'incomplete' => $missing !== [] || ($results->isNotEmpty() && $answered->isEmpty()),
            'missing' => $missing,
            'answered' => $answered->count(),
            'total' => $results->count(),
        ];
    }

    /**
     * Selected PublicAML axis categories for the entity card.
     *
     * @param  array<string, mixed>|null  $axes
     * @return array<string, ?string>
     */
    private function publicAmlEntityProfile(?array $axes): array
    {
        $profile = [];
        foreach (['account_type', 'membership', 'structure', 'business', 'actor'] as $name) {
            $axis = is_array($axes[$name] ?? null) ? $axes[$name] : null;
            $profile[$name] = is_string($axis['category'] ?? null) ? $axis['category'] : null;
        }

        return $profile;
    }

    /**
     * Sanctions/designation details from axes.legal_status.
     *
     * @param  array<string, mixed>|null  $axes
     * @return array<string, mixed>|null
     */
    private function publicAmlDesignation(?array $axes): ?array
    {
        $legal = is_array($axes['legal_status'] ?? null) ? $axes['legal_status'] : null;
        $designation = is_array($legal['designation'] ?? null) ? $legal['designation'] : null;
        if ($designation === null) {
            return null;
        }

        return [
            'authority' => $designation['authority'] ?? null,
            'entity_name' => $designation['entity_name'] ?? null,
            'list' => $designation['list'] ?? null,
            'jurisdiction' => $designation['jurisdiction'] ?? null,
            'reference_url' => $designation['reference_url'] ?? null,
        ];
    }

    private function formatBlockRef(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value) && (float) $value > 946684800) {
            try {
                return Carbon::createFromTimestamp((int) $value)
                    ->setTimezone(MskTime::ZONE)
                    ->format('d.m.Y H:i');
            } catch (\Throwable) {
                return (string) $value;
            }
        }
        try {
            $formatted = MskTime::format((string) $value);
        } catch (\Throwable) {
            $formatted = null;
        }

        return $formatted ?? (string) $value;
    }

    /**
     * Exposure waterfall rows for charts (direct -> indirect -> score).
     *
     * @param  array<string, mixed>  $risk
     * @return list<array{key: string, value: float, pct: int, tone: string}>
     */
    private function publicAmlExposureBars(array $risk, mixed $score): array
    {
        $rows = [
            ['key' => 'direct', 'value' => (float) ($risk['direct_exposure'] ?? 0), 'tone' => 'danger'],
            ['key' => 'indirect', 'value' => (float) ($risk['indirect_exposure'] ?? 0), 'tone' => 'warning'],
        ];
        if (is_numeric($score)) {
            $rows[] = ['key' => 'score', 'value' => (float) $score, 'tone' => 'info'];
        }
        $max = max(1.0, ...array_map(fn ($r) => $r['value'], $rows));
        foreach ($rows as &$row) {
            $row['pct'] = (int) round(100 * $row['value'] / $max);
            $row['scale_max'] = $max;
        }
        unset($row);

        return $rows;
    }

    /**
     * Propagated sources rendered as risk chains
     * (source -> via -> checked address).
     *
     * @param  list<array<string, mixed>>  $sources
     * @return list<array{category: ?string, source: ?string, score: ?float, severity: ?int, value_usd: ?float, hops: ?int, direction: ?string, nodes: list<array{kind: string, label: ?string, address: ?string, display: string}>}>
     */
    private function publicAmlPropagationChains(array $sources): array
    {
        $chains = [];
        foreach (array_slice($sources, 0, 10) as $src) {
            if (! is_array($src)) {
                continue;
            }
            $nodes = array_values(array_filter([
                $this->chainNode($src['src_label'] ?? null, $src['src'] ?? null, 'source'),
                $this->chainNode($src['via_label'] ?? null, $src['via'] ?? null, 'via'),
            ]));
            if ($nodes === []) {
                continue;
            }
            $chains[] = [
                'category' => $src['category'] ?? null,
                'source' => isset($src['source']) && is_string($src['source']) ? $src['source'] : null,
                'score' => isset($src['score']) && is_numeric($src['score']) ? (float) $src['score'] : null,
                'severity' => isset($src['severity']) && is_numeric($src['severity']) ? (int) $src['severity'] : null,
                'value_usd' => isset($src['value_usd']) && is_numeric($src['value_usd']) ? (float) $src['value_usd'] : null,
                'hops' => isset($src['hops']) && is_numeric($src['hops']) ? (int) $src['hops'] : null,
                'direction' => $src['direction'] ?? null,
                'nodes' => $nodes,
            ];
        }

        return $chains;
    }

    /**
     * @return array{kind: string, label: ?string, address: ?string, display: string}|null
     */
    private function chainNode(mixed $label, mixed $address, string $kind): ?array
    {
        $label = is_string($label) && trim($label) !== '' ? trim($label) : null;
        $address = is_string($address) && trim($address) !== '' ? trim($address) : null;
        if ($label === null && $address === null) {
            return null;
        }

        return [
            'kind' => $kind,
            'label' => $label,
            'address' => $address,
            'display' => $label ?? \Illuminate\Support\Str::limit((string) $address, 12, '…'),
        ];
    }

    /**
     * Flag graph nodes that match sanctioned PublicAML counterparties.
     *
     * @param  array<string, mixed>  $graph
     * @param  array<string, mixed>|null  $publicAml
     * @return array<string, mixed>
     */
    private function annotateGraphSanctions(array $graph, ?array $publicAml): array
    {
        $sanctioned = [];
        foreach (($publicAml['counterparties'] ?? []) as $cp) {
            if (is_array($cp) && ! empty($cp['sanctioned']) && ! empty($cp['address'])) {
                $sanctioned[strtolower((string) $cp['address'])] = true;
            }
        }
        if ($sanctioned === []) {
            return $graph;
        }

        foreach ($graph['nodes'] ?? [] as &$node) {
            if (! is_array($node)) {
                continue;
            }
            if (isset($sanctioned[strtolower((string) ($node['id'] ?? ''))])) {
                $flags = is_array($node['flags'] ?? null) ? $node['flags'] : [];
                if (! in_array('sanctioned', $flags, true)) {
                    $flags[] = 'sanctioned';
                    $node['flags'] = $flags;
                }
            }
        }
        unset($node);

        return $graph;
    }

    /**
     * Default graph view: every peer except dust-only wallets (nodes whose
     * incident edges are all dust). Risky peers (sanctioned/spam) and mixed
     * wallets stay visible. Falls back to the full graph when almost
     * everything is dust.
     *
     * @param  array<string, mixed>  $graph
     * @return array{0: array<string, mixed>, 1: int, 2: int, 3: int}
     */
    private function defaultWalletGraph(array $graph): array
    {
        $nodes = is_array($graph['nodes'] ?? null) ? $graph['nodes'] : [];
        $edges = is_array($graph['edges'] ?? null) ? $graph['edges'] : [];

        $subjectId = null;
        $peerIds = [];
        foreach ($nodes as $node) {
            if (! is_array($node) || empty($node['id'])) {
                continue;
            }
            $id = (string) $node['id'];
            if ((int) ($node['hop'] ?? 1) === 0 || ($node['kind'] ?? '') === 'subject') {
                $subjectId = $id;
            } else {
                $peerIds[$id] = true;
            }
        }

        $dusty = [];
        $clean = [];
        foreach ($edges as $edge) {
            if (! is_array($edge)) {
                continue;
            }
            $isDust = (string) ($edge['hygiene'] ?? '') === 'dust' || ! empty($edge['any_dust']);
            foreach (['from', 'to'] as $side) {
                $id = (string) ($edge[$side] ?? '');
                if ($id === '' || $id === $subjectId || ! isset($peerIds[$id])) {
                    continue;
                }
                if ($isDust) {
                    $dusty[$id] = true;
                } else {
                    $clean[$id] = true;
                }
            }
        }

        $dustOnly = [];
        $kept = [];
        foreach ($nodes as $node) {
            if (! is_array($node) || empty($node['id'])) {
                continue;
            }
            $id = (string) $node['id'];
            if ($id === $subjectId) {
                $kept[$id] = true;
                continue;
            }
            $flags = is_array($node['flags'] ?? null) ? $node['flags'] : [];
            $isRisk = array_intersect($flags, ['sanctioned', 'spam']) !== [];
            $onlyDustEdges = isset($dusty[$id]) && ! isset($clean[$id]);
            if (! $isRisk && $onlyDustEdges) {
                $dustOnly[$id] = true;
            } else {
                $kept[$id] = true;
            }
        }

        $peerTotal = count($peerIds);
        $dustCount = count($dustOnly);
        $keepIds = array_keys($kept);

        // Fallback: if hiding dust leaves a near-empty ring, show everything.
        if ($peerTotal - $dustCount < 3 && $dustCount > 0) {
            $keepIds = array_keys($peerIds);
            if ($subjectId !== null) {
                $keepIds[] = $subjectId;
            }
            $dustCount = 0;
        }

        $default = $this->graphChart->filter($graph, $keepIds);

        return [$default, count($keepIds), $dustCount, $peerTotal + ($subjectId !== null ? 1 : 0)];
    }

    /**
     * Total counterparty count from API meta or the mapped list.
     *
     * @param  array<string, mixed>|null  $meta
     * @param  list<array<string, mixed>>  $counterparties
     */
    private function counterpartiesTotal(?array $meta, array $counterparties): ?int
    {
        foreach (['total', 'count', 'total_count', 'in_window'] as $key) {
            if (is_array($meta) && isset($meta[$key]) && is_numeric($meta[$key])) {
                return (int) $meta[$key];
            }
        }

        return $counterparties === [] ? null : count($counterparties);
    }

    /**
     * Top counterparties by USD volume for bar rendering.
     *
     * @param  list<array<string, mixed>>  $counterparties
     * @return list<array{label: string, value: float, pct: int, sanctioned: bool}>
     */
    private function publicAmlCounterpartyBars(array $counterparties): array
    {
        $bars = [];
        foreach ($counterparties as $cp) {
            if (! is_array($cp)) {
                continue;
            }
            $value = max(
                is_numeric($cp['sent_usd'] ?? null) ? (float) $cp['sent_usd'] : 0.0,
                is_numeric($cp['received_usd'] ?? null) ? (float) $cp['received_usd'] : 0.0,
            );
            if ($value <= 0) {
                continue;
            }
            $bars[] = [
                'label' => (string) ($cp['label'] ?? $cp['brand'] ?? $cp['address'] ?? '—'),
                'value' => $value,
                'sanctioned' => (bool) ($cp['sanctioned'] ?? false),
            ];
        }
        usort($bars, fn ($a, $b) => $b['value'] <=> $a['value']);
        $bars = array_slice($bars, 0, 5);
        $max = max(1.0, ...array_map(fn ($b) => $b['value'], $bars ?: [['value' => 0]]));
        foreach ($bars as &$bar) {
            $bar['pct'] = (int) round(100 * $bar['value'] / $max);
        }
        unset($bar);

        return $bars;
    }

    /**
     * Source-of-funds donut slices from top_sources percentages.
     *
     * @param  array<string, mixed>|null  $sof
     * @return list<array{label: string, pct: int, sanctioned: bool}>
     */
    private function publicAmlSofSlices(?array $sof): array
    {
        $sources = is_array($sof['top_sources'] ?? null) ? $sof['top_sources'] : [];
        $palette = ['#38bdf8', '#a78bfa', '#f59e0b', '#34d399', '#f472b6', '#94a3b8'];
        $slices = [];
        $total = 0;
        $i = 0;
        foreach ($sources as $src) {
            if (! is_array($src) || ! isset($src['percentage']) || ! is_numeric($src['percentage'])) {
                continue;
            }
            $pct = max(0, (float) $src['percentage']);
            $total += $pct;
            $sanctioned = (bool) ($src['sanctioned'] ?? false);
            $slices[] = [
                'label' => (string) ($src['label'] ?? $src['category'] ?? '—'),
                'pct_raw' => $pct,
                'sanctioned' => $sanctioned,
                'color' => $sanctioned ? '#f43f5e' : $palette[$i % count($palette)],
            ];
            $i++;
        }
        if ($total <= 0) {
            return [];
        }
        $assigned = 0;
        $last = count($slices) - 1;
        foreach ($slices as $i => &$slice) {
            $slice['pct'] = $i === $last
                ? max(0, 100 - $assigned)
                : (int) round(100 * $slice['pct_raw'] / $total);
            if ($i !== $last) {
                $assigned += $slice['pct'];
            }
            unset($slice['pct_raw']);
        }
        unset($slice);

        return $slices;
    }

    /**
     * PublicAML axes mapped to 0-100 severity weights for the radar.
     *
     * @param  array<string, mixed>|null  $axes
     * @return list<array{key: string, value: int}>
     */
    private function publicAmlRadarAxes(?array $axes): array
    {
        $weights = config('publicaml.axis_weights', []);
        $weights = is_array($weights) ? $weights : [];
        $order = ['legal_status', 'asset_control', 'business', 'actor', 'membership', 'structure', 'account_type'];
        $radar = [];
        foreach ($order as $name) {
            $axis = is_array($axes[$name] ?? null) ? $axes[$name] : null;
            $category = is_string($axis['category'] ?? null) ? strtolower((string) $axis['category']) : null;
            $value = 0;
            if ($category !== null && $category !== '') {
                $map = is_array($weights[$name] ?? null) ? $weights[$name] : [];
                $value = (int) ($map[$category] ?? 50);
            }
            $radar[] = ['key' => 'pa_'.$name, 'value' => $value];
        }

        return $radar;
    }

    private function publicAmlTone(string $status, ?string $level): string
    {
        return match (true) {
            $status === CheckProviderResult::STATUS_FAILED => 'danger',
            $status !== CheckProviderResult::STATUS_COMPLETED => 'neutral',
            $level === 'CRITICAL' => 'danger',
            $level === 'HIGH' => 'warning',
            $level === 'MEDIUM' => 'warning',
            default => 'success',
        };
    }

    private function publicAmlLevelTone(?string $level): string
    {
        return match (strtoupper((string) $level)) {
            'LOW' => 'low',
            'MEDIUM' => 'medium',
            'HIGH' => 'high',
            'CRITICAL' => 'critical',
            default => 'none',
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function providersSummary(Check $check): array
    {
        return $check->providerResults()
            ->orderBy('provider')
            ->get()
            ->map(fn (CheckProviderResult $r) => [
                'provider' => $r->provider,
                'status' => $r->status,
                'verdict' => $r->verdict,
                'risk_score' => $r->risk_score,
                'risk_level' => $r->risk_level,
                'checked_at' => $r->checked_at ? MskTime::format($r->checked_at) : null,
                'error' => $r->error,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $inflowRows
     * @return array<string, mixed>
     */
    private function delta(Check $previous, Check $current, ?array $usdSummary, array $inflowRows): array
    {
        $prevUsd = in_array($previous->type, [CheckType::Address, CheckType::Scan], true)
            ? $this->usd->summarize($previous)
            : null;
        $prevOnchain = is_array($previous->enrichment) ? $previous->enrichment : [];
        $prevInflows = is_array($prevOnchain['inflows'] ?? null) ? $prevOnchain['inflows'] : [];

        $prevKeys = collect($previous->flags ?? [])->pluck('key')->filter()->sort()->values()->all();
        $currKeys = collect($current->flags ?? [])->pluck('key')->filter()->sort()->values()->all();

        return [
            'previous_id' => $previous->id,
            'verdict' => [
                'from' => $previous->verdict?->label() ?? '—',
                'to' => $current->verdict?->label() ?? '—',
            ],
            'score' => [
                'from' => (int) $previous->risk_score,
                'to' => (int) $current->risk_score,
            ],
            'usd' => [
                'from' => is_array($prevUsd) ? ($prevUsd['formatted'] ?? '—') : '—',
                'to' => is_array($usdSummary) ? ($usdSummary['formatted'] ?? '—') : '—',
            ],
            'flags_added' => array_values(array_diff($currKeys, $prevKeys)),
            'flags_removed' => array_values(array_diff($prevKeys, $currKeys)),
            'inflows' => [
                'from' => count($prevInflows),
                'to' => count($inflowRows),
            ],
            'publicaml' => $this->publicAmlDelta($previous, $current),
        ];
    }

    /**
     * PublicAML-specific delta between the previous and current check:
     * provider score/level movement and newly appeared risk-source
     * categories.
     *
     * @return array<string, mixed>|null
     */
    private function publicAmlDelta(Check $previous, Check $current): ?array
    {
        $prev = $previous->providerResult(CheckProviderResult::PROVIDER_PUBLICAML);
        $curr = $current->providerResult(CheckProviderResult::PROVIDER_PUBLICAML);
        if (! $prev && ! $curr) {
            return null;
        }

        $prevPayload = is_array($prev?->payload) ? $prev->payload : [];
        $currPayload = is_array($curr?->payload) ? $curr->payload : [];
        $prevLevel = $prevPayload['risk']['level'] ?? $prev?->risk_level;
        $currLevel = $currPayload['risk']['level'] ?? $curr?->risk_level;

        $categories = function (array $payload): array {
            $sources = $payload['risk']['propagated_sources'] ?? [];
            return collect(is_array($sources) ? $sources : [])
                ->pluck('category')
                ->filter()
                ->map(fn ($c) => (string) $c)
                ->unique()
                ->values()
                ->all();
        };

        return [
            'score' => [
                'from' => $prev?->risk_score,
                'to' => $curr?->risk_score,
            ],
            'level' => [
                'from' => is_string($prevLevel) ? $prevLevel : null,
                'to' => is_string($currLevel) ? $currLevel : null,
            ],
            'sources_added' => array_values(array_diff(
                $categories($currPayload),
                $categories($prevPayload),
            )),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function flagPoints(Check $check): array
    {
        $points = [];
        foreach ($check->flags ?? [] as $flag) {
            if (! is_array($flag)) {
                continue;
            }
            $key = (string) ($flag['key'] ?? '');
            if ($key === '') {
                continue;
            }
            $points[$key] = match ((string) ($flag['severity'] ?? 'review')) {
                'block' => RiskScoringService::BLOCK_SCORE,
                'review' => $key === 'onchain_hygiene'
                    ? RiskScoringService::ONCHAIN_FLOOR
                    : RiskScoringService::REVIEW_PER_FLAG,
                default => 0,
            };
        }

        return $points;
    }

    /**
     * @param  array<string, mixed>  $onchain
     * @return list<array<string, mixed>>
     */
    private function balanceRows(Check $check, array $onchain, ?array $usdSummary): array
    {
        $usdBySymbol = [];
        foreach ($usdSummary['counted'] ?? [] as $line) {
            $key = strtoupper((string) ($line['symbol'] ?? '')).'|'.($line['kind'] ?? '');
            $usdBySymbol[$key] = $line['usd'] ?? null;
        }

        $rows = [];
        foreach ($onchain['balances'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $kind = $this->narrative->classify($row, $check);
            $usdKey = strtoupper((string) ($row['symbol'] ?? '')).'|'.$kind;
            $rows[] = [
                ...$row,
                'kind' => $kind,
                'label' => $this->assetLabel($row),
                'overridable' => $check->canOverrideVerdict() && ! $this->narrative->isStatusLocked($row),
                'tone' => match ($kind) {
                    'native', 'canonical' => 'success',
                    'lookalike' => 'warning',
                    'noise' => 'danger',
                    default => 'neutral',
                },
                'comment' => __('aml.balance_comment_'.$kind),
                'usd' => $usdBySymbol[$usdKey] ?? null,
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function assetLabel(array $row): string
    {
        $symbol = trim((string) ($row['symbol'] ?? ''));
        $name = trim((string) ($row['name'] ?? ''));
        $contract = (string) ($row['contract'] ?? '');
        $nameIsAddress = $name === $contract
            || (strlen($name) >= 26 && str_starts_with($name, 'T'));

        if ($name === '' || $nameIsAddress || strcasecmp($name, $symbol) === 0) {
            return $symbol !== '' ? $symbol : $name;
        }

        return trim($symbol.' '.$name);
    }

    /**
     * @param  array<string, mixed>  $onchain
     * @return list<array<string, mixed>>
     */
    private function inflowRows(Check $check, array $onchain): array
    {
        $rows = [];
        foreach ($onchain['inflows'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $bucket = $this->inflowBucket($check, $row);
            $rows[] = [
                ...$row,
                'bucket' => $bucket,
                'comment' => $this->inflowComment($check, $row),
                'tone' => $this->inflowTone($bucket),
                'explorer' => TronAddress::explorerUrl((string) ($row['from'] ?? '')),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $onchain
     * @return list<array<string, mixed>>
     */
    private function outflowRows(Check $check, array $onchain): array
    {
        $rows = [];
        foreach ($onchain['outflows'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $bucket = $this->inflowBucket($check, $row);
            $rows[] = [
                ...$row,
                'bucket' => $bucket,
                'comment' => $this->inflowComment($check, $row),
                'tone' => $this->inflowTone($bucket),
                'explorer' => TronAddress::explorerUrl((string) ($row['to'] ?? '')),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function inflowBucket(Check $check, array $row): string
    {
        $symbol = strtoupper((string) ($row['symbol'] ?? ''));
        $amount = (float) str_replace(',', '', (string) ($row['amount'] ?? '0'));

        if ($symbol === 'TRX' && $amount > 0 && $amount < 0.001) {
            return 'dust';
        }
        if ($symbol === 'TRX') {
            return 'trx';
        }

        $kind = $this->narrative->classify([
            'symbol' => (string) ($row['symbol'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'contract' => (string) ($row['contract'] ?? ''),
            'kind' => 'trc20',
        ], $check);

        return match ($kind) {
            'canonical' => 'stable',
            'ignore' => 'other',
            default => 'spam',
        };
    }

    private function inflowTone(string $bucket): string
    {
        return match ($bucket) {
            'stable', 'trx' => 'success',
            'dust', 'other' => 'warning',
            'spam' => 'danger',
            default => 'neutral',
        };
    }

    /**
     * @param  list<array<string, mixed>>  $inflowRows
     * @return list<array{key: string, value: int}>
     */
    private function inflowBars(array $inflowRows): array
    {
        $counts = ['trx' => 0, 'dust' => 0, 'stable' => 0, 'spam' => 0];
        foreach ($inflowRows as $row) {
            $bucket = $row['bucket'] ?? 'spam';
            $n = max(1, (int) ($row['tx_count'] ?? 1));
            if (! isset($counts[$bucket])) {
                $bucket = 'spam';
            }
            $counts[$bucket] += $n;
        }

        $rows = [];
        foreach ($counts as $key => $value) {
            if ($value > 0) {
                $rows[] = ['key' => $key, 'value' => $value];
            }
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $slices
     * @return list<array<string, mixed>>
     */
    private function withShares(array $slices): array
    {
        $total = (int) array_sum(array_column($slices, 'value'));
        $assigned = 0;
        $last = count($slices) - 1;
        foreach ($slices as $i => &$slice) {
            $slice['pct'] = $total < 1
                ? 0
                : ($i === $last ? max(0, 100 - $assigned) : (int) round(100 * $slice['value'] / $total));
            if ($i !== $last) {
                $assigned += (int) $slice['pct'];
            }
        }
        unset($slice);

        return $slices;
    }

    /**
     * @param  list<array{key: string, value: int}>  $bars
     * @return list<array{key: string, value: int, pct: int}>
     */
    private function withBarPercents(array $bars): array
    {
        $values = array_column($bars, 'value');
        $max = max(1, $values === [] ? 1 : max($values));
        foreach ($bars as &$bar) {
            $bar['pct'] = (int) round(100 * $bar['value'] / $max);
        }
        unset($bar);

        return $bars;
    }

    /**
     * @param  array<string, mixed>  $onchain
     * @param  array<string, mixed>|null  $usdSummary
     * @return list<array{label: string, value: string, href?: string}>
     */
    private function objectRows(Check $check, bool $hasOnchain, array $onchain, ?array $usdSummary): array
    {
        $raw = is_array($check->raw_response) ? $check->raw_response : [];
        $isContract = ($raw['contract_address'] ?? '0') === '1' || ($raw['contract_address'] ?? null) === 1;
        $isWallet = in_array($check->type, [CheckType::Address, CheckType::Scan], true);
        $typeValue = $isWallet
            ? ($isContract ? __('aml.object_contract') : __('aml.object_eoa'))
            : $check->type->label();

        $subjectRow = ['label' => __('aml.subject'), 'value' => $check->subject];
        $explorerUrl = $check->type === CheckType::Token
            ? (TronAddress::contractUrl($check->subject) ?? TronAddress::explorerUrl($check->subject))
            : TronAddress::explorerUrl($check->subject);
        if ($explorerUrl) {
            $subjectRow['href'] = $explorerUrl;
        }

        $rows = [
            $subjectRow,
            ['label' => __('aml.chain'), 'value' => $check->chainName() ?? '—'],
            ['label' => __('aml.type'), 'value' => $typeValue],
            ['label' => __('aml.created'), 'value' => (string) $check->created_at],
            ['label' => __('aml.operator'), 'value' => $check->user->name ?? '—'],
        ];

        if ($hasOnchain && is_array($usdSummary)) {
            $rows[] = ['label' => __('aml.wallet_usd'), 'value' => $usdSummary['formatted']];
        }

        $rows[] = ['label' => __('aml.onchain_source'), 'value' => $hasOnchain
            ? ($onchain['source'] ?? 'GoPlus').' · '.$this->sourcesLabel($check)
            : $this->sourcesLabel($check)];

        if ($check->verdictIsLocked()) {
            $payload = $check->overridePayload();
            $analyst = isset($payload['by']) ? User::query()->find($payload['by']) : null;
            $at = isset($payload['at']) ? MskTime::format((string) $payload['at']) : null;
            $note = is_string($payload['note'] ?? null) && $payload['note'] !== '' ? $payload['note'] : null;
            $rows[] = ['label' => __('aml.verdict'), 'value' => $check->verdict?->label() ?? '—'];
            $rows[] = ['label' => __('aml.override_by'), 'value' => $analyst?->name ?? '—'];
            $rows[] = ['label' => __('aml.override_at'), 'value' => $at ?? '—'];
            $rows[] = ['label' => __('aml.override_note'), 'value' => $note ?? __('aml.override_no_note')];
        }

        return $rows;
    }

    private function sourcesLabel(Check $check): string
    {
        return match ($check->type) {
            CheckType::Address, CheckType::Scan => $check->providerResult(CheckProviderResult::PROVIDER_PUBLICAML)
                ? 'PublicAML · GoPlus · TronGrid'
                : 'GoPlus · TronGrid',
            CheckType::Token => 'GoPlus · Tronscan',
            default => 'GoPlus',
        };
    }

    /**
     * @return list<array{label: string, value: string, href?: string|null}>
     */
    private function tokenPassport(Check $check): array
    {
        $token = $this->firstTokenPayload(is_array($check->raw_response) ? $check->raw_response : []);
        if ($token === []) {
            return [];
        }

        $yesNo = function (mixed $value): string {
            if ($value === 1 || $value === '1' || $value === true) {
                return __('aml.token_yes');
            }
            if ($value === 0 || $value === '0' || $value === false) {
                return __('aml.token_no');
            }

            return '—';
        };

        $owner = (string) ($token['owner_address'] ?? '');
        $creator = (string) ($token['creator_address'] ?? '');
        $rows = [
            ['label' => __('aml.token_field_name'), 'value' => (string) ($token['token_name'] ?? $token['name'] ?? '—')],
            ['label' => __('aml.token_field_symbol'), 'value' => (string) ($token['token_symbol'] ?? $token['symbol'] ?? '—')],
            ['label' => __('aml.token_field_supply'), 'value' => (string) ($token['total_supply'] ?? '—')],
            ['label' => __('aml.token_field_holders'), 'value' => (string) ($token['holder_count'] ?? '—')],
            [
                'label' => __('aml.token_field_owner'),
                'value' => $owner !== '' ? $owner : '—',
                'href' => $owner !== '' ? TronAddress::explorerUrl($owner) : null,
            ],
            [
                'label' => __('aml.token_field_creator'),
                'value' => $creator !== '' ? $creator : '—',
                'href' => $creator !== '' ? TronAddress::explorerUrl($creator) : null,
            ],
            ['label' => __('aml.token_field_buy_tax'), 'value' => isset($token['buy_tax']) ? (string) $token['buy_tax'] : '—'],
            ['label' => __('aml.token_field_sell_tax'), 'value' => isset($token['sell_tax']) ? (string) $token['sell_tax'] : '—'],
            ['label' => __('aml.token_field_open_source'), 'value' => $yesNo($token['is_open_source'] ?? null)],
            ['label' => __('aml.token_field_in_dex'), 'value' => $yesNo($token['is_in_dex'] ?? null)],
            ['label' => __('aml.token_field_proxy'), 'value' => $yesNo($token['is_proxy'] ?? null)],
            ['label' => __('aml.token_field_mintable'), 'value' => $yesNo($token['is_mintable'] ?? null)],
        ];

        $contractUrl = TronAddress::contractUrl($check->subject);
        $tokenUrl = TronAddress::tokenUrl($check->subject);
        if ($contractUrl) {
            $rows[] = ['label' => __('aml.token_link_contract'), 'value' => $check->subject, 'href' => $contractUrl];
        }
        if ($tokenUrl) {
            $rows[] = ['label' => __('aml.token_link_token'), 'value' => $check->subject, 'href' => $tokenUrl];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $onchain
     * @return list<array{label: string, value: string, href?: string|null, tone?: string}>
     */
    private function tronscanContract(array $onchain): array
    {
        $contract = is_array($onchain['contract'] ?? null) ? $onchain['contract'] : [];
        if ($contract === [] || ! empty($onchain['error']) || ! empty($onchain['skipped'])) {
            return [];
        }

        $verified = ! empty($contract['verified']);
        $creator = (string) ($contract['creator'] ?? '');
        $created = (string) ($contract['created_at'] ?? '');
        $rows = [
            [
                'label' => __('aml.tronscan_status'),
                'value' => $verified ? __('aml.tronscan_verified') : __('aml.tronscan_unverified'),
                'tone' => $verified ? 'success' : 'neutral',
            ],
            ['label' => __('aml.tronscan_name'), 'value' => (string) (($contract['name'] ?? '') !== '' ? $contract['name'] : '—')],
        ];
        if (($contract['tag'] ?? '') !== '') {
            $rows[] = ['label' => __('aml.tronscan_tag'), 'value' => (string) $contract['tag']];
        }
        if (! empty($contract['vip'])) {
            $rows[] = ['label' => __('aml.tronscan_vip'), 'value' => __('aml.token_yes')];
        }
        $rows[] = [
            'label' => __('aml.tronscan_creator'),
            'value' => $creator !== '' ? $creator : '—',
            'href' => $creator !== '' ? TronAddress::explorerUrl($creator) : null,
        ];
        $rows[] = [
            'label' => __('aml.tronscan_created'),
            'value' => MskTime::format($created) ?? '—',
        ];
        $rows[] = [
            'label' => __('aml.tronscan_calls'),
            'value' => (string) ($contract['trx_count'] ?? 0),
        ];

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function firstTokenPayload(array $result): array
    {
        if ($result === []) {
            return [];
        }

        $first = reset($result);

        return is_array($first) ? $first : $result;
    }

    private function isCanonicalUsdt(string $subject): bool
    {
        return $subject === 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t';
    }

    /**
     * @param  array<string, mixed>  $onchain
     * @return list<array{address: string, weight: int, role: string, tone: string}>
     */
    private function signerRows(Check $check, array $onchain): array
    {
        $signers = is_array($onchain['control']['signers'] ?? null) ? $onchain['control']['signers'] : [];
        $weights = array_map(fn ($row) => (int) ($row['weight'] ?? 1), $signers);
        $max = $weights === [] ? 0 : max($weights);
        $rows = [];

        foreach ($signers as $signer) {
            if (! is_array($signer)) {
                continue;
            }
            $address = (string) ($signer['address'] ?? '');
            $weight = (int) ($signer['weight'] ?? 1);
            if ($address === $check->subject) {
                $role = __('aml.signer_checked');
                $tone = 'info';
            } elseif ($max > 1 && $weight === $max) {
                $role = __('aml.signer_controlling');
                $tone = 'warning';
            } else {
                $role = __('aml.signer_other');
                $tone = 'neutral';
            }

            $rows[] = [
                'address' => $address,
                'weight' => $weight,
                'role' => $role,
                'tone' => $tone,
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $onchain
     */
    private function controlNarrative(Check $check, array $onchain): string
    {
        if (($onchain['control']['type'] ?? '') !== 'multisig') {
            return __('aml.control_single_note');
        }

        $threshold = (string) ($onchain['control']['threshold'] ?? '');
        $checked = '1';
        $other = '';
        foreach ($onchain['control']['signers'] ?? [] as $signer) {
            if (! is_array($signer)) {
                continue;
            }
            if (($signer['address'] ?? '') === $check->subject) {
                $checked = (string) ($signer['weight'] ?? 1);
            } else {
                $other = (string) ($signer['weight'] ?? 1);
            }
        }

        return __('aml.control_multisig_note', [
            'threshold' => $threshold,
            'checked' => $checked,
            'other' => $other !== '' ? $other : '—',
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function inflowComment(Check $check, array $row): string
    {
        return match ($this->inflowBucket($check, $row)) {
            'dust' => __('aml.inflow_comment_dust'),
            'trx' => __('aml.inflow_comment_trx'),
            'stable' => __('aml.inflow_comment_stable'),
            'spam' => __('aml.inflow_comment_spam'),
            default => __('aml.inflow_comment_other'),
        };
    }

    /**
     * @param  array<string, mixed>  $onchain
     * @return list<string>
     */
    private function conclusion(Check $check, bool $hasOnchain, array $onchain, ?array $usdSummary, ?RiskGrade $riskGrade = null): array
    {
        $parts = [__('aml.conclusion_goplus', [
            'verdict' => $check->verdict?->label() ?? '—',
            'score' => (string) $check->risk_score,
        ])];

        if ($riskGrade) {
            $parts[] = __('aml.conclusion_risk_grade', [
                'grade' => $riskGrade->label(),
                'range' => $riskGrade->range(),
                'score' => (string) (int) $check->risk_score,
            ]);
        }

        if ($hasOnchain && is_array($usdSummary)) {
            $parts[] = __('aml.conclusion_usd', [
                'amount' => $usdSummary['formatted'],
                'source' => __('aml.usd_source_'.$usdSummary['source']),
            ]);
        }

        if ($hasOnchain && $this->narrative->needsReview($onchain, $check)) {
            $parts[] = __('aml.conclusion_onchain_review');
        } elseif ($hasOnchain) {
            $parts[] = __('aml.conclusion_onchain_ok');
        }

        if ($check->verdictIsLocked()) {
            $payload = $check->overridePayload();
            $note = is_string($payload['note'] ?? null) && $payload['note'] !== ''
                ? $payload['note']
                : null;
            $analyst = isset($payload['by']) ? User::query()->find($payload['by']) : null;
            $at = isset($payload['at']) ? MskTime::format((string) $payload['at']) : null;
            $parts[] = __('aml.conclusion_analyst', [
                'verdict' => $check->verdict?->label() ?? '—',
                'note' => $note ?? __('aml.override_no_note'),
                'name' => $analyst?->name ?? '—',
                'at' => $at ?? '—',
            ]);
        }

        $parts[] = __('aml.disclaimer');

        return $parts;
    }

    /**
     * Final summary of the wallet screening shown at the end of the report.
     *
     * @param  array<string, mixed>  $onchain
     * @param  array<string, mixed>|null  $usdSummary
     * @param  array<string, mixed>|null  $publicAml
     * @param  list<array<string, mixed>>  $graphPeers
     * @return list<array{label: string, value: string, tone: string}>
     */
    private function walletOutcome(
        Check $check,
        bool $hasOnchain,
        array $onchain,
        ?array $usdSummary,
        ?RiskGrade $riskGrade,
        ?array $publicAml,
        array $graphPeers,
        int $graphNodeTotal,
        int $graphDefaultCount,
        int $graphDustCount,
    ): array {
        if (! $check->type->isWallet() || ! $check->isCompleted()) {
            return [];
        }

        $verdict = $check->verdict;
        $rows = [[
            'label' => __('aml.outcome_verdict'),
            'value' => ($verdict?->label() ?? '—')
                .' · '.__('aml.score').': '.(string) $check->risk_score
                .($riskGrade ? ' · '.$riskGrade->label() : ''),
            'tone' => match ($verdict) {
                CheckVerdict::Block => 'danger',
                CheckVerdict::Review, CheckVerdict::Manual => 'warning',
                CheckVerdict::Clear => 'success',
                default => 'info',
            },
        ]];

        if (is_array($usdSummary)) {
            $rows[] = [
                'label' => __('aml.outcome_balance'),
                'value' => $usdSummary['formatted'].' · '.__('aml.usd_source_'.$usdSummary['source']),
                'tone' => 'info',
            ];
        }

        if ($hasOnchain) {
            $controlType = (string) ($onchain['control']['type'] ?? '');
            $rows[] = [
                'label' => __('aml.outcome_onchain'),
                'value' => __('aml.outcome_onchain_value', [
                    'in' => count(is_array($onchain['inflows'] ?? null) ? $onchain['inflows'] : []),
                    'out' => count(is_array($onchain['outflows'] ?? null) ? $onchain['outflows'] : []),
                    'control' => $controlType === 'multisig' ? __('aml.multisig') : __('aml.single_key'),
                ]),
                'tone' => 'info',
            ];
        }

        if ($graphPeers !== []) {
            $riskPeers = count(array_filter(
                $graphPeers,
                fn (array $peer): bool => array_intersect((array) ($peer['status'] ?? []), ['spam', 'sanctioned']) !== []
            ));
            $rows[] = [
                'label' => __('aml.outcome_graph'),
                'value' => __('aml.outcome_graph_value', [
                    'total' => $graphNodeTotal,
                    'shown' => $graphDefaultCount,
                    'dust' => $graphDustCount,
                    'risk' => $riskPeers,
                ]),
                'tone' => $riskPeers > 0 ? 'warning' : 'info',
            ];
        }

        if (is_array($publicAml) && ($publicAml['status'] ?? '') === 'completed') {
            $level = is_string($publicAml['level'] ?? null) && $publicAml['level'] !== ''
                ? __('aml.publicaml.level_'.strtolower((string) $publicAml['level']))
                : '—';
            $chains = is_array($publicAml['propagation_chains'] ?? null) ? count($publicAml['propagation_chains']) : 0;
            $sanctioned = count(array_filter(
                is_array($publicAml['counterparties'] ?? null) ? $publicAml['counterparties'] : [],
                fn ($cp): bool => is_array($cp) && ! empty($cp['sanctioned'])
            ));
            $directSanction = ! empty($publicAml['sanction_direct']);
            $rows[] = [
                'label' => 'PublicAML',
                'value' => __('aml.outcome_publicaml_value', [
                    'level' => $level,
                    'score' => $publicAml['score'] !== null ? (string) $publicAml['score'] : '—',
                    'direct' => $directSanction ? __('aml.yes') : __('aml.no'),
                    'chains' => $chains,
                    'sanctioned' => $sanctioned,
                ]),
                'tone' => $directSanction || ($chains > 0 && $sanctioned > 0) ? 'warning' : 'info',
            ];
            $action = $publicAml['recommended_action'] ?? null;
            if (is_string($action) && $action !== '') {
                $rows[] = [
                    'label' => __('aml.outcome_action'),
                    'value' => __('aml.publicaml.action_'.$action),
                    'tone' => $action === 'block' ? 'danger' : ($action === 'manual_review' ? 'warning' : 'success'),
                ];
            }
        }

        return $rows;
    }

    private function goplusVerdict(Check $check): CheckVerdict
    {
        $raw = is_array($check->raw_response) ? $check->raw_response : [];

        return $this->scoring->score($check->type, $raw)['verdict'];
    }
}
