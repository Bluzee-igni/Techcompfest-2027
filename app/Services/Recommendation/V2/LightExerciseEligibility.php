<?php

namespace App\Services\Recommendation\V2;

/**
 * Activity-specific eligibility and priority rules for `light_exercise`.
 *
 * Three tiers:
 *   UNSUITABLE  — hard-excluded; must never appear in recommendations.
 *   SPORTSWEAR  — eligible with high-priority ranking bonus.
 *   CASUAL      — eligible at standard priority.
 *
 * Token-aware matching: compound terms (e.g. "sports bra") are always tested
 * before single tokens so an exclusive compound match does not accidentally
 * trigger a broader single-token rule.  All text is normalised to lowercase
 * and compared against whitespace-delimited token sequences — no substring
 * grepping that could produce false positives on unrelated words.
 *
 * Sleeveless, tank, shorts, halter, and one_piece (by category alone) are NOT
 * treated as unsuitable.  Evaluation is driven by product characteristics
 * (subcategory + style_tags), not category membership.
 */
class LightExerciseEligibility
{
    public const TIER_UNSUITABLE = 'unsuitable';
    public const TIER_SPORTSWEAR = 'sportswear';
    public const TIER_CASUAL     = 'casual';

    /**
     * Sportswear ranking bonus added on top of normal product score.
     * Bounded well below the verified_tier_bonus (1000) and material_match_scale (20).
     */
    public const SPORTSWEAR_BONUS = 8.0;

    // -----------------------------------------------------------------------
    // Hard-exclusion tokens (subcategory or style_tag must not match these).
    //
    // Rule: a product is UNSUITABLE if its normalised subcategory OR any
    // normalised style_tag contains any of these token sequences as a whole
    // token-sequence match (not substring).
    //
    // Compound entries (multi-word) are tested before single-token entries.
    // -----------------------------------------------------------------------

    /** @var list<string> */
    private const UNSUITABLE_COMPOUND = [
        // Lingerie / intimate / bra
        'sports bra',
        'sports bras',
        'bralette',
        'bralettes',
        'bralet',
        'bralets',
        // Swimwear / beachwear
        'bikini top',
        'bikini bottoms',
        'bikini set',
        'swim dress',
        'beach dress',
        'beach cover up',
        'beach cover-up',
        'cover up',
        'cover-up',
        // Revealing mini dresses / skirts
        'mini dress',
        'micro dress',
        'micro skirt',
        'micro mini',
    ];

    /** @var list<string> */
    private const UNSUITABLE_SINGLE = [
        // Intimate / underwear
        'lingerie',
        'bra',
        'bras',
        'bikini',
        'swimwear',
        'swimsuit',
        'beachwear',
        'bandeau',
        'nightwear',
        'sleepwear',
        'underwear',
        'shapewear',
        'bodysuit',
        'bodysuits',
        // Mini / micro silhouettes
        'minidress',
        'miniskirt',
    ];

    // -----------------------------------------------------------------------
    // Sportswear priority tokens.
    //
    // A product is SPORTSWEAR when its normalised subcategory OR any
    // normalised style_tag matches any of these (compound first).
    // -----------------------------------------------------------------------

    /** @var list<string> */
    private const SPORTSWEAR_COMPOUND = [
        'sports top',
        'sports tops',
        'sports t shirt',
        'sports tshirt',
        'sports tee',
        'running top',
        'running tops',
        'running shirt',
        'running tee',
        'training top',
        'training shirt',
        'gym top',
        'gym tee',
        'sports leggings',
        'sports legging',
        'running leggings',
        'training leggings',
        'gym leggings',
        'athletic leggings',
        'running shorts',
        'training shorts',
        'gym shorts',
        'athletic shorts',
        'track pants',
        'track trousers',
        'track jacket',
        'athletic jacket',
        'running jacket',
        'training jacket',
        'sweat shorts',
        'yoga pants',
        'yoga leggings',
        'yoga top',
        'workout top',
        'workout shorts',
        'performance top',
        'performance tee',
    ];

    /** @var list<string> */
    private const SPORTSWEAR_SINGLE = [
        'activewear',
        'sportswear',
        'athletic',
        'joggers',
        'jogger',
        'sweatshirt',
        'sweatshirts',
        'hoodie',
        'hoodies',
    ];

    // -----------------------------------------------------------------------
    // Subcategory-level mini/micro hard-exclusion tokens (applied to
    // subcategory only, not style_tags, because style_tags may legitimately
    // carry "mini" as a style descriptor unrelated to dress length).
    // -----------------------------------------------------------------------

    /** @var list<string> */
    private const UNSUITABLE_SUBCATEGORY_ONLY = [
        'mini skirt',
        'mini skirts',
        'miniskirt',
        'miniskirts',
        'micro skirt',
        'micro skirts',
    ];

    // -----------------------------------------------------------------------
    // Explicit "revealing" style_tags that trigger hard exclusion when
    // combined with specific category signals.
    // -----------------------------------------------------------------------

    /** @var list<string> */
    private const REVEALING_STYLE_TAGS = [
        'backless',
        'strapless',
        'extreme crop',
        'extreme cropped',
        'sheer',
        'barely there',
    ];

    /**
     * Determine the light_exercise eligibility tier for one product.
     *
     * @param  string|null  $subcategory   Normalised product subcategory.
     * @param  array<int, string>  $styleTags  Array of raw style_tag strings.
     * @param  string  $category  Top-level category: top|bottom|outer|one_piece.
     * @return string  One of TIER_UNSUITABLE, TIER_SPORTSWEAR, TIER_CASUAL.
     */
    public static function evaluate(
        ?string $subcategory,
        array $styleTags,
        string $category
    ): string {
        $subNorm  = self::normalise($subcategory ?? '');
        $tagNorms = array_map([self::class, 'normalise'], array_filter($styleTags, 'is_string'));

        // 1. Hard exclusion — subcategory compound/single rules.
        foreach (self::UNSUITABLE_COMPOUND as $compound) {
            if (self::tokenSequenceMatch($subNorm, $compound)) {
                return self::TIER_UNSUITABLE;
            }
        }
        foreach (self::UNSUITABLE_SUBCATEGORY_ONLY as $token) {
            if (self::tokenSequenceMatch($subNorm, $token)) {
                return self::TIER_UNSUITABLE;
            }
        }
        foreach (self::UNSUITABLE_SINGLE as $single) {
            if (self::hasSingleToken($subNorm, $single)) {
                return self::TIER_UNSUITABLE;
            }
        }

        // 2. Hard exclusion — style_tags compound/single rules.
        foreach ($tagNorms as $tagNorm) {
            foreach (self::UNSUITABLE_COMPOUND as $compound) {
                if (self::tokenSequenceMatch($tagNorm, $compound)) {
                    return self::TIER_UNSUITABLE;
                }
            }
            foreach (self::UNSUITABLE_SINGLE as $single) {
                if (self::hasSingleToken($tagNorm, $single)) {
                    return self::TIER_UNSUITABLE;
                }
            }
        }

        // 3. Hard exclusion — revealing style_tags on top/one_piece.
        if (in_array($category, ['top', 'one_piece'], true)) {
            foreach ($tagNorms as $tagNorm) {
                foreach (self::REVEALING_STYLE_TAGS as $revealing) {
                    if (self::tokenSequenceMatch($tagNorm, $revealing)) {
                        return self::TIER_UNSUITABLE;
                    }
                }
            }
        }

        // 4. Sportswear tier — subcategory first, then style_tags.
        foreach (self::SPORTSWEAR_COMPOUND as $compound) {
            if (self::tokenSequenceMatch($subNorm, $compound)) {
                return self::TIER_SPORTSWEAR;
            }
        }
        foreach (self::SPORTSWEAR_SINGLE as $single) {
            if (self::hasSingleToken($subNorm, $single)) {
                return self::TIER_SPORTSWEAR;
            }
        }
        foreach ($tagNorms as $tagNorm) {
            foreach (self::SPORTSWEAR_COMPOUND as $compound) {
                if (self::tokenSequenceMatch($tagNorm, $compound)) {
                    return self::TIER_SPORTSWEAR;
                }
            }
            foreach (self::SPORTSWEAR_SINGLE as $single) {
                if (self::hasSingleToken($tagNorm, $single)) {
                    return self::TIER_SPORTSWEAR;
                }
            }
        }

        // 5. All other eligible products are casual.
        return self::TIER_CASUAL;
    }

    /**
     * Whether a product passes light_exercise eligibility (not unsuitable).
     *
     * @param  string|null  $subcategory
     * @param  array<int, string>  $styleTags
     * @param  string  $category
     */
    public static function isEligible(?string $subcategory, array $styleTags, string $category): bool
    {
        return self::evaluate($subcategory, $styleTags, $category) !== self::TIER_UNSUITABLE;
    }

    /**
     * Normalise a string for token-aware comparison:
     * lowercase, collapse whitespace, strip punctuation (preserve hyphens as spaces).
     */
    public static function normalise(string $value): string
    {
        $v = strtolower(trim($value));
        $v = str_replace(['-', '_'], ' ', $v);
        // Strip non-alphanumeric except spaces
        $v = preg_replace('/[^a-z0-9 ]/', ' ', $v) ?? $v;
        return preg_replace('/\s+/', ' ', trim($v)) ?? trim($v);
    }

    /**
     * True when $haystack contains $needleSequence as a contiguous token sequence.
     *
     * "sports bra" matches "sports bra" and "black sports bra lace" but NOT "sport bra" or
     * "sportsbra".  This prevents substring false-positives.
     *
     * @param  string  $haystack   Already normalised.
     * @param  string  $needleSequence  Already normalised multi-word phrase.
     */
    public static function tokenSequenceMatch(string $haystack, string $needleSequence): bool
    {
        if ($haystack === '' || $needleSequence === '') {
            return false;
        }
        // We match the needle as a whole-word-boundary sequence inside the haystack.
        // Using word-boundary regex so "bra" doesn't match "braid" but does match "bra lace".
        $escaped = preg_quote($needleSequence, '/');
        // Replace spaces in the escaped needle with \s+ to tolerate minor spacing variance
        $pattern = '/(?:^|\s)' . str_replace('\ ', '\s+', $escaped) . '(?:\s|$)/';
        return (bool) preg_match($pattern, $haystack);
    }

    /**
     * True when $haystack contains $token as an isolated whole token.
     *
     * "bra" matches "bra" but NOT "braid", "labrador", or "bralette".
     *
     * @param  string  $haystack  Already normalised.
     * @param  string  $token     Already normalised single token.
     */
    public static function hasSingleToken(string $haystack, string $token): bool
    {
        if ($haystack === '' || $token === '') {
            return false;
        }
        $escaped = preg_quote($token, '/');
        return (bool) preg_match('/(?:^|\s)' . $escaped . '(?:\s|$)/', $haystack);
    }
}
