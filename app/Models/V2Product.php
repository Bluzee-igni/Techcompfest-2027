<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class V2Product extends Model
{
    protected $table = 'v2_products';

    protected $fillable = [
        'product_id',
        'source_dataset',
        'source_url',
        'product_name',
        'category',
        'target_gender',
        'subcategory',
        'brand',
        'price_amount',
        'price_currency',
        'color_families',
        'fit_type',
        'pattern',
        'style_tags',
        'seasons',
        'image_urls',
        'care_notes',
        'material_eligibility',
        'catalog_eligibility',
        'formal_verification_status',
        'verified_at',
        'eligibility_reasons',
        'provenance_summary',
    ];

    protected function casts(): array
    {
        return [
            'price_amount' => 'float',
            'color_families' => 'array',
            'style_tags' => 'array',
            'seasons' => 'array',
            'image_urls' => 'array',
            'verified_at' => 'datetime',
            'eligibility_reasons' => 'array',
            'provenance_summary' => 'array',
        ];
    }

    public function sections(): HasMany
    {
        return $this->hasMany(V2MaterialSection::class, 'v2_product_id')->orderBy('id');
    }

    /**
     * Fail-closed Eligibility Gate scope: only formally eligible or valid_unverified products.
     */
    public function scopeEligible(Builder $query): Builder
    {
        return $query->whereIn('material_eligibility', config('recommendation.eligible_statuses', [
            'verified_eligible',
            'valid_unverified',
        ]));
    }
}
