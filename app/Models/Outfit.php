<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Outfit extends Model
{
    use HasFactory;

    protected $table = 'outfits';

    protected $fillable = [
        'user_id',
        'catalog_version',
        'region_code',
        'activity',
        'selected_garment_ids',
        'selected_v2_product_ids',
        'weather_snapshot_id',
        'recommendation_reasons',
        'missing_data',
        'v2_context',
        'v2_fingerprint',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'selected_garment_ids' => 'array',
            'selected_v2_product_ids' => 'array',
            'recommendation_reasons' => 'array',
            'missing_data' => 'array',
            'v2_context' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_code', 'adm4_code');
    }

    public function weatherSnapshot(): BelongsTo
    {
        return $this->belongsTo(WeatherSnapshot::class);
    }

    public function feedback(): HasOne
    {
        return $this->hasOne(Feedback::class);
    }

    /**
     * Retrieve the Eloquent collection of selected garments.
     *
     * @return Collection<int, Garment>
     */
    public function getGarmentsAttribute(): Collection
    {
        $ids = $this->selected_garment_ids ?? [];
        if (empty($ids)) {
            return new Collection;
        }

        return Garment::with('material')->whereIn('id', $ids)->get();
    }

    /**
     * Retrieve the Eloquent collection of selected V2 products with sections and components.
     *
     * @return Collection<int, V2Product>
     */
    public function getV2ProductsAttribute(): Collection
    {
        $productIds = $this->selected_v2_product_ids ?? [];
        if (empty($productIds)) {
            return new Collection;
        }

        return V2Product::with('sections.components')
            ->whereIn('product_id', $productIds)
            ->orderBy('product_id')
            ->get();
    }
}
