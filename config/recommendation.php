<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Candidate Pool Limit per Category (M)
    |--------------------------------------------------------------------------
    |
    | Maximum number of deterministically pre-ranked candidates kept per
    | garment category (top, bottom, outer, one_piece) before outfit assembly.
    | Eligibility Gate and hard exclusions are ALWAYS applied BEFORE taking top-M.
    |
    */
    'candidate_limit_per_category' => (int) env('RECOMMENDATION_CANDIDATE_LIMIT', 15),

    'max_outfit_results' => 3,

    /*
    |--------------------------------------------------------------------------
    | Chunk Processing Size
    |--------------------------------------------------------------------------
    |
    | Chunk size for streaming eligible candidates through the Eligibility Gate
    | and Material Matcher, avoiding loading tens of thousands of Eloquent
    | models into PHP memory simultaneously.
    |
    */
    'processing_chunk_size' => (int) env('RECOMMENDATION_PROCESSING_CHUNK_SIZE', 1000),

    /*
    |--------------------------------------------------------------------------
    | Material Schema V2 Eligibility Contract
    |--------------------------------------------------------------------------
    */
    'eligible_statuses' => [
        'verified_eligible',
        'valid_unverified',
    ],

    'supported_outfit_categories' => [
        'top',
        'bottom',
        'outer',
        'one_piece',
    ],

    /*
    |--------------------------------------------------------------------------
    | Experimental Heuristic Ranking Parameters (Stage 13.2 Section 9)
    |--------------------------------------------------------------------------
    |
    | These weights are initial engineering heuristics for deterministic
    | ordering only. They are NOT empirical dermatological/textile constants
    | and must NEVER be displayed as comfort percentages to users.
    |
    */
    'experimental_weights' => [
        'verified_tier_bonus' => 1000.0,
        'material_match_scale' => 20.0,
        'contact_weights' => [
            'likely_direct' => 1.0,
            'possible_direct' => 0.75,
            'unknown' => 0.50,
            'unlikely_direct' => 0.25,
        ],
        'unlikely_direct_avoided_penalty' => -10.0,
        'unknown_contact_penalty' => -2.0,
        'context_layering_bonus' => 5.0,
        'color_match_bonus' => 3.0,
        'soft_price_within_bonus' => 3.0,
        'soft_price_over_penalty' => -5.0,
        'fit_match_bonus' => 2.0,
    ],

    /*
    |--------------------------------------------------------------------------
    | AI-1 Outfit Color & Pattern Harmony Weights (Subordinate to Explicit Rules)
    |--------------------------------------------------------------------------
    |
    | Bounded strictly below explicit material/context weights and applied
    | strictly AFTER V2EligibilityGate and all hard filters.
    |
    */
    'harmony_weights' => [
        'color_harmony_bonus' => 1.5,
        'color_clash_penalty' => -1.5,
        'pattern_harmony_bonus' => 1.0,
        'pattern_clash_penalty' => -1.5,
    ],

    /*
    |--------------------------------------------------------------------------
    | AI-2 Bounded Adaptive Preference Weighting (No Retraining, Never Hard Filter)
    |--------------------------------------------------------------------------
    */
    'adaptive_weights' => [
        'min_weight' => -3.0,
        'max_weight' => 3.0,
        'min_product_contribution' => -3.0,
        'max_product_contribution' => 3.0,
        'repeated_negative_threshold' => 3,
        'repeated_negative_step' => -1.0,
        'deltas' => [
            'selected' => 0.50,
            'liked' => 0.75,
            'replaced_source' => -0.50,
            'replaced_target' => 0.50,
            'rejected' => -0.50,
            'disliked' => -0.75,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Isolated Pilot Human User Evaluation Harness (Disabled by Default)
    |--------------------------------------------------------------------------
    */
    'pilot_eval' => [
        'enabled' => (bool) env('PILOT_EVAL_ENABLED', false),
        'study_phase' => env('PILOT_EVAL_STUDY_PHASE', 'dry_run'),
        'facilitator_emails' => array_values(array_filter(array_map(
            static fn (string $e): string => strtolower(trim($e)),
            explode(',', (string) env('PILOT_EVAL_FACILITATOR_EMAILS', 'pilot@eval.local'))
        ))),
        'output_dir' => env('PILOT_EVAL_OUTPUT_DIR', storage_path('app/pilot-eval')),
        'scenarios' => [
            'S1' => [
                'id' => 'S1',
                'title' => 'S1 — Aktivitas harian dalam kondisi cuaca panas',
                'description' => 'Aktivitas harian di luar/mobilitas dengan kondisi cuaca panas dan lembap.',
                'activity' => 'casual_outdoor',
                'weather_tag' => 'hot_humid',
                'region_code' => '33.74.10.1001',
                'weather_label' => 'Cerah Berawan Panas (33.5°C, kelembapan 82%)',
                'is_adaptive_iteration' => false,
            ],
            'S2' => [
                'id' => 'S2',
                'title' => 'S2 — Aktivitas luar ruangan berpotensi hujan',
                'description' => 'Aktivitas luar ruangan saat cuaca mendung/berpotensi hujan.',
                'activity' => 'casual_outdoor',
                'weather_tag' => 'rainy',
                'region_code' => '32.71.01.1001',
                'weather_label' => 'Hujan Ringan (25.0°C, kelembapan 88%)',
                'is_adaptive_iteration' => false,
            ],
            'S3' => [
                'id' => 'S3',
                'title' => 'S3 — Aktivitas kampus/kerja dengan iterasi preferensi adaptif',
                'description' => 'Putaran 1: tinjau rekomendasi awal lalu lakukan interaksi suka/tolak/ganti. Putaran 2: tinjau rekomendasi setelah interaksi.',
                'activity' => 'campus_work',
                'weather_tag' => 'mild',
                'region_code' => '32.73.01.1001',
                'weather_label' => 'Berawan Sejuk (26.5°C, kelembapan 65%)',
                'is_adaptive_iteration' => true,
            ],
        ],
    ],
];
