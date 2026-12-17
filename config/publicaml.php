<?php

// | KB @CerberRus00 - Nexus Invest Team
return [
    'enabled' => (bool) env('PUBLICAML_ENABLED', true),
    'base_url' => rtrim((string) env('PUBLICAML_BASE_URL', 'https://intelapi.publicaml.org'), '/'),
    'timeout' => (int) env('PUBLICAML_TIMEOUT', 15),
    'retries' => (int) env('PUBLICAML_RETRIES', 2),
    'retry_delay_ms' => (int) env('PUBLICAML_RETRY_DELAY', 300),
    'top_n' => (int) env('PUBLICAML_TOP_N', 5),
    'include' => array_values(array_filter(array_map('trim', explode(',', (string) env(
        'PUBLICAML_INCLUDE',
        'risk,axes,counterparties,source_of_funds'
    ))))),
    'cache_ttl' => (int) env('PUBLICAML_CACHE_TTL', 86400),

    // Internal chain_id (GoPlus-style) => PublicAML chain code.
    'chains' => [
        'tron' => 'TRON',
        '1' => 'ETH',
        '56' => 'BSC',
        'bitcoin' => 'BTC',
    ],

    // How PublicAML risk maps onto internal verdict/score.
    'scoring' => [
        // CRITICAL level or direct sanction match always blocks.
        'critical_blocks' => true,
        'sanction_direct_blocks' => true,
        // HIGH -> review by default; set true to block instead.
        'high_blocks' => false,
        // Issuer freeze (USDC/USDT freeze lists) raises to review.
        'issuer_freeze_reviews' => true,
        // Tainted source of funds raises to review.
        'tainted_funding_reviews' => true,
        // A sanctioned counterparty raises to review even when the
        // address itself is clean.
        'counterparty_sanctioned_reviews' => true,
        // Risky categories found in axes/counterparties raise to review.
        'risky_category_reviews' => true,
        'risky_categories' => [
            'sanction', 'mixer', 'darknet', 'scam', 'ransomware',
            'ponzi', 'phishing', 'stolen', 'terrorism',
        ],
        // Activity older than this many days is flagged as stale.
        'stale_days' => (int) env('PUBLICAML_STALE_DAYS', 730),
        // Raise check.risk_score to PublicAML score for these levels and above.
        'score_levels' => ['MEDIUM', 'HIGH', 'CRITICAL'],
    ],

    // Severity weights (0-100) used for the PublicAML profile radar.
    // Keys match the axis names returned by /v2/enrich.
    'axis_weights' => [
        'legal_status' => ['sanction' => 100, 'investigation' => 70, 'enforcement' => 60, 'clear' => 0],
        'asset_control' => ['issuer-freeze' => 90, 'freeze' => 80, 'seizure' => 85, 'clear' => 0],
        'business' => ['mixer' => 90, 'exchange' => 30, 'defi' => 20, 'merchant' => 20, 'clear' => 0],
        'actor' => ['sanctioned-actor' => 100, 'high-risk-actor' => 80, 'clear' => 0],
        'membership' => ['sanctioned-cluster' => 100, 'risky-cluster' => 70, 'clear' => 0],
        'structure' => ['nested' => 40, 'complex' => 30, 'clear' => 0],
        'account_type' => ['mixer' => 95, 'sanction' => 100, 'scam' => 85, 'exchange' => 20, 'defi' => 20, 'clear' => 0],
    ],

    // Score delta that triggers a watchlist alert even when the
    // verdict rank did not change.
    'watch_score_delta' => (int) env('PUBLICAML_WATCH_SCORE_DELTA', 10),

    // For deep (scan) checks additionally fetch /v1/counterparties detail.
    'scan_counterparties' => (bool) env('PUBLICAML_SCAN_COUNTERPARTIES', false),
];
