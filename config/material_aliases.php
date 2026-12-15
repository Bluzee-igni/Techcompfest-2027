<?php

/**
 * Runtime Material Taxonomy & Alias Configuration (Stage 14).
 *
 * Sourced strictly from `skinfit-ai/src/skinfit_ai/etl/mappings.py` (CANONICAL_FIBER_TAXONOMY,
 * FIBER_ALIAS_MAP, UNCERTAIN_FIBER_TERMS, FIBER_DECOMPOSITION_MAP,
 * NON_FIBER_CANONICAL_MATERIALS, UNCERTAIN_CANONICAL_DECOMPOSITIONS)
 * plus verified Indonesian equivalents present in `database/data/materials.json`.
 *
 * Excluded intentionally (per Stage 10 evidence audit in `mappings.py`):
 * - 'lycra' / 'lycra elastane' (intra-record collision with 'elastane' on asos_121184336)
 * - 'elastic' (intra-record collision with 'elastane' on asos_128138941)
 */
return [
    'canonical_taxonomy' => [
        // Natural plant fibers
        'cotton',
        'organic cotton',
        'recycled cotton',
        'waxed cotton',
        'linen',
        'hemp',
        'jute',
        'ramie',
        // Natural animal fibers & hides
        'wool',
        'merino wool',
        'mohair',
        'alpaca',
        'cashmere',
        'yak',
        'silk',
        'leather',
        'suede',
        'feather',
        'down',
        'duck down',
        // Semi-synthetic / regenerated cellulose
        'viscose',
        'rayon',
        'lyocell',
        'modal',
        'cupro',
        'acetate',
        'triacetate',
        // Synthetic polymers
        'polyester',
        'recycled polyester',
        'polyamide',
        'recycled polyamide',
        'nylon',
        'recycled nylon',
        'acrylic',
        'modacrylic',
        'elastane',
        'recycled elastane',
        'elastomultiester',
        'elastodiene',
        'polyurethane',
        'polypropylene',
        'polyethylene',
        'pbt',
        'polyethersulfone',
        'pvc',
        'latex',
        'rubber',
        // Metallic & synthetic imitations
        'metallic fibres',
        'faux leather',
        'faux suede',
    ],

    // Exact verified aliases from skinfit-ai/src/skinfit_ai/etl/mappings.py FIBER_ALIAS_MAP
    'aliases' => [
        'spandex' => 'elastane',
        'flax' => 'linen',
        'metallised fibres' => 'metallic fibres',
        'metallised fibers' => 'metallic fibres',
        'metallised fiber' => 'metallic fibres',
        'metallic fibers' => 'metallic fibres',
        'metallic fiber' => 'metallic fibres',
        'metallic fibre' => 'metallic fibres',
        'metallized fibres' => 'metallic fibres',
        'metallized fibers' => 'metallic fibres',
        'metallized fibre' => 'metallic fibres',
        'metallized fiber' => 'metallic fibres',
        'lurex metallic fibre' => 'metallic fibres',
        'lurex metallic fibres' => 'metallic fibres',
        'lurex metallic fiber' => 'metallic fibres',
        'lurex metallic fibers' => 'metallic fibres',
        'real leather' => 'leather',
        'vegan leather' => 'faux leather',
        'tencel lyocell' => 'lyocell',
        'cellulose acetate' => 'acetate',
        'polyvinylchloride' => 'pvc',
        'polybutylene terephthalate' => 'pbt',
        'polyacrylic' => 'acrylic',
        'pu' => 'polyurethane',
    ],

    // Curated Indonesian fiber equivalents from V0 seed catalog (database/data/materials.json)
    'indonesian_aliases' => [
        'katun' => 'cotton',
        'katun organik' => 'organic cotton',
        'poliester' => 'polyester',
        'wol' => 'wool',
        'wol merino' => 'merino wool',
        'sutra' => 'silk',
        'sutera' => 'silk',
        'nilon' => 'nylon',
    ],

    // Ambiguous / umbrella / construction terms from UNCERTAIN_FIBER_TERMS
    'uncertain_terms' => [
        'tencel' => 'Unqualified Lenzing trademark covering both TENCEL Lyocell and TENCEL Modal.',
        'thermoplastic polyurethane' => 'Specialized thermoplastic polyurethane elastomer kept separate from polyurethane.',
        'fleece' => 'Fabric pile construction descriptor rather than a chemical fiber species.',
        'other fibres' => 'Non-specific source label.',
        'other materials' => 'Non-specific source label.',
    ],

    // Canonical V1 terms whose V2 base_fiber decomposition remains uncertain
    'uncertain_canonical_decompositions' => [
        'polyethylene',
        'polyethersulfone',
    ],

    // Non-fiber canonical materials (must always emit base_fiber = null)
    'non_fiber_materials' => [
        'leather',
        'suede',
        'down',
        'duck down',
        'feather',
        'latex',
        'rubber',
        'faux leather',
        'faux suede',
        'polyurethane',
        'pvc',
        'metallic fibres',
    ],

    // Exact modifier decompositions from FIBER_DECOMPOSITION_MAP
    'decompositions' => [
        'recycled polyester' => [
            'base_fiber' => 'polyester',
            'sourcing_modifier' => 'recycled',
            'treatment_modifier' => null,
            'fiber_variant_modifier' => null,
        ],
        'recycled polyamide' => [
            'base_fiber' => 'polyamide',
            'sourcing_modifier' => 'recycled',
            'treatment_modifier' => null,
            'fiber_variant_modifier' => null,
        ],
        'recycled nylon' => [
            'base_fiber' => 'nylon',
            'sourcing_modifier' => 'recycled',
            'treatment_modifier' => null,
            'fiber_variant_modifier' => null,
        ],
        'recycled cotton' => [
            'base_fiber' => 'cotton',
            'sourcing_modifier' => 'recycled',
            'treatment_modifier' => null,
            'fiber_variant_modifier' => null,
        ],
        'organic cotton' => [
            'base_fiber' => 'cotton',
            'sourcing_modifier' => 'organic',
            'treatment_modifier' => null,
            'fiber_variant_modifier' => null,
        ],
        'recycled elastane' => [
            'base_fiber' => 'elastane',
            'sourcing_modifier' => 'recycled',
            'treatment_modifier' => null,
            'fiber_variant_modifier' => null,
        ],
        'waxed cotton' => [
            'base_fiber' => 'cotton',
            'sourcing_modifier' => null,
            'treatment_modifier' => 'waxed',
            'fiber_variant_modifier' => null,
        ],
        'merino wool' => [
            'base_fiber' => 'wool',
            'sourcing_modifier' => null,
            'treatment_modifier' => null,
            'fiber_variant_modifier' => 'merino',
        ],
    ],
];
