<?php

// | KB @CerberRus00 - Nexus Invest Team
return [
    'base_url' => env('GOPLUS_BASE_URL', 'https://api.gopluslabs.io'),
    'app_key' => trim((string) env('GOPLUS_APP_KEY')),
    'app_secret' => trim((string) env('GOPLUS_APP_SECRET')),
    'timeout' => (int) env('GOPLUS_TIMEOUT', 30),
    'scan_max_attempts' => (int) env('GOPLUS_SCAN_MAX_ATTEMPTS', 30),
    'scan_poll_seconds' => (int) env('GOPLUS_SCAN_POLL_SECONDS', 10),

    // Free plan: 30K CU/day. 0 disables the daily call budget warning.
    'daily_call_budget' => (int) env('GOPLUS_DAILY_CALL_BUDGET', 0),

    // EVM chains covered by the Approval Security API (v1).
    'approval_chains' => ['1', '56', '66', '128', '137', '250', '42161', '43114'],

    // Wallet networks accepted by the screening forms. Internal chain_id
    // matches the GoPlus address_security chain identifier; PublicAML
    // maps these to its own codes in config('publicaml.chains').
    'chains' => [
        'tron' => 'Tron',
        '1' => 'Ethereum',
        '56' => 'BNB Smart Chain',
        'bitcoin' => 'Bitcoin',
    ],

    // Chains PublicAML covers but GoPlus address_security does not.
    // Checks on these networks are finalized by the PublicAML provider.
    'unsupported_chains' => [
        'bitcoin',
    ],

    'chain_names' => [
        '1' => 'Ethereum',
        '56' => 'BNB Smart Chain',
        '42161' => 'Arbitrum',
        '137' => 'Polygon',
        '8453' => 'Base',
        '10' => 'Optimism',
        '43114' => 'Avalanche',
        '250' => 'Fantom',
        '25' => 'Cronos',
        '324' => 'zkSync Era',
        '59144' => 'Linea',
        '534352' => 'Scroll',
        '204' => 'opBNB',
        '5000' => 'Mantle',
        '100' => 'Gnosis',
        '128' => 'HECO',
        '321' => 'KCC',
        '201022' => 'FON',
        'solana' => 'Solana',
        'tron' => 'Tron',
        'bitcoin' => 'Bitcoin',
    ],
];
