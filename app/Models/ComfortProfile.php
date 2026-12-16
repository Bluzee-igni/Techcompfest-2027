<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComfortProfile extends Model
{
    use HasFactory;

    protected $table = 'comfort_profiles';

    protected $fillable = [
        'user_id',
        'trigger_preferences',
        'other_trigger_note',
        'fit_preferences',
        'avoided_fits',
        'breathability_preference',
        'preferred_materials',
        'avoided_materials',
        'preferred_colors',
        'max_price',
        'strict_price_filter',
        'strict_exclude_all_layers',
        'notes',
        'default_region_code',
        'catalog_scope',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trigger_preferences' => 'array',
            'fit_preferences' => 'array',
            'avoided_fits' => 'array',
            'preferred_materials' => 'array',
            'avoided_materials' => 'array',
            'preferred_colors' => 'array',
            'max_price' => 'float',
            'strict_price_filter' => 'boolean',
            'strict_exclude_all_layers' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
