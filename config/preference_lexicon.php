<?php

/**
 * Rule-based Indonesian + Javanese Preference Normalization Lexicon (PRD AI-4).
 *
 * Strictly separate from `config/material_aliases.php` so fail-closed fiber safety
 * in `MaterialTextNormalizer` is never weakened by informal/typo normalization.
 */
return [
    // Controlled abbreviation, slang, and Javanese function-word normalization
    'token_normalizations' => [
        // Negation / avoidance particles
        'ga' => 'tidak',
        'gak' => 'tidak',
        'ngga' => 'tidak',
        'nggak' => 'tidak',
        'gk' => 'tidak',
        'g' => 'tidak',
        'tdk' => 'tidak',
        'tak' => 'tidak',
        'ora' => 'tidak',
        'jgn' => 'jangan',
        'jagan' => 'jangan',
        'ojo' => 'jangan',
        // Pronouns / connectors / fillers
        'yg' => 'yang',
        'sing' => 'yang',
        'bgt' => 'banget',
        'bngt' => 'banget',
        'sm' => 'sama',
        'lan' => 'dan',
        'dg' => 'dengan',
        'dgn' => 'dengan',
        'tp' => 'tapi',
        'bhn' => 'bahan',
        'bahannya' => 'bahan',
        'bahanya' => 'bahan',
        'bahane' => 'bahan',
        'pke' => 'pakai',
        'nganggo' => 'pakai',
        'golek' => 'cari',
        'luwih' => 'lebih',
        'seneng' => 'suka',
        'gelem' => 'mau',
        'marai' => 'bikin',
        'wae' => 'saja',
        'aja' => 'saja',
        // Curated non-material comfort typos & informal variants (NEVER auto-correct chemical fiber names)
        'gerha' => 'gerah',
        'adme' => 'adem',
        'ketet' => 'ketat',
        'ksr' => 'kasar',
        'ksar' => 'kasar',
        'gatle' => 'gatal',
        'gatel' => 'gatal',
        'bert' => 'berat',
        'kku' => 'kaku',
        'loggar' => 'longgar',
        'nyerep' => 'serap',
        'keringet' => 'keringat',
        'bkin' => 'bikin',
        'sk' => 'suka',
    ],

    // Avoidance / negative polarity cues inside a clause
    'avoid_cues' => [
        'tidak suka',
        'tidak menyukai',
        'tidak nyaman',
        'tidak mau',
        'tidak betah',
        'tidak pakai',
        'menghindari',
        'hindari',
        'jangan',
        'tanpa',
        'anti',
    ],

    // Positive preference cues inside a clause
    'prefer_cues' => [
        'suka',
        'menyukai',
        'lebih suka',
        'cari',
        'mau',
        'maunya',
        'pengen',
        'pilih',
        'butuh',
        'membutuhkan',
    ],

    // Clause-level comfort rules (longest phrase first during matching)
    'comfort_rules' => [
        // Heat sensitivity & breathability
        [
            'id' => 'heat_pengap',
            'phrases' => ['pengap'],
            'attributes' => [
                'trigger_preferences' => ['heat_sensitive'],
                'breathability_preference' => 'high',
            ],
            'polarity' => 'avoid',
        ],
        [
            'id' => 'heat_gerah',
            'phrases' => ['gerah', 'sumuk', 'kemringet', 'kepanasan', 'mudah panas', 'kondisi panas'],
            'attributes' => [
                'trigger_preferences' => ['heat_sensitive'],
            ],
            'polarity' => 'avoid',
        ],
        [
            'id' => 'breathable_high',
            'phrases' => ['sirkulasi udara tinggi', 'sirkulasi udara baik', 'serap keringat', 'menyerap keringat', 'breathable', 'adem', 'sejuk'],
            'attributes' => [
                'breathability_preference' => 'high',
            ],
            'polarity' => 'prefer',
        ],

        // Texture & itch sensitivity
        [
            'id' => 'texture_rough_itch',
            'phrases' => ['bertekstur kasar', 'tekstur kasar', 'bahan kasar', 'kain kasar', 'kasar', 'bikin gatal', 'gatal'],
            'attributes' => [
                'trigger_preferences' => ['rough_texture'],
            ],
            'polarity' => 'avoid',
        ],

        // Friction & seams
        [
            'id' => 'seams_friction',
            'phrases' => ['gesekan jahitan', 'jahitannya tebal', 'jahitan tebal', 'minim jahitan'],
            'attributes' => [
                'trigger_preferences' => ['friction_sensitive'],
                'fit_preferences' => ['minimal_seams'],
            ],
            'polarity' => 'avoid',
        ],
        [
            'id' => 'friction_general',
            'phrases' => ['gesekan kulit', 'gesekan', 'gesek', 'lecet'],
            'attributes' => [
                'trigger_preferences' => ['friction_sensitive'],
            ],
            'polarity' => 'avoid',
        ],

        // Stiff & heavy fabric
        [
            'id' => 'fabric_stiff',
            'phrases' => ['kaku'],
            'attributes' => [
                'trigger_preferences' => ['stiff_fabric'],
            ],
            'polarity' => 'avoid',
        ],
        [
            'id' => 'fabric_heavy',
            'phrases' => ['tebal berat', 'bahan tebal', 'kain berat', 'berat', 'abot'],
            'attributes' => [
                'trigger_preferences' => ['heavy_fabric'],
            ],
            'polarity' => 'avoid',
        ],

        // Fit preferences & tight-fit avoidance
        [
            'id' => 'fit_tight_avoid',
            'phrases' => ['potongan ketat', 'ketat', 'sesek', 'sempit', 'nyeplak di badan', 'nyeplak'],
            'attributes' => [
                'avoided_fits' => ['fitted'],
            ],
            'polarity' => 'avoid',
            'supports_contradiction_check' => true,
        ],
        [
            'id' => 'fit_loose_prefer',
            'phrases' => ['potongan longgar', 'flowy longgar', 'longgar', 'oversized', 'gombrong'],
            'attributes' => [
                'fit_preferences' => ['loose'],
            ],
            'polarity' => 'prefer',
        ],
    ],

    // Safety-critical material typo indicators that MUST trigger confirmation (never auto-guessed)
    'suspect_material_tokens' => [
        'polyestr',
        'polyster',
        'poliesterx',
        'coton',
        'katunn',
        'spandx',
        'nyln',
        'wooll',
        'akrilk',
        'viskosa',
    ],
];
