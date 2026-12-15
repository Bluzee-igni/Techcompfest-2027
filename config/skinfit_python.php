<?php

/*
|--------------------------------------------------------------------------
| SkinFit Python AI Service (cross-repository contract, Stage 4.2.5)
|--------------------------------------------------------------------------
|
| Separate config file by design: it does not touch the teammate-modified
| config/recommendation.php working tree. Decision B-3 (approved): Laravel
| pins the expected Python taxonomy version here; mismatch means the Python
| response must not be used (see PythonRankResponseValidator).
|
*/

return [
    // Expected taxonomy version sent as expected_taxonomy_version. Empty/null
    // means "no pin configured" (allowed by Python, incomplete operationally).
    'python_taxonomy_version' => env('SKINFIT_TAXONOMY_VERSION'),

    // Python inference service endpoint (Stage 5.3 adapter). Base URL and
    // token come from the environment only; timeout is seconds (initial
    // default 5 while numeric policy remains OPEN).
    'base_url' => env('SKINFIT_AI_BASE_URL', 'http://127.0.0.1:8001'),
    'service_token' => env('SKINFIT_AI_SERVICE_TOKEN'),
    'timeout_seconds' => env('SKINFIT_AI_TIMEOUT_SECONDS', 5),

    // Recommendation ranking via Python is opt-in; V2 remains the fallback.
    'rank_enabled' => env('SKINFIT_AI_RANK_ENABLED', false),
    'rank_timeout_seconds' => env('SKINFIT_AI_RANK_TIMEOUT_SECONDS', 2),

    // HMAC secret for dataset pseudonymization (extraction preparation).
    // REQUIRED for any non-dry-run export; never commit a real value.
    // Generate locally with: openssl rand -hex 32
    'dataset_hmac_secret' => env('SKINFIT_DATASET_HMAC_SECRET'),

    // Evidence export allowlist (Stage 5.8): comma-separated local user ids
    // positively identified by the data owner as production users. Empty
    // means no user is exportable (fail-closed). Never commit real ids.
    'export_allowlist_user_ids' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('SKINFIT_EXPORT_ALLOWLIST_USER_IDS', '')),
    ))),
];
